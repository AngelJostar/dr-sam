<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pediatric_icu_quotes', function (Blueprint $table) {
            $table->uuid('cbta_submission_id')->nullable()->unique();
            $table->uuid('cbta_npt_link_id')->nullable();
            $table->string('cbta_hospital_code', 100)->nullable();
            $table->string('cbta_quote_folio', 80)->nullable();
            $table->timestamp('cbta_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pediatric_icu_quotes', function (Blueprint $table) {
            $table->dropUnique(['cbta_submission_id']);
            $table->dropColumn(['cbta_submission_id', 'cbta_npt_link_id', 'cbta_hospital_code', 'cbta_quote_folio', 'cbta_checked_at']);
        });
    }
};
