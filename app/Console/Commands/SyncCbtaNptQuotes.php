<?php

namespace App\Console\Commands;

use App\Models\PediatricIcuQuote;
use App\Services\Integrations\Cbta\CbtaNptQuoteSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncCbtaNptQuotes extends Command
{
    protected $signature = 'cbta:sync-npt-quotes {--id= : ID local de cotización}';

    protected $description = 'Consulta importes de cotizaciones NPT ya enviadas a MezclasPro';

    public function handle(CbtaNptQuoteSync $sync): int
    {
        if (! Schema::hasColumn('pediatric_icu_quotes', 'cbta_submission_id')) {
            return $this->option('id') ? self::FAILURE : self::SUCCESS;
        }
        // Pendientes sin importe y pendientes con importe que esperan la autorización que Prodifem da desde MezclasPro.
        $quotes = PediatricIcuQuote::where('status', 'pending')->whereNull('provider_request_id')
            ->whereNotNull('cbta_quote_folio')->when($this->option('id'), fn ($q, $id) => $q->whereKey($id))
            ->oldest('cbta_checked_at')->orderBy('id')->limit(20)->get();
        $failed = 0;
        foreach ($quotes as $quote) {
            try {
                $sync->sync($quote);
            } catch (\Throwable) {
                $failed++;
                PediatricIcuQuote::whereKey($quote->id)->where('status', 'pending')->update(['cbta_checked_at' => now()]);
            }
        }
        $this->info('Cotizaciones consultadas: '.$quotes->count().'; sin respuesta: '.$failed.'.');

        return $failed || ($this->option('id') && $quotes->isEmpty()) ? self::FAILURE : self::SUCCESS;
    }
}
