<?php

namespace App\Http\Controllers\PediatricIcu;

use App\Http\Controllers\Controller;
use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use App\Services\PediatricIcu\PediatricWorkspace;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $context = $this->workspace->context($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(array_keys(PediatricIcuQuote::LABELS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ], ['to.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.']);
        $counts = array_fill_keys(array_keys(PediatricIcuQuote::LABELS), 0);
        $quotes = null;
        if ($unit = $context['unit']) {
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
                ->latest('id')->paginate(25, total: $counts[$status] ?? array_sum($counts))->withQueryString();
        }

        return response()->view('pediatric-icu.quotes', $context + compact('quotes', 'filters', 'counts') + [
            'section' => 'quotes', 'states' => PediatricIcuQuote::LABELS,
        ])->header('Cache-Control', 'private, no-store');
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
            $record->update(['total_cents' => $cents]);
            $this->audit->record($request, 'pediatric_icu.quote.priced', $record, 'pediatric_icu');
        });

        return $this->detail($unit, $quote, 'Importe de la cotización guardado.');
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
