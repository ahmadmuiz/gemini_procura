<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_number', 48)->unique();
            $table->string('title', 220);
            $table->string('procurement_type', 16)->default('GOODS'); // GOODS | SERVICE | MIXED
            $table->string('procurement_method', 32)->default('SELEKSI_TERBATAS');
            $table->string('department', 120);
            $table->text('description')->nullable();
            $table->decimal('hps_total', 18, 2)->default(0);
            $table->decimal('hps_ppn', 18, 2)->default(0);
            $table->decimal('hps_grand_total', 18, 2)->default(0);
            $table->string('hps_basis', 240)->default('Survei Harga Pasar & E-Katalog LKPP');
            $table->date('submission_deadline');
            $table->string('status', 32)->default('DRAFT')->index();
            $table->foreignId('selected_vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->unsignedBigInteger('selected_quotation_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->string('item_type', 16)->default('GOODS'); // GOODS | SERVICE
            $table->string('item_name', 220);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 32);
            $table->decimal('hps_unit_price', 18, 2);
            $table->decimal('hps_subtotal', 18, 2);
            $table->timestamps();
        });

        Schema::create('rfq_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('quotation_number', 64);
            $table->decimal('quoted_amount', 18, 2);
            $table->decimal('quoted_ppn', 18, 2)->default(0);
            $table->decimal('quoted_grand_total', 18, 2)->default(0);
            $table->unsignedInteger('delivery_days')->default(14);
            $table->unsignedInteger('validity_days')->default(30);
            $table->decimal('technical_score', 5, 2)->default(80.00);
            $table->decimal('commercial_score', 5, 2)->default(80.00);
            $table->boolean('exceeds_hps')->default(false);
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('SUBMITTED'); // SUBMITTED | SHORTLISTED | WINNER | REJECTED
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfq_quotations');
        Schema::dropIfExists('rfq_items');
        Schema::dropIfExists('rfqs');
    }
};
