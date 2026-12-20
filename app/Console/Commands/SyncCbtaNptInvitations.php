<?php

namespace App\Console\Commands;

use App\Models\CbtaNptInvitation;
use App\Services\Integrations\Cbta\CbtaCatalogClient;
use App\Services\Integrations\Cbta\CbtaNptInvitationStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncCbtaNptInvitations extends Command
{
    protected $signature = 'cbta:sync-npt-invitations';
    protected $description = 'Aplica en Klini las decisiones de MezclasPro sobre invitaciones NPT';

    public function handle(CbtaCatalogClient $client, CbtaNptInvitationStatus $status): int
    {
        if (blank(config('cbta.npt_link_token')) || ! Schema::hasTable('cbta_npt_invitations')) {
            return self::SUCCESS;
        }

        $failed = 0;
        $links = CbtaNptInvitation::where('status', 'pending')->oldest('updated_at')->orderBy('id')->limit(20)->get();
        foreach ($links as $link) {
            try {
                $status->apply($link, $client->nptLink('GET', '/'.$link->id));
            } catch (Throwable) {
                $failed++;
            } finally {
                CbtaNptInvitation::whereKey($link->id)->where('status', 'pending')->update(['updated_at' => now()]);
            }
        }
        $this->info('Invitaciones consultadas: '.$links->count().'; sin confirmar: '.$failed.'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
