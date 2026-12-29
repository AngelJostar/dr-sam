<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\PediatricStatement;
use App\Services\PediatricIcu\PediatricToolsReport;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ToolsController extends Controller
{
    public function __construct(
        private PediatricWorkspace $workspace,
        private PediatricToolsReport $report,
        private PlatformAuditService $audit,
    ) {}

    public function index(Request $request): Response|StreamedResponse
    {
        $context = $this->workspace->context($request);
        $unit = $context['unit'];
        $tab = $request->validate(['tab' => ['nullable', Rule::in(array_keys(PediatricToolsReport::TABS))]])['tab'] ?? 'reports';
        $states = PediatricToolsReport::states($tab);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'state' => ['nullable', Rule::in(array_keys($states))],
        ], ['to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.']);

        $rows = null;
        $counts = ['reports' => 0, 'statements' => 0, 'invoices' => 0];
        if ($unit) {
            $query = $this->report->query($unit, $tab, $filters);
            if ($request->boolean('export')) {
                $this->audit->record($request, 'pediatric_icu.export.'.$tab, $unit, 'pediatric_icu');

                return $this->report->download($query, $tab);
            }
            $rows = $query->paginate(25)->withQueryString();
            foreach (array_keys($counts) as $key) {
                $counts[$key] = $tab === $key && ! array_filter($filters)
                    ? $rows->total()
                    : $this->report->query($unit, $key, [])->count();
            }
        }

        return response()->view('pediatric-icu.tools', $context + compact('tab', 'states', 'filters', 'rows', 'counts') + [
            'section' => 'tools', 'central' => $request->user()->role === 'superadmin',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request): RedirectResponse
    {
        $unit = $this->writeUnit($request, true);
        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1', 'max:100'],
            'orders.*' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['orders.required' => 'Selecciona al menos una solicitud entregada en el reporte.']);

        DB::transaction(function () use ($unit, $request, $data) {
            $ids = array_keys($data['orders']);
            $orders = $this->workspace->orders($unit)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_if(count($ids) !== $orders->count(), 404);
            if (DB::table('pediatric_statement_items')->whereIn('provider_request_id', $ids)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['orders' => 'Ya se incluyó una solicitud en otra conciliación. Actualiza el reporte.']);
            }

            $items = [];
            foreach ($orders as $order) {
                $cents = PediatricToolsReport::quoteAmount($order);
                if (! PediatricToolsReport::eligible($order) || $cents !== (int) ($data['orders'][$order->id] ?? -1)) {
                    throw ValidationException::withMessages(['orders' => 'Revisa las entregas y los importes autorizados antes de conciliar.']);
                }
                $items[$order->id] = ['amount_cents' => $cents, 'quote_folio' => $order->payload['quotation']['folio']];
            }

            $statement = new PediatricStatement(['medical_unit_id' => $unit->id, 'total_cents' => array_sum(array_column($items, 'amount_cents'))]);
            $this->transition($request, $statement, 'review', $data['note'] ?? null);
            $statement->orders()->attach($items);
        });

        return $this->backTo($unit, 'statements', 'Conciliación enviada para revisión.');
    }

    public function review(Request $request, int $statement): RedirectResponse
    {
        $unit = $this->writeUnit($request);
        $data = $request->validate([
            'action' => ['required', 'in:accepted,changes,review'], 'version' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'required_unless:action,accepted', 'string', 'max:500'],
            'exclude' => ['prohibited_unless:action,review', 'array', 'max:100'],
            'exclude.*' => ['integer', 'distinct', 'min:1'],
        ], ['note.required_unless' => 'Detalla los cambios solicitados o la respuesta.']);
        $resubmit = $data['action'] === 'review';
        abort_if($resubmit && $request->user()->role !== 'superadmin', 403);

        DB::transaction(function () use ($unit, $statement, $data, $request, $resubmit) {
            $record = $this->lockedStatement($unit, $statement, $resubmit ? 'changes' : 'review');
            if ((int) $data['version'] !== count($record->history)) {
                throw ValidationException::withMessages(['version' => 'La conciliación cambió. Revisa la versión vigente.']);
            }
            // Refused lines return to the report, retaining their original value in the statement history.
            $removed = [];
            if (! empty($data['exclude'])) {
                $orders = $record->orders()->whereKey($data['exclude'])->get();
                abort_if($orders->count() !== count($data['exclude']), 404);
                foreach ($orders as $order) {
                    $removed[$order->id] = ['folio' => $order->external_id, 'cents' => $order->pivot->amount_cents];
                }
                $record->orders()->detach(array_keys($removed));
                $record->total_cents -= array_sum(array_column($removed, 'cents'));
            }
            $status = $record->orders()->exists() ? $data['action'] : 'withdrawn';
            $this->transition($request, $record, $status, $data['note'] ?? null, $removed);
        });

        return $this->backTo($unit, 'statements', 'Respuesta registrada en el historial de la conciliación.');
    }

    public function invoice(Request $request, int $statement): RedirectResponse
    {
        $unit = $this->writeUnit($request, true);
        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:80', Rule::unique('pediatric_statements')->where('medical_unit_id', $unit->id)],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
        ], ['invoice_number.unique' => 'Este folio de factura ya está registrado para el hospital.']);

        $this->withDocument($request, function (?string $path) use ($unit, $statement, $request, $data) {
            $record = $this->lockedStatement($unit, $statement, 'accepted');
            $record->fill($data + ['invoice_path' => $path]);
            $this->transition($request, $record, 'invoiced', $data['invoice_number']);
        });

        return $this->backTo($unit, 'invoices', 'Factura registrada.');
    }

    public function report(Request $request, int $statement): RedirectResponse
    {
        $unit = $this->writeUnit($request);
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'regex:/^[0-9]{1,10}(\.[0-9]{1,2})?$/', 'numeric', 'gt:0'],
        ], ['amount.regex' => 'Indica el importe en pesos con hasta dos decimales.']);

        $this->withDocument($request, function (?string $path) use ($unit, $statement, $request, $data) {
            $record = $this->lockedStatement($unit, $statement, 'invoiced');
            [$whole, $fraction] = array_pad(explode('.', $data['amount']), 2, '');
            $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            if ($cents > $record->balance(true)) {
                throw ValidationException::withMessages(['amount' => 'El pago excede el saldo disponible, incluidos los reportes por validar.']);
            }
            if ($record->payments()->where('reference', $data['reference'])->where('status', '!=', 'rejected')->exists()) {
                throw ValidationException::withMessages(['reference' => 'Esta referencia ya se reportó en la factura.']);
            }
            $report = $record->payments()->create([
                'reported_by' => $request->user()->id, 'reference' => $data['reference'], 'amount_cents' => $cents,
                'payment_date' => $data['payment_date'], 'receipt_path' => $path,
            ]);
            $this->audit->record($request, 'pediatric_icu.payment.reported', $report, 'pediatric_icu');
        });

        return $this->backTo($unit, 'payments', 'Pago reportado para validación. El saldo se actualizará al aprobarlo.');
    }

    public function validatePayment(Request $request, int $statement, int $payment): RedirectResponse
    {
        $unit = $this->writeUnit($request, true);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ], ['review_note.required_if' => 'Indica el motivo del rechazo.']);

        DB::transaction(function () use ($unit, $statement, $payment, $request, $data) {
            $record = $this->lockedStatement($unit, $statement, 'invoiced');
            $report = $record->payments()->lockForUpdate()->findOrFail($payment);
            if ($report->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Otro usuario ya revisó el reporte.']);
            }
            $report->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            $this->audit->record($request, 'pediatric_icu.payment.'.$data['status'], $report, 'pediatric_icu');
        });

        return $this->backTo($unit, 'payments', 'Revisión de pago registrada.');
    }

    public function document(Request $request, int $statement, ?int $payment = null): StreamedResponse
    {
        $unit = $this->workspace->context($request)['unit'];
        abort_unless($unit, 404);
        $record = $this->report->statements($unit)->findOrFail($statement);
        $path = $payment ? $record->payments()->findOrFail($payment)->receipt_path : $record->invoice_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $this->audit->record($request, 'pediatric_icu.document.downloaded', $record, 'pediatric_icu', ['payment_id' => $payment]);

        return Storage::disk('local')->download($path, $payment ? "pago-{$payment}.pdf" : "factura-{$statement}.pdf", [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function writeUnit(Request $request, bool $central = false): MedicalUnit
    {
        abort_if($central && $request->user()->role !== 'superadmin', 403);

        return $this->workspace->context($request, true)['unit'];
    }

    private function lockedStatement(MedicalUnit $unit, int $id, string $status): PediatricStatement
    {
        $statement = $this->report->statements($unit)->lockForUpdate()->findOrFail($id);
        if ($statement->status !== $status) {
            throw ValidationException::withMessages(['statement' => 'La conciliación cambió de estado. Actualiza la página.']);
        }

        return $statement;
    }

    private function transition(Request $request, PediatricStatement $record, string $status, ?string $note, array $removed = []): void
    {
        $event = [
            'user_id' => $request->user()->id, 'at' => now()->format('d/m/Y H:i'), 'status' => $status,
            'note' => $note, 'removed' => $removed, 'total_cents' => $record->total_cents,
        ];
        $record->fill(['status' => $status, 'history' => [...($record->history ?? []), $event]])->save();
        $this->audit->record($request, 'pediatric_icu.statement.'.$status, $record, 'pediatric_icu');
    }

    private function withDocument(Request $request, callable $operation): void
    {
        $request->validate(['document' => ['nullable', 'file', 'mimes:pdf', 'max:5120']]);
        $path = $request->file('document')?->store('pediatric-icu/billing', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['document' => 'No se pudo guardar el archivo. Intenta de nuevo.']);
        }

        try {
            DB::transaction(fn () => $operation($path));
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    private function backTo(MedicalUnit $unit, string $tab, string $message): RedirectResponse
    {
        return to_route('pediatric-icu.tools', ['unit' => $unit->id, 'tab' => $tab])->with('success', $message);
    }
}
