<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Services\AuditService;
use App\Services\BudgetService;
use App\Services\OracleErpAdapterService;
use App\Services\ThreeWayMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly ThreeWayMatchService $threeWayMatch,
        private readonly BudgetService $budgetService,
        private readonly OracleErpAdapterService $oracleErp,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $invoices = Invoice::with([
            'purchaseOrder:id,po_number,contract_number,status',
            'goodsReceipt:id,receipt_number,bast_number,receipt_type,inspection_status',
            'vendor:id,vendor_code,name,npwp',
            'coa',
            'budget',
            'items.coa',
            'creator:id,name',
            'verifier:id,name,job_title',
        ])->orderByDesc('id')->get();

        return response()->json(['data' => $invoices]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $invoice->load([
            'purchaseOrder.items',
            'goodsReceipt.items',
            'vendor',
            'coa',
            'budget',
            'items.coa',
            'creator:id,name',
            'verifier:id,name,job_title',
        ]);

        return response()->json([
            'data' => $invoice,
            'three_way_match_details' => $invoice->three_way_match_details_json
                ? json_decode($invoice->three_way_match_details_json, true)
                : null,
        ]);
    }

    /**
     * Create Invoice from an inspected & BAST-issued Goods/Service Receipt.
     * Runs automated 3-Way Matching (PO vs BAST Accepted Qty vs Invoice).
     */
    public function storeFromReceipt(Request $request): JsonResponse
    {
        $data = $request->validate([
            'goods_receipt_id' => ['required', 'exists:goods_receipts,id'],
            'vendor_invoice_number' => ['required', 'string', 'max:80'],
            'faktur_pajak_number' => ['nullable', 'string', 'max:64'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'pph_type' => ['required', 'in:NONE,PPH_22,PPH_23,PPH_4_2'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.purchase_order_item_id' => ['required_with:items', 'exists:purchase_order_items,id'],
            'items.*.billed_qty' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'gt:0'],
        ]);

        /** @var GoodsReceipt $receipt */
        $receipt = GoodsReceipt::with(['purchaseOrder.items', 'items', 'invoice'])->findOrFail($data['goods_receipt_id']);

        if (! in_array($receipt->inspection_status, ['INSPECTION_PASSED', 'PARTIALLY_ACCEPTED'], true)) {
            return response()->json([
                'message' => 'Invoice hanya dapat dibuat dari penerimaan yang telah lolos Check Terima Barang (BAST terbit). Status saat ini: '.$receipt->inspection_status,
                'code' => 'RECEIPT_NOT_INSPECTED',
            ], 422);
        }

        if ($receipt->invoice) {
            return response()->json([
                'message' => 'Penerimaan ini sudah memiliki Invoice ('.$receipt->invoice->invoice_number.').',
            ], 422);
        }

        $po = $receipt->purchaseOrder;
        $poItemsById = $po->items->keyBy('id');

        // Default billed items to BAST accepted quantities if not customized
        $billedItems = ! empty($data['items'])
            ? $data['items']
            : $receipt->items
                ->filter(fn ($grItem) => (float) $grItem->accepted_qty > 0)
                ->map(fn ($grItem) => [
                    'purchase_order_item_id' => $grItem->purchase_order_item_id,
                    'billed_qty' => (float) $grItem->accepted_qty,
                    'unit_price' => (float) $grItem->unit_price,
                ])->values()->all();

        $matchResult = $this->threeWayMatch->evaluate($po, $receipt, $billedItems);

        $pphRates = [
            'NONE' => 0.00,
            'PPH_22' => 1.50,
            'PPH_23' => 2.00,
            'PPH_4_2' => 2.65,
        ];
        $pphRate = $pphRates[$data['pph_type']] ?? 0.00;
        $ppnRate = 11.00;

        $invoice = DB::transaction(function () use ($data, $po, $poItemsById, $receipt, $billedItems, $matchResult, $ppnRate, $pphRate, $request) {
            $nextSeq = (Invoice::max('id') ?? 0) + 1;
            $invoiceNumber = sprintf('INV/%s/%04d', now()->format('Y'), $nextSeq);

            $subtotal = 0.0;
            $linePayloads = [];
            foreach ($billedItems as $b) {
                $poItem = $poItemsById->get((int) $b['purchase_order_item_id']);
                $lineSubtotal = round((float) $b['billed_qty'] * (float) $b['unit_price'], 2);
                $subtotal += $lineSubtotal;
                $linePayloads[] = [
                    'purchase_order_item_id' => $poItem->id,
                    'coa_id' => $poItem->coa_id,
                    'item_name' => $poItem->item_name,
                    'unit' => $poItem->unit,
                    'billed_qty' => $b['billed_qty'],
                    'unit_price' => $b['unit_price'],
                    'subtotal' => $lineSubtotal,
                ];
            }

            $ppnAmount = round($subtotal * ($ppnRate / 100), 2);
            $pphAmount = round($subtotal * ($pphRate / 100), 2);
            $netPayable = round($subtotal + $ppnAmount - $pphAmount, 2);

            $invoice = Invoice::create([
                'invoice_number' => $invoiceNumber,
                'vendor_invoice_number' => $data['vendor_invoice_number'],
                'faktur_pajak_number' => $data['faktur_pajak_number'] ?? null,
                'purchase_order_id' => $po->id,
                'goods_receipt_id' => $receipt->id,
                'vendor_id' => $po->vendor_id,
                'coa_id' => $po->coa_id,
                'budget_id' => $po->budget_id,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'],
                'subtotal' => $subtotal,
                'ppn_rate' => $ppnRate,
                'ppn_amount' => $ppnAmount,
                'pph_type' => $data['pph_type'],
                'pph_rate' => $pphRate,
                'pph_amount' => $pphAmount,
                'net_payable_amount' => $netPayable,
                'three_way_match_status' => $matchResult['status'],
                'three_way_match_details_json' => json_encode($matchResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'status' => $matchResult['status'] === 'MATCHED' ? 'VERIFIED' : 'DRAFT',
                'created_by' => $request->user()->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->items()->createMany($linePayloads);

            return $invoice;
        });

        $this->audit->log(
            eventType: 'INVOICE_CREATED_3WAY_MATCHED',
            severity: $matchResult['status'] === 'MATCHED' ? 'INFO' : 'WARNING',
            user: $request->user(),
            entityType: 'Invoice',
            entityId: $invoice->id,
            entityNumber: $invoice->invoice_number,
            metadata: [
                'three_way_match_status' => $matchResult['status'],
                'bast_number' => $receipt->bast_number,
                'net_payable_amount' => (float) $invoice->net_payable_amount,
            ],
            request: $request,
        );

        return response()->json([
            'message' => $matchResult['status'] === 'MATCHED'
                ? "Invoice {$invoice->invoice_number} berhasil dibuat dan LOLOS 3-Way Matching (PO vs BAST vs Invoice)."
                : "Invoice {$invoice->invoice_number} tercatat dengan selisih 3-Way Matching (VARIANCE_DETECTED). Perlu review Finance.",
            'data' => $invoice->fresh()->load(['purchaseOrder', 'goodsReceipt', 'vendor', 'coa', 'budget', 'items']),
            'three_way_match' => $matchResult,
        ], 201);
    }

    /**
     * Finance verifies 3-Way Match -> Realizes RKAP Budget -> Posts Invoice to Oracle AP.
     */
    public function verifyAndPost(Request $request, Invoice $invoice): JsonResponse
    {
        if ($invoice->three_way_match_status !== 'MATCHED') {
            return response()->json([
                'message' => 'Invoice tidak dapat diposting ke Oracle AP karena status 3-Way Matching bukan MATCHED.',
                'code' => 'THREE_WAY_MATCH_FAILED',
            ], 422);
        }

        if (! in_array($invoice->status, ['DRAFT', 'VERIFIED', 'APPROVED'], true)) {
            return response()->json([
                'message' => 'Invoice sudah diposting atau dibayar (status: '.$invoice->status.').',
            ], 422);
        }

        $invoice->load(['coa', 'budget']);

        $oracleApResponse = DB::transaction(function () use ($invoice, $request) {
            // Move gross amount (subtotal + PPN) from committed to realized in RKAP budget
            $grossRealized = round((float) $invoice->subtotal + (float) $invoice->ppn_amount, 2);
            $this->budgetService->realize($invoice->budget, $grossRealized);

            $apRes = $this->oracleErp->postInvoiceToOracleAp($invoice);

            $invoice->update([
                'status' => 'POSTED_TO_ORACLE_AP',
                'oracle_ap_invoice_id' => $apRes['OracleApInvoiceId'],
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            return $apRes;
        });

        $this->audit->log(
            eventType: 'INVOICE_POSTED_TO_ORACLE_AP',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'Invoice',
            entityId: $invoice->id,
            entityNumber: $invoice->invoice_number,
            metadata: [
                'oracle_ap_invoice_id' => $oracleApResponse['OracleApInvoiceId'],
                'coa_code' => $invoice->coa?->code,
                'budget_code' => $invoice->budget?->budget_code,
                'net_payable_amount' => (float) $invoice->net_payable_amount,
            ],
            request: $request,
        );

        return response()->json([
            'message' => "Invoice berhasil diverifikasi, realisasi anggaran RKAP diperbarui, dan diposting ke Oracle AP ({$oracleApResponse['OracleApInvoiceId']}).",
            'data' => $invoice->fresh()->load(['coa', 'budget', 'verifier:id,name,job_title']),
            'oracle_ap_response' => $oracleApResponse,
        ]);
    }

    public function markPaid(Request $request, Invoice $invoice): JsonResponse
    {
        if ($invoice->status !== 'POSTED_TO_ORACLE_AP') {
            return response()->json([
                'message' => 'Hanya Invoice berstatus POSTED_TO_ORACLE_AP yang dapat ditandai PAID.',
            ], 422);
        }

        DB::transaction(function () use ($invoice) {
            $invoice->update([
                'status' => 'PAID',
                'paid_at' => now(),
            ]);

            $po = $invoice->purchaseOrder;
            if ($po && $po->status === 'FULLY_RECEIVED') {
                $po->update(['status' => 'CLOSED']);
            }
        });

        $this->audit->log(
            eventType: 'INVOICE_PAID',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'Invoice',
            entityId: $invoice->id,
            entityNumber: $invoice->invoice_number,
            metadata: ['net_payable_amount' => (float) $invoice->net_payable_amount],
            request: $request,
        );

        return response()->json([
            'message' => "Pembayaran untuk Invoice {$invoice->invoice_number} telah dicatat LUNAS (PAID).",
            'data' => $invoice->fresh(),
        ]);
    }
}
