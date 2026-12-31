<?php

namespace App\Services\PediatricIcu;

use App\Models\Doctor;
use App\Models\MedicalUnit;
use App\Models\ProviderRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class MobileIcuCapture
{
    /** Active hospitals where the doctor is medically affiliated; UCI permissions are checked apart. */
    public static function assignedUnits(Doctor $doctor): Builder
    {
        return MedicalUnit::query()->where('status', 'active')->where(fn (Builder $query) => $query
            ->where('id', $doctor->medical_unit_id)
            ->orWhereIn('id', $doctor->clinics()->where('status', 'active')->whereNotNull('medical_unit_id')->select('medical_unit_id')));
    }

    public static function identity(Request $request, Doctor $doctor, string $service): array
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[A-Za-z0-9._-]{12,100}$/D', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'No se pudo identificar el envío. Vuelve a intentar desde el formulario.']);
        }

        return [
            'doctor_id' => $doctor->id, 'channel' => 'klini_mobile',
            'mobile_request_key' => hash('sha256', $key),
            'mobile_request_fingerprint' => hash('sha256', json_encode(
                [$service, Arr::sortRecursive($request->json()->all())], JSON_THROW_ON_ERROR,
            )),
        ];
    }

    public static function existing(MedicalUnit $unit, array $identity): ?ProviderRequest
    {
        $existing = ProviderRequest::query()->where('medical_unit_id', $unit->id)
            ->where('payload->source', 'pediatric_icu')->where('payload->channel', 'klini_mobile')
            ->where('payload->doctor_id', $identity['doctor_id'])
            ->where('payload->mobile_request_key', $identity['mobile_request_key'])->first();
        if ($existing && data_get($existing->payload, 'mobile_request_fingerprint') !== $identity['mobile_request_fingerprint']) {
            throw ValidationException::withMessages(['idempotency_key' => 'Este envío ya se registró con otros datos. Consulta Solicitudes enviadas.']);
        }

        return $existing;
    }
}
