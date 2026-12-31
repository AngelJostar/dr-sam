<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Patient registration shared by UCI Pediátrica on the web and in Klini Mobile. */
final class RegisterUnitPatient
{
    public function __construct(private PediatricWorkspace $workspace, private PlatformAuditService $audit) {}

    /**
     * With $reuse, the same name and birth date returns the existing record, so a retried capture is harmless.
     */
    public function register(Request $request, MedicalUnit $unit, bool $reuse = false): Patient
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:90', 'last_name' => 'required|string|max:120',
            'sex' => 'nullable|in:male,female,other', 'registration' => 'nullable|string|max:100',
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:'.today()->subYears(18)->toDateString()],
        ], ['birth_date.*' => 'Indica una fecha de nacimiento válida de un paciente menor de 18 años.']);

        return DB::transaction(function () use ($unit, $data, $request, $reuse) {
            MedicalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $name = $data['first_name'].' '.$data['last_name'];
            if ($reuse && $same = $this->workspace->nutritionPatients($unit)->where('full_name', $name)
                ->whereDate('birth_date', $data['birth_date'])->first()) {
                return $same;
            }
            if ($this->workspace->patients($unit)->where(function ($q) use ($data, $name) {
                $q->where(fn ($q) => $q->where('full_name', $name)->whereDate('birth_date', $data['birth_date']));
                if (filled($data['registration'] ?? null)) {
                    $q->orWhere('metadata->registration', $data['registration']);
                }
            })->exists()) {
                throw ValidationException::withMessages(['registration' => 'Ya existe un paciente con estos datos. Búscalo en el catálogo del hospital.']);
            }
            $patient = Patient::create([
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'full_name' => $name,
                'platform_number' => 'UCI-'.Str::ulid(), 'birth_date' => $data['birth_date'], 'sex' => $data['sex'] ?? null,
                'status' => 'active', 'metadata' => ['medical_unit_id' => $unit->id, 'registration' => $data['registration'] ?? null],
            ]);
            $this->audit->record($request, 'pediatric_icu.patient.created', $patient, 'pediatric_icu', ['medical_unit_id' => $unit->id]);

            return $patient;
        });
    }
}
