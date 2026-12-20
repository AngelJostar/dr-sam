<?php

namespace App\Services\Integrations\Cbta;

use App\Models\MedicalUnit;
use App\Models\PediatricIcuQuote;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class CbtaNptQuoteSync
{
    public function __construct(private CbtaCatalogClient $client) {}

    public function send(PediatricIcuQuote $quote): void
    {
        $quote = DB::transaction(function () use ($quote) {
            $quote = PediatricIcuQuote::lockForUpdate()->findOrFail($quote->id);
            $unit = MedicalUnit::findOrFail($quote->medical_unit_id);
            if ($quote->status !== 'pending' || $quote->provider_request_id || $quote->total_cents !== null
                || $unit->status !== 'active' || ! $unit->nptLinkId() || ! $unit->nptExternalCode()) {
                throw new RuntimeException('La cotización necesita un vínculo activo y no debe tener un importe ni un pedido.');
            }
            if (! $quote->cbta_submission_id) {
                $quote->update(['cbta_submission_id' => (string) Str::uuid(),
                    'cbta_npt_link_id' => $unit->nptLinkId(), 'cbta_hospital_code' => $unit->nptExternalCode()]);
            }
            $this->checkLink($quote, $unit);

            return $quote;
        });

        $format = $quote->payload['clinical_format'] ?? [];
        $commercial = $quote->payload['commercial_npt'] ?? null;
        $items = $commercial ? collect($commercial['mixtures'])->values()->flatMap(fn ($group, $index) => array_map(
            fn ($item) => Arr::only($item, ['name', 'quantity', 'unit', 'product_code', 'presentation_code']) + ['mixture_number' => $index + 1], $group,
        ))->values()->all() : array_map(fn (array $item) => Arr::only($item, ['name', 'quantity', 'unit']), $format['products'] ?? []);
        $payload = $quote->cbta_quote_folio ? null : [
            'folio' => $quote->folio, 'hospital_code' => $quote->cbta_hospital_code,
            'items' => $items,
        ] + ($commercial ? ['mixture_count' => count($commercial['mixtures'])] : ['npt_mode' => $format['npt_mode'] ?? 'INF']);
        $this->sync($quote, $payload);
    }

    public function sync(PediatricIcuQuote $quote, ?array $payload = null): void
    {
        $this->checkLink($quote, MedicalUnit::findOrFail($quote->medical_unit_id));
        $remote = $this->client->nptQuote($quote->cbta_submission_id, $quote->cbta_npt_link_id, $payload);
        $total = $remote['total_cents'] ?? null;
        if (($remote['id'] ?? null) !== $quote->cbta_submission_id || ($remote['klini_folio'] ?? null) !== $quote->folio
            || ($remote['link_id'] ?? null) !== $quote->cbta_npt_link_id || ($remote['currency'] ?? null) !== 'MXN'
            || ! is_string($remote['folio'] ?? null) || ! preg_match('/^SC-\d+$/D', $remote['folio'])
            || ($quote->cbta_quote_folio && $quote->cbta_quote_folio !== $remote['folio'])
            || ! array_key_exists('total_cents', $remote) || ($total !== null && (! is_int($total) || $total < 1 || $total > 99999999999))) {
            throw new RuntimeException('La respuesta de la cotización no coincide con el folio o importe esperado.');
        }

        PediatricIcuQuote::whereKey($quote->id)->where('status', 'pending')->whereNull('provider_request_id')
            ->where('cbta_submission_id', $quote->cbta_submission_id)->whereNull('total_cents')
            ->update(['cbta_quote_folio' => $remote['folio'], 'total_cents' => $total, 'cbta_checked_at' => now()]);
        PediatricIcuQuote::whereKey($quote->id)->where('status', 'pending')->update(['cbta_checked_at' => now()]);
        $this->rememberQuotationFolio($quote, $remote['quotation_folio'] ?? null);
        $this->applyAuthorization($quote, $remote['authorization'] ?? null);
    }

    /** Cotizaciones convertidas en MezclasPro después de enviarse: desde ahora también se autorizan solo allá. */
    private function rememberQuotationFolio(PediatricIcuQuote $quote, mixed $folio): void
    {
        if (! is_string($folio) || ! preg_match('/^COT-\d+$/D', $folio)) {
            return;
        }
        $current = PediatricIcuQuote::where('status', 'pending')->find($quote->id);
        $payload = $current?->payload;
        if ($current && is_array($payload['commercial_npt'] ?? null) && blank($payload['commercial_npt']['quotation_folio'] ?? null)) {
            $payload['commercial_npt']['quotation_folio'] = $folio;
            $current->forceFill(['payload' => $payload])->save();
        }
    }

    /** Solo Prodifem autoriza, desde su listado en MezclasPro; cuando lo hace, la cotización queda autorizada aquí también. */
    private function applyAuthorization(PediatricIcuQuote $quote, ?array $authorization): void
    {
        if (($authorization['status'] ?? null) !== 'authorized') {
            return;
        }
        $at = isset($authorization['at']) ? \Illuminate\Support\Carbon::parse($authorization['at']) : now();
        PediatricIcuQuote::whereKey($quote->id)->where('status', 'pending')->whereNull('provider_request_id')
            ->where('cbta_submission_id', $quote->cbta_submission_id)->whereNotNull('total_cents')
            ->update(['status' => 'approved', 'decided_at' => $at, 'decided_by' => null, 'decision_note' => null]);
    }

    private function checkLink(PediatricIcuQuote $quote, MedicalUnit $unit): void
    {
        if (! $quote->cbta_submission_id || ! $quote->cbta_npt_link_id || $unit->status !== 'active'
            || $unit->nptLinkId() !== $quote->cbta_npt_link_id || $unit->nptExternalCode() !== $quote->cbta_hospital_code) {
            throw new RuntimeException('El vínculo de la cotización ya no coincide con el de la unidad.');
        }
    }
}
