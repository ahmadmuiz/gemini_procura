<?php

namespace Database\Seeders;

use App\Models\Budget;
use App\Models\CatalogItem;
use App\Models\ChartOfAccount;
use App\Models\Fpbj;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Rfq;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditService;
use App\Services\OracleErpAdapterService;
use App\Services\ThreeWayMatchService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProcurementSeeder extends Seeder
{
    public function run(): void
    {
        $audit = app(AuditService::class);
        $oracle = app(OracleErpAdapterService::class);
        $matcher = app(ThreeWayMatchService::class);

        // 1. Seed ISO/OWASP-compliant RBAC Users (Dev/Demo Seed Password: BumnProc#2026!)
        $seedPassword = env('SEED_DEFAULT_PASSWORD', 'BumnProc#2026!');

        $usersData = [
            [
                'nip' => '19850101001',
                'name' => 'Hendra Wijaya',
                'email' => 'admin@bumn-eproc.id',
                'role' => User::ROLE_ADMIN,
                'department' => 'Divisi TI & Keamanan Informasi',
                'job_title' => 'System & Security Administrator',
                'approval_limit' => 10000000000,
            ],
            [
                'nip' => '19900412002',
                'name' => 'Rina Kusuma',
                'email' => 'requester@bumn-eproc.id',
                'role' => User::ROLE_REQUESTER,
                'department' => 'Divisi TI & Digital',
                'job_title' => 'Kepala Seksi Infrastruktur TI',
                'approval_limit' => 0,
            ],
            [
                'nip' => '19880723003',
                'name' => 'Budi Santoso',
                'email' => 'procurement@bumn-eproc.id',
                'role' => User::ROLE_PROCUREMENT,
                'department' => 'Divisi Pengadaan Korporat',
                'job_title' => 'Senior Officer Pengadaan',
                'approval_limit' => 0,
            ],
            [
                'nip' => '19790315004',
                'name' => 'Darmawan Pratama',
                'email' => 'approver@bumn-eproc.id',
                'role' => User::ROLE_APPROVER,
                'department' => 'Direktorat Operasi & Pengadaan',
                'job_title' => 'VP Pengadaan & Logistik',
                'approval_limit' => 5000000000,
            ],
            [
                'nip' => '19911108005',
                'name' => 'Agus Setiawan',
                'email' => 'warehouse@bumn-eproc.id',
                'role' => User::ROLE_WAREHOUSE,
                'department' => 'Divisi Umum & Logistik',
                'job_title' => 'Ketua Tim Pemeriksa (PPHP) & Gudang',
                'approval_limit' => 0,
            ],
            [
                'nip' => '19870619006',
                'name' => 'Siti Rahmawati',
                'email' => 'finance@bumn-eproc.id',
                'role' => User::ROLE_FINANCE,
                'department' => 'Divisi Keuangan & Akuntansi',
                'job_title' => 'Manager Accounts Payable & Treasury',
                'approval_limit' => 5000000000,
            ],
        ];

        $users = [];
        foreach ($usersData as $u) {
            $users[$u['role']] = User::create([
                ...$u,
                'password' => Hash::make($seedPassword),
                'email_verified_at' => now(),
                'password_changed_at' => now(),
                'is_active' => true,
            ]);
        }

        // 2. Seed Chart of Accounts (COA) mapped to Oracle GL
        $coasData = [
            [
                'code' => '1210402',
                'name' => 'Aset Tetap - Perangkat Server & Infrastruktur TI',
                'account_type' => 'CAPEX',
                'category' => 'ASET_TETAP',
                'oracle_gl_combination' => '01.410.1210402.0000.000',
            ],
            [
                'code' => '1210405',
                'name' => 'Aset Tetap - Perangkat Kerja & Laptop Enterprise',
                'account_type' => 'CAPEX',
                'category' => 'ASET_TETAP',
                'oracle_gl_combination' => '01.410.1210405.0000.000',
            ],
            [
                'code' => '5110201',
                'name' => 'Beban Jasa Profesional, Audit & Keamanan Siber',
                'account_type' => 'OPEX',
                'category' => 'BEBAN_JASA_PROFESIONAL',
                'oracle_gl_combination' => '01.410.5110201.0000.000',
            ],
            [
                'code' => '5120304',
                'name' => 'Beban Pemeliharaan Fasilitas & Data Center',
                'account_type' => 'OPEX',
                'category' => 'BEBAN_PEMELIHARAAN',
                'oracle_gl_combination' => '01.320.5120304.0000.000',
            ],
            [
                'code' => '5130101',
                'name' => 'Beban Lisensi Perangkat Lunak & Cloud Enterprise',
                'account_type' => 'OPEX',
                'category' => 'BEBAN_OPERASIONAL',
                'oracle_gl_combination' => '01.410.5130101.0000.000',
            ],
            [
                'code' => '5140202',
                'name' => 'Beban Perlengkapan Kantor & Logistik Operasional',
                'account_type' => 'OPEX',
                'category' => 'PERSEDIAAN',
                'oracle_gl_combination' => '01.210.5140202.0000.000',
            ],
        ];

        $coas = [];
        foreach ($coasData as $c) {
            $coas[$c['code']] = ChartOfAccount::create($c);
        }

        // 3. Seed RKAP Budgets 2026
        $budgetsData = [
            [
                'budget_code' => 'RKAP-2026-CAPEX-TI-01',
                'fiscal_year' => 2026,
                'name' => 'Modernisasi Data Center & Infrastruktur Core TI',
                'department' => 'Divisi TI & Digital',
                'cost_center' => 'CC-4100',
                'coa_id' => $coas['1210402']->id,
                'total_amount' => 2500000000,
            ],
            [
                'budget_code' => 'RKAP-2026-CAPEX-TI-02',
                'fiscal_year' => 2026,
                'name' => 'Peremajaan Perangkat Kerja Pegawai & Endpoint',
                'department' => 'Divisi TI & Digital',
                'cost_center' => 'CC-4110',
                'coa_id' => $coas['1210405']->id,
                'total_amount' => 1200000000,
            ],
            [
                'budget_code' => 'RKAP-2026-OPEX-SEC-01',
                'fiscal_year' => 2026,
                'name' => 'Program Kepatuhan ISO 27001, OWASP & Cyber Security',
                'department' => 'Divisi TI & Keamanan Informasi',
                'cost_center' => 'CC-4120',
                'coa_id' => $coas['5110201']->id,
                'total_amount' => 850000000,
            ],
            [
                'budget_code' => 'RKAP-2026-OPEX-UMUM-01',
                'fiscal_year' => 2026,
                'name' => 'Pemeliharaan Gedung, HVAC & Utilitas Data Center',
                'department' => 'Divisi Umum & Logistik',
                'cost_center' => 'CC-3200',
                'coa_id' => $coas['5120304']->id,
                'total_amount' => 950000000,
            ],
            [
                'budget_code' => 'RKAP-2026-OPEX-SW-01',
                'fiscal_year' => 2026,
                'name' => 'Langganan Lisensi ERP, Keamanan & Produktivitas',
                'department' => 'Divisi TI & Digital',
                'cost_center' => 'CC-4105',
                'coa_id' => $coas['5130101']->id,
                'total_amount' => 1500000000,
            ],
        ];

        $budgets = [];
        foreach ($budgetsData as $b) {
            $budgets[$b['budget_code']] = Budget::create($b);
        }

        // 4. Seed DPT Vendors
        $vendorsData = [
            [
                'vendor_code' => 'VND-DPT-001',
                'name' => 'PT Nusantara Teknologi Infrastruktur Tbk',
                'npwp' => '01.234.567.8-091.000',
                'nib' => '8120119283741',
                'category' => 'BOTH',
                'qualification' => 'BESAR',
                'email' => 'tender@nusantaratek.co.id',
                'phone' => '021-5209100',
                'address' => 'Menara Sudirman Lt. 18, Jakarta Selatan',
                'bank_name' => 'Bank Mandiri',
                'bank_account_number' => '124-00-0988712-3',
                'bank_account_name' => 'PT Nusantara Teknologi Infrastruktur Tbk',
                'oracle_vendor_id' => 'ORA-SUP-10001',
                'rating' => 4.85,
            ],
            [
                'vendor_code' => 'VND-DPT-002',
                'name' => 'PT Siber Guard Indonesia',
                'npwp' => '02.881.442.1-012.000',
                'nib' => '9120203948512',
                'category' => 'SERVICE',
                'qualification' => 'MENENGAH',
                'email' => 'compliance@siberguard.id',
                'phone' => '021-29408821',
                'address' => 'Cyber 2 Tower Lt. 12, Kuningan, Jakarta',
                'bank_name' => 'Bank BNI',
                'bank_account_number' => '039-882-1190',
                'bank_account_name' => 'PT Siber Guard Indonesia',
                'oracle_vendor_id' => 'ORA-SUP-10002',
                'rating' => 4.75,
            ],
            [
                'vendor_code' => 'VND-DPT-003',
                'name' => 'PT Mitra Solusi Komputasi',
                'npwp' => '03.412.901.5-073.000',
                'nib' => '9120309981234',
                'category' => 'GOODS',
                'qualification' => 'BESAR',
                'email' => 'sales.gov@mitrakomputasi.co.id',
                'phone' => '021-6012345',
                'address' => 'Jl. MH Thamrin No. 45, Jakarta Pusat',
                'bank_name' => 'Bank BRI',
                'bank_account_number' => '0206-01-004512-30-9',
                'bank_account_name' => 'PT Mitra Solusi Komputasi',
                'oracle_vendor_id' => 'ORA-SUP-10003',
                'rating' => 4.65,
            ],
            [
                'vendor_code' => 'VND-DPT-004',
                'name' => 'PT Karya Mekanikal & Fasilitas Persada',
                'npwp' => '01.992.310.4-054.000',
                'nib' => '8120554321987',
                'category' => 'SERVICE',
                'qualification' => 'MENENGAH',
                'email' => 'proyek@karyamekanikal.co.id',
                'phone' => '021-78841200',
                'address' => 'Jl. TB Simatupang Kav. 22, Jakarta Selatan',
                'bank_name' => 'Bank Mandiri',
                'bank_account_number' => '127-00-0445198-1',
                'bank_account_name' => 'PT Karya Mekanikal & Fasilitas Persada',
                'oracle_vendor_id' => 'ORA-SUP-10004',
                'rating' => 4.55,
            ],
            [
                'vendor_code' => 'VND-DPT-005',
                'name' => 'PT Global Sistem Integrasi Nusantara',
                'npwp' => '02.115.783.9-062.000',
                'nib' => '9120887654321',
                'category' => 'BOTH',
                'qualification' => 'BESAR',
                'email' => 'bumn.desk@gsin.co.id',
                'phone' => '021-57903311',
                'address' => 'Pacific Century Place Lt. 21, SCBD, Jakarta',
                'bank_name' => 'Bank Mandiri',
                'bank_account_number' => '102-00-0778921-5',
                'bank_account_name' => 'PT Global Sistem Integrasi Nusantara',
                'oracle_vendor_id' => 'ORA-SUP-10005',
                'rating' => 4.70,
            ],
        ];

        $vendors = [];
        foreach ($vendorsData as $v) {
            $vendors[$v['vendor_code']] = Vendor::create($v);
        }

        // 5. Seed Catalog Items (Goods & Services)
        $catalogData = [
            [
                'sku' => 'BRG-SRV-001',
                'name' => 'Enterprise Rack Server 2U Dual Xeon (64 Core, 256GB RAM)',
                'item_type' => 'GOODS',
                'category' => 'Infrastruktur TI',
                'unit' => 'Unit',
                'reference_price' => 145000000,
                'default_coa_id' => $coas['1210402']->id,
                'specification' => '2U Rackmount, Dual Intel Xeon Gold, 256GB DDR5 ECC, 4x 3.84TB NVMe, Dual PSU, 3Yr NBD Warranty',
            ],
            [
                'sku' => 'BRG-NET-002',
                'name' => 'Data Center Core Switch 48-Port 25G/100G SFP28',
                'item_type' => 'GOODS',
                'category' => 'Jaringan & Keamanan',
                'unit' => 'Unit',
                'reference_price' => 95000000,
                'default_coa_id' => $coas['1210402']->id,
                'specification' => 'L3 Managed Core Switch, 48x25G SFP28 + 8x100G QSFP28, Redundant Power & Fan',
            ],
            [
                'sku' => 'BRG-LPT-003',
                'name' => 'Laptop Enterprise Business Class 14" (Core Ultra 7, 32GB, 1TB)',
                'item_type' => 'GOODS',
                'category' => 'Perangkat Kerja',
                'unit' => 'Unit',
                'reference_price' => 21500000,
                'default_coa_id' => $coas['1210405']->id,
                'specification' => 'Intel Core Ultra 7 vPro, 32GB RAM, 1TB NVMe, TPM 2.0, Windows 11 Pro, Garansi 3 Tahun Onsite',
            ],
            [
                'sku' => 'JSA-SEC-001',
                'name' => 'Jasa Penetration Testing (VAPT) & Audit Kepatuhan OWASP ASVS L2',
                'item_type' => 'SERVICE',
                'category' => 'Keamanan Informasi',
                'unit' => 'Paket',
                'reference_price' => 185000000,
                'default_coa_id' => $coas['5110201']->id,
                'specification' => 'Grey-box & Black-box VAPT Aplikasi Web & API, Retest 2x, Laporan Eksekutif & Teknis Standar OWASP',
            ],
            [
                'sku' => 'JSA-ISO-002',
                'name' => 'Jasa Pendampingan Surveillance Audit ISO/IEC 27001:2022',
                'item_type' => 'SERVICE',
                'category' => 'Keamanan Informasi',
                'unit' => 'Paket',
                'reference_price' => 120000000,
                'default_coa_id' => $coas['5110201']->id,
                'specification' => 'Gap Analysis, Risk Assessment, Review SoA, Internal Audit & Pendampingan Badan Sertifikasi',
            ],
            [
                'sku' => 'JSA-MNT-003',
                'name' => 'Jasa Preventive Maintenance Precision AC & UPS Data Center (12 Bulan)',
                'item_type' => 'SERVICE',
                'category' => 'Fasilitas & Utilitas',
                'unit' => 'Bulan',
                'reference_price' => 28000000,
                'default_coa_id' => $coas['5120304']->id,
                'specification' => 'Kunjungan bulanan berkala, SLA response time 4 jam 24/7, laporan termografi & beban daya',
            ],
            [
                'sku' => 'BRG-LIC-004',
                'name' => 'Lisensi Endpoint Detection & Response (EDR) Enterprise - 1 Tahun',
                'item_type' => 'SERVICE',
                'category' => 'Keamanan Informasi',
                'unit' => 'Lisensi',
                'reference_price' => 1250000,
                'default_coa_id' => $coas['5130101']->id,
                'specification' => 'Cloud-managed EDR + Threat Hunting 24/7 + SIEM Integration Connector',
            ],
        ];

        $catalog = [];
        foreach ($catalogData as $item) {
            $catalog[$item['sku']] = CatalogItem::create($item);
        }

        // =========================================================================
        // SCENARIO 1 (GOODS): Complete End-to-End RFQ -> FPBJ -> Oracle PR -> PO/Contract -> GRN + BAST -> Invoice PAID
        // =========================================================================
        $rfq1 = Rfq::create([
            'rfq_number' => 'RFQ/2026/0001',
            'title' => 'Pengadaan Server Blade & Core Switch Modernisasi Data Center',
            'procurement_type' => 'GOODS',
            'procurement_method' => 'SELEKSI_TERBATAS',
            'department' => 'Divisi TI & Digital',
            'description' => 'Pengadaan perangkat server dan core switch untuk mendukung ketersediaan tinggi (HA) sistem ERP dan portal layanan BUMN.',
            'hps_total' => 480000000,
            'hps_ppn' => 52800000,
            'hps_grand_total' => 532800000,
            'hps_basis' => 'Survei Harga Pasar 3 Prinsipal & E-Katalog LKPP 2026',
            'submission_deadline' => now()->subDays(25)->toDateString(),
            'status' => 'CONVERTED_TO_FPBJ',
            'selected_vendor_id' => $vendors['VND-DPT-001']->id,
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
        ]);

        $rfq1->items()->createMany([
            [
                'catalog_item_id' => $catalog['BRG-SRV-001']->id,
                'item_type' => 'GOODS',
                'item_name' => $catalog['BRG-SRV-001']->name,
                'specification' => $catalog['BRG-SRV-001']->specification,
                'quantity' => 2,
                'unit' => 'Unit',
                'hps_unit_price' => 145000000,
                'hps_subtotal' => 290000000,
            ],
            [
                'catalog_item_id' => $catalog['BRG-NET-002']->id,
                'item_type' => 'GOODS',
                'item_name' => $catalog['BRG-NET-002']->name,
                'specification' => $catalog['BRG-NET-002']->specification,
                'quantity' => 2,
                'unit' => 'Unit',
                'hps_unit_price' => 95000000,
                'hps_subtotal' => 190000000,
            ],
        ]);

        $q1Win = $rfq1->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-001']->id,
            'quotation_number' => 'QUO/NTI/2026/088',
            'quoted_amount' => 460000000,
            'quoted_ppn' => 50600000,
            'quoted_grand_total' => 510600000,
            'delivery_days' => 14,
            'validity_days' => 45,
            'technical_score' => 94.50,
            'commercial_score' => 92.00,
            'exceeds_hps' => false,
            'notes' => 'Garansi resmi prinsipal 3 tahun NBD + instalasi rack.',
            'status' => 'WINNER',
            'submitted_at' => now()->subDays(26),
        ]);

        $rfq1->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-003']->id,
            'quotation_number' => 'QUO/MSK/2026/114',
            'quoted_amount' => 492000000,
            'quoted_ppn' => 54120000,
            'quoted_grand_total' => 546120000,
            'delivery_days' => 21,
            'validity_days' => 30,
            'technical_score' => 88.00,
            'commercial_score' => 50.00,
            'exceeds_hps' => true,
            'notes' => 'Penawaran melebihi pagu HPS.',
            'status' => 'REJECTED',
            'submitted_at' => now()->subDays(26),
        ]);

        $rfq1->update(['selected_quotation_id' => $q1Win->id]);

        $fpbj1 = Fpbj::create([
            'fpbj_number' => 'FPBJ/2026/0001',
            'rfq_id' => $rfq1->id,
            'title' => 'Pengadaan Server Blade & Core Switch Modernisasi Data Center',
            'procurement_type' => 'GOODS',
            'department' => 'Divisi TI & Digital',
            'cost_center' => 'CC-4100',
            'coa_id' => $coas['1210402']->id,
            'budget_id' => $budgets['RKAP-2026-CAPEX-TI-01']->id,
            'preferred_vendor_id' => $vendors['VND-DPT-001']->id,
            'justification' => 'Penggantian perangkat End-of-Support sesuai roadmap TI 2026 dan pemenuhan SLA sistem kritikal 99.95%.',
            'needed_by_date' => now()->subDays(5)->toDateString(),
            'estimated_subtotal' => 460000000,
            'ppn_amount' => 50600000,
            'estimated_total' => 510600000,
            'status' => 'PR_CREATED',
            'requested_by' => $users[User::ROLE_REQUESTER]->id,
            'approved_by' => $users[User::ROLE_APPROVER]->id,
            'approved_at' => now()->subDays(20),
        ]);

        $fpbj1->items()->createMany([
            [
                'catalog_item_id' => $catalog['BRG-SRV-001']->id,
                'coa_id' => $coas['1210402']->id,
                'item_type' => 'GOODS',
                'item_name' => $catalog['BRG-SRV-001']->name,
                'specification' => $catalog['BRG-SRV-001']->specification,
                'quantity' => 2,
                'unit' => 'Unit',
                'unit_price' => 140000000,
                'subtotal' => 280000000,
            ],
            [
                'catalog_item_id' => $catalog['BRG-NET-002']->id,
                'coa_id' => $coas['1210402']->id,
                'item_type' => 'GOODS',
                'item_name' => $catalog['BRG-NET-002']->name,
                'specification' => $catalog['BRG-NET-002']->specification,
                'quantity' => 2,
                'unit' => 'Unit',
                'unit_price' => 90000000,
                'subtotal' => 180000000,
            ],
        ]);

        $pr1 = PurchaseRequisition::create([
            'pr_number' => 'PR/2026/0001',
            'fpbj_id' => $fpbj1->id,
            'oracle_idempotency_key' => (string) Str::uuid(),
            'coa_id' => $fpbj1->coa_id,
            'budget_id' => $fpbj1->budget_id,
            'department' => $fpbj1->department,
            'cost_center' => $fpbj1->cost_center,
            'subtotal' => 460000000,
            'ppn_amount' => 50600000,
            'total_amount' => 510600000,
            'budget_encumbered' => true,
            'status' => 'PO_CREATED',
            'created_by' => $users[User::ROLE_APPROVER]->id,
        ]);

        foreach ($fpbj1->items as $it) {
            $pr1->items()->create([
                'catalog_item_id' => $it->catalog_item_id,
                'coa_id' => $it->coa_id,
                'item_type' => $it->item_type,
                'item_name' => $it->item_name,
                'specification' => $it->specification,
                'quantity' => $it->quantity,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
            ]);
        }
        $oracle->syncPurchaseRequisition($pr1);
        $pr1->update(['status' => 'PO_CREATED']);

        $po1 = PurchaseOrder::create([
            'po_number' => 'PO/2026/0001',
            'oracle_po_number' => 'ORA-PO-2026-50001',
            'purchase_requisition_id' => $pr1->id,
            'vendor_id' => $vendors['VND-DPT-001']->id,
            'coa_id' => $pr1->coa_id,
            'budget_id' => $pr1->budget_id,
            'contract_number' => 'KTR/BUMN/2026/0001',
            'contract_type' => 'LUMP_SUM',
            'contract_start_date' => now()->subDays(18)->toDateString(),
            'contract_end_date' => now()->addMonths(12)->toDateString(),
            'delivery_date' => now()->subDays(6)->toDateString(),
            'delivery_location' => 'Data Center Utama - Gedung BUMN Tower Jakarta',
            'payment_terms' => 'NET_30',
            'sla_penalty_clause' => 'Denda keterlambatan 1‰ per hari kalender, maksimal 5% dari nilai kontrak.',
            'subtotal' => 460000000,
            'ppn_amount' => 50600000,
            'total_amount' => 510600000,
            'status' => 'CLOSED',
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
            'approved_by' => $users[User::ROLE_APPROVER]->id,
            'issued_at' => now()->subDays(18),
        ]);

        $po1Items = [];
        foreach ($pr1->items as $it) {
            $po1Items[] = $po1->items()->create([
                'catalog_item_id' => $it->catalog_item_id,
                'coa_id' => $it->coa_id,
                'item_type' => $it->item_type,
                'item_name' => $it->item_name,
                'specification' => $it->specification,
                'quantity' => $it->quantity,
                'received_quantity' => $it->quantity,
                'accepted_quantity' => $it->quantity,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
            ]);
        }

        $gr1 = GoodsReceipt::create([
            'receipt_number' => 'GRN/2026/0001',
            'bast_number' => 'BAST/2026/0001',
            'receipt_type' => 'GOODS',
            'purchase_order_id' => $po1->id,
            'vendor_id' => $po1->vendor_id,
            'delivery_note_number' => 'SJ/NTI/2026/0419',
            'received_date' => now()->subDays(7)->toDateString(),
            'received_by' => $users[User::ROLE_WAREHOUSE]->id,
            'inspection_status' => 'INSPECTION_PASSED',
            'inspected_by' => $users[User::ROLE_APPROVER]->id,
            'inspected_at' => now()->subDays(6),
            'inspection_checklist_json' => json_encode([
                'specification_match' => true,
                'quantity_verified' => true,
                'physical_or_deliverable_ok' => true,
                'documentation_complete' => true,
                'function_or_uat_passed' => true,
            ]),
            'inspection_notes' => 'Seluruh unit server & core switch lolos uji nyala, burn-in test, dan serial number terverifikasi sesuai garansi prinsipal.',
            'accepted_total_amount' => 510600000,
            'oracle_receipt_number' => 'ORA-RCV-2026-70001',
        ]);

        foreach ($po1Items as $pi) {
            $gr1->items()->create([
                'purchase_order_item_id' => $pi->id,
                'item_type' => $pi->item_type,
                'item_name' => $pi->item_name,
                'unit' => $pi->unit,
                'ordered_qty' => $pi->quantity,
                'received_qty' => $pi->quantity,
                'accepted_qty' => $pi->quantity,
                'rejected_qty' => 0,
                'unit_price' => $pi->unit_price,
                'condition_status' => 'GOOD',
                'inspection_remark' => 'Lolos inspeksi PPHP 100%',
            ]);
        }

        $match1 = $matcher->evaluate($po1, $gr1, collect($po1Items)->map(fn ($pi) => [
            'purchase_order_item_id' => $pi->id,
            'billed_qty' => (float) $pi->quantity,
            'unit_price' => (float) $pi->unit_price,
        ])->all());

        $inv1 = Invoice::create([
            'invoice_number' => 'INV/2026/0001',
            'vendor_invoice_number' => 'INV-NTI-2026-0991',
            'faktur_pajak_number' => '010.004-26.88192011',
            'purchase_order_id' => $po1->id,
            'goods_receipt_id' => $gr1->id,
            'vendor_id' => $po1->vendor_id,
            'coa_id' => $po1->coa_id,
            'budget_id' => $po1->budget_id,
            'invoice_date' => now()->subDays(5)->toDateString(),
            'due_date' => now()->addDays(25)->toDateString(),
            'subtotal' => 460000000,
            'ppn_rate' => 11.00,
            'ppn_amount' => 50600000,
            'pph_type' => 'PPH_22',
            'pph_rate' => 1.50,
            'pph_amount' => 6900000,
            'net_payable_amount' => 503700000,
            'three_way_match_status' => $match1['status'],
            'three_way_match_details_json' => json_encode($match1, JSON_PRETTY_PRINT),
            'status' => 'PAID',
            'oracle_ap_invoice_id' => 'ORA-AP-2026-90001',
            'created_by' => $users[User::ROLE_FINANCE]->id,
            'verified_by' => $users[User::ROLE_FINANCE]->id,
            'verified_at' => now()->subDays(4),
            'paid_at' => now()->subDays(2),
            'notes' => '3-Way Match 100% sesuai, diposting ke Oracle AP dan dibayar via Bank Mandiri.',
        ]);

        foreach ($po1Items as $pi) {
            $inv1->items()->create([
                'purchase_order_item_id' => $pi->id,
                'coa_id' => $pi->coa_id,
                'item_name' => $pi->item_name,
                'unit' => $pi->unit,
                'billed_qty' => $pi->quantity,
                'unit_price' => $pi->unit_price,
                'subtotal' => $pi->subtotal,
            ]);
        }

        // Reflect Scenario 1 realization in RKAP Budget
        $budgets['RKAP-2026-CAPEX-TI-01']->update(['realized_amount' => 510600000]);

        // =========================================================================
        // SCENARIO 2 (SERVICE): PO Issued -> Service Receipt (BAPP) PENDING CHECK TERIMA / QC INSPECTION
        // =========================================================================
        $rfq2 = Rfq::create([
            'rfq_number' => 'RFQ/2026/0002',
            'title' => 'Pengadaan Jasa VAPT OWASP ASVS & Surveillance Audit ISO 27001',
            'procurement_type' => 'SERVICE',
            'procurement_method' => 'SELEKSI_TERBATAS',
            'department' => 'Divisi TI & Keamanan Informasi',
            'description' => 'Pengujian penetrasi aplikasi inti BUMN mengacu standar OWASP ASVS Level 2 serta pendampingan surveillance audit ISO/IEC 27001:2022.',
            'hps_total' => 305000000,
            'hps_ppn' => 33550000,
            'hps_grand_total' => 338550000,
            'hps_basis' => 'Standar Billing Rate Konsultan Keamanan Siber BUMN 2026',
            'submission_deadline' => now()->subDays(12)->toDateString(),
            'status' => 'CONVERTED_TO_FPBJ',
            'selected_vendor_id' => $vendors['VND-DPT-002']->id,
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
        ]);

        $rfq2->items()->createMany([
            [
                'catalog_item_id' => $catalog['JSA-SEC-001']->id,
                'item_type' => 'SERVICE',
                'item_name' => $catalog['JSA-SEC-001']->name,
                'specification' => $catalog['JSA-SEC-001']->specification,
                'quantity' => 1,
                'unit' => 'Paket',
                'hps_unit_price' => 185000000,
                'hps_subtotal' => 185000000,
            ],
            [
                'catalog_item_id' => $catalog['JSA-ISO-002']->id,
                'item_type' => 'SERVICE',
                'item_name' => $catalog['JSA-ISO-002']->name,
                'specification' => $catalog['JSA-ISO-002']->specification,
                'quantity' => 1,
                'unit' => 'Paket',
                'hps_unit_price' => 120000000,
                'hps_subtotal' => 120000000,
            ],
        ]);

        $q2Win = $rfq2->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-002']->id,
            'quotation_number' => 'QUO/SGI/2026/051',
            'quoted_amount' => 290000000,
            'quoted_ppn' => 31900000,
            'quoted_grand_total' => 321900000,
            'delivery_days' => 30,
            'validity_days' => 45,
            'technical_score' => 96.00,
            'commercial_score' => 94.00,
            'exceeds_hps' => false,
            'notes' => 'Tim bersertifikat OSCP, CISSP, dan ISO 27001 Lead Auditor.',
            'status' => 'WINNER',
            'submitted_at' => now()->subDays(13),
        ]);
        $rfq2->update(['selected_quotation_id' => $q2Win->id]);

        $fpbj2 = Fpbj::create([
            'fpbj_number' => 'FPBJ/2026/0002',
            'rfq_id' => $rfq2->id,
            'title' => 'Jasa VAPT OWASP ASVS & Surveillance Audit ISO 27001',
            'procurement_type' => 'SERVICE',
            'department' => 'Divisi TI & Keamanan Informasi',
            'cost_center' => 'CC-4120',
            'coa_id' => $coas['5110201']->id,
            'budget_id' => $budgets['RKAP-2026-OPEX-SEC-01']->id,
            'preferred_vendor_id' => $vendors['VND-DPT-002']->id,
            'justification' => 'Kewajiban audit tahunan regulasi Kementerian BUMN & pemenuhan standar keamanan informasi.',
            'needed_by_date' => now()->addDays(15)->toDateString(),
            'estimated_subtotal' => 290000000,
            'ppn_amount' => 31900000,
            'estimated_total' => 321900000,
            'status' => 'PR_CREATED',
            'requested_by' => $users[User::ROLE_REQUESTER]->id,
            'approved_by' => $users[User::ROLE_APPROVER]->id,
            'approved_at' => now()->subDays(10),
        ]);

        $fpbj2->items()->createMany([
            [
                'catalog_item_id' => $catalog['JSA-SEC-001']->id,
                'coa_id' => $coas['5110201']->id,
                'item_type' => 'SERVICE',
                'item_name' => $catalog['JSA-SEC-001']->name,
                'specification' => $catalog['JSA-SEC-001']->specification,
                'quantity' => 1,
                'unit' => 'Paket',
                'unit_price' => 175000000,
                'subtotal' => 175000000,
            ],
            [
                'catalog_item_id' => $catalog['JSA-ISO-002']->id,
                'coa_id' => $coas['5110201']->id,
                'item_type' => 'SERVICE',
                'item_name' => $catalog['JSA-ISO-002']->name,
                'specification' => $catalog['JSA-ISO-002']->specification,
                'quantity' => 1,
                'unit' => 'Paket',
                'unit_price' => 115000000,
                'subtotal' => 115000000,
            ],
        ]);

        $pr2 = PurchaseRequisition::create([
            'pr_number' => 'PR/2026/0002',
            'fpbj_id' => $fpbj2->id,
            'oracle_idempotency_key' => (string) Str::uuid(),
            'coa_id' => $fpbj2->coa_id,
            'budget_id' => $fpbj2->budget_id,
            'department' => $fpbj2->department,
            'cost_center' => $fpbj2->cost_center,
            'subtotal' => 290000000,
            'ppn_amount' => 31900000,
            'total_amount' => 321900000,
            'budget_encumbered' => true,
            'status' => 'PO_CREATED',
            'created_by' => $users[User::ROLE_APPROVER]->id,
        ]);

        foreach ($fpbj2->items as $it) {
            $pr2->items()->create([
                'catalog_item_id' => $it->catalog_item_id,
                'coa_id' => $it->coa_id,
                'item_type' => $it->item_type,
                'item_name' => $it->item_name,
                'specification' => $it->specification,
                'quantity' => $it->quantity,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
            ]);
        }
        $oracle->syncPurchaseRequisition($pr2);
        $pr2->update(['status' => 'PO_CREATED']);

        $budgets['RKAP-2026-OPEX-SEC-01']->update(['committed_amount' => 321900000]);

        $po2 = PurchaseOrder::create([
            'po_number' => 'PO/2026/0002',
            'oracle_po_number' => 'ORA-PO-2026-50002',
            'purchase_requisition_id' => $pr2->id,
            'vendor_id' => $vendors['VND-DPT-002']->id,
            'coa_id' => $pr2->coa_id,
            'budget_id' => $pr2->budget_id,
            'contract_number' => 'SPK/BUMN/2026/0002',
            'contract_type' => 'SPK',
            'contract_start_date' => now()->subDays(9)->toDateString(),
            'contract_end_date' => now()->addDays(30)->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'delivery_location' => 'Divisi TI & Keamanan Informasi - Kantor Pusat',
            'payment_terms' => 'NET_14',
            'sla_penalty_clause' => 'Pembayaran setelah seluruh laporan final VAPT & Audit diterima melalui BAST.',
            'subtotal' => 290000000,
            'ppn_amount' => 31900000,
            'total_amount' => 321900000,
            'status' => 'ISSUED',
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
            'approved_by' => $users[User::ROLE_APPROVER]->id,
            'issued_at' => now()->subDays(9),
        ]);

        $po2Items = [];
        foreach ($pr2->items as $it) {
            $po2Items[] = $po2->items()->create([
                'catalog_item_id' => $it->catalog_item_id,
                'coa_id' => $it->coa_id,
                'item_type' => $it->item_type,
                'item_name' => $it->item_name,
                'specification' => $it->specification,
                'quantity' => $it->quantity,
                'unit' => $it->unit,
                'unit_price' => $it->unit_price,
                'subtotal' => $it->subtotal,
            ]);
        }

        // Service Receipt (BAPP) awaiting Check Terima Barang / QC Inspection!
        $gr2 = GoodsReceipt::create([
            'receipt_number' => 'BAPP/2026/0002',
            'receipt_type' => 'SERVICE',
            'purchase_order_id' => $po2->id,
            'vendor_id' => $po2->vendor_id,
            'delivery_note_number' => 'BA-DELIVERABLE/SGI/2026/019',
            'received_date' => now()->subDay()->toDateString(),
            'received_by' => $users[User::ROLE_REQUESTER]->id,
            'inspection_status' => 'PENDING_INSPECTION',
        ]);

        foreach ($po2Items as $pi) {
            $gr2->items()->create([
                'purchase_order_item_id' => $pi->id,
                'item_type' => 'SERVICE',
                'item_name' => $pi->item_name,
                'unit' => $pi->unit,
                'ordered_qty' => $pi->quantity,
                'received_qty' => $pi->quantity,
                'accepted_qty' => 0,
                'rejected_qty' => 0,
                'unit_price' => $pi->unit_price,
                'condition_status' => 'PENDING',
            ]);
        }

        // =========================================================================
        // SCENARIO 3 (FPBJ SUBMITTED): Ready for Approver to Approve & Generate Oracle ERP PR
        // =========================================================================
        $rfq3 = Rfq::create([
            'rfq_number' => 'RFQ/2026/0003',
            'title' => 'Pengadaan 15 Unit Laptop Enterprise Pegawai Divisi Digital',
            'procurement_type' => 'GOODS',
            'procurement_method' => 'PENGADAAN_LANGSUNG',
            'department' => 'Divisi TI & Digital',
            'description' => 'Peremajaan perangkat kerja untuk tim engineering dan analis keamanan.',
            'hps_total' => 322500000,
            'hps_ppn' => 35475000,
            'hps_grand_total' => 357975000,
            'hps_basis' => 'E-Katalog LKPP Kategori Perangkat Pengolah Data',
            'submission_deadline' => now()->subDays(4)->toDateString(),
            'status' => 'CONVERTED_TO_FPBJ',
            'selected_vendor_id' => $vendors['VND-DPT-003']->id,
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
        ]);

        $rfq3->items()->create([
            'catalog_item_id' => $catalog['BRG-LPT-003']->id,
            'item_type' => 'GOODS',
            'item_name' => $catalog['BRG-LPT-003']->name,
            'specification' => $catalog['BRG-LPT-003']->specification,
            'quantity' => 15,
            'unit' => 'Unit',
            'hps_unit_price' => 21500000,
            'hps_subtotal' => 322500000,
        ]);

        $q3Win = $rfq3->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-003']->id,
            'quotation_number' => 'QUO/MSK/2026/204',
            'quoted_amount' => 315000000,
            'quoted_ppn' => 34650000,
            'quoted_grand_total' => 349650000,
            'delivery_days' => 10,
            'validity_days' => 30,
            'technical_score' => 92.00,
            'commercial_score' => 95.00,
            'exceeds_hps' => false,
            'notes' => 'Ready stock Jakarta, termasuk tas & instalasi MDM korporat.',
            'status' => 'WINNER',
            'submitted_at' => now()->subDays(5),
        ]);
        $rfq3->update(['selected_quotation_id' => $q3Win->id]);

        $fpbj3 = Fpbj::create([
            'fpbj_number' => 'FPBJ/2026/0003',
            'rfq_id' => $rfq3->id,
            'title' => 'Pengadaan 15 Unit Laptop Enterprise Pegawai Divisi Digital',
            'procurement_type' => 'GOODS',
            'department' => 'Divisi TI & Digital',
            'cost_center' => 'CC-4110',
            'coa_id' => $coas['1210405']->id,
            'budget_id' => $budgets['RKAP-2026-CAPEX-TI-02']->id,
            'preferred_vendor_id' => $vendors['VND-DPT-003']->id,
            'justification' => 'Perangkat eksisting telah berusia > 5 tahun (nilai buku 0) dan tidak mendukung enkripsi hardware TPM 2.0.',
            'needed_by_date' => now()->addDays(20)->toDateString(),
            'estimated_subtotal' => 315000000,
            'ppn_amount' => 34650000,
            'estimated_total' => 349650000,
            'status' => 'SUBMITTED',
            'requested_by' => $users[User::ROLE_REQUESTER]->id,
        ]);

        $fpbj3->items()->create([
            'catalog_item_id' => $catalog['BRG-LPT-003']->id,
            'coa_id' => $coas['1210405']->id,
            'item_type' => 'GOODS',
            'item_name' => $catalog['BRG-LPT-003']->name,
            'specification' => $catalog['BRG-LPT-003']->specification,
            'quantity' => 15,
            'unit' => 'Unit',
            'unit_price' => 21000000,
            'subtotal' => 315000000,
        ]);

        // =========================================================================
        // SCENARIO 4 (RFQ IN EVALUATION): Comparing Vendor Bids vs HPS
        // =========================================================================
        $rfq4 = Rfq::create([
            'rfq_number' => 'RFQ/2026/0004',
            'title' => 'Kontrak Pemeliharaan Preventive Precision AC & UPS Data Center 2026',
            'procurement_type' => 'SERVICE',
            'procurement_method' => 'TENDER_TERBUKA',
            'department' => 'Divisi Umum & Logistik',
            'description' => 'Pemeliharaan berkala 12 bulan untuk 4 unit Precision AC dan 2 unit UPS 200kVA di Data Center Kantor Pusat.',
            'hps_total' => 336000000,
            'hps_ppn' => 36960000,
            'hps_grand_total' => 372960000,
            'hps_basis' => 'Kontrak Historis 2025 + Indeks Inflasi Jasa Teknik',
            'submission_deadline' => now()->addDays(7)->toDateString(),
            'status' => 'EVALUATION',
            'created_by' => $users[User::ROLE_PROCUREMENT]->id,
        ]);

        $rfq4->items()->create([
            'catalog_item_id' => $catalog['JSA-MNT-003']->id,
            'item_type' => 'SERVICE',
            'item_name' => $catalog['JSA-MNT-003']->name,
            'specification' => $catalog['JSA-MNT-003']->specification,
            'quantity' => 12,
            'unit' => 'Bulan',
            'hps_unit_price' => 28000000,
            'hps_subtotal' => 336000000,
        ]);

        $rfq4->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-004']->id,
            'quotation_number' => 'QUO/KMFP/2026/072',
            'quoted_amount' => 318000000,
            'quoted_ppn' => 34980000,
            'quoted_grand_total' => 352980000,
            'delivery_days' => 7,
            'validity_days' => 60,
            'technical_score' => 91.50,
            'commercial_score' => 93.00,
            'exceeds_hps' => false,
            'notes' => 'Termasuk sparepart filter & standby teknisi bersertifikat K3 Listrik.',
            'status' => 'SUBMITTED',
            'submitted_at' => now()->subDays(1),
        ]);

        $rfq4->quotations()->create([
            'vendor_id' => $vendors['VND-DPT-005']->id,
            'quotation_number' => 'QUO/GSIN/2026/019',
            'quoted_amount' => 354000000,
            'quoted_ppn' => 38940000,
            'quoted_grand_total' => 392940000,
            'delivery_days' => 14,
            'validity_days' => 30,
            'technical_score' => 87.00,
            'commercial_score' => 50.00,
            'exceeds_hps' => true,
            'notes' => 'Melebihi HPS sebesar Rp 18.000.000 (gugur harga otomatis).',
            'status' => 'REJECTED',
            'submitted_at' => now()->subDays(1),
        ]);

        // Initial tamper-evident audit entries
        $audit->log('SYSTEM_BOOTSTRAP_COMPLETED', 'INFO', $users[User::ROLE_ADMIN], 'System', 1, 'INIT-2026', [
            'coas' => count($coas),
            'budgets' => count($budgets),
            'vendors' => count($vendors),
            'catalog_items' => count($catalog),
        ]);
        $audit->log('FPBJ_APPROVED_AND_ORACLE_PR_CREATED', 'INFO', $users[User::ROLE_APPROVER], 'Fpbj', $fpbj1->id, $fpbj1->fpbj_number, [
            'oracle_pr_number' => $pr1->oracle_pr_number,
            'encumbered_amount' => 510600000,
        ]);
        $audit->log('INVOICE_POSTED_TO_ORACLE_AP', 'INFO', $users[User::ROLE_FINANCE], 'Invoice', $inv1->id, $inv1->invoice_number, [
            'oracle_ap_invoice_id' => $inv1->oracle_ap_invoice_id,
            'net_payable_amount' => 503700000,
        ]);
        $audit->log('GOODS_RECEIPT_RECORDED', 'INFO', $users[User::ROLE_REQUESTER], 'GoodsReceipt', $gr2->id, $gr2->receipt_number, [
            'po_number' => $po2->po_number,
            'receipt_type' => 'SERVICE',
            'status' => 'PENDING_INSPECTION',
        ]);
    }
}
