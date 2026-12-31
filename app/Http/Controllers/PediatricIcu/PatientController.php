<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\RegisterUnitPatient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request, RegisterUnitPatient $registration): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $patient = $registration->register($request, $unit);

        return redirect()->route('pediatric-icu.create', ['unit' => $unit->id, 'patient' => $patient->id,
            'mode' => $request->input('mode') === 'quote' ? 'quote' : 'order',
            'local_draft' => $request->boolean('local_draft') ? 1 : null,
        ])->with('success', 'Paciente registrado en el hospital.');
    }
}
