<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequisition;
use App\Services\AuditService;
use App\Services\OracleErpAdapterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseRequisitionController extends Controller
{
    public function __construct(
        private readonly OracleErpAdapterService $oracleErp,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $prs = PurchaseRequisition::with([
            'fpbj:id,fpbj_number,title,rfq_id,preferred_vendor_id',
            'fpbj.preferredVendor:id,vendor_code,name',
            'coa',
            'budget',
            'items.coa',
            'purchaseOrder:id,purchase_requisition_id,po_number,contract_number,status',
            'creator:id,name,department',
        ])->orderByDesc('id')->get();

        return response()->json(['data' => $prs]);
    }

    public function show(PurchaseRequisition $purchaseRequisition): JsonResponse
    {
        $purchaseRequisition->load([
            'fpbj.rfq',
            'fpbj.preferredVendor',
            'coa',
            'budget',
            'items.coa',
            'purchaseOrder',
            'creator:id,name,email,department',
        ]);

        return response()->json([
            'data' => $purchaseRequisition,
            'oracle_payload' => $purchaseRequisition->oracle_payload_json
                ? json_decode($purchaseRequisition->oracle_payload_json, true)
                : null,
            'oracle_response' => $purchaseRequisition->oracle_response_json
                ? json_decode($purchaseRequisition->oracle_response_json, true)
                : null,
        ]);
    }

    public function resyncOracle(Request $request, PurchaseRequisition $purchaseRequisition): JsonResponse
    {
        $oracleResponse = $this->oracleErp->syncPurchaseRequisition($purchaseRequisition);

        $this->audit->log(
            eventType: 'ORACLE_PR_RESYNCED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'PurchaseRequisition',
            entityId: $purchaseRequisition->id,
            entityNumber: $purchaseRequisition->oracle_pr_number,
            metadata: ['pr_number' => $purchaseRequisition->pr_number],
            request: $request,
        );

        return response()->json([
            'message' => 'Sinkronisasi Purchase Requisition ke Oracle ERP berhasil diperbarui.',
            'data' => $purchaseRequisition->fresh()->load(['coa', 'budget', 'items']),
            'oracle_response' => $oracleResponse,
        ]);
    }
}
