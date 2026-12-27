<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_email', 160)->nullable();
            $table->string('user_role', 32)->nullable();
            $table->string('event_type', 64)->index();
            $table->string('severity', 16)->default('INFO')->index(); // INFO | WARNING | HIGH | CRITICAL
            $table->string('entity_type', 64)->nullable()->index();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('entity_number', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->longText('metadata_json')->nullable();
            $table->string('prev_hash', 64);
            $table->string('record_hash', 64)->unique();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
