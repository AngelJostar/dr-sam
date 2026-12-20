<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cbta_npt_invitations', function (Blueprint $table): void {
            $table->unsignedBigInteger('remote_hospital_id')->nullable();
            $table->boolean('enable_npt')->default(true);
        });
        Schema::create('cbta_hospital_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('medical_unit_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('remote_hospital_id')->unique();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbta_hospital_links');
        Schema::table('cbta_npt_invitations', fn (Blueprint $table) => $table->dropColumn(['remote_hospital_id', 'enable_npt']));
    }
};
