<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Fpbj;
use App\Models\PurchaseRequisition;
use App\Models\Rfq;
use App\Services\AuditService;
use App\Services\BudgetService;
use App\Services\OracleErpAdapterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FpbjController extends Controller
{
    public function __construct(
        private readonly BudgetService $budgetService,
        private readonly OracleErpAdapterService $oracleErp,
        private readonly AuditService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $fpbjs = Fpbj::with([
            'rfq:id,rfq_number,title,hps_grand_total',
            'coa',
            'budget',
            'preferredVendor:id,vendor_code,name',
            'requester:id,name,department,role',
            'approver:id,name,job_title',
            'items.coa',
            'purchaseRequisition:id,fpbj_id,pr_number,oracle_pr_number,oracle_sync_status,status',
        ])->orderByDesc('id')->get();

        return response()->json(['data' => $fpbjs]);
    }

    public function show(Fpbj $fpbj): JsonResponse
    {
        $fpbj->load([
            'rfq.quotations.vendor',
            'coa',
            'budget.coa',
            'preferredVendor',
            'requester:id,name,email,department',
            'approver:id,name,email,job_title',
            'items.coa',
            'purchaseRequisition',
        ]);

        return response()->json(['data' => $fpbj]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rfq_id' => ['nullable', 'exists:rfqs,id'],
            'title' => ['required', 'string', 'max:220'],
            'procurement_type' => ['required', 'in:GOODS,SERVICE,MIXED'],
            'department' => ['required', 'string', 'max:120'],
            'cost_center' => ['required', 'string', 'max:32'],
            'coa_id' => ['required', 'exists:chart_of_accounts,id'],
            'budget_id' => ['required', 'exists:budgets,id'],
            'preferred_vendor_id' => ['nullable', 'exists:vendors,id'],
            'justification' => ['required', 'string', 'max:2000'],
            'needed_by_date' => ['required', 'date'],
            'submit_immediately' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_item_id' => ['nullable', 'exists:catalog_items,id'],
            'items.*.coa_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'items.*.item_type' => ['required', 'in:GOODS,SERVICE'],
            'items.*.item_name' => ['required', 'string', 'max:220'],
            'items.*.specification' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:32'],
            'items.*.unit_price' => ['required', 'numeric', 'gt:0'],
        ]);

        $budget = Budget::findOrFail($data['budget_id']);

        $subtotal = 0.0;
        $preparedItems = [];
        foreach ($data['items'] as $item) {
            $lineSubtotal = round((float) $item['quantity'] * (float) $item['unit_price'], 2);
            $subtotal += $lineSubtotal;
            $preparedItems[] = [
                'catalog_item_id' => $item['catalog_item_id'] ?? null,
                'coa_id' => $item['coa_id'] ?? $data['coa_id'],
                'item_type' => $item['item_type'],
                'item_name' => $item['item_name'],
                'specification' => $item['specification'] ?? null,
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unit_price' => $item['unit_price'],
                'subtotal' => $lineSubtotal,
            ];
        }

        $ppn = round($subtotal * 0.11, 2);
        $grandTotal = round($subtotal + $ppn, 2);

        // Enforce real-time RKAP Budget check at FPBJ stage
        $this->budgetService->assertSufficientBudget($budget, $grandTotal);

        $fpbj = DB::transaction(function () use ($data, $request, $preparedItems, $subtotal, $ppn, $grandTotal) {
            $nextSeq = (Fpbj::max('id') ?? 0) + 1;
            $fpbjNumber = sprintf('FPBJ/%s/%04d', now()->format('Y'), $nextSeq);

            $fpbj = Fpbj::create([
                'fpbj_number' => $fpbjNumber,
                'rfq_id' => $data['rfq_id'] ?? null,
                'title' => $data['title'],
                'procurement_type' => $data['procurement_type'],
                'department' => $data['department'],
                'cost_center' => $data['cost_center'],
                'coa_id' => $data['coa_id'],
                'budget_id' => $data['budget_id'],
                'preferred_vendor_id' => $data['preferred_vendor_id'] ?? null,
                'justification' => $data['justification'],
                'needed_by_date' => $data['needed_by_date'],
                'estimated_subtotal' => $subtotal,
                'ppn_amount' => $ppn,
                'estimated_total' => $grandTotal,
                'status' => ($data['submit_immediately'] ?? true) ? 'SUBMITTED' : 'DRAFT',
                'requested_by' => $request->user()->id,
            ]);

            $fpbj->items()->createMany($preparedItems);

            if (! empty($data['rfq_id'])) {
                Rfq::where('id', $data['rfq_id'])->update(['status' => 'CONVERTED_TO_FPBJ']);
            }

            return $fpbj;
        });

        $this->audit->log(
            eventType: 'FPBJ_CREATED',
            severity: 'INFO',
            user: $request->user(),
            entityType: 'Fpbj',
            entityId: $fpbj->id,
            entityNumber: $fpbj->fpbj_number,
            metadata: [
                'coa_id' => $fpbj->coa_id,
                'budget_id' => $fpbj->budget_id,
                'estimated_total' => (float) $fpbj->estimated_total,
                'rfq_id' => $fpbj->rfq_id,
            ],
            request: $request,
        );

        return response()->json([
            'data' => $fpbj->load(['coa', 'budget', 'items.coa', 'preferredVendor', 'requester:id,name,department']),
        ], 201);
    }

    /**
     * Approve FPBJ -> Encumber Budget -> Auto-create Oracle ERP Purchase Requisition.
     * Enforces Segregation of Duties (SoD) and Delegation of Authority (DoA) limit.
     */
    public function approve(Request $request, Fpbj $fpbj): JsonResponse
    {
        $user = $request->user();

        if (! in_array($fpbj->status, ['DRAFT', 'SUBMITTED'], true)) {
            return response()->json([
                'message' => 'FPBJ ini tidak dalam status menunggu persetujuan (status: '.$fpbj->status.').',
            ], 422);
        }

        // ISO 27001 / BUMN GCG Segregation of Duties: Requester cannot approve their own FPBJ
        if ($fpbj->requested_by === $user->id) {
            $this->audit->log(
                eventType: 'SOD_VIOLATION_BLOCKED',
                severity: 'HIGH',
                user: $user,
                entityType: 'Fpbj',
                entityId: $fpbj->id,
                entityNumber: $fpbj->fpbj_number,
                metadata: ['reason' => 'requester_attempted_self_approval'],
                request: $request,
            );

            return response()->json([
                'message' => 'Pelanggaran Segregation of Duties (SoD): Pemohon FPBJ tidak diperkenankan menyetujui FPBJ miliknya sendiri.',
                'code' => 'SOD_VIOLATION',
            ], 403);
        }

        // Delegation of Authority (DoA) limit check
        if ($user->approval_limit > 0 && (float) $fpbj->estimated_total > (float) $user->approval_limit) {
            return response()->json([
                'message' => 'Nilai FPBJ melebihi batas kewenangan persetujuan (DoA) Anda sebesar Rp '.number_format((float) $user->approval_limit, 0, ',', '.').'.',
                'code' => 'DOA_LIMIT_EXCEEDED',
            ], 403);
        }

        $fpbj->load(['budget', 'coa', 'items']);

        $result = DB::transaction(function () use ($fpbj, $user) {
            // 1. Encumber RKAP Budget
            $this->budgetService->encumber($fpbj->budget, (float) $fpbj->estimated_total);

            // 2. Mark FPBJ as PR_CREATED
            $fpbj->update([
                'status' => 'PR_CREATED',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            // 3. Create Purchase Requisition & sync to Oracle ERP
            $nextPrSeq = (PurchaseRequisition::max('id') ?? 0) + 1;
            $prNumber = sprintf('PR/%s/%04d', now()->format('Y'), $nextPrSeq);

            $pr = PurchaseRequisition::create([
                'pr_number' => $prNumber,
                'fpbj_id' => $fpbj->id,
                'oracle_sync_status' => 'PENDING_SYNC',
                'oracle_idempotency_key' => (string) Str::uuid(),
                'coa_id' => $fpbj->coa_id,
                'budget_id' => $fpbj->budget_id,
                'department' => $fpbj->department,
                'cost_center' => $fpbj->cost_center,
                'subtotal' => $fpbj->estimated_subtotal,
                'ppn_amount' => $fpbj->ppn_amount,
                'total_amount' => $fpbj->estimated_total,
                'budget_encumbered' => true,
                'status' => 'OPEN',
                'created_by' => $user->id,
            ]);

            foreach ($fpbj->items as $item) {
                $pr->items()->create([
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

            $oracleResponse = $this->oracleErp->syncPurchaseRequisition($pr);

            return [
                'fpbj' => $fpbj->fresh()->load(['coa', 'budget', 'items', 'approver:id,name,job_title', 'purchaseRequisition']),
                'purchase_requisition' => $pr->fresh()->load(['coa', 'budget', 'items']),
                'oracle_response' => $oracleResponse,
            ];
        });

        $this->audit->log(
            eventType: 'FPBJ_APPROVED_AND_ORACLE_PR_CREATED',
            severity: 'INFO',
            user: $user,
            entityType: 'Fpbj',
            entityId: $fpbj->id,
            entityNumber: $fpbj->fpbj_number,
            metadata: [
                'pr_number' => $result['purchase_requisition']->pr_number,
                'oracle_pr_number' => $result['purchase_requisition']->oracle_pr_number,
                'encumbered_amount' => (float) $fpbj->estimated_total,
            ],
            request: $request,
        );

        return response()->json([
            'message' => 'FPBJ disetujui, anggaran RKAP telah di-encumber, dan Purchase Requisition berhasil terbentuk di Oracle ERP ('.$result['purchase_requisition']->oracle_pr_number.').',
            'data' => $result,
        ]);
    }

    public function reject(Request $request, Fpbj $fpbj): JsonResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        if (! in_array($fpbj->status, ['DRAFT', 'SUBMITTED'], true)) {
            return response()->json([
                'message' => 'FPBJ ini tidak dapat ditolak pada status saat ini.',
            ], 422);
        }

        $fpbj->update([
            'status' => 'REJECTED',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => $data['rejection_reason'],
        ]);

        $this->audit->log(
            eventType: 'FPBJ_REJECTED',
            severity: 'WARNING',
            user: $request->user(),
            entityType: 'Fpbj',
            entityId: $fpbj->id,
            entityNumber: $fpbj->fpbj_number,
            metadata: ['reason' => $data['rejection_reason']],
            request: $request,
        );

        return response()->json(['data' => $fpbj->fresh()]);
    }
}
