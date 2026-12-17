<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pediatric_interaction_reads', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interaction_id')->constrained('provider_request_interactions')->cascadeOnDelete();
            $table->boolean('is_resolution');
            $table->timestamp('read_at');
            $table->primary(['user_id', 'interaction_id', 'is_resolution']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pediatric_interaction_reads');
    }
};
