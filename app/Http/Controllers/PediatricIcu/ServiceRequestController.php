<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\PediatricNutritionDraft;
use App\Models\ProviderRequest;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\SubmitServiceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ServiceRequestController extends Controller
{
    public function __construct(private PediatricWorkspace $workspace, private SubmitServiceRequest $submit) {}

    private function context(Request $request, bool $write = false): array
    {
        $context = $this->workspace->context($request, $write);
        $unit = $context['unit'];
        $service = $request->query('service');
        abort_unless($unit && $request->query('unit') === (string) $unit->id, 403);
        abort_unless(is_string($service) && $service !== 'npt' && isset(OrderBoard::SERVICES[$service]), 404);

        return $context + ['section' => 'dashboard', 'service' => $service];
    }

    public function create(Request $request): View
    {
        $context = $this->context($request, true);
        $unit = $context['unit'];
        $request->validate(['draft' => 'nullable|integer', 'local_draft' => 'nullable|boolean', 'patient' => 'nullable|integer']);
        $draft = $request->filled('draft') ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->where('mode', $context['service'])->findOrFail($request->integer('draft')) : null;
        $patients = $this->workspace->patients($unit)->when($draft, fn ($query) => $query->whereKey($draft->patient_id))
            ->orderBy('full_name')->get(['id', 'full_name', 'birth_date', 'platform_number']);

        return view('pediatric-icu.service-create', $context + compact('draft', 'patients'));
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request, true);
        $unit = $context['unit'];
        $service = $context['service'];
        $record = $this->submit->submit($request, $unit, $service);

        $params = ['unit' => $unit->id, 'service' => $service];
        if ($record instanceof PediatricNutritionDraft) {
            return redirect()->route('pediatric-icu.dashboard', $params)->with('success', 'Borrador privado guardado.');
        }

        return redirect()->route('pediatric-icu.service.show', $params + ['order' => $record->id])
            ->with('success', 'Solicitud registrada en el hospital. No se envió a proveedores externos.');
    }

    public function show(Request $request, int $order): View
    {
        $context = $this->context($request);
        $record = $this->workspace->orders($context['unit'], $context['service'])
            ->with('patient:id,full_name,platform_number')->findOrFail($order);

        return view('pediatric-icu.service-show', $context + ['order' => $record]);
    }
}
