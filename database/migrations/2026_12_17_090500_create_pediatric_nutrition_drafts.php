<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_nutrition_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('mode', 10);
            $table->longText('payload');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['medical_unit_id', 'user_id', 'submitted_at'], 'icu_pending_drafts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_nutrition_drafts');
    }
};
