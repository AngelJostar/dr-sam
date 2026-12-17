<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Services\Platform\PlatformAuditService;
use App\Support\MixtureAuthorizationPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubmitNutrition
{
    public function __construct(
        private PediatricWorkspace $workspace,
        private NutritionCatalog $catalog,
        private PlatformAuditService $audit,
    ) {}

    public function submit(Request $request, MedicalUnit $unit): ProviderRequest|PediatricIcuQuote|PediatricNutritionDraft
    {
        $number = ['numeric', 'decimal:0,4', 'gt:0', 'max:99999999'];
        $data = $request->validate([
            'mode' => 'required|in:order,quote', 'quote' => 'nullable|integer|prohibited_if:mode,quote',
            'save_draft' => 'sometimes|accepted|prohibits:quote',
            'draft' => 'nullable|integer|prohibits:quote', 'version' => 'required_with:draft|integer',
            'patient_id' => 'required|integer', 'clinical_service' => 'required|string|max:180',
            'bed' => 'nullable|string|max:80', 'floor' => 'nullable|string|max:80',
            'registration' => 'nullable|string|max:120', 'diagnosis' => 'nullable|string|max:255',
            'weight' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:500'],
            'route' => 'required|in:Central,Periferica',
            'infusion_hours' => ['nullable', 'required_without:infusion_rate', 'prohibits:infusion_rate', ...$number],
            'infusion_rate' => ['nullable', 'required_without:infusion_hours', ...$number],
            'infusion_set' => 'required|in:Si,No', 'overfill' => 'nullable|numeric|decimal:0,4|min:0|max:99999999',
            'total_volume' => ['required', ...$number], 'doctor_name' => 'required|string|max:150',
            'professional_license' => 'required|string|max:50', 'notes' => 'nullable|string|max:500',
            'delivery_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.now()->addMinutes(210)->toDateTimeString()],
            'catalog_version' => 'required|string|max:190', 'products' => 'required|array|min:1|max:100',
            'products.*' => 'required|array:key,quantity,unit',
            'products.*.key' => 'required|string|max:100|distinct:strict',
            'products.*.quantity' => ['required', ...$number], 'products.*.unit' => 'required|string|max:20',
            'confirm_duplicate' => 'sometimes|accepted',
        ], [
            'delivery_at.after_or_equal' => 'Programa la entrega con al menos 3 horas y 30 minutos de anticipación.',
            'infusion_hours.prohibits' => 'Indica únicamente el tiempo o la velocidad de infusión.',
            'required_without' => 'Indica el tiempo o la velocidad de infusión.',
            'products.*.key.distinct' => 'No se puede repetir un componente.',
            'products.*.quantity.*' => 'Las cantidades deben ser positivas y tener como máximo cuatro decimales.',
            'weight.*' => 'Revisa el peso en kg. Debe ser positivo y tener como máximo tres decimales.',
        ]);
        $patient = $this->workspace->patients($unit)->findOrFail($data['patient_id']);
        $quoteMode = $data['mode'] === 'quote';
        $saveDraft = $request->boolean('save_draft');
        $prepared = $this->catalog->prepare($unit, $data, $quoteMode, $saveDraft);
        $format = Arr::except($data, ['mode', 'quote', 'draft', 'version', 'save_draft', 'patient_id', 'confirm_duplicate', 'products']) + [
            'products' => $prepared['products'], 'npt_type' => 'Pediatrica',
            'infusion_hours' => $data['infusion_hours'] ?? null, 'infusion_rate' => $data['infusion_rate'] ?? null,
            'destination_hospital' => $unit->name, 'birth_date' => $patient->birth_date->toDateString(),
            'sex' => ['female' => 'Femenino', 'male' => 'Masculino', 'other' => 'Otro'][$patient->sex] ?? $patient->sex,
        ];

        return DB::transaction(function () use ($request, $unit, $patient, $format, $data, $prepared, $quoteMode, $saveDraft) {
            // Serialize same-hospital submissions, including double clicks and simultaneous quote conversions.
            MedicalUnit::query()->where('status', 'active')->lockForUpdate()->findOrFail($unit->id);
            $scope = ['patient_id' => $patient->id, 'medical_unit_id' => $unit->id];
            $draft = isset($data['draft']) ? PediatricNutritionDraft::pendingFor($unit, $request->user())
                ->where('mode', $data['mode'])->where('patient_id', $patient->id)->lockForUpdate()->findOrFail($data['draft']) : null;
            if ($draft && $draft->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['draft' => 'Este borrador cambió. Vuelve a abrirlo antes de continuar.']);
            }
            if ($saveDraft) {
                $draft ??= new PediatricNutritionDraft($scope + ['user_id' => $request->user()->id, 'mode' => $data['mode']]);
                $draft->payload = $format;
                $draft->version = ($draft->version ?? 0) + 1;
                $draft->save();
                $this->audit->record($request, 'pediatric_icu.draft.saved', $draft, 'pediatric_icu');

                return $draft;
            }
            $draft?->update(['submitted_at' => now()]);
            $payload = [
                'source' => 'pediatric_icu', 'user_id' => $request->user()->id,
                'clinical_format' => $format, 'doctor' => $data['doctor_name'],
                'diagnosis' => $data['diagnosis'] ?? null, 'notes' => $data['notes'] ?? null,
                'service' => 'Nutrición parenteral pediátrica', 'volume' => $data['total_volume'],
            ];
            if ($quoteMode) {
                $quote = PediatricIcuQuote::create($scope + [
                    'user_id' => $request->user()->id, 'folio' => 'COT-'.Str::ulid(),
                    'payload' => $payload, 'status' => 'pending',
                ]);
                $this->audit->record($request, 'pediatric_icu.quote.created', $quote, 'pediatric_icu');

                return $quote;
            }

            $quote = null;
            if (isset($data['quote'])) {
                $quote = PediatricIcuQuote::where($scope)->where('status', 'approved')
                    ->whereNull('provider_request_id')->whereNotNull('total_cents')->lockForUpdate()->findOrFail($data['quote']);
                if (Arr::except($format, 'delivery_at') != Arr::except($quote->payload['clinical_format'], 'delivery_at')) {
                    throw ValidationException::withMessages(['quote' => 'La solicitud difiere de la cotización autorizada. Genera otra cotización para los cambios.']);
                }
                $payload['quotation'] = ['id' => $quote->id, 'folio' => $quote->folio, 'total_cents' => $quote->total_cents];
            }
            $duplicate = ProviderRequest::where('medical_unit_id', $unit->id)
                ->whereIn('request_type', ['npt', 'nutrition'])->whereNotIn('status', ['cancelled', 'rejected'])
                ->whereDate('required_at', substr($data['delivery_at'], 0, 10))
                ->where(function ($query) use ($patient, $format) {
                    $query->where('patient_id', $patient->id);
                    if (filled($format['registration'] ?? null)) {
                        $query->orWhere('payload->clinical_format->registration', $format['registration']);
                    }
                    $query->orWhereHas('patient', fn ($p) => $p->where('full_name', $patient->full_name)
                        ->whereDate('birth_date', $patient->birth_date));
                })->latest('id')->first();
            if ($duplicate && ! $request->boolean('confirm_duplicate')) {
                $prior = data_get($duplicate->payload, 'source') === 'pediatric_icu'
                    ? ' '.$duplicate->external_id.' · '.$duplicate->required_at->format('d/m/Y H:i').' · '.\App\Support\OncologyMixtureBoard::statusLabel($duplicate).'.'
                    : '';
                throw ValidationException::withMessages(['duplicate' => 'Ya existe una nutrición para este paciente o registro en esa fecha.'.$prior.' Comprueba el historial antes de confirmar otra solicitud.']);
            }
            $duplicate = $duplicate !== null;

            $order = ProviderRequest::create($scope + [
                'external_id' => 'NPT-'.Str::ulid(), 'request_type' => 'npt',
                // Only the hospital-specific CBTA link can route this request externally.
                'provider_id' => null,
                'requested_at' => now(), 'required_at' => $format['delivery_at'], 'status' => 'requested',
                'payload' => $payload + [
                    'priority' => 'routine', 'integration_items' => $prepared['items'],
                    'duplicate_confirmed' => $duplicate, 'authorizations' => ['nursing' => 'pending', 'pharmacy' => 'pending'],
                    'authorization_requirements' => MixtureAuthorizationPolicy::requirements('npt'),
                ],
            ]);
            $order->statusEvents()->create([
                'actor' => $request->user()->name, 'status' => 'requested', 'occurred_at' => now(),
                'metadata' => ['source' => 'pediatric_icu', 'duplicate_confirmed' => $duplicate],
            ]);
            if ($prepared['integration']) {
                $order->mixtureIntegration()->create($prepared['integration']);
            }
            $quote?->update(['status' => 'converted', 'provider_request_id' => $order->id]);
            $this->audit->record($request, 'pediatric_icu.order.created', $order, 'pediatric_icu', [
                'medical_unit_id' => $unit->id, 'duplicate_confirmed' => $duplicate, 'quote_id' => $quote?->id,
            ]);

            return $order;
        });
    }
}
