<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\PediatricIcu\CommercialNutritionQuote;
use App\Services\Integrations\Cbta\CbtaNptQuoteSync;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuotesController extends Controller
{
    public function __construct(
        private PediatricWorkspace $workspace,
        private PlatformAuditService $audit,
    ) {}

    public function index(Request $request): Response
    {
        return $this->listing($request, $this->workspace->context($request));
    }

    private function listing(Request $request, array $context, array $extra = []): Response
    {
        [$filters, $quotes, $counts] = $this->quoteList($request, $context['unit']);

        return response()->view('pediatric-icu.quotes', $context + compact('quotes', 'filters', 'counts') + [
            'section' => 'quotes', 'states' => PediatricIcuQuote::LABELS,
        ] + $extra)->header('Cache-Control', 'private, no-store');
    }

    /** Estado del listado para la actualización automática, con las mismas filas y paginación que la página. */
    public function status(Request $request): JsonResponse
    {
        $unit = $this->workspace->context($request)['unit'];
        abort_unless($unit, 404);
        [$filters, $quotes, $counts] = $this->quoteList($request, $unit);

        return response()->json([
            'counts' => $counts,
            'total' => $quotes->total(),
            'total_label' => $quotes->total().' '.($quotes->total() === 1 ? 'cotización' : 'cotizaciones'),
            'rows' => view('pediatric-icu.quotes-rows', ['quotes' => $quotes, 'filters' => $filters, 'states' => PediatricIcuQuote::LABELS, 'unit' => $unit])->render(),
            'pager' => view('pediatric-icu.pager', ['pages' => $quotes])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array{0: array, 1: ?\Illuminate\Pagination\LengthAwarePaginator, 2: array} */
    private function quoteList(Request $request, ?MedicalUnit $unit): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(array_keys(PediatricIcuQuote::LABELS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ], ['to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.']);
        $counts = array_fill_keys(array_keys(PediatricIcuQuote::LABELS), 0);
        $quotes = null;
        if ($unit) {
            $term = $filters['q'] ?? '';
            $query = $this->quotes($unit)
                ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
                ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
                ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $match) => $match
                    ->where('folio', 'like', '%'.$term.'%')
                    ->orWhereHas('patient', fn (Builder $patient) => $patient->where('full_name', 'like', '%'.$term.'%'))));

            $counts = (clone $query)->selectRaw('status, count(*) as total')->groupBy('status')
                ->pluck('total', 'status')->all() + $counts;
            $status = $filters['status'] ?? null;
            $quotes = $query->with('patient:id,full_name')
                ->when($status, fn (Builder $q) => $q->where('status', $status))
                ->latest('id')->paginate(25, total: $counts[$status] ?? array_sum($counts))
                ->withPath(route('pediatric-icu.quotes'))->withQueryString();
        }

        return [$filters, $quotes, $counts];
    }

    public function show(Request $request, int $quote): Response
    {
        $context = $this->workspace->context($request);
        $record = $this->quotes($context['unit'])->with(['patient:id,full_name', 'author:id,name', 'reviewer:id,name'])
            ->findOrFail($quote);

        return response()->view('pediatric-icu.quotes-show', $context + [
            'section' => 'quotes', 'quote' => $record, 'clinical' => $record->payload['clinical_format'] ?? [],
            'central' => $request->user()->role === 'superadmin', 'state' => PediatricIcuQuote::LABELS[$record->status],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, CommercialNutritionQuote $wizard): Response
    {
        $context = $this->workspace->context($request, true);
        $unit = $context['unit']->loadMissing('institution:id,name');
        $catalogError = null;
        $catalog = [];
        try {
            $catalog = $wizard->catalog($unit);
        } catch (ValidationException $error) {
            $catalogError = $error->validator->errors()->first();
        }
        $patients = [];
        if (! empty($catalog['products'])) {
            $patients = $this->workspace->nutritionPatients($unit)->orderBy('full_name')
                ->get(['id', 'full_name', 'first_name', 'last_name', 'platform_number']);
        }

        // El formulario se abre en un modal sobre el listado de cotizaciones, igual que en MezclasPro.
        return $this->listing($request, $context, ['quoteModal' => [
            'catalog' => $catalog, 'catalogError' => $catalogError,
            'billing' => match ($catalog['billing_mode'] ?? null) {
                'unit' => 'Por mL', 'frasco' => 'Por frasco', default => 'Según presentación',
            },
            'patients' => $patients, 'initialPatientId' => $request->integer('patient') ?: null,
            'submissionId' => (string) Str::uuid(),
        ]]);
    }

    public function preview(Request $request, CommercialNutritionQuote $wizard): JsonResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];

        return response()->json($wizard->preview($unit, $request))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CommercialNutritionQuote $wizard): JsonResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $quote = $wizard->store($unit, $request);

        return response()->json(['url' => route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote->id])])
            ->header('Cache-Control', 'private, no-store');
    }

    public function price(Request $request, int $quote): RedirectResponse
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $unit = $this->workspace->context($request, true)['unit'];
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'numeric', 'min:0.01'],
        ], ['amount.*' => 'Indica un importe positivo en pesos con hasta dos decimales.']);
        [$pesos, $fraction] = array_pad(explode('.', (string) $data['amount']), 2, '');
        $cents = (int) $pesos * 100 + (int) str_pad($fraction, 2, '0');

        DB::transaction(function () use ($request, $unit, $quote, $cents) {
            $record = $this->pending($unit, $quote);
            abort_if($record->cbta_submission_id || $unit->nptLinkId(), 409, 'El importe de esta cotización se captura en MezclasPro.');
            $record->update(['total_cents' => $cents]);
            $this->audit->record($request, 'pediatric_icu.quote.priced', $record, 'pediatric_icu');
        });

        return $this->detail($unit, $quote, 'Importe de la cotización guardado.');
    }

    public function sendToCbta(Request $request, int $quote, CbtaNptQuoteSync $sync): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $record = $this->quotes($unit)->findOrFail($quote);
        try {
            $sync->send($record);
        } catch (\Throwable) {
            return to_route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote])
                ->withErrors(['quote' => 'No se pudo enviar o consultar la cotización. Verifica el vínculo y vuelve a intentarlo.']);
        }

        return $this->detail($unit, $quote, 'Cotización sincronizada con MezclasPro. No se generó un pedido.');
    }

    public function decide(Request $request, int $quote): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'expected_cents' => ['required_if:decision,approved', 'nullable', 'integer', 'min:1'],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:500'],
        ], [
            'note.required_if' => 'Indica el motivo del rechazo.',
            'expected_cents.required_if' => 'Se necesita un importe registrado antes de autorizar.',
        ]);

        DB::transaction(function () use ($unit, $quote, $data, $request) {
            $record = $this->pending($unit, $quote);
            // Una cotización ya generada en MezclasPro solo la autoriza Prodifem desde su listado; Klini refleja ese estado.
            if (filled(data_get($record->payload, 'commercial_npt.quotation_folio'))) {
                throw ValidationException::withMessages(['quote' => 'Esta cotización se autoriza en MezclasPro. Aquí verás su estado cuando Prodifem la autorice.']);
            }
            if ($data['decision'] === 'approved' && $record->total_cents !== (int) $data['expected_cents']) {
                throw ValidationException::withMessages(['amount' => 'El importe cambió. Actualiza y revisa la cotización antes de autorizar.']);
            }
            $record->update([
                'status' => $data['decision'], 'decision_note' => $data['note'] ?? null,
                'decided_by' => $request->user()->id, 'decided_at' => now(),
            ]);
            $this->audit->record($request, 'pediatric_icu.quote.'.$record->status, $record, 'pediatric_icu');
        });

        return $this->detail($unit, $quote, $data['decision'] === 'approved' ? 'Cotización autorizada.' : 'Cotización rechazada.');
    }

    public function attach(Request $request, int $quote): RedirectResponse
    {
        $unit = $this->workspace->context($request, true)['unit'];
        $request->validate(['attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']], [
            'attachment.*' => 'Adjunta un PDF, JPG o PNG de hasta 5 MB.',
        ]);
        $path = null;
        try {
            DB::transaction(function () use ($unit, $quote, $request, &$path) {
                $record = $this->pending($unit, $quote);
                if ($record->attachment_path) {
                    throw ValidationException::withMessages(['attachment' => 'Esta cotización ya tiene un documento adjunto.']);
                }
                $path = $request->file('attachment')->store('pediatric-icu/quotes', 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['attachment' => 'No se pudo guardar el archivo. Vuelve a intentarlo.']);
                }
                $record->update(['attachment_path' => $path]);
                $this->audit->record($request, 'pediatric_icu.quote.attached', $record, 'pediatric_icu');
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return $this->detail($unit, $quote, 'Documento adjuntado a la cotización.');
    }

    public function download(Request $request, int $quote): StreamedResponse
    {
        $record = $this->quotes($this->workspace->context($request)['unit'])->findOrFail($quote);
        $path = $record->attachment_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $this->audit->record($request, 'pediatric_icu.quote.downloaded', $record, 'pediatric_icu');

        return Storage::disk('local')->download($path, $record->folio.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function quotes(?MedicalUnit $unit): Builder
    {
        abort_unless($unit, 404);

        return PediatricIcuQuote::query()->where('medical_unit_id', $unit->id);
    }

    private function pending(MedicalUnit $unit, int $id): PediatricIcuQuote
    {
        $record = $this->quotes($unit)->lockForUpdate()->findOrFail($id);
        if ($record->status !== 'pending' || $record->provider_request_id !== null) {
            throw ValidationException::withMessages(['quote' => 'La cotización ya se resolvió y no admite cambios.']);
        }

        return $record;
    }

    private function detail(MedicalUnit $unit, int $quote, string $message): RedirectResponse
    {
        return to_route('pediatric-icu.quotes.show', ['unit' => $unit->id, 'quote' => $quote])->with('success', $message);
    }
}
