<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nip', 32)->nullable()->unique()->after('id');
            $table->string('role', 32)->default('requester')->index()->after('email');
            $table->string('department', 120)->default('Divisi Operasional')->after('role');
            $table->string('job_title', 120)->default('Staff')->after('department');
            $table->decimal('approval_limit', 18, 2)->default(0)->after('job_title');
            $table->boolean('is_active')->default(true)->after('approval_limit');
            $table->unsignedInteger('failed_login_attempts')->default(0)->after('is_active');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->timestamp('password_changed_at')->nullable()->after('locked_until');
            $table->timestamp('last_login_at')->nullable()->after('password_changed_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'nip',
                'role',
                'department',
                'job_title',
                'approval_limit',
                'is_active',
                'failed_login_attempts',
                'locked_until',
                'password_changed_at',
                'last_login_at',
                'last_login_ip',
            ]);
        });
    }
};
