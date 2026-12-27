<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Services\AuditService;
use App\Services\OracleErpAdapterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly OracleErpAdapterService $oracleErp,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $receipts = GoodsReceipt::with([
            'purchaseOrder:id,po_number,contract_number,coa_id,budget_id,status,total_amount',
            'purchaseOrder.coa:id,code,name',
            'purchaseOrder.budget:id,budget_code,name',
            'vendor:id,vendor_code,name',
            'receiver:id,name,department',
            'inspector:id,name,job_title',
            'items',
            'invoice:id,goods_receipt_id,invoice_number,status',
        ])->orderByDesc('id')->get();

        return response()->json(['data' => $receipts]);
    }

    public function show(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $goodsReceipt->load([
            'purchaseOrder.items',
            'purchaseOrder.coa',
            'purchaseOrder.budget',
            'vendor',
            'receiver:id,name,department',
            'inspector:id,name,job_title',
            'items.purchaseOrderItem',
            'invoice',
        ]);

        return response()->json([
            'data' => $goodsReceipt,
            'inspection_checklist' => $goodsReceipt->inspection_checklist_json
                ? json_decode($goodsReceipt->inspection_checklist_json, true)
                : null,
        ]);
    }

    /**
     * Step 1: Record physical Goods Receiving (GRN/BAPB) or Service Receiving (BAPP/SES).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purchase_order_id' => ['required', 'exists:purchase_orders,id'],
            'receipt_type' => ['required', 'in:GOODS,SERVICE'],
            'delivery_note_number' => ['required', 'string', 'max:80'],
            'received_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'exists:purchase_order_items,id'],
            'items.*.received_qty' => ['required', 'numeric', 'gt:0'],
        ]);

        /** @var PurchaseOrder $po */
        $po = PurchaseOrder::with('items')->findOrFail($data['purchase_order_id']);

        if (! in_array($po->status, ['ISSUED', 'PARTIALLY_RECEIVED'], true)) {
            return response()->json([
                'message' => 'PO tidak dalam status aktif untuk penerimaan barang/jasa (status: '.$po->status.').',
            ], 422);
        }

        $poItemsById = $po->items->keyBy('id');

        foreach ($data['items'] as $entry) {
            $poItem = $poItemsById->get((int) $entry['purchase_order_item_id']);
            if (! $poItem) {
                return response()->json(['message' => 'Item tidak termasuk dalam PO yang dipilih.'], 422);
            }
            $remaining = (float) $poItem->quantity - (float) $poItem->accepted_quantity;
            if ((float) $entry['received_qty'] > $remaining + 0.001) {
                return response()->json([
                    'message' => "Jumlah diterima untuk {$poItem->item_name} ({$entry['received_qty']}) melebihi sisa qty PO ({$remaining}).",
                ], 422);
            }
        }

        $receipt = DB::transaction(function () use ($data, $po, $poItemsById, $request) {
            $nextSeq = (GoodsReceipt::max('id') ?? 0) + 1;
            $prefix = $data['receipt_type'] === 'SERVICE' ? 'BAPP' : 'GRN';
            $receiptNumber = sprintf('%s/%s/%04d', $prefix, now()->format('Y'), $nextSeq);

            $receipt = GoodsReceipt::create([
                'receipt_number' => $receiptNumber,
                'receipt_type' => $data['receipt_type'],
                'purchase_order_id' => $po->id,
                'vendor_id' => $po->vendor_id,
                'delivery_note_number' => $data['delivery_note_number'],
                'received_date' => $data['received_date'],
                'received_by' => $request->user()->id,
                'inspection_status' => 'PENDING_INSPECTION',
            ]);

            foreach ($data['items'] as $entry) {
                $poItem = $poItemsById->get((int) $entry['purchase_order_item_id']);
                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'item_type' => $poItem->item_type,
                    'item_name' => $poItem->item_name,
                    'unit' => $poItem->unit,
                    'ordered_qty' => $poItem->quantity,
                    'received_qty' => $entry['received_qty'],
                    'accepted_qty' => 0,
                    'rejected_qty' => 0,
                    'unit_price' => $poItem->unit_price,
                    'condition_status' => 'PENDING',
                ]);
            }

            return $receipt;
        });

        $this->audit->log(
            eventType: 'GOODS_RECEIPT_RECORDED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'GoodsReceipt',
            entityId: $receipt->id,
            entityNumber: $receipt->receipt_number,
            metadata: [
                'po_number' => $po->po_number,
                'receipt_type' => $receipt->receipt_type,
                'delivery_note_number' => $receipt->delivery_note_number,
            ],
            request: $request,
        );

        return response()->json([
            'message' => "Penerimaan {$receipt->receipt_number} tercatat. Lanjutkan ke proses Check Terima Barang / Inspeksi QC untuk menerbitkan BAST.",
            'data' => $receipt->fresh()->load(['items', 'purchaseOrder', 'vendor', 'receiver:id,name']),
        ], 201);
    }

    /**
     * Step 2: Check Terima Barang / QC Inspection / PPHP Verification -> Issue BAST.
     */
    public function inspect(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        if ($goodsReceipt->inspection_status !== 'PENDING_INSPECTION') {
            return response()->json([
                'message' => 'Penerimaan ini sudah selesai diperiksa (status: '.$goodsReceipt->inspection_status.').',
            ], 422);
        }

        $data = $request->validate([
            'checklist' => ['required', 'array'],
            'checklist.specification_match' => ['required', 'boolean'],
            'checklist.quantity_verified' => ['required', 'boolean'],
            'checklist.physical_or_deliverable_ok' => ['required', 'boolean'],
            'checklist.documentation_complete' => ['required', 'boolean'],
            'checklist.function_or_uat_passed' => ['required', 'boolean'],
            'inspection_notes' => ['nullable', 'string', 'max:1500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.goods_receipt_item_id' => ['required', 'exists:goods_receipt_items,id'],
            'items.*.accepted_qty' => ['required', 'numeric', 'min:0'],
            'items.*.rejected_qty' => ['required', 'numeric', 'min:0'],
            'items.*.condition_status' => ['required', 'in:GOOD,DAMAGED,NON_COMPLIANT'],
            'items.*.inspection_remark' => ['nullable', 'string', 'max:500'],
        ]);

        $goodsReceipt->load(['items.purchaseOrderItem', 'purchaseOrder.items']);
        $receiptItemsById = $goodsReceipt->items->keyBy('id');

        foreach ($data['items'] as $itemInput) {
            $grItem = $receiptItemsById->get((int) $itemInput['goods_receipt_item_id']);
            if (! $grItem) {
                return response()->json(['message' => 'Item inspeksi tidak sesuai dengan dokumen penerimaan.'], 422);
            }
            $sumQty = round((float) $itemInput['accepted_qty'] + (float) $itemInput['rejected_qty'], 2);
            if (abs($sumQty - (float) $grItem->received_qty) > 0.01) {
                return response()->json([
                    'message' => "Total Accepted + Rejected ({$sumQty}) untuk {$grItem->item_name} harus sama dengan Qty Diterima ({$grItem->received_qty}).",
                ], 422);
            }
        }

        $updatedReceipt = DB::transaction(function () use ($data, $goodsReceipt, $receiptItemsById, $request) {
            $totalAcceptedQty = 0.0;
            $totalRejectedQty = 0.0;
            $acceptedSubtotal = 0.0;

            foreach ($data['items'] as $itemInput) {
                $grItem = $receiptItemsById->get((int) $itemInput['goods_receipt_item_id']);
                $acceptedQty = (float) $itemInput['accepted_qty'];
                $rejectedQty = (float) $itemInput['rejected_qty'];

                $grItem->update([
                    'accepted_qty' => $acceptedQty,
                    'rejected_qty' => $rejectedQty,
                    'condition_status' => $itemInput['condition_status'],
                    'inspection_remark' => $itemInput['inspection_remark'] ?? null,
                ]);

                $totalAcceptedQty += $acceptedQty;
                $totalRejectedQty += $rejectedQty;
                $acceptedSubtotal += round($acceptedQty * (float) $grItem->unit_price, 2);

                // Update PO item cumulative quantities
                $poItem = $grItem->purchaseOrderItem;
                $poItem->update([
                    'received_quantity' => round((float) $poItem->received_quantity + (float) $grItem->received_qty, 2),
                    'accepted_quantity' => round((float) $poItem->accepted_quantity + $acceptedQty, 2),
                ]);
            }

            if ($totalAcceptedQty <= 0) {
                $status = 'REJECTED';
            } elseif ($totalRejectedQty > 0) {
                $status = 'PARTIALLY_ACCEPTED';
            } else {
                $status = 'INSPECTION_PASSED';
            }

            $bastNumber = $status !== 'REJECTED'
                ? sprintf('BAST/%s/%04d', now()->format('Y'), $goodsReceipt->id)
                : null;

            $oracleReceiptNo = $status !== 'REJECTED'
                ? $this->oracleErp->generateOracleReceiptNumber($goodsReceipt)
                : null;

            $goodsReceipt->update([
                'bast_number' => $bastNumber,
                'inspection_status' => $status,
                'inspected_by' => $request->user()->id,
                'inspected_at' => now(),
                'inspection_checklist_json' => json_encode($data['checklist'], JSON_UNESCAPED_UNICODE),
                'inspection_notes' => $data['inspection_notes'] ?? null,
                'accepted_total_amount' => round($acceptedSubtotal * 1.11, 2),
                'oracle_receipt_number' => $oracleReceiptNo,
            ]);

            // Refresh PO status based on accepted quantities
            $po = $goodsReceipt->purchaseOrder->fresh('items');
            $allFullyAccepted = $po->items->every(
                fn ($pi) => (float) $pi->accepted_quantity + 0.001 >= (float) $pi->quantity
            );
            $anyAccepted = $po->items->some(fn ($pi) => (float) $pi->accepted_quantity > 0);

            if ($allFullyAccepted) {
                $po->update(['status' => 'FULLY_RECEIVED']);
            } elseif ($anyAccepted) {
                $po->update(['status' => 'PARTIALLY_RECEIVED']);
            }

            return $goodsReceipt->fresh()->load(['items', 'purchaseOrder', 'inspector:id,name,job_title']);
        });

        $this->audit->log(
            eventType: 'GOODS_RECEIPT_INSPECTED',
            severity: $updatedReceipt->inspection_status === 'REJECTED' ? 'WARNING' : 'INFO',
            user: $request->user(),
            entityType: 'GoodsReceipt',
            entityId: $updatedReceipt->id,
            entityNumber: $updatedReceipt->bast_number ?? $updatedReceipt->receipt_number,
            metadata: [
                'inspection_status' => $updatedReceipt->inspection_status,
                'bast_number' => $updatedReceipt->bast_number,
                'oracle_receipt_number' => $updatedReceipt->oracle_receipt_number,
                'accepted_total_amount' => (float) $updatedReceipt->accepted_total_amount,
            ],
            request: $request,
        );

        return response()->json([
            'message' => $updatedReceipt->bast_number
                ? "Check Terima Barang selesai ({$updatedReceipt->inspection_status}). BAST {$updatedReceipt->bast_number} diterbitkan dan siap diproses ke Invoice."
                : 'Check Terima Barang selesai dengan status REJECTED. Barang/jasa dikembalikan ke vendor.',
            'data' => $updatedReceipt,
        ]);
    }
}
