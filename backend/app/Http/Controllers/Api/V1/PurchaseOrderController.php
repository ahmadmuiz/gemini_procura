<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Services\AuditService;
use App\Services\OracleErpAdapterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly OracleErpAdapterService $oracleErp,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $pos = PurchaseOrder::with([
            'purchaseRequisition:id,pr_number,oracle_pr_number,fpbj_id',
            'vendor:id,vendor_code,name,npwp,qualification',
            'coa',
            'budget',
            'items.coa',
            'goodsReceipts:id,purchase_order_id,receipt_number,bast_number,receipt_type,inspection_status',
            'invoices:id,purchase_order_id,invoice_number,status,net_payable_amount',
        ])->orderByDesc('id')->get();

        return response()->json(['data' => $pos]);
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $purchaseOrder->load([
            'purchaseRequisition.fpbj',
            'vendor',
            'coa',
            'budget',
            'items.coa',
            'goodsReceipts.items',
            'invoices',
            'creator:id,name,department',
            'approver:id,name,job_title',
        ]);

        return response()->json(['data' => $purchaseOrder]);
    }

    public function storeFromPr(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purchase_requisition_id' => ['required', 'exists:purchase_requisitions,id'],
            'vendor_id' => ['required', 'exists:vendors,id'],
            'contract_type' => ['required', 'in:LUMP_SUM,HARGA_SATUAN,KONTRAK_PAYUNG,SPK'],
            'contract_start_date' => ['required', 'date'],
            'contract_end_date' => ['required', 'date', 'after_or_equal:contract_start_date'],
            'delivery_date' => ['required', 'date'],
            'delivery_location' => ['required', 'string', 'max:220'],
            'payment_terms' => ['required', 'string', 'max:32'],
            'sla_penalty_clause' => ['nullable', 'string', 'max:1000'],
            'issue_immediately' => ['nullable', 'boolean'],
        ]);

        /** @var PurchaseRequisition $pr */
        $pr = PurchaseRequisition::with(['items', 'purchaseOrder'])->findOrFail($data['purchase_requisition_id']);

        if ($pr->purchaseOrder) {
            return response()->json([
                'message' => 'Purchase Requisition ini sudah memiliki PO ('.$pr->purchaseOrder->po_number.').',
            ], 422);
        }

        if (! in_array($pr->status, ['OPEN', 'ORACLE_APPROVED'], true)) {
            return response()->json([
                'message' => 'PR tidak dalam status siap dibuatkan PO (status: '.$pr->status.').',
            ], 422);
        }

        $po = DB::transaction(function () use ($data, $pr, $request) {
            $nextSeq = (PurchaseOrder::max('id') ?? 0) + 1;
            $poNumber = sprintf('PO/%s/%04d', now()->format('Y'), $nextSeq);
            $contractPrefix = $data['contract_type'] === 'SPK' ? 'SPK' : 'KTR';
            $contractNumber = sprintf('%s/BUMN/%s/%04d', $contractPrefix, now()->format('Y'), $nextSeq);

            $issueNow = (bool) ($data['issue_immediately'] ?? true);

            $po = PurchaseOrder::create([
                'po_number' => $poNumber,
                'purchase_requisition_id' => $pr->id,
                'vendor_id' => $data['vendor_id'],
                'coa_id' => $pr->coa_id,
                'budget_id' => $pr->budget_id,
                'contract_number' => $contractNumber,
                'contract_type' => $data['contract_type'],
                'contract_start_date' => $data['contract_start_date'],
                'contract_end_date' => $data['contract_end_date'],
                'delivery_date' => $data['delivery_date'],
                'delivery_location' => $data['delivery_location'],
                'payment_terms' => $data['payment_terms'],
                'sla_penalty_clause' => $data['sla_penalty_clause'] ?? 'Denda keterlambatan 1‰ (satu permil) per hari kalender, maksimal 5% dari nilai kontrak.',
                'subtotal' => $pr->subtotal,
                'ppn_amount' => $pr->ppn_amount,
                'total_amount' => $pr->total_amount,
                'status' => $issueNow ? 'ISSUED' : 'DRAFT',
                'created_by' => $request->user()->id,
                'approved_by' => $issueNow ? $request->user()->id : null,
                'issued_at' => $issueNow ? now() : null,
            ]);

            $po->update([
                'oracle_po_number' => $this->oracleErp->generateOraclePoNumber($po),
            ]);

            foreach ($pr->items as $item) {
                $po->items()->create([
                    'catalog_item_id' => $item->catalog_item_id,
                    'coa_id' => $item->coa_id,
                    'item_type' => $item->item_type,
                    'item_name' => $item->item_name,
                    'specification' => $item->specification,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                ]);
            }

            $pr->update(['status' => 'PO_CREATED']);

            return $po;
        });

        $this->audit->log(
            eventType: 'PO_AND_CONTRACT_CREATED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'PurchaseOrder',
            entityId: $po->id,
            entityNumber: $po->po_number,
            metadata: [
                'oracle_po_number' => $po->oracle_po_number,
                'contract_number' => $po->contract_number,
                'pr_number' => $pr->pr_number,
                'total_amount' => (float) $po->total_amount,
            ],
            request: $request,
        );

        return response()->json([
            'message' => "PO {$po->po_number} & Kontrak {$po->contract_number} berhasil diterbitkan.",
            'data' => $po->fresh()->load(['vendor', 'coa', 'budget', 'items', 'purchaseRequisition']),
        ], 201);
    }

    public function issue(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        if ($purchaseOrder->status !== 'DRAFT') {
            return response()->json(['message' => 'Hanya PO berstatus DRAFT yang dapat diterbitkan.'], 422);
        }

        $purchaseOrder->update([
            'status' => 'ISSUED',
            'approved_by' => $request->user()->id,
            'issued_at' => now(),
        ]);

        $this->audit->log('PO_ISSUED', 'INFO', $request->user(), 'PurchaseOrder', $purchaseOrder->id, $purchaseOrder->po_number, [], $request);

        return response()->json(['data' => $purchaseOrder->fresh()]);
    }
}
