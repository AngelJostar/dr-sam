<?php

namespace App\Console\Commands;

use App\Services\Integrations\Cbta\CbtaHospitalProvisioner;
use Illuminate\Console\Command;

class ProvisionCbtaHospitals extends Command
{
    protected $signature = 'cbta:provision-hospitals {--limit=20}';

    protected $description = 'Da de alta en MezclasPro las unidades de Klini sin vínculo y habilita NPT cuando ya es posible.';

    public function handle(CbtaHospitalProvisioner $provisioner): int
    {
        if (! CbtaHospitalProvisioner::enabled()) {
            $this->info('Alta automática desactivada (CBTA_AUTO_PROVISION).');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($provisioner->candidates(max(1, (int) $this->option('limit'))) as $unit) {
            $error = $provisioner->provision($unit);
            if ($error !== null) {
                $failed++;
                $this->warn("Unidad #{$unit->id} {$unit->name}: {$error}");
            } else {
                $this->info("Unidad #{$unit->id} {$unit->name}: vinculada.");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
