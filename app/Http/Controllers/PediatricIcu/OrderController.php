<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\PediatricIcuQuote;
use App\Models\PediatricNutritionDraft;
use App\Services\PediatricIcu\NutritionCatalog;
use App\Services\PediatricIcu\OrderBoard;
use App\Services\PediatricIcu\OrderInbox;
use App\Services\PediatricIcu\OrderSpreadsheet;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\SubmitNutrition;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    private const LIST_RELATIONS = [
        'patient:id,full_name',
        'mixtureIntegration:id,provider_request_id,cbta_request_id',
    ];

    public function __construct(private PediatricWorkspace $workspace, private OrderBoard $board, private OrderInbox $inbox) {}

    public function index(Request $request): View
    {
        $context = $this->workspace->context($request) + ['section' => 'dashboard'];
        if (! $unit = $context['unit']) {
            return view('pediatric-icu.index', $context);
        }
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
            ])->latest('id')->paginate(25)->withQueryString();

        $drafts = $context['canWrite'] ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->whereIn('mode', $service === 'npt' ? ['order', 'quote'] : [$service])
            ->with('patient:id,full_name')->latest('updated_at')->get(['id', 'patient_id', 'updated_at', 'mode']) : collect();

        return view('pediatric-icu.index', $context + compact('service', 'counts', 'orders', 'drafts'));
    }

    public function create(Request $request, NutritionCatalog $catalog): View
    {
        $context = $this->workspace->context($request, true);
        $unit = $context['unit'];
        $request->validate(['draft' => 'nullable|integer|prohibits:quote', 'quote' => 'nullable|integer', 'mode' => 'nullable|in:order,quote', 'patient' => 'nullable|integer']);
        $quote = $request->filled('quote') ? PediatricIcuQuote::where('medical_unit_id', $unit->id)
            ->where('status', 'approved')->whereNull('provider_request_id')->findOrFail($request->integer('quote')) : null;
        $draft = $request->filled('draft') ? PediatricNutritionDraft::pendingFor($unit, $request->user())
            ->whereIn('mode', ['order', 'quote'])
            ->findOrFail($request->integer('draft')) : null;
        $quotation = ! $quote && ($draft?->mode ?? $request->input('mode')) === 'quote';
        $patients = $this->workspace->patients($unit)->when($quote || $draft, fn ($q) => $q->whereKey($quote?->patient_id ?? $draft->patient_id))
            ->orderBy('full_name')->get(['id', 'full_name', 'birth_date', 'sex', 'platform_number', 'metadata']);
        $available = $request->boolean('local_draft') && ! $quote ? ['items' => []] : $catalog->forUnit($unit);
        $offline = ! $available['items'] && ! $quote;
        $catalog = $offline ? $catalog->local() : $available;

        return view('pediatric-icu.create', $context + compact('quote', 'quotation', 'patients', 'catalog', 'offline', 'draft')
            + ['section' => $quotation || $quote ? 'quotes' : 'dashboard']);
    }

    public function store(Request $request, SubmitNutrition $submit): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $record = $submit->submit($request, $unit);
        if ($record instanceof PediatricNutritionDraft) {
            return redirect()->route('pediatric-icu.dashboard', ['unit' => $unit->id])
                ->with('success', 'Borrador privado guardado. Aún no se envió a autorización ni a la central.');
        }
        if ($record instanceof PediatricIcuQuote) {
            return redirect()->route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $record->id])
                ->with('success', 'Cotización registrada. Ya puedes agregar el documento de soporte.');
        }

        return redirect()->route('pediatric-icu.show', ['unit' => $unit->id, 'order' => $record->id])
            ->with('success', 'Solicitud registrada. Queda pendiente la autorización de Enfermería y Farmacia.');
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
