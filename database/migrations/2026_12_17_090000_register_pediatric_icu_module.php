<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_modules')->insertOrIgnore([
            'key' => 'pediatric_icu',
            'label' => 'UCI Pediátrica',
            'target' => 'pediatric-icu.dashboard',
            'enabled' => true,
            'roles' => json_encode(['superadmin']),
            'settings' => json_encode(['runtime' => 'native']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Preserve any existing module registration and administrator settings.
    }
};
