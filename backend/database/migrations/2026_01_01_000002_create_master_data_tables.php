<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 180);
            $table->string('account_type', 16)->index(); // OPEX | CAPEX
            $table->string('category', 64);
            $table->string('oracle_gl_combination', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('budget_code', 48)->unique();
            $table->unsignedSmallInteger('fiscal_year')->index();
            $table->string('name', 200);
            $table->string('department', 120)->index();
            $table->string('cost_center', 32)->index();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->decimal('total_amount', 18, 2);
            $table->decimal('committed_amount', 18, 2)->default(0);
            $table->decimal('realized_amount', 18, 2)->default(0);
            $table->string('status', 24)->default('ACTIVE'); // ACTIVE | FROZEN | CLOSED
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('vendor_code', 40)->unique();
            $table->string('name', 200);
            $table->string('npwp', 32)->nullable();
            $table->string('nib', 32)->nullable();
            $table->string('category', 24)->default('BOTH'); // GOODS | SERVICE | BOTH
            $table->string('qualification', 24)->default('MENENGAH'); // BESAR | MENENGAH | KECIL
            $table->string('email', 160);
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_account_number', 64)->nullable();
            $table->string('bank_account_name', 160)->nullable();
            $table->string('oracle_vendor_id', 48)->nullable();
            $table->decimal('rating', 3, 2)->default(4.50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 48)->unique();
            $table->string('name', 200);
            $table->string('item_type', 16)->index(); // GOODS | SERVICE
            $table->string('category', 80);
            $table->string('unit', 32);
            $table->decimal('reference_price', 18, 2)->default(0);
            $table->foreignId('default_coa_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->text('specification')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('chart_of_accounts');
    }
};
