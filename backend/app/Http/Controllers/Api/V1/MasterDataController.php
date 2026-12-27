<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\CatalogItem;
use App\Models\ChartOfAccount;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasterDataController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function coas(): JsonResponse
    {
        return response()->json([
            'data' => ChartOfAccount::query()->orderBy('code')->get(),
        ]);
    }

    public function storeCoa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:chart_of_accounts,code'],
            'name' => ['required', 'string', 'max:180'],
            'account_type' => ['required', 'in:OPEX,CAPEX'],
            'category' => ['required', 'string', 'max:64'],
            'oracle_gl_combination' => ['required', 'string', 'max:64'],
        ]);

        $coa = ChartOfAccount::create($data);

        $this->audit->log('MASTER_COA_CREATED', 'INFO', $request->user(), 'ChartOfAccount', $coa->id, $coa->code, $data, $request);

        return response()->json(['data' => $coa], 201);
    }

    public function budgets(): JsonResponse
    {
        return response()->json([
            'data' => Budget::with('coa')->orderByDesc('fiscal_year')->orderBy('budget_code')->get(),
        ]);
    }

    public function storeBudget(Request $request): JsonResponse
    {
        $data = $request->validate([
            'budget_code' => ['required', 'string', 'max:48', 'unique:budgets,budget_code'],
            'fiscal_year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'name' => ['required', 'string', 'max:200'],
            'department' => ['required', 'string', 'max:120'],
            'cost_center' => ['required', 'string', 'max:32'],
            'coa_id' => ['required', 'exists:chart_of_accounts,id'],
            'total_amount' => ['required', 'numeric', 'min:1'],
        ]);

        $budget = Budget::create($data)->load('coa');

        $this->audit->log('MASTER_BUDGET_CREATED', 'INFO', $request->user(), 'Budget', $budget->id, $budget->budget_code, $data, $request);

        return response()->json(['data' => $budget], 201);
    }

    public function vendors(): JsonResponse
    {
        return response()->json([
            'data' => Vendor::query()->orderBy('name')->get(),
        ]);
    }

    public function storeVendor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vendor_code' => ['required', 'string', 'max:40', 'unique:vendors,vendor_code'],
            'name' => ['required', 'string', 'max:200'],
            'npwp' => ['nullable', 'string', 'max:32'],
            'nib' => ['nullable', 'string', 'max:32'],
            'category' => ['required', 'in:GOODS,SERVICE,BOTH'],
            'qualification' => ['required', 'in:BESAR,MENENGAH,KECIL'],
            'email' => ['required', 'email:rfc', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_account_name' => ['nullable', 'string', 'max:160'],
        ]);

        $data['oracle_vendor_id'] = 'ORA-VND-'.strtoupper(substr(md5($data['vendor_code']), 0, 6));
        $vendor = Vendor::create($data);

        $this->audit->log('MASTER_VENDOR_CREATED', 'INFO', $request->user(), 'Vendor', $vendor->id, $vendor->vendor_code, ['name' => $vendor->name], $request);

        return response()->json(['data' => $vendor], 201);
    }

    public function catalogItems(): JsonResponse
    {
        return response()->json([
            'data' => CatalogItem::with('defaultCoa')->orderBy('sku')->get(),
        ]);
    }

    public function storeCatalogItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:48', 'unique:catalog_items,sku'],
            'name' => ['required', 'string', 'max:200'],
            'item_type' => ['required', 'in:GOODS,SERVICE'],
            'category' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:32'],
            'reference_price' => ['required', 'numeric', 'min:0'],
            'default_coa_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'specification' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = CatalogItem::create($data)->load('defaultCoa');

        $this->audit->log('MASTER_ITEM_CREATED', 'INFO', $request->user(), 'CatalogItem', $item->id, $item->sku, ['name' => $item->name], $request);

        return response()->json(['data' => $item], 201);
    }

    public function users(): JsonResponse
    {
        return response()->json([
            'data' => User::query()
                ->select(['id', 'nip', 'name', 'email', 'role', 'department', 'job_title', 'approval_limit', 'is_active', 'last_login_at'])
                ->orderBy('role')
                ->orderBy('name')
                ->get(),
        ]);
    }
}
