<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_agent_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('agent_key', 30);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('orders_count');
            $table->unsignedInteger('findings_count');
            $table->json('checks');
            $table->json('findings');
            $table->timestamps();
            $table->index(['medical_unit_id', 'agent_key', 'id'], 'pediatric_agent_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_agent_runs');
    }
};
