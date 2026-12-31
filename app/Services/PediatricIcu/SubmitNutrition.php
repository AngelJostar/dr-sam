<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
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

    public function submit(Request $request, MedicalUnit $unit): ProviderRequest|PediatricIcuQuote|PediatricNutritionDraft|array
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
            'npt_mode' => 'required|in:INF,ADULT',
            'total_volume' => ['required', ...$number], 'doctor_name' => 'required|string|max:150',
            'professional_license' => 'required|string|max:50', 'notes' => 'nullable|string|max:500',
            'delivery_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.now()->addMinutes(210)->toDateTimeString()],
            'catalog_version' => 'required|string|max:190', 'products' => 'required|array|min:1|max:100',
            'products.*' => 'required|array:key,quantity,unit',
            'products.*.key' => 'required|string|max:100|distinct:strict',
            'products.*.quantity' => ['required', ...$number], 'products.*.unit' => 'required|string|max:32',
            'confirm_duplicate' => 'sometimes|accepted',
            'preview_review' => 'sometimes|accepted|prohibits:save_draft',
            'review_indication' => 'nullable|string|max:1500',
            'review_receipt' => 'nullable|string|max:180000',
            'review_acknowledged' => 'sometimes|accepted',
            'review_testimony' => 'nullable|required_with:review_acknowledged|string|max:500',
        ], [
            'delivery_at.after_or_equal' => 'Programa la entrega con al menos 3 horas y 30 minutos de anticipación.',
            'infusion_hours.prohibits' => 'Indica únicamente el tiempo o la velocidad de infusión.',
            'required_without' => 'Indica el tiempo o la velocidad de infusión.',
            'products.*.key.distinct' => 'No se puede repetir un componente.',
            'products.*.quantity.*' => 'Las cantidades deben ser positivas y tener como máximo cuatro decimales.',
            'weight.*' => 'Revisa el peso en kg. Debe ser positivo y tener como máximo tres decimales.',
            'review_indication.*' => 'La indicación para revisión asistida debe ser texto y no superar los 1500 caracteres.',
            'review_testimony.required_with' => 'Escribe tu testimonio para confirmar que revisaste las advertencias y deseas enviar la solicitud.',
            'review_testimony.max' => 'El testimonio no puede superar los 500 caracteres.',
            'required' => 'Completa el campo :attribute.',
            'in' => 'Selecciona una opción válida en :attribute.',
            'numeric' => 'Captura un número válido en :attribute.',
            'decimal' => 'Revisa el número de decimales en :attribute.',
            'gt' => 'El valor de :attribute debe ser mayor que :value.',
            'max' => 'El campo :attribute supera el límite permitido.',
            'delivery_at.date_format' => 'Selecciona la fecha y hora de entrega.',
        ], [
            'patient_id' => 'paciente', 'clinical_service' => 'servicio', 'route' => 'vía de administración',
            'infusion_set' => 'equipo de infusión', 'infusion_hours' => 'tiempo de infusión',
            'infusion_rate' => 'velocidad de infusión', 'overfill' => 'sobrellenado', 'total_volume' => 'volumen total',
            'doctor_name' => 'médico responsable', 'professional_license' => 'cédula profesional',
            'npt_mode' => 'tipo de NPT',
            'products' => 'componentes', 'products.*.key' => 'componente', 'products.*.unit' => 'unidad del componente',
        ]);
        $patient = $this->workspace->nutritionPatients($unit, $data['npt_mode'])->findOrFail($data['patient_id']);
        $quoteMode = $data['mode'] === 'quote';
        $saveDraft = $request->boolean('save_draft');
        $data['birth_date'] = $patient->birth_date->toDateString();
        $data['sex'] = ['female' => 'Femenino', 'male' => 'Masculino', 'other' => 'Otro'][$patient->sex] ?? $patient->sex;
        $preview = $request->boolean('preview_review');
        abort_if($preview && $quoteMode, 422);
        $requiresReview = ! $quoteMode && ! $saveDraft;
        if ($requiresReview && blank($unit->nptExternalCode())) {
            throw ValidationException::withMessages(['review' => 'Vincula el hospital con MezclasPro antes de registrar una solicitud. Puedes guardar un borrador.']);
        }
        $data = Arr::except($data, ['review_receipt', 'review_acknowledged', 'review_testimony', 'preview_review']);
        $fingerprint = hash('sha256', json_encode(
            [$unit->id, $unit->nptExternalCode(), $unit->nptLinkId(), $request->user()->id, Arr::except($data, 'confirm_duplicate')],
            JSON_THROW_ON_ERROR,
        ));
        $acknowledged = $requiresReview && ! $preview ? $this->acknowledgedReview($request, $fingerprint) : null;
        $prepared = $this->catalog->prepare($unit, $data, $quoteMode, $saveDraft, $acknowledged);
        if ($requiresReview) {
            $review = $prepared['review'];
            if ($preview || ! $review['agent_completed'] || ! in_array($review['status'], ['no_blockers', 'advisory'], true)
                || ($review['status'] === 'advisory' && $acknowledged === null)) {
                if ($review['agent_completed'] && $review['status'] === 'advisory') {
                    $review['receipt'] = Crypt::encryptString(json_encode([
                        'fingerprint' => $fingerprint, 'expires' => now()->addMinutes(10)->timestamp, 'review' => $review,
                    ], JSON_THROW_ON_ERROR));
                }

                return $review;
            }
        }
        unset($data['review_indication']);
        $format = Arr::except($data, ['mode', 'quote', 'draft', 'version', 'save_draft', 'patient_id', 'confirm_duplicate', 'products']) + [
            'products' => $prepared['products'], 'npt_type' => $data['npt_mode'] === 'INF' ? 'Pediatrica' : 'Adulta',
            'infusion_hours' => $data['infusion_hours'] ?? null, 'infusion_rate' => $data['infusion_rate'] ?? null,
            'destination_hospital' => $unit->name, 'birth_date' => $patient->birth_date->toDateString(),
            'sex' => ['female' => 'Femenino', 'male' => 'Masculino', 'other' => 'Otro'][$patient->sex] ?? $patient->sex,
        ];

        return DB::transaction(function () use ($request, $unit, $patient, $format, $data, $prepared, $quoteMode, $saveDraft, $acknowledged) {
            // Serialize same-hospital submissions, including double clicks and simultaneous quote conversions.
            $currentUnit = MedicalUnit::query()->where('status', 'active')->lockForUpdate()->findOrFail($unit->id);
            $mobile = $request->attributes->get('mobile_icu_capture');
            if ($mobile) {
                if ($previous = MobileIcuCapture::existing($currentUnit, $mobile)) {
                    return $previous;
                }
                if ($currentUnit->nptExternalCode() !== $unit->nptExternalCode() || $currentUnit->nptLinkId() !== $unit->nptLinkId()) {
                    throw ValidationException::withMessages(['unit' => 'El vínculo del hospital cambió. Vuelve a cargar el catálogo.']);
                }
            }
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
                'service' => $data['npt_mode'] === 'INF' ? 'Nutrición parenteral pediátrica' : 'Nutrición parenteral para adultos',
                'volume' => $data['total_volume'],
            ] + ($mobile ?? []);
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
                $quote = PediatricIcuQuote::where('medical_unit_id', $unit->id)
                    ->where(fn ($q) => $q->where('patient_id', $patient->id)->orWhereNull('patient_id'))->where('status', 'approved')
                    ->whereNull('provider_request_id')->whereNotNull('total_cents')->lockForUpdate()->findOrFail($data['quote']);
                $commercial = $quote->payload['commercial_npt'] ?? null;
                if ($commercial) {
                    $comparable = fn ($items) => collect($items)->mapWithKeys(fn ($row) => [$row['key'] => [(float) $row['quantity'], $row['unit']]])->sortKeys()->all();
                    if (! $quote->hasConvertibleCapture() || $comparable($commercial['mixtures'][0]) !== $comparable($format['products'])) {
                        throw ValidationException::withMessages(['quote' => 'La solicitud debe conservar las presentaciones y volúmenes de la única mezcla cotizada.']);
                    }
                } elseif (Arr::except($format, 'delivery_at') != Arr::except($quote->payload['clinical_format'] + ['npt_mode' => 'INF'], 'delivery_at')) {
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

            if ($prepared['integration']) {
                $payload['clinical_format']['pediatric_rules_required'] = true;
            }
            $order = ProviderRequest::create($scope + [
                'external_id' => 'NPT-'.Str::ulid(), 'request_type' => 'npt',
                // Only the hospital-specific CBTA link can route this request externally.
                'provider_id' => null,
                'requested_at' => now(), 'required_at' => $format['delivery_at'], 'status' => 'requested',
                'payload' => $payload + [
                    'priority' => 'routine', 'integration_items' => $prepared['items'],
                    'duplicate_confirmed' => $duplicate, 'dispatch_mode' => 'cbta_direct',
                    'authorizations' => [], 'authorization_requirements' => [],
                ],
            ]);
            $order->statusEvents()->create([
                'actor' => $request->user()->name, 'status' => 'requested', 'occurred_at' => now(),
                'metadata' => ['source' => 'pediatric_icu', 'duplicate_confirmed' => $duplicate],
            ]);
            if ($prepared['integration']) {
                $integration = $prepared['integration'];
                if ($acknowledged !== null) {
                    $integration['metadata']['advisory_acceptance'] = [
                        'user_id' => $request->user()->id, 'accepted_by' => $request->user()->name,
                        'accepted_at' => now()->toIso8601String(), 'testimony' => $request->string('review_testimony')->trim()->toString(),
                    ];
                }
                $order->mixtureIntegration()->create($integration);
            }
            $quote?->update(['status' => 'converted', 'provider_request_id' => $order->id]);
            $this->audit->record($request, 'pediatric_icu.order.created', $order, 'pediatric_icu', [
                'medical_unit_id' => $unit->id, 'duplicate_confirmed' => $duplicate, 'quote_id' => $quote?->id,
                'advisory_accepted' => $acknowledged !== null,
            ]);

            return $order;
        });
    }

    private function acknowledgedReview(Request $request, string $fingerprint): ?array
    {
        if (! $request->boolean('review_acknowledged') || ! $request->filled('review_receipt')) {
            return null;
        }

        try {
            $receipt = json_decode(Crypt::decryptString($request->input('review_receipt')), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        return ($receipt['expires'] ?? 0) >= now()->timestamp
            && hash_equals($fingerprint, $receipt['fingerprint'] ?? '')
            && data_get($receipt, 'review.status') === 'advisory'
            && data_get($receipt, 'review.agent_completed') === true
                ? $receipt['review']
                : null;
    }
}
