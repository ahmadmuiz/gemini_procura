<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Fpbj;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Rfq;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function summary(): JsonResponse
    {
        $budgets = Budget::with('coa')->where('status', 'ACTIVE')->get();
        $totalBudget = (float) $budgets->sum('total_amount');
        $totalCommitted = (float) $budgets->sum('committed_amount');
        $totalRealized = (float) $budgets->sum('realized_amount');
        $totalAvailable = max(0, $totalBudget - $totalCommitted - $totalRealized);

        $pipeline = [
            'rfq' => [
                'total' => Rfq::count(),
                'active' => Rfq::whereIn('status', ['PUBLISHED', 'EVALUATION', 'AWARDED'])->count(),
                'total_hps' => (float) Rfq::sum('hps_grand_total'),
            ],
            'fpbj' => [
                'total' => Fpbj::count(),
                'pending_approval' => Fpbj::where('status', 'SUBMITTED')->count(),
                'approved_or_pr' => Fpbj::whereIn('status', ['APPROVED', 'PR_CREATED'])->count(),
            ],
            'purchase_requisitions' => [
                'total' => PurchaseRequisition::count(),
                'oracle_synced' => PurchaseRequisition::whereIn('oracle_sync_status', ['SYNCED', 'APPROVED_IN_ORACLE'])->count(),
                'awaiting_po' => PurchaseRequisition::where('status', 'ORACLE_APPROVED')->count(),
            ],
            'purchase_orders' => [
                'total' => PurchaseOrder::count(),
                'active' => PurchaseOrder::whereIn('status', ['ISSUED', 'PARTIALLY_RECEIVED'])->count(),
                'total_contract_value' => (float) PurchaseOrder::sum('total_amount'),
            ],
            'receiving' => [
                'total' => GoodsReceipt::count(),
                'pending_inspection' => GoodsReceipt::where('inspection_status', 'PENDING_INSPECTION')->count(),
                'bast_issued' => GoodsReceipt::whereNotNull('bast_number')->count(),
            ],
            'invoices' => [
                'total' => Invoice::count(),
                'matched' => Invoice::where('three_way_match_status', 'MATCHED')->count(),
                'posted_or_paid' => Invoice::whereIn('status', ['POSTED_TO_ORACLE_AP', 'PAID'])->count(),
                'total_payable' => (float) Invoice::sum('net_payable_amount'),
            ],
        ];

        $recentAudit = AuditLog::query()
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return response()->json([
            'budget_overview' => [
                'total_budget' => $totalBudget,
                'total_committed' => $totalCommitted,
                'total_realized' => $totalRealized,
                'total_available' => $totalAvailable,
                'utilization_percent' => $totalBudget > 0
                    ? round((($totalCommitted + $totalRealized) / $totalBudget) * 100, 2)
                    : 0,
                'by_budget' => $budgets->map(fn (Budget $b) => [
                    'id' => $b->id,
                    'budget_code' => $b->budget_code,
                    'name' => $b->name,
                    'department' => $b->department,
                    'cost_center' => $b->cost_center,
                    'coa_code' => $b->coa?->code,
                    'coa_name' => $b->coa?->name,
                    'total_amount' => (float) $b->total_amount,
                    'committed_amount' => (float) $b->committed_amount,
                    'realized_amount' => (float) $b->realized_amount,
                    'available_amount' => $b->available_amount,
                    'utilization_percent' => $b->utilization_percent,
                ]),
            ],
            'pipeline' => $pipeline,
            'audit_integrity' => $this->audit->verifyChainIntegrity(),
            'recent_activities' => $recentAudit,
        ]);
    }
}
