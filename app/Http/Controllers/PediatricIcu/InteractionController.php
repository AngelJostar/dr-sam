<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\ProviderRequest;
use App\Services\PediatricIcu\NutritionAdjustment;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use App\Support\OncologyMixtureBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InteractionController extends Controller
{
    public function __construct(private PediatricWorkspace $workspace, private PlatformAuditService $audit, private NutritionAdjustment $adjustment) {}

    public function message(Request $request, int $order): RedirectResponse
    {
        return $this->change($request, $order, function (ProviderRequest $record) use ($request) {
            $data = $request->validate(['body' => 'required|string|max:3000', 'type' => 'required|in:message,adjustment']);
            $proposal = $data['type'] === 'adjustment';
            if ($proposal) {
                abort_unless($request->user()->role === 'superadmin', 403);
                if (! OrderBoard::cancellable($record) || $record->interactions()->where('type', 'adjustment')->where('status', 'open')->exists()) {
                    throw ValidationException::withMessages(['body' => 'La solicitud ya se autorizó o tiene una propuesta pendiente.']);
                }
                $changes = $request->validate([
                    'quantities' => 'sometimes|array|min:1|max:100',
                    'quantities.*' => 'required|numeric|decimal:0,4|gt:0|max:99999999',
                    'total_volume' => 'required_with:quantities|numeric|decimal:0,4|gt:0|max:99999999',
                ]);
            }
            $entry = $record->interactions()->create($data + ['user_id' => $request->user()->id, 'status' => $proposal ? 'open' : null]);
            if ($proposal) {
                $this->adjustment->propose($record, $entry, $changes);
            }

            return $data['type'];
        });
    }

    public function resolve(Request $request, int $order, int $interaction): RedirectResponse
    {
        return $this->change($request, $order, function (ProviderRequest $record) use ($request, $interaction) {
            $data = $request->validate(['decision' => 'required|in:approved,rejected', 'resolution' => 'required|string|max:1500']);
            $proposal = $record->interactions()->where('type', 'adjustment')->lockForUpdate()->findOrFail($interaction);
            abort_if((int) $proposal->user_id === (int) $request->user()->id, 403);
            if ($proposal->status !== 'open' || in_array($record->status, OncologyMixtureBoard::CLOSED, true)) {
                throw ValidationException::withMessages(['decision' => 'La solicitud o la propuesta ya está cerrada.']);
            }
            $proposal->update([
                'status' => $data['decision'], 'resolution' => $data['resolution'],
                'resolved_by' => $request->user()->id, 'resolved_at' => now(),
            ]);
            $this->adjustment->decide($record, $proposal);

            return 'adjustment.'.$data['decision'];
        });
    }

    public function apply(Request $request, int $order, int $interaction): RedirectResponse
    {
        abort_unless($request->user()->role === 'superadmin', 403);

        return $this->change($request, $order, function (ProviderRequest $record) use ($request, $interaction) {
            $entry = $record->interactions()->where('type', 'adjustment')->lockForUpdate()->findOrFail($interaction);
            $this->adjustment->apply($record, $entry, $request->user());

            return 'adjustment.applied';
        });
    }

    public function cancel(Request $request, int $order): RedirectResponse
    {
        return $this->change($request, $order, function (ProviderRequest $record) use ($request) {
            $data = $request->validate(['reason' => 'required|string|max:500']);
            if (! OrderBoard::cancellable($record)) {
                throw ValidationException::withMessages(['reason' => 'La solicitud ya se procesó. No se puede cancelar desde UCI.']);
            }
            $record->update(['status' => 'cancelled', 'payload' => array_merge($record->payload, [
                'cancellation' => ['reason' => $data['reason'], 'actor' => $request->user()->name, 'occurred_at' => now()->toISOString()],
            ])]);
            $record->mixtureIntegration?->update(['sync_status' => 'cancelled']);
            $record->statusEvents()->create(['status' => 'cancelled', 'actor' => $request->user()->name, 'notes' => $data['reason'], 'occurred_at' => now()]);

            return 'cancelled';
        });
    }

    private function change(Request $request, int $id, callable $update): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        DB::transaction(function () use ($unit, $id, $update, $request) {
            $record = $this->workspace->orders($unit)->lockForUpdate()->findOrFail($id);
            $event = $update($record);
            $this->audit->record($request, 'pediatric_icu.'.$event, $record, 'pediatric_icu', ['medical_unit_id' => $unit->id]);
        });

        return redirect()->route('pediatric-icu.show', ['unit' => $unit->id, 'order' => $id])->with('success', 'Se actualizó el historial de la solicitud.');
    }
}
