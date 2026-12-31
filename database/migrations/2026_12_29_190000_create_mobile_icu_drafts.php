<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partial captures from Klini Mobile. Kept apart from web drafts, which require a complete format.
        Schema::create('mobile_icu_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->longText('payload');
            $table->timestamps();
            $table->index(['medical_unit_id', 'user_id'], 'mobile_icu_drafts_owner');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_icu_drafts');
    }
};
