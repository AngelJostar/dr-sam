<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cbta_npt_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('medical_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_code', 100);
            $table->string('clues', 40);
            $table->string('unit_name', 255);
            $table->string('status', 20)->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::table('medical_units', function (Blueprint $table): void {
            $table->string('cbta_npt_external_code', 100)->nullable()->unique();
            $table->uuid('cbta_npt_link_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('medical_units', function (Blueprint $table): void {
            $table->dropUnique(['cbta_npt_external_code']);
            $table->dropUnique(['cbta_npt_link_id']);
            $table->dropColumn(['cbta_npt_external_code', 'cbta_npt_link_id']);
        });
        Schema::dropIfExists('cbta_npt_invitations');
    }
};
