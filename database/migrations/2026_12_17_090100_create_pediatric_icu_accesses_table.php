<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_icu_accesses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medical_unit_id')->constrained()->cascadeOnDelete();
            $table->string('profile', 20)->default('read');
            $table->boolean('active')->default(true);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'medical_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_icu_accesses');
    }
};
