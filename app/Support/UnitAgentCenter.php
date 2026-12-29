<?php

namespace App\Support;

use App\Models\MedicalUnit;
use App\Services\Platform\AgentConfiguration;
use Illuminate\Support\Collection;

final class UnitAgentCenter
{
    public static function agents(MedicalUnit $unit): Collection
    {
        return AgentConfiguration::agents($unit);
    }
}
