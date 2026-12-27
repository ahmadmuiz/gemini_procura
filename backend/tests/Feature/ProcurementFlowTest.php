<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\ChartOfAccount;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProcurementSeeder::class);
    }

    public function test_complete_bumn_procurement_lifecycle_and_security_controls(): void
    {
        $requester = User::where('email', 'requester@bumn-eproc.id')->firstOrFail();
        $procurement = User::where('email', 'procurement@bumn-eproc.id')->firstOrFail();
        $approver = User::where('email', 'approver@bumn-eproc.id')->firstOrFail();
        $warehouse = User::where('email', 'warehouse@bumn-eproc.id')->firstOrFail();
        $finance = User::where('email', 'finance@bumn-eproc.id')->firstOrFail();

        $coa = ChartOfAccount::where('code', '1210402')->firstOrFail();
        $budget = Budget::where('budget_code', 'RKAP-2026-CAPEX-TI-01')->firstOrFail();
        $vendor = Vendor::where('vendor_code', 'VND-DPT-001')->firstOrFail();
        $initialCommitted = (float) $budget->committed_amount;
        $initialRealized = (float) $budget->realized_amount;

        // 0. Login + Verify OWASP HTTP Security Headers
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'procurement@bumn-eproc.id',
            'password' => 'BumnProc#2026!',
        ]);
        $loginRes->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertJsonStructure(['access_token', 'user']);

        // 1. Create RFQ with Estimasi HPS
        $rfqRes = $this->actingAs($procurement, 'sanctum')->postJson('/api/v1/rfqs', [
            'title' => 'Pengadaan Storage SAN Enterprise 2026',
            'procurement_type' => 'GOODS',
            'procurement_method' => 'SELEKSI_TERBATAS',
            'department' => 'Divisi TI & Digital',
            'hps_basis' => 'Survei Harga Pasar & E-Katalog',
            'submission_deadline' => now()->addDays(7)->toDateString(),
            'items' => [
                [
                    'item_type' => 'GOODS',
                    'item_name' => 'Enterprise All-Flash Storage Array',
                    'specification' => '100TB NVMe Dual Controller',
                    'quantity' => 2,
                    'unit' => 'Unit',
                    'hps_unit_price' => 100000000,
                ],
            ],
        ]);
        $rfqRes->assertCreated();
        $rfqId = $rfqRes->json('data.id');
        $this->assertEquals(200000000, (float) $rfqRes->json('data.hps_total'));

        // 1b. Quotation exceeding HPS is auto-rejected and cannot be awarded
        $badQuote = $this->actingAs($procurement, 'sanctum')->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'vendor_id' => $vendor->id,
            'quotation_number' => 'QUO-OVER-HPS',
            'quoted_amount' => 250000000,
            'delivery_days' => 14,
            'technical_score' => 90,
        ]);
        $badQuote->assertCreated()->assertJsonPath('data.exceeds_hps', true);
        $this->actingAs($procurement, 'sanctum')
            ->postJson("/api/v1/rfqs/{$rfqId}/award", ['quotation_id' => $badQuote->json('data.id')])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTATION_EXCEEDS_HPS');

        // 1c. Compliant Quotation <= HPS can be awarded
        $goodQuote = $this->actingAs($procurement, 'sanctum')->postJson("/api/v1/rfqs/{$rfqId}/quotations", [
            'vendor_id' => $vendor->id,
            'quotation_number' => 'QUO-COMPLIANT-01',
            'quoted_amount' => 190000000,
            'delivery_days' => 10,
            'technical_score' => 95,
        ]);
        $goodQuote->assertCreated()->assertJsonPath('data.exceeds_hps', false);

        $this->actingAs($procurement, 'sanctum')
            ->postJson("/api/v1/rfqs/{$rfqId}/award", ['quotation_id' => $goodQuote->json('data.id')])
            ->assertOk()
            ->assertJsonPath('data.status', 'AWARDED');

        // 2. Create FPBJ with COA & RKAP Budget
        $fpbjRes = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/fpbjs', [
            'rfq_id' => $rfqId,
            'title' => 'FPBJ Storage SAN Enterprise 2026',
            'procurement_type' => 'GOODS',
            'department' => 'Divisi TI & Digital',
            'cost_center' => $budget->cost_center,
            'coa_id' => $coa->id,
            'budget_id' => $budget->id,
            'preferred_vendor_id' => $vendor->id,
            'justification' => 'Ekspansi kapasitas storage core ERP BUMN.',
            'needed_by_date' => now()->addDays(20)->toDateString(),
            'items' => [
                [
                    'item_type' => 'GOODS',
                    'item_name' => 'Enterprise All-Flash Storage Array',
                    'quantity' => 2,
                    'unit' => 'Unit',
                    'unit_price' => 95000000,
                ],
            ],
        ]);
        $fpbjRes->assertCreated();
        $fpbjId = $fpbjRes->json('data.id');
        $expectedGrandTotal = round(190000000 * 1.11, 2); // 210,900,000

        // 2b. RBAC check: Requester cannot approve FPBJ
        $this->actingAs($requester, 'sanctum')
            ->postJson("/api/v1/fpbjs/{$fpbjId}/approve")
            ->assertForbidden();

        // 2c. Approver approves FPBJ -> Encumbers RKAP & Creates Oracle ERP PR
        $approveRes = $this->actingAs($approver, 'sanctum')
            ->postJson("/api/v1/fpbjs/{$fpbjId}/approve");
        $approveRes->assertOk();

        $prId = $approveRes->json('data.purchase_requisition.id');
        $oraclePrNumber = $approveRes->json('data.purchase_requisition.oracle_pr_number');
        $this->assertStringStartsWith('ORA-PR-', $oraclePrNumber);

        $budget->refresh();
        $this->assertEquals($initialCommitted + $expectedGrandTotal, (float) $budget->committed_amount);

        // 3. Convert Oracle PR -> PO & Contract
        $poRes = $this->actingAs($procurement, 'sanctum')->postJson('/api/v1/purchase-orders/from-pr', [
            'purchase_requisition_id' => $prId,
            'vendor_id' => $vendor->id,
            'contract_type' => 'LUMP_SUM',
            'contract_start_date' => now()->toDateString(),
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'delivery_date' => now()->addDays(14)->toDateString(),
            'delivery_location' => 'Data Center Jakarta',
            'payment_terms' => 'NET_30',
        ]);
        $poRes->assertCreated();
        $poId = $poRes->json('data.id');
        $poItemId = $poRes->json('data.items.0.id');

        // 4. Record Goods Receipt (GRN)
        $grRes = $this->actingAs($warehouse, 'sanctum')->postJson('/api/v1/goods-receipts', [
            'purchase_order_id' => $poId,
            'receipt_type' => 'GOODS',
            'delivery_note_number' => 'SJ/TEST/2026/001',
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'purchase_order_item_id' => $poItemId,
                    'received_qty' => 2,
                ],
            ],
        ]);
        $grRes->assertCreated()->assertJsonPath('data.inspection_status', 'PENDING_INSPECTION');
        $grId = $grRes->json('data.id');
        $grItemId = $grRes->json('data.items.0.id');

        // 4b. Invoice MUST be blocked before Check Terima Barang passes
        $this->actingAs($finance, 'sanctum')->postJson('/api/v1/invoices/from-receipt', [
            'goods_receipt_id' => $grId,
            'vendor_invoice_number' => 'INV-EARLY-01',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'pph_type' => 'PPH_22',
        ])->assertStatus(422)->assertJsonPath('code', 'RECEIPT_NOT_INSPECTED');

        // 5. Run Check Terima Barang (QC Inspection) -> Issue BAST
        $inspectRes = $this->actingAs($warehouse, 'sanctum')->postJson("/api/v1/goods-receipts/{$grId}/inspect", [
            'checklist' => [
                'specification_match' => true,
                'quantity_verified' => true,
                'physical_or_deliverable_ok' => true,
                'documentation_complete' => true,
                'function_or_uat_passed' => true,
            ],
            'inspection_notes' => 'Lolos inspeksi PPHP.',
            'items' => [
                [
                    'goods_receipt_item_id' => $grItemId,
                    'accepted_qty' => 2,
                    'rejected_qty' => 0,
                    'condition_status' => 'GOOD',
                    'inspection_remark' => 'OK',
                ],
            ],
        ]);
        $inspectRes->assertOk()->assertJsonPath('data.inspection_status', 'INSPECTION_PASSED');
        $this->assertNotNull($inspectRes->json('data.bast_number'));

        // 6. Create Invoice with Automated 3-Way Match -> Post Oracle AP -> Mark Paid
        $invRes = $this->actingAs($finance, 'sanctum')->postJson('/api/v1/invoices/from-receipt', [
            'goods_receipt_id' => $grId,
            'vendor_invoice_number' => 'INV-VND-2026-888',
            'faktur_pajak_number' => '010.004-26.99999999',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'pph_type' => 'PPH_22',
        ]);
        $invRes->assertCreated()->assertJsonPath('data.three_way_match_status', 'MATCHED');
        $invoiceId = $invRes->json('data.id');

        $postRes = $this->actingAs($finance, 'sanctum')->postJson("/api/v1/invoices/{$invoiceId}/verify-post");
        $postRes->assertOk()->assertJsonPath('data.status', 'POSTED_TO_ORACLE_AP');

        // Budget transitioned from committed to realized
        $budget->refresh();
        $this->assertEquals($initialCommitted, (float) $budget->committed_amount);
        $this->assertEquals($initialRealized + $expectedGrandTotal, (float) $budget->realized_amount);

        $this->actingAs($finance, 'sanctum')
            ->postJson("/api/v1/invoices/{$invoiceId}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'PAID');

        // 7. Verify SHA-256 Tamper-Evident Audit Chain Integrity
        $auditRes = $this->actingAs($finance, 'sanctum')->getJson('/api/v1/audit-logs');
        $auditRes->assertOk()->assertJsonPath('chain_integrity.chain_valid', true);
    }

    public function test_owasp_a07_brute_force_account_lockout(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'requester@bumn-eproc.id',
                'password' => 'WrongPassword!123',
            ])->assertStatus(401);
        }

        // 6th attempt even with correct password must be locked (HTTP 423)
        $this->postJson('/api/v1/auth/login', [
            'email' => 'requester@bumn-eproc.id',
            'password' => 'BumnProc#2026!',
        ])->assertStatus(423)->assertJsonPath('code', 'ACCOUNT_LOCKED');
    }

    public function test_segregation_of_duties_blocks_self_approval(): void
    {
        $admin = User::where('email', 'admin@bumn-eproc.id')->firstOrFail();
        $coa = ChartOfAccount::firstOrFail();
        $budget = Budget::firstOrFail();

        $fpbjRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/fpbjs', [
            'title' => 'Pengujian Self Approval SoD',
            'procurement_type' => 'SERVICE',
            'department' => 'Divisi TI',
            'cost_center' => $budget->cost_center,
            'coa_id' => $coa->id,
            'budget_id' => $budget->id,
            'justification' => 'Pengujian kontrol SoD ISO 27001.',
            'needed_by_date' => now()->addDays(10)->toDateString(),
            'items' => [
                [
                    'item_type' => 'SERVICE',
                    'item_name' => 'Jasa Pengujian',
                    'quantity' => 1,
                    'unit' => 'Paket',
                    'unit_price' => 10000000,
                ],
            ],
        ]);
        $fpbjRes->assertCreated();
        $fpbjId = $fpbjRes->json('data.id');

        // Even Admin cannot approve an FPBJ they requested themselves!
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/fpbjs/{$fpbjId}/approve")
            ->assertForbidden()
            ->assertJsonPath('code', 'SOD_VIOLATION');
    }

    public function test_all_module_endpoints_work_with_real_bearer_token(): void
    {
        // Unauthenticated API access must return 401 JSON, never 500
        $this->getJson('/api/v1/rfqs')->assertStatus(401);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@bumn-eproc.id',
            'password' => 'BumnProc#2026!',
        ])->assertOk();

        $token = $login->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $endpoints = [
            '/api/v1/auth/me',
            '/api/v1/dashboard/summary',
            '/api/v1/rfqs',
            '/api/v1/fpbjs',
            '/api/v1/purchase-requisitions',
            '/api/v1/purchase-orders',
            '/api/v1/goods-receipts',
            '/api/v1/invoices',
            '/api/v1/master/coas',
            '/api/v1/master/budgets',
            '/api/v1/master/vendors',
            '/api/v1/master/catalog-items',
            '/api/v1/audit-logs',
        ];

        foreach ($endpoints as $ep) {
            $this->withHeaders($headers)->getJson($ep)->assertOk();
        }

        // Verify 100 catalog items are seeded
        $this->withHeaders($headers)
            ->getJson('/api/v1/master/catalog-items')
            ->assertOk()
            ->assertJsonCount(100, 'data');
    }
}
