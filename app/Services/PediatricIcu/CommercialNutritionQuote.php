<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CommercialNutritionQuote
{
    public function __construct(
        private CbtaCatalogClient $client,
        private PediatricWorkspace $workspace,
        private PlatformAuditService $audit,
    ) {}

    public function catalog(MedicalUnit $unit): array
    {
        $catalog = $this->call($unit, 'catalog');
        if (($catalog['hospital_code'] ?? null) !== $unit->nptExternalCode() || empty($catalog['products'])) {
            throw ValidationException::withMessages(['catalog' => 'MezclasPro no devolvió presentaciones con precio vigente para este hospital.']);
        }

        return $catalog;
    }

    public function preview(MedicalUnit $unit, Request $request): array
    {
        $data = $this->validate($request, false);

        return $this->call($unit, 'preview', ['mixtures' => $data['mixtures']]);
    }

    public function store(MedicalUnit $unit, Request $request): PediatricIcuQuote
    {
        $data = $this->validate($request, true);
        $patient = isset($data['patient_id']) ? $this->workspace->nutritionPatients($unit)->find($data['patient_id']) : null;
        if (isset($data['patient_id']) && ! $patient) {
            throw ValidationException::withMessages(['patient_id' => 'Selecciona un paciente activo de este hospital.']);
        }

        $id = $data['submission_id'];
        $folio = 'COT-'.$id;
        $this->checkExisting($id, $unit, $request);
        $remote = $this->call($unit, 'store', [
            'id' => $id, 'folio' => $folio, 'mixtures' => $data['mixtures'], 'pricing_token' => $data['pricing_token'],
        ] + $this->patientPayload($patient, $data['observations'] ?? null));
        if (($remote['id'] ?? null) !== $id || ($remote['klini_folio'] ?? null) !== $folio || ($remote['link_id'] ?? null) !== $unit->nptLinkId()
            || ($remote['currency'] ?? null) !== 'MXN' || ! preg_match('/^SC-\d+$/D', (string) ($remote['folio'] ?? ''))
            || ! is_array($remote['items'] ?? null) || ! is_array($remote['pricing'] ?? null)) {
            throw ValidationException::withMessages(['quote' => 'No se pudo confirmar el folio de MezclasPro. Reintenta con esta misma vista previa.']);
        }
        // MezclasPro genera la cotización al recibirla, así que el importe definitivo llega en la misma respuesta.
        $total = $remote['total_cents'] ?? null;
        if (! is_int($total) || $total < 1 || $total > 99999999999 || ! preg_match('/^COT-\d+$/D', (string) ($remote['quotation_folio'] ?? ''))) {
            throw ValidationException::withMessages(['quote' => 'MezclasPro no confirmó el importe de la cotización. Consulta el listado antes de intentar un nuevo envío.']);
        }
        $groups = collect($remote['items'])->groupBy('mixture_number')->sortKeys()->map(fn ($items) => $items->map(fn ($item) => [
            'name' => $item['name'], 'presentation' => $item['presentation'], 'quantity' => $item['quantity'], 'unit' => $item['unit'],
            'key' => filled($item['product_code'] ?? null) && filled($item['presentation_code'] ?? null)
                ? hash('sha256', $item['product_code'].'|'.$item['presentation_code']) : null,
        ])->values()->all())->values()->all();

        return DB::transaction(function () use ($unit, $request, $id, $folio, $remote, $groups, $patient, $data, $total) {
            MedicalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $existing = $this->checkExisting($id, $unit, $request);
            if ($existing) {
                return $existing;
            }
            $record = PediatricIcuQuote::create([
                'medical_unit_id' => $unit->id, 'patient_id' => $patient?->id, 'user_id' => $request->user()->id,
                'folio' => $folio, 'status' => 'pending', 'cbta_submission_id' => $id, 'cbta_npt_link_id' => $unit->nptLinkId(),
                'cbta_hospital_code' => $unit->nptExternalCode(), 'cbta_quote_folio' => $remote['folio'], 'cbta_checked_at' => now(),
                'total_cents' => $total,
                'payload' => ['commercial_npt' => [
                    'mixtures' => $groups, 'pricing_snapshot' => $remote['pricing'], 'observations' => $data['observations'] ?? null,
                    'quotation_folio' => $remote['quotation_folio'],
                ]],
            ]);
            $this->audit->record($request, 'pediatric_icu.quote.created', $record, 'pediatric_icu');

            return $record;
        });
    }

    /**
     * Datos que MezclasPro muestra en la solicitud igual que en una captura local. Salen del registro del
     * hospital, nunca del navegador, y no se inventan apellidos separados.
     */
    private function patientPayload(?object $patient, ?string $observations): array
    {
        $payload = [];
        if ($patient) {
            $first = trim((string) $patient->first_name);
            $last = trim((string) $patient->last_name);
            $name = $first !== '' ? $first : trim((string) $patient->full_name);
            $platform = trim((string) $patient->platform_number);
            $payload = array_filter([
                'patient_name' => $name, 'patient_paternal_surname' => $first !== '' ? $last : '', 'patient_platform_id' => $platform,
            ], fn ($value) => $value !== '');
        }
        $observations = trim((string) $observations);

        return $payload + ($observations !== '' ? ['observations' => $observations] : []);
    }

    private function checkExisting(string $id, MedicalUnit $unit, Request $request): ?PediatricIcuQuote
    {
        $quote = PediatricIcuQuote::where('cbta_submission_id', $id)->first();
        abort_if($quote && ((int) $quote->medical_unit_id !== (int) $unit->id || (int) $quote->user_id !== (int) $request->user()->id
            || $quote->cbta_npt_link_id !== $unit->nptLinkId()), 409);

        return $quote;
    }

    private function validate(Request $request, bool $store): array
    {
        $data = $request->validate([
            // Como en MezclasPro: la receta (medicamento y volumen) es independiente de las presentaciones elegidas.
            'mixtures' => 'required|array|min:1|max:20', 'mixtures.*' => 'required|array:recipe,items',
            'mixtures.*.recipe' => 'required|array|min:1|max:100', 'mixtures.*.recipe.*' => 'required|array:medicine,volume_ml',
            'mixtures.*.recipe.*.medicine' => 'required|string|max:255',
            'mixtures.*.recipe.*.volume_ml' => 'required|numeric|decimal:0,4|gt:0|max:1000000',
            'mixtures.*.items' => 'required|array|min:1|max:100',
            'mixtures.*.items.*' => 'required|array:product_id,presentation_id,quantity',
            'mixtures.*.items.*.product_id' => 'required|integer|min:1', 'mixtures.*.items.*.presentation_id' => 'required|integer|min:1',
            'mixtures.*.items.*.quantity' => 'required|numeric|decimal:0,4|gt:0|max:1000000',
            'submission_id' => $store ? 'required|uuid' : 'prohibited', 'pricing_token' => $store ? 'required|regex:/^[a-f0-9]{64}$/D' : 'prohibited',
            'patient_id' => $store ? 'nullable|integer' : 'prohibited', 'observations' => $store ? 'nullable|string|max:500' : 'prohibited',
        ]);
        if (array_sum(array_map(fn ($group) => count($group['items']), $data['mixtures'])) > 100) {
            throw ValidationException::withMessages(['mixtures' => 'La cotización admite hasta 100 medicamentos en total.']);
        }

        return $data;
    }

    private function call(MedicalUnit $unit, string $action, array $payload = []): array
    {
        if (! $unit->nptLinkId() || ! $unit->nptExternalCode()) {
            throw ValidationException::withMessages(['quote' => 'El hospital necesita un vínculo NPT activo con MezclasPro para cotizar.']);
        }
        try {
            return $this->client->nptQuoteCommercial($unit->nptLinkId(), $action, $payload + ['hospital_code' => $unit->nptExternalCode()]);
        } catch (RequestException $error) {
            $status = $error->response->status();
            $remoteErrors = $error->response->json('errors', []);
            $messages = $status === 422 && is_array($remoteErrors)
                ? collect($remoteErrors)->flatten()->filter(fn ($message) => is_string($message) && trim($message) !== '')->map(fn ($message) => Str::limit($message, 350))->values()->all()
                : [];
            throw ValidationException::withMessages(['quote' => $messages ?: match ($status) {
                401, 403 => 'MezclasPro no autorizó la cotización. Verifica el vínculo y que el hospital tenga habilitado el servicio.',
                404 => 'No se encontró el catálogo comercial en MezclasPro. Verifica el vínculo y la versión desplegada.',
                409 => 'Esta cotización ya se envió con otros datos. Consulta el listado antes de intentar un nuevo envío.',
                429 => 'MezclasPro alcanzó el límite de consultas. Espera un momento y vuelve a intentar.',
                default => 'No se pudo confirmar la operación en MezclasPro. Reintenta desde este mismo formulario.',
            }]);
        } catch (ConnectionException|RuntimeException) {
            throw ValidationException::withMessages(['quote' => 'No se pudo confirmar la operación en MezclasPro. Reintenta desde este mismo formulario.']);
        }
    }
}
