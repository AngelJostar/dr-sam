<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_unit_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('review');
            $table->unsignedBigInteger('total_cents');
            $table->json('history');
            $table->string('invoice_number', 80)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('invoice_path')->nullable();
            $table->timestamps();
            $table->unique(['medical_unit_id', 'invoice_number']);
        });

        Schema::create('pediatric_statement_items', function (Blueprint $table): void {
            $table->foreignId('statement_id')->constrained('pediatric_statements')->cascadeOnDelete();
            $table->foreignId('provider_request_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('quote_folio');
        });

        Schema::create('pediatric_payment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('statement_id')->constrained('pediatric_statements')->restrictOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 100);
            $table->unsignedBigInteger('amount_cents');
            $table->date('payment_date');
            $table->string('receipt_path')->nullable();
            $table->string('status', 24)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->index(['statement_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_payment_reports');
        Schema::dropIfExists('pediatric_statement_items');
        Schema::dropIfExists('pediatric_statements');
    }
};
