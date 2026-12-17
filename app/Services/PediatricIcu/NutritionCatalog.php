<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class NutritionCatalog
{
    public function __construct(private CbtaCatalogClient $client) {}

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
            $items[$key] = [
                'name' => preg_replace('/ (g|mEq)\/kg$/u', '', $label),
                'group' => $group,
                'units' => preg_match('/ (g|mEq)\/kg$/u', $label, $matches) ? ['ml', $matches[1].'/kg'] : ['ml'],
            ];
        }

        return ['version' => 'local', 'items' => $items];
    }

    /** The clinical form submits only keys and amounts. Names and presentations belong to the hospital catalog. */
    public function forUnit(MedicalUnit $unit): array
    {
        if (! $unit->cbta_external_code) {
            return $this->local();
        }

        // Do not silently replace an unavailable central catalog with the local one.
        try {
            $catalog = $this->client->nptCatalog($unit->cbta_external_code);
            $items = [];
            foreach ($catalog['items'] as $item) {
                $category = $item['category'] ?? 'Componentes';
                $population = Str::lower(Str::ascii($item['population'] ?? $item['npt_type'] ?? ''));
                if (empty($item['product_code']) || empty($item['presentation_code']) || empty($item['generic_name'])
                    || ($item['active'] ?? true) === false || ($item['pediatric'] ?? true) === false
                    || preg_match('/adult|^adu$|individualizada/', $population)
                    || preg_match('/\badult[oa]s?\b/i', implode(' ', [$item['generic_name'], $item['commercial_name'] ?? '', $item['presentation'] ?? '']))
                    || preg_match('/bolsa|set de infusion|servicio|^otra$/i', Str::ascii($category))) {
                    continue;
                }
                $key = hash('sha256', $item['product_code'].'|'.$item['presentation_code']);
                $items[$key] = [
                    'product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code'],
                    'group' => $category, 'name' => implode(' · ', array_filter([
                        $item['generic_name'], $item['commercial_name'] ?? null, $item['presentation'] ?? null,
                    ])),
                    'units' => ['ml'],
                ];
            }

            return ['version' => (string) $catalog['catalog_version'], 'items' => $items];
        } catch (Throwable) {
            return ['version' => null, 'items' => []];
        }
    }

    public function prepare(MedicalUnit $unit, array $data, bool $quote, bool $draft): array
    {
        $catalog = $draft && $data['catalog_version'] === 'local' ? $this->local() : $this->forUnit($unit);
        if (! $catalog['items'] || $catalog['version'] !== $data['catalog_version']) {
            throw ValidationException::withMessages(['catalog_version' => 'El catálogo cambió o no está disponible. Vuelve a abrir el formulario.']);
        }

        $products = $items = [];
        $milliliters = 0;
        foreach ($data['products'] as $line) {
            $item = $catalog['items'][$line['key']] ?? null;
            if (! $item || ! in_array($line['unit'], $item['units'], true)) {
                throw ValidationException::withMessages(['products' => 'El componente o su unidad de medida no pertenecen al catálogo seleccionado.']);
            }
            $amount = ['quantity' => $line['quantity'], 'unit' => $line['unit']];
            $products[] = ['key' => $line['key'], 'name' => $item['name']] + $amount;
            if ($line['unit'] === 'ml') {
                $milliliters += (int) round($line['quantity'] * 10000);
            }
            if ($unit->cbta_external_code && ! $draft) {
                $items[] = ['product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code']] + $amount;
            }
        }
        if ($milliliters > (int) round($data['total_volume'] * 10000)) {
            throw ValidationException::withMessages(['total_volume' => 'Los componentes en mL superan el volumen total indicado. Revisa las cantidades.']);
        }
        $integration = null;
        if ($items && ! $quote) {
            $payload = [
                'medical_unit_code' => $unit->cbta_external_code, 'catalog_type' => 'npt',
                'items' => $items, 'catalog_version' => $catalog['version'],
            ];
            try {
                $result = $this->client->prevalidateMixture($payload);
            } catch (Throwable) {
                throw ValidationException::withMessages(['products' => 'La central de mezclas no está disponible para verificar la solicitud. Inténtalo más tarde.']);
            }
            if ($result['valid'] !== true || (string) $result['catalog_version'] !== $catalog['version']
                || ! empty($result['errors']) || data_get($result, 'medical_unit.external_code', $unit->cbta_external_code) !== $unit->cbta_external_code) {
                throw ValidationException::withMessages(['products' => 'La central no aceptó la solicitud. Verifica los componentes, la disponibilidad y la versión del catálogo.']);
            }
            $integration = [
                'local_external_id' => (string) Str::uuid(), 'sync_status' => 'awaiting_authorizations',
                'catalog_version' => $catalog['version'], 'last_synced_at' => now(),
                'payload_hash' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
                'metadata' => ['catalog_type' => 'npt', 'medical_unit_code' => $unit->cbta_external_code,
                    'items_count' => count($items), 'prevalidation_valid' => true],
            ];
        }

        return compact('products', 'items', 'integration');
    }
}
