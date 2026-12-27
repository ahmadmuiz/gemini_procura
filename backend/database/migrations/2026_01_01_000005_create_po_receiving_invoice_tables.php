<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 48)->unique();
            $table->string('oracle_po_number', 64)->nullable()->unique();
            $table->foreignId('purchase_requisition_id')->constrained('purchase_requisitions')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->restrictOnDelete();
            $table->string('contract_number', 64)->unique();
            $table->string('contract_type', 32)->default('LUMP_SUM'); // LUMP_SUM | HARGA_SATUAN | KONTRAK_PAYUNG | SPK
            $table->date('contract_start_date');
            $table->date('contract_end_date');
            $table->date('delivery_date');
            $table->string('delivery_location', 220)->default('Kantor Pusat BUMN - Gudang Logistik Jakarta');
            $table->string('payment_terms', 32)->default('NET_30');
            $table->text('sla_penalty_clause')->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('ppn_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('status', 32)->default('DRAFT')->index(); // DRAFT | ISSUED | PARTIALLY_RECEIVED | FULLY_RECEIVED | CLOSED | CANCELLED
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('catalog_items')->nullOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('item_type', 16)->default('GOODS'); // GOODS | SERVICE
            $table->string('item_name', 220);
            $table->text('specification')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('received_quantity', 12, 2)->default(0);
            $table->decimal('accepted_quantity', 12, 2)->default(0);
            $table->string('unit', 32);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 48)->unique();
            $table->string('bast_number', 64)->nullable()->unique();
            $table->string('receipt_type', 16)->default('GOODS'); // GOODS | SERVICE
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->string('delivery_note_number', 80);
            $table->date('received_date');
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('inspection_status', 32)->default('PENDING_INSPECTION')->index(); // PENDING_INSPECTION | INSPECTION_PASSED | PARTIALLY_ACCEPTED | REJECTED
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at')->nullable();
            $table->text('inspection_checklist_json')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->decimal('accepted_total_amount', 18, 2)->default(0);
            $table->string('oracle_receipt_number', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->string('item_type', 16)->default('GOODS');
            $table->string('item_name', 220);
            $table->string('unit', 32);
            $table->decimal('ordered_qty', 12, 2);
            $table->decimal('received_qty', 12, 2);
            $table->decimal('accepted_qty', 12, 2)->default(0);
            $table->decimal('rejected_qty', 12, 2)->default(0);
            $table->decimal('unit_price', 18, 2);
            $table->string('condition_status', 24)->default('PENDING'); // PENDING | GOOD | DAMAGED | NON_COMPLIANT
            $table->text('inspection_remark')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 48)->unique();
            $table->string('vendor_invoice_number', 80);
            $table->string('faktur_pajak_number', 64)->nullable();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('budget_id')->constrained('budgets')->restrictOnDelete();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('ppn_rate', 5, 2)->default(11.00);
            $table->decimal('ppn_amount', 18, 2)->default(0);
            $table->string('pph_type', 24)->default('PPH_23'); // NONE | PPH_22 | PPH_23 | PPH_4_2
            $table->decimal('pph_rate', 5, 2)->default(0);
            $table->decimal('pph_amount', 18, 2)->default(0);
            $table->decimal('net_payable_amount', 18, 2)->default(0);
            $table->string('three_way_match_status', 32)->default('PENDING')->index(); // PENDING | MATCHED | VARIANCE_DETECTED
            $table->longText('three_way_match_details_json')->nullable();
            $table->string('status', 32)->default('DRAFT')->index(); // DRAFT | VERIFIED | APPROVED | POSTED_TO_ORACLE_AP | PAID | REJECTED
            $table->string('oracle_ap_invoice_id', 64)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('coa_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('item_name', 220);
            $table->string('unit', 32);
            $table->decimal('billed_qty', 12, 2);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('subtotal', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
