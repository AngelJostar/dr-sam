<?php

namespace App\Services\PediatricIcu;

use App\Models\MedicalUnit;
use App\Models\PediatricPaymentReport;
use App\Models\PediatricStatement;
use App\Models\ProviderRequest;
use App\Models\ProviderRequestInteraction;
use App\Support\OncologyMixtureBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PediatricToolsReport
{
    public const TABS = [
        'reports' => 'Reportes', 'adjustments' => 'Bitácora de ajustes',
        'statements' => 'Conciliación', 'invoices' => 'Facturación', 'payments' => 'Pagos',
    ];

    public const COLUMNS = [
        'reports' => ['Solicitud', 'Paciente', 'Captura', 'Entrega programada', 'Estado', 'Cotización', 'Importe MXN', 'Conciliación'],
        'adjustments' => ['Solicitud', 'Registro', 'Autor', 'Ajuste', 'Estado', 'Respuesta', 'Respondió', 'Fecha de respuesta'],
        'statements' => ['Folio', 'Fecha de envío', 'Solicitudes', 'Total MXN', 'Estado', 'Factura'],
        'invoices' => ['Factura', 'Emisión', 'Vencimiento', 'Conciliación', 'Total MXN', 'Saldo MXN', 'Estado'],
        'payments' => ['Factura', 'Referencia', 'Fecha de pago', 'Importe MXN', 'Estado', 'Revisión', 'Nota'],
    ];

    public function __construct(private PediatricWorkspace $workspace, private OrderBoard $board) {}

    public function statements(MedicalUnit $unit): Builder
    {
        return PediatricStatement::query()->where('medical_unit_id', $unit->id)
            ->whereDoesntHave('orders', fn ($q) => $q->whereNotIn('provider_requests.id', $this->workspace->orders($unit)->select('id')));
    }

    public function query(MedicalUnit $unit, string $tab, array $filters): Builder
    {
        $orders = $this->workspace->orders($unit);
        $statements = $this->statements($unit);
        [$builder, $date] = match ($tab) {
            'reports' => [
                $this->board->filtered($orders, $filters['state'] ?? null)->with('patient:id,full_name')->addSelect([
                    'statement_id' => DB::table('pediatric_statement_items')->select('statement_id')
                        ->whereColumn('provider_request_id', 'provider_requests.id'),
                ]), 'requested_at',
            ],
            'adjustments' => [
                ProviderRequestInteraction::where('type', 'adjustment')->whereIn('provider_request_id', $orders->select('id'))
                    ->with(['providerRequest:id,external_id', 'author:id,name', 'resolver:id,name']), 'created_at',
            ],
            'statements' => [$statements->with(['orders:provider_requests.id,external_id', 'payments']), 'created_at'],
            'invoices' => [$statements->where('status', 'invoiced')->with(['orders:provider_requests.id,external_id', 'payments']), 'invoice_date'],
            'payments' => [
                PediatricPaymentReport::whereIn('statement_id', $statements->select('id'))->with('statement:id,invoice_number'), 'payment_date',
            ],
        };

        return $builder->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate($date, '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate($date, '<=', $to))
            ->when($tab !== 'reports' && filled($filters['state'] ?? null), fn ($q) => $q->where('status', $filters['state']))
            ->orderByDesc($date)->orderByDesc('id');
    }

    public static function states(string $tab): array
    {
        return match ($tab) {
            'reports' => array_diff_key(OrderBoard::FILTERS, ['all' => true]),
            'adjustments' => ['open' => 'Abierto', 'resolved' => 'Resuelto', 'approved' => 'Aceptado', 'rejected' => 'Rechazado'],
            'statements' => PediatricStatement::LABELS,
            'payments' => PediatricPaymentReport::LABELS,
            default => [],
        };
    }

    public static function quoteAmount(ProviderRequest $order): ?int
    {
        $amount = data_get($order->payload, 'quotation.total_cents');

        return is_int($amount) && $amount >= 0 && filled(data_get($order->payload, 'quotation.folio')) ? $amount : null;
    }

    public static function eligible(ProviderRequest $order): bool
    {
        return in_array($order->status, ['delivered', 'completed'], true)
            && $order->statement_id === null && self::quoteAmount($order) !== null;
    }

    public static function money(?int $cents): string
    {
        return $cents === null ? 'Sin cotizar' : number_format($cents / 100, 2, '.', '');
    }

    public static function cells(string $tab, Model $row): array
    {
        $state = self::states($tab)[$row->status] ?? $row->status;

        return match ($tab) {
            'reports' => [
                $row->external_id ?: '#'.$row->id, $row->patient?->full_name, $row->requested_at?->format('d/m/Y H:i'),
                $row->required_at?->format('d/m/Y H:i'), data_get($row->payload, 'adjustment_hold') ? 'En ajuste' : OncologyMixtureBoard::statusLabel($row),
                data_get($row->payload, 'quotation.folio'),
                self::money(self::quoteAmount($row)), $row->statement_id ? 'C-'.$row->statement_id : null,
            ],
            'adjustments' => [
                $row->providerRequest?->external_id ?: '#'.$row->provider_request_id, $row->created_at?->format('d/m/Y H:i'),
                $row->author?->name, $row->body, $state, $row->resolution, $row->resolver?->name, $row->resolved_at?->format('d/m/Y H:i'),
            ],
            'statements' => [
                'C-'.$row->id, $row->created_at->format('d/m/Y'), $row->orders->count(), self::money($row->total_cents), $state, $row->invoice_number,
            ],
            'invoices' => [
                $row->invoice_number, $row->invoice_date->format('d/m/Y'), $row->due_date->format('d/m/Y'), 'C-'.$row->id,
                self::money($row->total_cents), self::money($row->balance()), $row->paymentStatus(),
            ],
            'payments' => [
                $row->statement->invoice_number, $row->reference, $row->payment_date->format('d/m/Y'), self::money($row->amount_cents),
                $state, $row->reviewed_at?->format('d/m/Y H:i'), $row->review_note,
            ],
        };
    }

    public function download(Builder $query, string $tab): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $tab) {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, self::COLUMNS[$tab], ',', '"', '');
            foreach ($query->lazy(200) as $row) {
                $safe = array_map(fn ($cell) => preg_match('/^\s*[=+@\-\t\r\n]/u', (string) $cell) ? "'".$cell : $cell, self::cells($tab, $row));
                fputcsv($stream, $safe, ',', '"', '');
            }
            fclose($stream);
        }, 'uci-'.str(self::TABS[$tab])->slug().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
