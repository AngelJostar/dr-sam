<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oncology_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('profile', 20)->default('read');
            $table->boolean('active')->default(true);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('oncology_records', function (Blueprint $table) {
            $table->id();
            $table->string('key', 180)->unique();
            $table->json('value');
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::table('platform_modules')->insertOrIgnore([
            'key' => 'oncology', 'label' => 'Centro oncológico', 'target' => 'oncology.dashboard',
            'enabled' => true, 'roles' => json_encode(['superadmin']),
            'settings' => json_encode(['runtime' => 'native', 'demo' => true]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('oncology_records');
        Schema::dropIfExists('oncology_accesses');
    }
};
