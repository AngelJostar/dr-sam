<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class NutritionCatalog
{
    public const MODES = ['INF' => 'Pediátrico', 'ADULT' => 'Adulto'];

    public const RULE_FIELDS = ['npt_mode', 'weight', 'birth_date', 'sex', 'total_volume', 'overfill', 'route', 'infusion_hours', 'infusion_rate', 'infusion_set'];

    public function __construct(private CbtaCatalogClient $client) {}

    public static function ruleAdvisories(array $result): array
    {
        return collect(data_get($result, 'clinical_rules.findings', []))
            ->filter(fn ($finding) => ($finding['severity'] ?? null) === 'advisory')
            ->map(fn ($finding) => \Illuminate\Support\Arr::only($finding, ['field', 'rule_code', 'severity', 'message', 'suggestion']))
            ->values()->all();
    }

    public function local(): array
    {
        $items = [];
        foreach (config('npt_products') as $key => $label) {
            if (in_array($key, ['amino_acids_standard_10', 'amino_acids_branched_8', 'amino_acids_nephropathy_5_4', 'multivitamin'], true)) {
                continue;
            }
            $group = match (true) {
                str_starts_with($key, 'amino_'), str_contains($key, 'lipids'), $key === 'glucose_50' => 'Macronutrientes',
                str_starts_with($key, 'potassium_'), str_starts_with($key, 'sodium_'),
                str_starts_with($key, 'magnesium_'), str_starts_with($key, 'calcium_') => 'Electrolitos',
                default => 'Aditivos',
            };
            $pediatricUnits = preg_match('/ (g|mEq)\/kg$/u', $label, $matches) ? [$matches[1].'/kg', 'ml'] : ['ml'];
            $items[$key] = [
                'name' => preg_replace('/ (g|mEq)\/kg$/u', '', $label),
                'group' => $group,
                'capture_units' => ['INF' => $pediatricUnits, 'ADULT' => []],
            ];
        }

        return ['version' => 'local', 'items' => $items];
    }

    /** The clinical form submits only keys and amounts. Names and presentations belong to the hospital catalog. */
    public function forUnit(MedicalUnit $unit): array
    {
        if (! $unit->nptExternalCode()) {
            return $this->local();
        }

        // Do not silently replace an unavailable central catalog with the local one.
        try {
            $catalog = $this->client->nptCatalog($unit->nptExternalCode(), $unit->nptLinkId());
            $items = [];
            foreach ($catalog['items'] as $item) {
                $category = $item['category'] ?? 'Componentes';
                if (empty($item['product_code']) || empty($item['presentation_code']) || empty($item['generic_name'])
                    || ($item['active'] ?? true) === false
                    || preg_match('/bolsa|set de infusion|servicio|^otra$/i', Str::ascii($category))) {
                    continue;
                }
                $units = [];
                foreach (array_keys(self::MODES) as $mode) {
                    $raw = $item['capture_units'][$mode] ?? [];
                    $units[$mode] = is_array($raw) ? array_values(array_unique(array_filter($raw, fn ($value) => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 32))) : [];
                }
                if (! $units['INF'] && ! $units['ADULT']) {
                    continue;
                }
                $key = hash('sha256', $item['product_code'].'|'.$item['presentation_code']);
                $items[$key] = [
                    'product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code'],
                    'group' => $category, 'name' => implode(' · ', array_filter([
                        $item['generic_name'], $item['commercial_name'] ?? null, $item['presentation'] ?? null,
                    ])),
                    'capture_units' => $units,
                    'charge_by' => ($item['charge_by'] ?? null) === 'frasco' ? 'frasco' : 'ml',
                ];
            }

            return ['version' => (string) $catalog['catalog_version'], 'items' => $items];
        } catch (Throwable) {
            return ['version' => null, 'items' => []];
        }
    }

    public function prepare(MedicalUnit $unit, array $data, bool $quote, bool $draft, ?array $acknowledged = null): array
    {
        $catalog = $draft && $data['catalog_version'] === 'local' ? $this->local() : $this->forUnit($unit);
        if (! $catalog['items'] || $catalog['version'] !== $data['catalog_version']) {
            throw ValidationException::withMessages(['catalog_version' => 'El catálogo cambió o no está disponible. Vuelve a abrir el formulario.']);
        }

        $products = $items = [];
        $milliliters = 0;
        foreach ($data['products'] as $line) {
            $item = $catalog['items'][$line['key']] ?? null;
            if (! $item || ! in_array($line['unit'], $item['capture_units'][$data['npt_mode']] ?? [], true)) {
                throw ValidationException::withMessages(['products' => 'El componente o su unidad de medida no pertenecen al catálogo seleccionado.']);
            }
            $amount = ['quantity' => $line['quantity'], 'unit' => $line['unit']];
            $products[] = ['key' => $line['key'], 'name' => $item['name']] + $amount;
            if ($line['unit'] === 'ml') {
                $milliliters += (int) round($line['quantity'] * 10000);
            }
            if ($unit->nptExternalCode() && ! $draft) {
                $items[] = ['product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code']] + $amount;
            }
        }
        if ($milliliters > (int) round($data['total_volume'] * 10000)) {
            throw ValidationException::withMessages(['total_volume' => 'Los componentes en mL superan el volumen total indicado. Revisa las cantidades.']);
        }
        $integration = null;
        $review = null;
        if ($items && ! $quote) {
            $payload = [
                'medical_unit_code' => $unit->nptExternalCode(), 'catalog_type' => 'npt',
                'items' => $items, 'catalog_version' => $catalog['version'],
                'pediatric_format' => \Illuminate\Support\Arr::only($data, self::RULE_FIELDS),
            ];
            if ($acknowledged === null) {
                $payload['review_context'] = ['requested' => true];
                if (filled($data['review_indication'] ?? null)) {
                    $payload['review_context']['clinical_indication'] = $data['review_indication'];
                }
            }
            try {
                $result = $this->client->prevalidateMixture($payload, $unit->nptLinkId());
            } catch (RequestException $exception) {
                $message = match ($exception->response->status()) {
                    429 => 'MezclasPro alcanzó el límite temporal de revisiones. Espera un minuto y vuelve a intentar.',
                    401, 403 => 'MezclasPro no autorizó la revisión. Pide al administrador que verifique la credencial de integración.',
                    422 => 'MezclasPro no aceptó los datos de revisión. Verifica la captura y la versión de la integración.',
                    default => 'La revisión de MezclasPro no está disponible. No se registró la solicitud.',
                };
                throw ValidationException::withMessages(['review' => $message]);
            } catch (Throwable) {
                throw ValidationException::withMessages(['review' => 'La central de mezclas no está disponible para verificar la solicitud. Inténtalo más tarde.']);
            }
            if ($result['valid'] !== true || (string) $result['catalog_version'] !== $catalog['version']
                || ! empty($result['errors']) || data_get($result, 'medical_unit.external_code', $unit->nptExternalCode()) !== $unit->nptExternalCode()) {
                $errors = [];
                foreach ((array) $result['errors'] as $error) {
                    $path = data_get($error, 'path');
                    $message = data_get($error, 'message');
                    if (! is_string($path) || ! is_string($message) || trim($message) === '') {
                        continue;
                    }
                    if ($path === 'catalog_version') {
                        $errors['catalog_version'][] = 'El catálogo de MezclasPro cambió. Vuelve a abrir el formulario y verifica los componentes.';
                        continue;
                    }
                    if (preg_match('/^items\.(\d+)(?:\.(?:unit|quantity|product_code|presentation_code))?$/D', $path, $match)
                        && isset($products[(int) $match[1]])) {
                        $index = (int) $match[1];
                        $field = "products.{$index}.key";
                        $prefix = $products[$index]['name'].': ';
                    } elseif (str_starts_with($path, 'npt.')) {
                        $field = 'products';
                        $prefix = '';
                    } elseif (in_array($path, self::RULE_FIELDS, true) || $path === 'products') {
                        $field = $path;
                        $prefix = '';
                    } else {
                        continue;
                    }
                    $errors[$field][] = $prefix.Str::limit(trim($message), 300);
                    $suggestion = data_get($error, 'suggestion');
                    if (is_string($suggestion) && trim($suggestion) !== '') {
                        $errors[$field][] = 'Recomendación de MezclasPro: '.Str::limit(trim($suggestion), 3000);
                    }
                }

                throw ValidationException::withMessages($errors ?: [
                    'products' => 'MezclasPro no aceptó la solicitud. Verifica los componentes, la disponibilidad y la versión del catálogo.',
                ]);
            }
            if (data_get($result, 'clinical_rules.evaluated') !== true || data_get($result, 'clinical_rules.npt_mode') !== $data['npt_mode']) {
                throw ValidationException::withMessages(['products' => 'MezclasPro no confirmó la evaluación de reglas del tipo de NPT seleccionado. No se registró la solicitud.']);
            }
            $review = $acknowledged ?? $result['assisted_review'] ?? null;
            if (! is_array($review) || ! in_array($review['status'] ?? null, ['blocked', 'needs_review', 'no_blockers', 'authorization_required', 'advisory'], true)
                || ! is_bool($review['agent_completed'] ?? null) || ! is_array($review['findings'] ?? null)) {
                throw ValidationException::withMessages(['review' => 'MezclasPro no confirmó la revisión asistida. No se registró la solicitud.']);
            }
            $ruleAdvisories = self::ruleAdvisories($result);
            if ($acknowledged !== null && $ruleAdvisories != ($review['rule_advisories'] ?? [])) {
                throw ValidationException::withMessages(['review' => 'Las advertencias de MezclasPro cambiaron. Vuelve a validar antes de confirmar el envío.']);
            }
            if ($acknowledged === null && $review['agent_completed'] && in_array($review['status'], ['no_blockers', 'advisory'], true) && $ruleAdvisories) {
                $review['status'] = 'advisory';
                $review['rule_advisories'] = $ruleAdvisories;
                foreach ($ruleAdvisories as $finding) {
                    if (! collect($review['findings'])->contains(fn ($existing) =>
                        (filled($finding['rule_code'] ?? null) && ($existing['rule_code'] ?? null) === $finding['rule_code'])
                        || ($existing['message'] ?? null) === ($finding['message'] ?? null))) {
                        $review['findings'][] = $finding;
                    }
                }
            }
            $integration = [
                'local_external_id' => (string) Str::uuid(), 'sync_status' => 'pending_dispatch',
                'catalog_version' => $catalog['version'], 'last_synced_at' => now(),
                'payload_hash' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
                'metadata' => ['catalog_type' => 'npt', 'medical_unit_code' => $unit->nptExternalCode(),
                    'npt_link_id' => $unit->nptLinkId(),
                    'items_count' => count($items), 'prevalidation_valid' => true,
                    'clinical_rule_findings' => data_get($result, 'clinical_rules.findings', []),
                    'assisted_review' => $review, 'assisted_review_acknowledged' => $acknowledged !== null],
            ];
        }

        return compact('products', 'items', 'integration', 'review');
    }
}
