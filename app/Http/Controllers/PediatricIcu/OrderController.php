<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Models\PediatricNutritionDraft;
use App\Services\Integrations\Cbta\MixtureIntegrationSyncService;
use App\Services\Integrations\Cbta\CbtaNptQuoteSync;
use App\Services\PediatricIcu\NutritionCatalog;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\OrderInbox;
use App\Services\PediatricIcu\OrderSpreadsheet;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\SubmitNutrition;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    private const LIST_RELATIONS = [
        'patient:id,full_name',
        'mixtureIntegration:id,provider_request_id,cbta_request_id,sync_status,remote_status',
    ];

    public function __construct(private PediatricWorkspace $workspace, private OrderBoard $board, private OrderInbox $inbox) {}

    public function index(Request $request): View
    {
        $context = $this->workspace->context($request) + ['section' => 'dashboard'];
        if (! $unit = $context['unit']) {
            return view('pediatric-icu.index', $context);
        }
        $board = $this->boardData($request, $unit);
        $drafts = $context['canWrite'] ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->whereIn('mode', $board['service'] === 'npt' ? ['order', 'quote'] : [$board['service']])
            ->with('patient:id,full_name')->latest('updated_at')->get(['id', 'patient_id', 'updated_at', 'mode']) : collect();

        return view('pediatric-icu.index', $context + $board + compact('drafts'));
    }

    public function boardStatus(Request $request): JsonResponse
    {
        $request->validate(['unit' => 'required|integer|min:1', 'page' => 'nullable|integer|min:1']);
        $unit = $this->workspace->context($request)['unit'];
        $board = $this->boardData($request, $unit);

        return response()->json([
            'counts' => $board['counts'],
            'total' => $board['orders']->total(),
            'rows' => view('pediatric-icu.order-rows', $board + compact('unit'))->render(),
            'pager' => view('pediatric-icu.pager', ['pages' => $board['orders']])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function boardData(Request $request, MedicalUnit $unit): array
    {
        $unit->loadMissing('institution:id,name');
        $service = $this->service($request);
        $base = $this->board->query($unit, $request, $service);
        $counts = [];
        foreach (['pending', 'preparing', 'delivered'] as $key) {
            $counts[$key] = $this->board->filtered($base, $key)->count();
        }
        $query = $this->board->filtered($base, $request->input('state'));
        $orders = $this->inbox->withUnread($query, $request->user())->with(self::LIST_RELATIONS)
            ->withCount([
                'interactions as messages_count' => fn ($q) => $q->where('type', 'message'),
                'interactions as adjustments_count' => fn ($q) => $q->where('type', 'adjustment'),
            ])->latest('id')->paginate(25)->withPath(route('pediatric-icu.dashboard'))->withQueryString();

        return compact('service', 'counts', 'orders');
    }

    public function create(Request $request, NutritionCatalog $catalog): View|RedirectResponse
    {
        $context = $this->workspace->context($request, true);
        $unit = $context['unit'];
        $request->validate(['draft' => 'nullable|integer|prohibits:quote', 'quote' => 'nullable|integer', 'mode' => 'nullable|in:order,quote', 'patient' => 'nullable|integer']);
        $quote = $request->filled('quote') ? PediatricIcuQuote::where('medical_unit_id', $unit->id)
            ->where('status', 'approved')->whereNull('provider_request_id')->findOrFail($request->integer('quote')) : null;
        abort_if($quote && ! $quote->hasConvertibleCapture(), 422, 'La cotización debe tener una sola mezcla con presentaciones identificadas y cantidades en mL para convertirla directamente.');
        $draft = $request->filled('draft') ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->whereIn('mode', ['order', 'quote'])
            ->findOrFail($request->integer('draft')) : null;
        if (! $quote && ! $draft && $request->input('mode') === 'quote') {
            return to_route('pediatric-icu.quotes.create', ['unit' => $unit->id, 'patient' => $request->integer('patient') ?: null]);
        }
        $quotation = ! $quote && ($draft?->mode ?? $request->input('mode')) === 'quote';
        $available = $request->boolean('local_draft') && ! $quote ? ['items' => []] : $catalog->forUnit($unit);
        $offline = ! $available['items'] && ! $quote;
        $catalog = $offline ? $catalog->local() : $available;
        $patients = $this->workspace->nutritionPatients($unit, $catalog['version'] === 'local' ? 'INF' : null)
            ->when($quote?->patient_id ?? $draft?->patient_id, fn ($q, $patientId) => $q->whereKey($patientId))
            ->orderBy('full_name')->get(['id', 'full_name', 'birth_date', 'sex', 'platform_number', 'metadata']);

        return view('pediatric-icu.create', $context + compact('quote', 'quotation', 'patients', 'catalog', 'offline', 'draft')
            + ['section' => $quotation || $quote ? 'quotes' : 'dashboard']);
    }

    public function store(Request $request, SubmitNutrition $submit, MixtureIntegrationSyncService $sync, CbtaNptQuoteSync $quotes): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $record = $submit->submit($request, $unit);
        if (is_array($record)) {
            return back()->withInput($request->except('preview_review', 'review_receipt', 'review_acknowledged', 'review_testimony'))
                ->with('pediatric_review', $record);
        }
        if ($record instanceof PediatricNutritionDraft) {
            return redirect()->route('pediatric-icu.dashboard', ['unit' => $unit->id])
                ->with('success', 'Borrador privado guardado. Aún no se envió a MezclasPro.');
        }
        if ($record instanceof PediatricIcuQuote) {
            $detail = to_route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $record->id]);
            if (! $unit->nptLinkId()) {
                return $detail->with('success', 'Cotización registrada en Klini. Vincula el hospital para enviarla a MezclasPro.');
            }
            try {
                $quotes->send($record);
            } catch (\Throwable) {
                return $detail->withErrors(['quote' => 'La cotización quedó guardada en Klini, pero MezclasPro no confirmó el envío. Puedes reintentarlo desde el detalle.']);
            }

            return $detail->with('success', 'Cotización enviada a MezclasPro. No se generó un pedido.');
        }

        // SubmitNutrition already committed the local folio and the remote idempotency key.
        $integration = $record->mixtureIntegration;
        $sync->sync($integration);
        $integration->refresh();
        $message = match (true) {
            $integration->remote_status === 'materialization_failed' => 'MezclasPro recibió el folio, pero no pudo crear la mezcla operativa. Revisa el detalle.',
            in_array($integration->remote_status, ['cancelled', 'rejected'], true) => 'MezclasPro no aceptó la solicitud. Revisa el estado en el detalle.',
            filled($integration->cbta_request_id) => 'Solicitud registrada y recibida en MezclasPro.',
            default => 'Se guardó el folio en Klini, pero MezclasPro no confirmó el envío. Revisa el detalle antes de volver a intentar.',
        };

        return redirect()->route('pediatric-icu.show', ['unit' => $unit->id, 'order' => $record->id])
            ->with('success', $message);
    }

    public function show(Request $request, int $order): View
    {
        $context = $this->workspace->context($request);
        abort_unless($context['unit'], 404);
        $record = $this->workspace->orders($context['unit'])
            ->with(['patient', 'mixtureIntegration', 'statusEvents' => fn ($q) => $q->latest('id'),
                'interactions.author', 'interactions.resolver'])->findOrFail($order);

        $this->inbox->markRead($record, $request->user());

        return view('pediatric-icu.show', $context + ['section' => 'dashboard', 'order' => $record]);
    }

    public function export(Request $request, PlatformAuditService $audit): StreamedResponse
    {
        $unit = $this->workspace->context($request)['unit'];
        abort_unless($unit, 404);
        $unit->loadMissing('institution:id,name');
        $service = $this->service($request);
        $query = $this->board->filtered($this->board->query($unit, $request, $service), $request->input('state'))
            ->with(self::LIST_RELATIONS);
        $audit->record($request, 'pediatric_icu.export', $unit, 'pediatric_icu');

        if ($request->input('format') === 'xlsx') {
            return app(OrderSpreadsheet::class)->download($query, $unit, $service);
        }

        return response()->streamDownload(function () use ($query, $unit) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, OrderSpreadsheet::HEADERS, ',', '"', '');
            foreach ($query->lazyByIdDesc(200) as $record) {
                $row = OrderSpreadsheet::cells($record, $unit);
                fputcsv($stream, array_map(fn ($s) => preg_match('/^\s*[=+\-@\t\r\n]/u', (string) $s) ? "'".$s : $s, $row), ',', '"', '');
            }
            fclose($stream);
        }, OrderSpreadsheet::filename($service, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function service(Request $request): string
    {
        // La entrada desde Módulos abre Óxido nítrico. Los enlaces anteriores de hospitales corresponden a NPT.
        $service = $request->query('service', $request->has('unit') ? 'npt' : 'nitric');
        abort_unless(is_string($service) && isset(OrderBoard::SERVICES[$service]), 404);

        return $service;
    }
}
