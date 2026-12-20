<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pediatric_icu_quotes', fn (Blueprint $table) => $table->unsignedBigInteger('patient_id')->nullable()->change());
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('pediatric_icu_quotes')->whereNull('patient_id')->exists()) {
            throw new RuntimeException('Hay cotizaciones sin paciente. La reversión no modificó sus datos.');
        }
        Schema::table('pediatric_icu_quotes', fn (Blueprint $table) => $table->unsignedBigInteger('patient_id')->nullable(false)->change());
    }
};
