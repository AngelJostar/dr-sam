<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_icu_quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('provider_request_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('folio', 64)->unique();
            $table->string('status', 24)->default('pending');
            $table->json('payload');
            $table->unsignedBigInteger('total_cents')->nullable();
            $table->string('attachment_path')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['medical_unit_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_icu_quotes');
    }
};
