<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('profile', 50);
            $table->string('status', 20)->default('pending');
            $table->json('clinic_ids');
            $table->json('permissions');
            $table->json('service_ids');
            $table->string('invitation_hash', 64)->nullable()->unique();
            $table->timestamp('invitation_expires_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['doctor_id', 'email']);
            $table->index(['user_id', 'status']);
        });
        Schema::create('doctor_office_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_clinic_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('service_format_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('captured_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 30);
            $table->string('title');
            $table->string('status', 20)->default('draft');
            $table->json('content');
            $table->json('attachment')->nullable();
            $table->text('corrections')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('approved_version')->nullable();
            $table->string('published_type')->nullable();
            $table->unsignedBigInteger('published_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['doctor_id', 'doctor_clinic_id', 'status'], 'office_drafts_context_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_office_drafts');
        Schema::dropIfExists('doctor_team_members');
    }
};
