<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\Patient;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function __construct(private PediatricWorkspace $workspace) {}

    public function index(Request $request): View
    {
        $context = $this->workspace->context($request);
        $unit = $context['unit'];
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'link' => 'nullable|in:all,linked,unlinked']);
        $filters['link'] ??= 'all';
        $counts = ['all' => 0, 'linked' => 0, 'unlinked' => 0];
        $patients = null;
        if ($unit) {
            $term = $filters['q'] ?? null;
            $query = $this->workspace->patients($unit)
                ->when(filled($term), fn ($q) => $q->where(fn ($q) => $q->where('full_name', 'like', "%$term%")
                    ->orWhere('platform_number', 'like', "%$term%")->orWhere('metadata->registration', 'like', "%$term%")
                    ->orWhereRelation('user', 'klini_member_id', 'like', "%$term%")));
            $hasId = fn ($user) => $user->where('klini_member_id', '<>', '');
            $counts['all'] = $query->count();
            $counts['linked'] = (clone $query)->whereHas('user', $hasId)->count();
            $counts['unlinked'] = $counts['all'] - $counts['linked'];
            $patients = $query->with('user:id,klini_member_id')
                ->when($filters['link'] === 'linked', fn ($q) => $q->whereHas('user', $hasId))
                ->when($filters['link'] === 'unlinked', fn ($q) => $q->whereDoesntHave('user', $hasId))
                ->orderBy('full_name')->orderBy('id')->paginate(25, total: $counts[$filters['link']])->withQueryString();
        }

        return view('pediatric-icu.patients', $context + compact('patients', 'filters', 'counts') + ['section' => 'patients']);
    }

    public function store(Request $request, PlatformAuditService $audit): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $data = $request->validate([
            'first_name' => 'required|string|max:90', 'last_name' => 'required|string|max:120',
            'sex' => 'nullable|in:male,female,other', 'registration' => 'nullable|string|max:100',
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:'.today()->subYears(18)->toDateString()],
        ], ['birth_date.*' => 'Indica una fecha de nacimiento válida de un paciente menor de 18 años.']);
        $patient = DB::transaction(function () use ($unit, $data, $request, $audit) {
            MedicalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $name = $data['first_name'].' '.$data['last_name'];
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
            $audit->record($request, 'pediatric_icu.patient.created', $patient, 'pediatric_icu', ['medical_unit_id' => $unit->id]);

            return $patient;
        });

        return redirect()->route('pediatric-icu.create', ['unit' => $unit->id, 'patient' => $patient->id,
            'mode' => $request->input('mode') === 'quote' ? 'quote' : 'order',
            'local_draft' => $request->boolean('local_draft') ? 1 : null,
        ])->with('success', 'Paciente registrado en el hospital.');
    }
}
