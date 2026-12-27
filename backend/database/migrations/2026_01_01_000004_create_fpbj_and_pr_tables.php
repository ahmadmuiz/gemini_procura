<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fpbjs', function (Blueprint $table) {
            $table->id();
            $table->string('fpbj_number', 48)->unique();
            $table->foreignId('rfq_id')->nullable()->constrained('rfqs')->nullOnDelete();
            $table->string('title', 220);
            $table->string('procurement_type', 16)->default('GOODS'); // GOODS | SERVICE | MIXED
            $table->string('department', 120);
            $table->string('cost_center', 32);
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->restrictOnDelete();
            $table->foreignId('preferred_vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->text('justification');
            $table->date('needed_by_date');
            $table->decimal('estimated_subtotal', 18, 2)->default(0);
            $table->decimal('ppn_amount', 18, 2)->default(0);
            $table->decimal('estimated_total', 18, 2)->default(0);
            $table->string('status', 32)->default('DRAFT')->index(); // DRAFT | SUBMITTED | APPROVED | REJECTED | PR_CREATED
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('fpbj_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fpbj_id')->constrained('fpbjs')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('item_type', 16)->default('GOODS'); // GOODS | SERVICE
            $table->string('item_name', 220);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 32);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
        });

        Schema::create('purchase_requisitions', function (Blueprint $table) {
            $table->id();
            $table->string('pr_number', 48)->unique();
            $table->foreignId('fpbj_id')->constrained('fpbjs')->restrictOnDelete();
            $table->string('oracle_pr_number', 64)->nullable()->unique();
            $table->string('oracle_sync_status', 32)->default('PENDING_SYNC')->index();
            $table->timestamp('oracle_synced_at')->nullable();
            $table->string('oracle_idempotency_key', 64)->unique();
            $table->longText('oracle_payload_json')->nullable();
            $table->longText('oracle_response_json')->nullable();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->restrictOnDelete();
            $table->string('department', 120);
            $table->string('cost_center', 32);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('ppn_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->boolean('budget_encumbered')->default(false);
            $table->string('status', 32)->default('OPEN')->index(); // OPEN | ORACLE_APPROVED | PO_CREATED | CANCELLED
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_requisition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_requisition_id')->constrained('purchase_requisitions')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('item_type', 16)->default('GOODS');
            $table->string('item_name', 220);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 32);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requisition_items');
        Schema::dropIfExists('purchase_requisitions');
        Schema::dropIfExists('fpbj_items');
        Schema::dropIfExists('fpbjs');
    }
};
