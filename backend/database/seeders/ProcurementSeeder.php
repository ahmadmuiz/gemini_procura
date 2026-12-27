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

        $seedPassword = env('SEED_DEFAULT_PASSWORD', 'BumnProc#2026!');
        $hashedPassword = Hash::make($seedPassword);

        // =========================================================================
        // 1. RBAC USERS (ISO 27001 / Segregation of Duties & Multi-tier DoA)
        // =========================================================================
        $usersData = [
            [
                'key' => 'admin',
                'nip' => '19850101001',
                'name' => 'Hendra Wijaya',
                'email' => 'admin@bumn-eproc.id',
                'role' => User::ROLE_ADMIN,
                'department' => 'Divisi TI & Keamanan Informasi',
                'job_title' => 'System & Security Administrator',
                'approval_limit' => 25000000000,
            ],
            [
                'key' => 'requester',
                'nip' => '19900412002',
                'name' => 'Rina Kusuma',
                'email' => 'requester@bumn-eproc.id',
                'role' => User::ROLE_REQUESTER,
                'department' => 'Divisi TI & Digital',
                'job_title' => 'Kepala Seksi Infrastruktur TI',
                'approval_limit' => 0,
            ],
            [
                'key' => 'requester_ops',
                'nip' => '19920815007',
                'name' => 'Fajar Nugroho',
                'email' => 'requester.ops@bumn-eproc.id',
                'role' => User::ROLE_REQUESTER,
                'department' => 'Divisi Umum, K3 & Logistik',
                'job_title' => 'Kepala Seksi Fasilitas & K3',
                'approval_limit' => 0,
            ],
            [
                'key' => 'procurement',
                'nip' => '19880723003',
                'name' => 'Budi Santoso',
                'email' => 'procurement@bumn-eproc.id',
                'role' => User::ROLE_PROCUREMENT,
                'department' => 'Divisi Pengadaan Korporat',
                'job_title' => 'Senior Officer Pengadaan',
                'approval_limit' => 0,
            ],
            [
                'key' => 'approver',
                'nip' => '19790315004',
                'name' => 'Darmawan Pratama',
                'email' => 'approver@bumn-eproc.id',
                'role' => User::ROLE_APPROVER,
                'department' => 'Direktorat Operasi & Pengadaan',
                'job_title' => 'VP Pengadaan & Logistik (DoA Rp 5M)',
                'approval_limit' => 5000000000,
            ],
            [
                'key' => 'approver_dir',
                'nip' => '19740910008',
                'name' => 'Ir. Ratna Dewi Lestari',
                'email' => 'direktur@bumn-eproc.id',
                'role' => User::ROLE_APPROVER,
                'department' => 'Direksi BUMN',
                'job_title' => 'Direktur Keuangan & Manajemen Risiko (DoA Rp 25M)',
                'approval_limit' => 25000000000,
            ],
            [
                'key' => 'warehouse',
                'nip' => '19911108005',
                'name' => 'Agus Setiawan',
                'email' => 'warehouse@bumn-eproc.id',
                'role' => User::ROLE_WAREHOUSE,
                'department' => 'Divisi Umum & Logistik',
                'job_title' => 'Ketua Tim Pemeriksa (PPHP) & Gudang',
                'approval_limit' => 0,
            ],
            [
                'key' => 'finance',
                'nip' => '19870619006',
                'name' => 'Siti Rahmawati',
                'email' => 'finance@bumn-eproc.id',
                'role' => User::ROLE_FINANCE,
                'department' => 'Divisi Keuangan & Akuntansi',
                'job_title' => 'Manager Accounts Payable & Treasury',
                'approval_limit' => 5000000000,
            ],
            [
                'key' => 'auditor',
                'nip' => '19831204009',
                'name' => 'Drs. Eko Prasetyo, CIA',
                'email' => 'spi@bumn-eproc.id',
                'role' => User::ROLE_AUDITOR,
                'department' => 'Satuan Pengawasan Intern (SPI)',
                'job_title' => 'Lead Auditor Pengadaan & GCG',
                'approval_limit' => 0,
            ],
        ];

        $users = [];
        foreach ($usersData as $u) {
            $key = $u['key'];
            unset($u['key']);
            $users[$key] = User::create([
                ...$u,
                'password' => $hashedPassword,
                'email_verified_at' => now(),
                'password_changed_at' => now(),
                'is_active' => true,
            ]);
        }

        // =========================================================================
        // 2. CHART OF ACCOUNTS (14 Akun COA — CAPEX & OPEX + Oracle GL Mapping)
        // =========================================================================
        $coasData = [
            ['1210402', 'Aset Tetap - Perangkat Server, Storage & Infrastruktur TI', 'CAPEX', 'ASET_TETAP', '01.410.1210402.0000.000'],
            ['1210403', 'Aset Tetap - Perangkat Jaringan & Keamanan Siber', 'CAPEX', 'ASET_TETAP', '01.410.1210403.0000.000'],
            ['1210405', 'Aset Tetap - Perangkat Kerja & Laptop Enterprise', 'CAPEX', 'ASET_TETAP', '01.410.1210405.0000.000'],
            ['1210501', 'Aset Tetap - Mesin, Genset, UPS & Utilitas Energi', 'CAPEX', 'ASET_TETAP', '01.320.1210501.0000.000'],
            ['1210602', 'Aset Tetap - Furnitur, Ruang Rapat & Renovasi Gedung', 'CAPEX', 'ASET_TETAP', '01.310.1210602.0000.000'],
            ['1210701', 'Aset Tetap - Peralatan K3, Pemadam & Keselamatan Pabrik', 'CAPEX', 'ASET_TETAP', '01.330.1210701.0000.000'],
            ['1220101', 'Aset Tak Berwujud - Pengembangan & Integrasi Sistem ERP', 'CAPEX', 'ASET_TAK_BERWUJUD', '01.410.1220101.0000.000'],
            ['5110201', 'Beban Jasa Profesional, Audit & Keamanan Siber', 'OPEX', 'BEBAN_JASA_PROFESIONAL', '01.410.5110201.0000.000'],
            ['5110305', 'Beban Jasa Konsultansi Manajemen, Hukum & Aktuaria', 'OPEX', 'BEBAN_JASA_PROFESIONAL', '01.110.5110305.0000.000'],
            ['5120304', 'Beban Pemeliharaan Fasilitas, Gedung & Data Center', 'OPEX', 'BEBAN_PEMELIHARAAN', '01.320.5120304.0000.000'],
            ['5120408', 'Beban Pemeliharaan Suku Cadang & Peralatan Operasional', 'OPEX', 'BEBAN_PEMELIHARAAN', '01.340.5120408.0000.000'],
            ['5130101', 'Beban Lisensi Perangkat Lunak, Cloud & Telekomunikasi', 'OPEX', 'BEBAN_OPERASIONAL', '01.410.5130101.0000.000'],
            ['5140202', 'Beban Perlengkapan Kantor, ATK & Logistik Operasional', 'OPEX', 'PERSEDIAAN', '01.210.5140202.0000.000'],
            ['5150103', 'Beban Pendidikan, Pelatihan & Sertifikasi SDM BUMN', 'OPEX', 'BEBAN_SDM', '01.510.5150103.0000.000'],
        ];

        $coas = [];
        foreach ($coasData as [$code, $name, $type, $cat, $gl]) {
            $coas[$code] = ChartOfAccount::create([
                'code' => $code,
                'name' => $name,
                'account_type' => $type,
                'category' => $cat,
                'oracle_gl_combination' => $gl,
            ]);
        }

        // =========================================================================
        // 3. AKUN KEGIATAN / RKAP BUDGETS 2026 (14 Pos Anggaran Lintas Divisi)
        // =========================================================================
        $budgetsData = [
            ['RKAP-2026-CAPEX-TI-01', 'Modernisasi Data Center, Server & Storage Core TI', 'Divisi TI & Digital', 'CC-4100', '1210402', 4500000000],
            ['RKAP-2026-CAPEX-TI-02', 'Penguatan Jaringan Backbone & Firewall Korporat', 'Divisi TI & Digital', 'CC-4102', '1210403', 3200000000],
            ['RKAP-2026-CAPEX-TI-03', 'Peremajaan Perangkat Kerja Pegawai & Endpoint', 'Divisi TI & Digital', 'CC-4110', '1210405', 2400000000],
            ['RKAP-2026-CAPEX-ENG-01', 'Peningkatan Keandalan Daya, Genset, UPS & Solar PV', 'Divisi Operasi & Teknik', 'CC-3200', '1210501', 5000000000],
            ['RKAP-2026-CAPEX-UMM-01', 'Modernisasi Ruang Kerja, Command Center & Furnitur', 'Divisi Umum, K3 & Logistik', 'CC-3100', '1210602', 2200000000],
            ['RKAP-2026-CAPEX-K3-01', 'Pemenuhan Sistem Keselamatan Kerja (K3) & Fire Protection', 'Divisi Umum, K3 & Logistik', 'CC-3300', '1210701', 1800000000],
            ['RKAP-2026-CAPEX-ERP-01', 'Implementasi Integrasi Oracle Fusion ERP & e-Procurement', 'Divisi TI & Digital', 'CC-4108', '1220101', 3800000000],
            ['RKAP-2026-OPEX-SEC-01', 'Program Kepatuhan ISO 27001, OWASP VAPT & SOC 24/7', 'Divisi TI & Keamanan Informasi', 'CC-4120', '5110201', 1850000000],
            ['RKAP-2026-OPEX-GCG-01', 'Jasa Konsultansi GCG, ESG, Hukum & Audit Kepatuhan', 'Sekretariat Perusahaan & GCG', 'CC-1100', '5110305', 1400000000],
            ['RKAP-2026-OPEX-FAC-01', 'Pemeliharaan Gedung, HVAC, Lift & Utilitas Data Center', 'Divisi Umum, K3 & Logistik', 'CC-3210', '5120304', 2100000000],
            ['RKAP-2026-OPEX-MNT-01', 'Suku Cadang, Kalibrasi & Pemeliharaan Armada/Gudang', 'Divisi Operasi & Teknik', 'CC-3400', '5120408', 1600000000],
            ['RKAP-2026-OPEX-SW-01', 'Langganan Lisensi ERP, Cloud, EDR & Kolaborasi', 'Divisi TI & Digital', 'CC-4105', '5130101', 2800000000],
            ['RKAP-2026-OPEX-LOG-01', 'Kebutuhan Operasional Kantor, ATK & Kemasan Logistik', 'Divisi Umum, K3 & Logistik', 'CC-2100', '5140202', 950000000],
            ['RKAP-2026-OPEX-SDM-01', 'Program Sertifikasi PBJ, ISO, K3 & Leadership BUMN', 'Divisi Human Capital', 'CC-5100', '5150103', 1100000000],
        ];

        $budgets = [];
        foreach ($budgetsData as [$code, $name, $dept, $cc, $coaCode, $total]) {
            $budgets[$code] = Budget::create([
                'budget_code' => $code,
                'fiscal_year' => 2026,
                'name' => $name,
                'department' => $dept,
                'cost_center' => $cc,
                'coa_id' => $coas[$coaCode]->id,
                'total_amount' => $total,
            ]);
        }

        // =========================================================================
        // 4. VENDOR DPT — Daftar Penyedia Terseleksi (16 Vendor BUMN)
        // =========================================================================
        $vendorsData = [
            ['VND-DPT-001', 'PT Nusantara Teknologi Infrastruktur Tbk', '01.234.567.8-091.000', '8120119283741', 'BOTH', 'BESAR', 'tender@nusantaratek.co.id', '021-5209100', 'Bank Mandiri', '124-00-0988712-3', 4.85],
            ['VND-DPT-002', 'PT Siber Guard Indonesia', '02.881.442.1-012.000', '9120203948512', 'SERVICE', 'MENENGAH', 'compliance@siberguard.id', '021-29408821', 'Bank BNI', '039-882-1190', 4.78],
            ['VND-DPT-003', 'PT Mitra Solusi Komputasi', '03.412.901.5-073.000', '9120309981234', 'GOODS', 'BESAR', 'sales.gov@mitrakomputasi.co.id', '021-6012345', 'Bank BRI', '0206-01-004512-30-9', 4.68],
            ['VND-DPT-004', 'PT Karya Mekanikal & Fasilitas Persada', '01.992.310.4-054.000', '8120554321987', 'SERVICE', 'MENENGAH', 'proyek@karyamekanikal.co.id', '021-78841200', 'Bank Mandiri', '127-00-0445198-1', 4.60],
            ['VND-DPT-005', 'PT Global Sistem Integrasi Nusantara', '02.115.783.9-062.000', '9120887654321', 'BOTH', 'BESAR', 'bumn.desk@gsin.co.id', '021-57903311', 'Bank Mandiri', '102-00-0778921-5', 4.72],
            ['VND-DPT-006', 'PT Daya Energi Prima Mandiri', '01.554.219.0-041.000', '8120445512098', 'BOTH', 'BESAR', 'commercial@dayaenergiprima.co.id', '021-83704411', 'Bank BNI', '011-904-5521', 4.80],
            ['VND-DPT-007', 'PT Proteksi Keselamatan Industri (K3)', '02.667.890.3-022.000', '9120667788123', 'GOODS', 'MENENGAH', 'sales@proteksik3.id', '021-45849012', 'Bank BRI', '0331-01-009812-50-2', 4.65],
            ['VND-DPT-008', 'PT Graha Interior & Ergonomi Korporat', '03.112.445.7-015.000', '9120771234509', 'BOTH', 'MENENGAH', 'project@grahainterior.co.id', '021-7228910', 'Bank Mandiri', '122-00-0812390-4', 4.58],
            ['VND-DPT-009', 'PT Konsultan Tata Kelola & Strategi BUMN', '01.778.321.6-011.000', '8120334499112', 'SERVICE', 'BESAR', 'advisory@ktks-bumn.co.id', '021-5152020', 'Bank Mandiri', '103-00-0661209-8', 4.88],
            ['VND-DPT-010', 'PT Cloud & Jaringan Telekomunikasi Indonesia', '01.889.102.4-093.000', '8120990011223', 'SERVICE', 'BESAR', 'enterprise@cjti.net.id', '021-5210088', 'Bank BNI', '022-774-8891', 4.74],
            ['VND-DPT-011', 'PT Logistik & Distribusi Nasional', '02.345.678.9-031.000', '9120112233445', 'BOTH', 'MENENGAH', 'ops@logistiknasional.co.id', '021-43902211', 'Bank BRI', '0188-01-002311-30-1', 4.52],
            ['VND-DPT-012', 'PT Akademi Sertifikasi Profesional Indonesia', '03.789.012.3-018.000', '9120445566778', 'SERVICE', 'KECIL', 'training@aspi.or.id', '021-79184422', 'Bank BNI', '045-112-9034', 4.82],
            ['VND-DPT-013', 'PT Surya Otomasi & Instrumentasi', '02.443.210.8-052.000', '9120556677889', 'GOODS', 'MENENGAH', 'rfq@suryaotomasi.co.id', '021-89901122', 'Bank Mandiri', '129-00-0554321-7', 4.62],
            ['VND-DPT-014', 'PT Aneka Supply Kantor & Percetakan', '03.901.234.5-027.000', '9120223344556', 'GOODS', 'KECIL', 'order@anekasupply.id', '021-6321900', 'Bank BRI', '0211-01-007789-30-5', 4.48],
            ['VND-DPT-015', 'PT Bangun Konstruksi Sarana BUMN', '01.332.890.1-071.000', '8120778899001', 'SERVICE', 'BESAR', 'tender@bangunkonstruksi.co.id', '021-75912200', 'Bank Mandiri', '126-00-0991234-2', 4.71],
            ['VND-DPT-016', 'PT Guardiana Pengamanan & Facility Service', '02.612.345.0-064.000', '9120889900112', 'SERVICE', 'MENENGAH', 'b2b@guardiana.co.id', '021-7809123', 'Bank BNI', '031-665-4410', 4.59],
        ];

        $vendors = [];
        foreach ($vendorsData as $idx => [$code, $name, $npwp, $nib, $cat, $qual, $email, $phone, $bank, $acc, $rating]) {
            $vendors[$code] = Vendor::create([
                'vendor_code' => $code,
                'name' => $name,
                'npwp' => $npwp,
                'nib' => $nib,
                'category' => $cat,
                'qualification' => $qual,
                'email' => $email,
                'phone' => $phone,
                'address' => 'Kawasan Bisnis Terpadu Jakarta — Gedung Mitra Lt. '.(5 + $idx),
                'bank_name' => $bank,
                'bank_account_number' => $acc,
                'bank_account_name' => $name,
                'oracle_vendor_id' => sprintf('ORA-SUP-%05d', 10001 + $idx),
                'rating' => $rating,
            ]);
        }

        // =========================================================================
        // 5. 100 MASTER CATALOG ITEMS (60 BARANG / GOODS + 40 JASA / SERVICE)
        // =========================================================================
        $catalogDefinitions = [
            // --- A. INFRASTRUKTUR TI & SERVER (12 GOODS) ---
            ['BRG-TI-001', 'Enterprise Rack Server 2U Dual Xeon (64 Core, 256GB RAM)', 'GOODS', 'Infrastruktur TI', 'Unit', 145000000, '1210402', '2U Rackmount, Dual Xeon Gold, 256GB DDR5 ECC, 4x3.84TB NVMe, Dual PSU, 3Yr NBD'],
            ['BRG-TI-002', 'High-Density Blade Server Compute Node (128 Core, 512GB RAM)', 'GOODS', 'Infrastruktur TI', 'Unit', 235000000, '1210402', 'Blade compute node dual socket EPYC/Xeon, 512GB ECC, dual 25GbE mezzanine'],
            ['BRG-TI-003', 'All-Flash SAN Storage Array 100TB NVMe Dual Controller', 'GOODS', 'Infrastruktur TI', 'Unit', 420000000, '1210402', 'Active-active controller, 100TB raw NVMe, FC 32G & iSCSI 25G, snapshot replication'],
            ['BRG-TI-004', 'Backup Appliance Deduplication 60TB Enterprise', 'GOODS', 'Infrastruktur TI', 'Unit', 195000000, '1210402', 'Immutable ransomware-safe backup vault, 60TB usable, 10GbE dual port'],
            ['BRG-TI-005', 'Rack Cabinet Data Center 42U Heavy Duty Perforated', 'GOODS', 'Infrastruktur TI', 'Unit', 24500000, '1210402', '42U 800x1200mm, smart lock biometrik, dual vertical metered PDU 32A'],
            ['BRG-TI-006', 'Managed Rack PDU 3-Phase 32A 24-Outlet C13/C19', 'GOODS', 'Infrastruktur TI', 'Unit', 14800000, '1210402', 'SNMP v3 monitoring, per-outlet power metering, surge protection'],
            ['BRG-TI-007', 'KVM Console Rackmount 1U 18.5" Full HD + 16-Port IP Switch', 'GOODS', 'Infrastruktur TI', 'Set', 28500000, '1210402', '1U slide rail LCD KVM dengan remote HTML5 encrypted IP access'],
            ['BRG-TI-008', 'Enterprise NVMe SSD 3.84TB Hot-Swap Drive Caddy', 'GOODS', 'Infrastruktur TI', 'Unit', 13500000, '1210402', 'U.3 PCIe Gen4 Read-Intensive 1 DWPD untuk ekspansi server DC'],
            ['BRG-TI-009', 'Server Memory Module 64GB DDR5 4800MHz ECC RDIMM', 'GOODS', 'Infrastruktur TI', 'Unit', 6800000, '1210402', 'Original OEM ECC Registered DIMM untuk upgrade kapasitas VM'],
            ['BRG-TI-010', 'Hardware Security Module (HSM) Network FIPS 140-3 Level 3', 'GOODS', 'Infrastruktur TI', 'Unit', 310000000, '1210402', 'Appliance kriptografi tanda tangan digital & pengelolaan kunci enkripsi BUMN'],
            ['BRG-TI-011', 'Tape Library LTO-9 Automated 48-Slot Archival System', 'GOODS', 'Infrastruktur TI', 'Unit', 175000000, '1210402', 'Dual LTO-9 FC drive, barcode reader, enkripsi AES-256 air-gapped archive'],
            ['BRG-TI-012', 'Edge Micro Data Center Pod 12U Soundproof + Cooling', 'GOODS', 'Infrastruktur TI', 'Unit', 165000000, '1210402', 'Untuk kantor cabang: integrated 3kVA UPS, precision cooling, fire sensor'],

            // --- B. JARINGAN & KEAMANAN SIBER (10 GOODS) ---
            ['BRG-NET-013', 'Data Center Core Switch 48-Port 25G/100G SFP28', 'GOODS', 'Jaringan & Keamanan', 'Unit', 95000000, '1210403', 'L3 Managed Core Switch, 48x25G SFP28 + 8x100G QSFP28, Redundant PSU'],
            ['BRG-NET-014', 'Next-Generation Firewall (NGFW) HA Cluster Pair 20Gbps', 'GOODS', 'Jaringan & Keamanan', 'Set', 285000000, '1210403', 'Active-Passive HA pair, IPS, Threat Protection, SSL Inspection, 3Yr License'],
            ['BRG-NET-015', 'Access Switch 48-Port Gigabit PoE+ Layer 2/3 Managed', 'GOODS', 'Jaringan & Keamanan', 'Unit', 28500000, '1210403', '740W PoE+ budget, 4x10G SFP+ uplink, 802.1X NAC support'],
            ['BRG-NET-016', 'Enterprise SD-WAN Branch Router Dual 5G/Fiber', 'GOODS', 'Jaringan & Keamanan', 'Unit', 34000000, '1210403', 'Zero-touch provisioning, IPsec 5Gbps throughput, redundant WAN'],
            ['BRG-NET-017', 'Enterprise Wi-Fi 7 Tri-Band Ceiling Access Point', 'GOODS', 'Jaringan & Keamanan', 'Unit', 12500000, '1210403', 'WPA3-Enterprise, multi-gigabit 10G PoE++, cloud/controller managed'],
            ['BRG-NET-018', 'Transceiver Optical Module 25GBASE-SR SFP28 (OEM)', 'GOODS', 'Jaringan & Keamanan', 'Unit', 3200000, '1210403', '850nm MMF up to 100m, DOM telemetry support'],
            ['BRG-NET-019', 'Fiber Optic Patch Cord LC-LC OM4 Duplex 5 Meter', 'GOODS', 'Jaringan & Keamanan', 'Unit', 320000, '1210403', 'LSZH jacket aqua, low insertion loss <= 0.2dB'],
            ['BRG-NET-020', 'Kabel UTP Cat6A Shielded S/FTP LSZH (305m/Box)', 'GOODS', 'Jaringan & Keamanan', 'Box', 4650000, '1210403', '10Gbps certified 500MHz, pure bare copper 23AWG'],
            ['BRG-NET-021', 'Load Balancer & Web Application Firewall (WAF) Appliance', 'GOODS', 'Jaringan & Keamanan', 'Unit', 240000000, '1210403', 'L4/L7 ADC + OWASP CRS WAF + DDoS mitigation'],
            ['BRG-NET-022', 'Network Tap & Packet Broker 10G/25G untuk SOC Visibility', 'GOODS', 'Jaringan & Keamanan', 'Unit', 88000000, '1210403', 'Fail-safe optical bypass untuk inspeksi IDS/NDR'],

            // --- C. PERANGKAT KERJA & ENDPOINT (10 GOODS) ---
            ['BRG-LPT-023', 'Laptop Enterprise Business Class 14" (Core Ultra 7, 32GB, 1TB)', 'GOODS', 'Perangkat Kerja', 'Unit', 21500000, '1210405', 'vPro, TPM 2.0, Windows 11 Pro, MIL-STD-810H, garansi 3 tahun onsite'],
            ['BRG-LPT-024', 'Mobile Workstation Engineering 16" (RTX Ada, 64GB, 2TB)', 'GOODS', 'Perangkat Kerja', 'Unit', 44500000, '1210405', 'Untuk tim CAD/GIS/Data Science, layar 4K color calibrated'],
            ['BRG-LPT-025', 'Desktop PC All-in-One 24" Enterprise (Core i5, 16GB, 512GB)', 'GOODS', 'Perangkat Kerja', 'Unit', 14200000, '1210405', 'Layar IPS anti-glare, privacy webcam shutter, Windows 11 Pro'],
            ['BRG-LPT-026', 'Monitor Ultrawide 34" QHD USB-C Hub 90W PD', 'GOODS', 'Perangkat Kerja', 'Unit', 9800000, '1210405', 'Curved IPS, built-in RJ45 LAN & KVM switch'],
            ['BRG-LPT-027', 'Monitor LED 27" IPS QHD Ergonomic Stand', 'GOODS', 'Perangkat Kerja', 'Unit', 4750000, '1210405', 'Pivot/height adjustable, low blue light certified'],
            ['BRG-LPT-028', 'Tablet Rugged Industrial 11" 5G + Barcode Scanner', 'GOODS', 'Perangkat Kerja', 'Unit', 18900000, '1210405', 'IP65 waterproof/drop-proof untuk tim gudang & Check Terima Barang lapangan'],
            ['BRG-LPT-029', 'Printer Laser Multifungsi A3 Warna Enterprise (Print/Scan/Copy)', 'GOODS', 'Perangkat Kerja', 'Unit', 58000000, '1210405', '45 ppm, secure PIN/RFID badge print release, duplex ADF'],
            ['BRG-LPT-030', 'Document Scanner High-Speed Duplex 80ppm A4/F4', 'GOODS', 'Perangkat Kerja', 'Unit', 13800000, '1210405', 'Untuk digitalisasi kontrak, faktur pajak & BAST'],
            ['BRG-LPT-031', 'Video Conference Bar 4K AI Auto-Framing + Mic Pod', 'GOODS', 'Perangkat Kerja', 'Set', 42000000, '1210405', 'Sertifikasi Teams/Zoom Rooms, dual camera optical zoom'],
            ['BRG-LPT-032', 'Smart Interactive Flat Panel Display 75" 4K Touch', 'GOODS', 'Perangkat Kerja', 'Unit', 64000000, '1210405', 'Untuk ruang rapat direksi & Command Center, wireless casting'],

            // --- D. UTILITAS, ENERGI & DATA CENTER POWER (8 GOODS) ---
            ['BRG-ENG-033', 'UPS Modular Online Double Conversion 100kVA 3-Phase', 'GOODS', 'Utilitas & Energi', 'Unit', 410000000, '1210501', 'N+1 redundant power module, efisiensi 96%, SNMP card, baterai VRLA 30 menit'],
            ['BRG-ENG-034', 'UPS Rackmount 6kVA Online Smart LCD + External Battery', 'GOODS', 'Utilitas & Energi', 'Unit', 38500000, '1210501', 'Pure sine wave untuk ruang server cabang & switch rack'],
            ['BRG-ENG-035', 'Generator Set (Genset) Silent Diesel 250kVA + Panel ATS/AMF', 'GOODS', 'Utilitas & Energi', 'Unit', 560000000, '1210501', 'Engine Cummins/Perkins, kanopi kedap suara, tangki harian 500L'],
            ['BRG-ENG-036', 'Precision Air Conditioning (PAC) Data Center 30kW Downflow', 'GOODS', 'Utilitas & Energi', 'Unit', 295000000, '1210501', 'Inverter EC fan, kontrol kelembaban presisi, Modbus/BACnet'],
            ['BRG-ENG-037', 'Paket Panel Surya Rooftop (PLTS) On-Grid 50kWp BUMN Green', 'GOODS', 'Utilitas & Energi', 'Paket', 680000000, '1210501', 'Tier-1 Bifacial panel, inverter industri, monitoring produksi kWh real-time'],
            ['BRG-ENG-038', 'Battery Bank VRLA 12V 100Ah Deep Cycle (Set 32 Unit)', 'GOODS', 'Utilitas & Energi', 'Set', 96000000, '1210501', 'Penggantian rutin bank baterai UPS Data Center, garansi 2 tahun'],
            ['BRG-ENG-039', 'Smart Power Quality Analyzer & Energy Meter 3-Phase', 'GOODS', 'Utilitas & Energi', 'Unit', 27500000, '1210501', 'Monitoring harmonisa, faktor daya, dan integrasi BMS'],
            ['BRG-ENG-040', 'EV Charging Station AC 22kW Dual Port Kantor Pusat', 'GOODS', 'Utilitas & Energi', 'Unit', 48000000, '1210501', 'OCPP 1.6J/2.0.1, RFID access untuk kendaraan listrik dinas BUMN'],

            // --- E. K3, KESELAMATAN & KEAMANAN FISIK (7 GOODS) ---
            ['BRG-K3-041', 'Sistem Fire Suppression Clean Agent FM-200 / Novec 1230 (Ruang Server)', 'GOODS', 'K3 & Keselamatan', 'Paket', 245000000, '1210701', 'Silinder bersertifikat UL/FM, cross-zone smoke detector, alarm panel'],
            ['BRG-K3-042', 'APAR CO2 5kg & Powder ABC 6kg Bersertifikat SNI (Paket 10 Tabung)', 'GOODS', 'K3 & Keselamatan', 'Paket', 12500000, '1210701', 'Lengkap bracket dinding, segel inspeksi, dan kartu pemeliharaan'],
            ['BRG-K3-043', 'Paket APD K3 Lapangan Lengkap (Helm, Rompi, Sepatu Safety, Sarung Tangan)', 'GOODS', 'K3 & Keselamatan', 'Set', 2450000, '1210701', 'Standar ANSI/SNI untuk inspeksi teknik & gudang logistik'],
            ['BRG-K3-044', 'Automated External Defibrillator (AED) + Lemari Alarm', 'GOODS', 'K3 & Keselamatan', 'Unit', 36000000, '1210701', 'Bilingual panduan suara Indonesia/Inggris, pad dewasa & anak'],
            ['BRG-K3-045', 'Kamera CCTV IP AI Analytics 8MP Outdoor + NVR 64-Ch', 'GOODS', 'K3 & Keselamatan', 'Set', 84000000, '1210701', 'NDAA compliant, thermal/night vision, penyimpanan RAID-6 90 hari'],
            ['BRG-K3-046', 'Access Control Biometrik + Turnstile Flap Barrier Lobby', 'GOODS', 'K3 & Keselamatan', 'Set', 115000000, '1210701', 'Integrasi kartu pegawai NFC, face recognition & visitor management'],
            ['BRG-K3-047', 'Multi-Gas Detector Portable 4-Gas (O2, LEL, CO, H2S)', 'GOODS', 'K3 & Keselamatan', 'Unit', 16500000, '1210701', 'Sertifikat kalibrasi KAN, alarm getar & suara 95dB'],

            // --- F. FURNITUR, KANTOR & LOGISTIK GUDANG (13 GOODS) ---
            ['BRG-FUR-048', 'Meja Kerja Workstation Modular 4-Person + Partisi Akustik', 'GOODS', 'Furnitur & Kantor', 'Set', 22000000, '1210602', 'HPL anti gores, cable tray terintegrasi, power socket desk'],
            ['BRG-FUR-049', 'Kursi Kerja Ergonomis High-Back Mesh Lumbar Support', 'GOODS', 'Furnitur & Kantor', 'Unit', 4250000, '1210602', 'Sertifikasi BIFMA, 4D armrest, garansi hidrolik 5 tahun'],
            ['BRG-FUR-050', 'Meja Rapat Eksekutif 16 Orang + Integrated Pop-up HDMI/Power', 'GOODS', 'Furnitur & Kantor', 'Unit', 46000000, '1210602', 'Finishing veneer walnut, rangka baja kokoh'],
            ['BRG-FUR-051', 'Lemari Arsip Mobile File (Roll-O-Pack) 12 Lemari Tahan Api', 'GOODS', 'Furnitur & Kantor', 'Set', 78000000, '1210602', 'Untuk penyimpanan dokumen asli kontrak, SPK, BAST & faktur'],
            ['BRG-LOG-052', 'Electric Reach Truck / Forklift Gudang Kapasitas 2 Ton', 'GOODS', 'Logistik & Gudang', 'Unit', 315000000, '1210501', 'Baterai Lithium-Ion fast charging, tinggi angkat 6 meter'],
            ['BRG-LOG-053', 'Heavy Duty Pallet Racking System 4-Level (10 Bay)', 'GOODS', 'Logistik & Gudang', 'Set', 128000000, '1210602', 'Kapasitas 2.500 kg/level, powder coated anti karat'],
            ['BRG-LOG-054', 'Printer Barcode Thermal Industrial + 20 Roll Label Aset', 'GOODS', 'Logistik & Gudang', 'Set', 19500000, '1210405', '300 dpi untuk pelabelan nomor inventaris & QR Code BMN/Aset BUMN'],
            ['BRG-LOG-055', 'Handheld RFID & Barcode Inventory Scanner Wi-Fi', 'GOODS', 'Logistik & Gudang', 'Unit', 14500000, '1210405', 'Integrasi stok gudang & verifikasi penerimaan GRN'],
            ['BRG-ATK-056', 'Kertas HVS A4 80gsm Bersertifikat FSC (Paket 100 Rim)', 'GOODS', 'Operasional Kantor', 'Paket', 5800000, '5140202', 'Kertas ramah lingkungan bebas klorin untuk operasional bulanan'],
            ['BRG-ATK-057', 'Toner Cartridge Original Laser Enterprise Set CMYK', 'GOODS', 'Operasional Kantor', 'Set', 11200000, '5140202', 'High-yield 25.000 halaman original OEM bergaransi'],
            ['BRG-ATK-058', 'Paket Perlengkapan Rapat & ATK Triwulanan Korporat', 'GOODS', 'Operasional Kantor', 'Lot', 18500000, '5140202', 'Map dokumen kontrak, materai elektronik binder, spidol, amplop dinas'],
            ['BRG-MNT-059', 'Suku Cadang Filter HEPA & Belt Precision AC Data Center', 'GOODS', 'Suku Cadang', 'Set', 16800000, '5120408', 'Original sparepart untuk penggantian berkala semesteran'],
            ['BRG-MNT-060', 'Tool Kit Kalibrasi & Multimeter Digital True-RMS Fluke Class', 'GOODS', 'Suku Cadang', 'Set', 21000000, '5120408', 'Untuk inspeksi kelistrikan & uji terima perangkat elektronik'],

            // --- G. JASA KEAMANAN SIBER, AUDIT & ERP (12 SERVICE) ---
            ['JSA-SEC-061', 'Jasa Penetration Testing (VAPT) & Audit Kepatuhan OWASP ASVS L2', 'SERVICE', 'Keamanan Informasi', 'Paket', 185000000, '5110201', 'Grey-box & Black-box VAPT Web/API, retest 2x, laporan teknis & eksekutif'],
            ['JSA-SEC-062', 'Jasa Pendampingan Surveillance Audit ISO/IEC 27001:2022', 'SERVICE', 'Keamanan Informasi', 'Paket', 120000000, '5110201', 'Gap analysis, risk assessment, internal audit & pendampingan badan sertifikasi'],
            ['JSA-SEC-063', 'Jasa Managed SOC (Security Operations Center) 24/7 Monitoring', 'SERVICE', 'Keamanan Informasi', 'Bulan', 65000000, '5110201', 'SIEM correlation, incident triage < 15 menit, threat intelligence report'],
            ['JSA-SEC-064', 'Jasa Source Code Review & DevSecOps Pipeline Hardening', 'SERVICE', 'Keamanan Informasi', 'Paket', 140000000, '5110201', 'SAST/DAST/SCA setup & manual review aplikasi kritikal BUMN'],
            ['JSA-SEC-065', 'Jasa Cyber Incident Response Retainer & Forensik Digital', 'SERVICE', 'Keamanan Informasi', 'Tahun', 210000000, '5110201', 'SLA aktivasi darurat 2 jam, tabletop exercise 2x/tahun'],
            ['JSA-ERP-066', 'Jasa Konsultansi & Integrasi API Oracle Fusion ERP Procurement', 'SERVICE', 'Konsultansi TI & ERP', 'Paket', 380000000, '1220101', 'Mapping COA GL Combination, OIC interface PR/PO/GRN/AP, UAT & go-live'],
            ['JSA-ERP-067', 'Jasa Pengembangan Modul Dashboard Eksekutif & BI Pengadaan', 'SERVICE', 'Konsultansi TI & ERP', 'Paket', 245000000, '1220101', 'Analytics spend per COA, performa vendor DPT & efisiensi HPS'],
            ['JSA-ERP-068', 'Jasa Migrasi Database & Disaster Recovery Drill (DRC)', 'SERVICE', 'Konsultansi TI & ERP', 'Paket', 175000000, '5110201', 'Uji failover DC-DRC RTO < 2 jam, RPO < 15 menit dengan laporan BAST'],
            ['JSA-ERP-069', 'Jasa Support & Tuning Oracle Database Enterprise (Managed DBA)', 'SERVICE', 'Konsultansi TI & ERP', 'Bulan', 38000000, '5130101', 'Patching kuartalan, backup verification, performance tuning 24/7'],
            ['JSA-ERP-070', 'Jasa Tenaga Ahli Senior Full-Stack Developer (Onsite/Hybrid)', 'SERVICE', 'Konsultansi TI & ERP', 'Orang-Hari', 4500000, '1220101', 'Spesialis Laravel/React/Oracle REST, deliverable berbasis sprint'],
            ['JSA-CLD-071', 'Langganan Lisensi Endpoint Detection & Response (EDR) Enterprise 1 Thn', 'SERVICE', 'Lisensi & Cloud', 'Lisensi', 1250000, '5130101', 'Cloud-managed EDR + Threat Hunting 24/7 + SIEM Connector'],
            ['JSA-CLD-072', 'Langganan Cloud Productivity, Email Korporat & DLP Enterprise', 'SERVICE', 'Lisensi & Cloud', 'Lisensi', 2850000, '5130101', 'Enkripsi email, MFA hardware/app, Data Loss Prevention & arsip hukum'],

            // --- H. JASA LISENSI, TELEKOMUNIKASI & CLOUD (6 SERVICE) ---
            ['JSA-CLD-073', 'Layanan Dedicated Fiber Internet 1Gbps Dual-Path BGP', 'SERVICE', 'Telekomunikasi', 'Bulan', 42000000, '5130101', 'SLA 99.95%, IPv4/IPv6 static, anti-DDoS upstream'],
            ['JSA-CLD-074', 'Layanan Colocation Rack Data Center Tier-3 (DRC Backup Site)', 'SERVICE', 'Telekomunikasi', 'Bulan', 34000000, '5130101', 'Full rack 42U, daya 5kVA dual feed, sertifikasi Tier-3 & ISO 27001'],
            ['JSA-CLD-075', 'Langganan Lisensi SIEM & Log Management Enterprise (50GB/day)', 'SERVICE', 'Lisensi & Cloud', 'Tahun', 320000000, '5130101', 'Retensi log 365 hari sesuai regulasi BUMN & ISO 27001'],
            ['JSA-CLD-076', 'Langganan Sertifikat Digital & e-Meterai / Tanda Tangan Elektronik', 'SERVICE', 'Lisensi & Cloud', 'Paket', 68000000, '5130101', 'Integrasi BSrE / PSrE tersertifikasi untuk penandatanganan kontrak & BAST'],
            ['JSA-CLD-077', 'Layanan MPLS / SD-WAN VPN Interkoneksi 12 Kantor Cabang', 'SERVICE', 'Telekomunikasi', 'Bulan', 58000000, '5130101', 'Jaringan privat terenkripsi end-to-end dengan SLA 99.9%'],
            ['JSA-CLD-078', 'Langganan Lisensi Vulnerability Scanner & ASM Enterprise', 'SERVICE', 'Lisensi & Cloud', 'Tahun', 155000000, '5130101', 'Pemindaian rutin 500 aset IP/domain internal & eksternal'],

            // --- I. JASA PEMELIHARAAN FASILITAS, KONSTRUKSI & LOGISTIK (12 SERVICE) ---
            ['JSA-MNT-079', 'Jasa Preventive Maintenance Precision AC & UPS Data Center', 'SERVICE', 'Fasilitas & Utilitas', 'Bulan', 28000000, '5120304', 'Kunjungan bulanan berkala, SLA response 4 jam 24/7, laporan termografi'],
            ['JSA-MNT-080', 'Jasa Pemeliharaan & Servis Berkala Genset 250kVA + Load Bank Test', 'SERVICE', 'Fasilitas & Utilitas', 'Kunjungan', 18500000, '5120304', 'Penggantian oli/filter, uji beban 100%, laporan kelayakan SLO'],
            ['JSA-MNT-081', 'Jasa Pemeliharaan Lift Penumpang & Barang Gedung Pusat (6 Unit)', 'SERVICE', 'Fasilitas & Utilitas', 'Bulan', 36000000, '5120304', 'Inspeksi bulanan, sertifikasi K3 Disnaker tahunan, emergency rescue 24/7'],
            ['JSA-MNT-082', 'Jasa Pengelolaan Kebersihan & Hygiene Gedung (Facility Management)', 'SERVICE', 'Fasilitas & Utilitas', 'Bulan', 74000000, '5120304', '25 personel terlatih, chemical ramah lingkungan, KPI kebersihan harian'],
            ['JSA-MNT-083', 'Jasa Pengamanan Fisik Gedung & Gudang Logistik (Satpam Bersertifikat)', 'SERVICE', 'Keamanan Fisik', 'Bulan', 88000000, '5120304', '24 personel Gada Pratama/Madya 3 shift, patroli QR digital'],
            ['JSA-MNT-084', 'Jasa Kalibrasi Alat Ukur & Keselamatan Kerja Terakreditasi KAN', 'SERVICE', 'K3 & Kalibrasi', 'Paket', 42000000, '5120408', 'Sertifikat kalibrasi resmi untuk gas detector, thermogun & power meter'],
            ['JSA-MNT-085', 'Jasa Pengisian Ulang & Uji Hidrostatik APAR / Fire Suppression', 'SERVICE', 'K3 & Kalibrasi', 'Paket', 34000000, '5120304', 'Inspeksi tekanan tabung, refill media & sertifikat laik fungsi Damkar'],
            ['JSA-KST-086', 'Jasa Renovasi & Fit-Out Ruang Command Center & Rapat Utama', 'SERVICE', 'Konstruksi & Interior', 'm2', 4800000, '1210602', 'Pekerjaan akustik, pencahayaan LED pintar, instalasi MEP & finishing'],
            ['JSA-KST-087', 'Jasa Instalasi Raised Floor Anti-Statis & Containment Data Center', 'SERVICE', 'Konstruksi & Interior', 'm2', 3650000, '1210402', 'Calcium sulphate heavy duty panel + hot/cold aisle containment'],
            ['JSA-LOG-088', 'Jasa Pengiriman & Distribusi Perangkat TI ke 15 Cabang (Asuransi All-Risk)', 'SERVICE', 'Logistik & Ekspedisi', 'Lot', 62000000, '5140202', 'Packing kayu standar ekspor, tracking GPS, asuransi 100% nilai barang'],
            ['JSA-LOG-089', 'Jasa Sewa Kendaraan Operasional Listrik (EV) + Pemeliharaan', 'SERVICE', 'Logistik & Armada', 'Bulan', 14500000, '5120408', 'Termasuk asuransi all-risk, pajak STNK, ban & servis berkala'],
            ['JSA-LOG-090', 'Jasa Pemusnahan Arsip & Media Penyimpanan Rahasia Bersertifikat', 'SERVICE', 'Keamanan Informasi', 'Lot', 26000000, '5110201', 'Degaussing & physical shredding harddisk/dokumen sesuai NIST SP 800-88'],

            // --- J. JASA KONSULTANSI GCG, HUKUM & PELATIHAN SDM BUMN (10 SERVICE) ---
            ['JSA-GCG-091', 'Jasa Assessment Penerapan Good Corporate Governance (GCG) BUMN', 'SERVICE', 'Konsultansi GCG', 'Paket', 265000000, '5110305', 'Sesuai pedoman Kementerian BUMN, wawancara Dewan Komisaris & Direksi'],
            ['JSA-GCG-092', 'Jasa Penyusunan Sustainability Report (ESG) Standar GRI & POJK 51', 'SERVICE', 'Konsultansi GCG', 'Paket', 195000000, '5110305', 'Perhitungan emisi Scope 1-3, assurance readiness & desain laporan'],
            ['JSA-GCG-093', 'Jasa Konsultan Hukum Review Kontrak Pengadaan Strategis (Legal Opinion)', 'SERVICE', 'Konsultansi Hukum', 'Paket', 145000000, '5110305', 'Review klausul SLA, force majeure, mitigasi sengketa kontrak BUMN'],
            ['JSA-GCG-094', 'Jasa Audit Sertifikasi ISO 37001 Sistem Manajemen Anti Penyuapan (SMAP)', 'SERVICE', 'Konsultansi GCG', 'Paket', 165000000, '5110201', 'Audit kepatuhan anti-suap rantai pasok & vendor pengadaan BUMN'],
            ['JSA-GCG-095', 'Jasa Appraisal & Penilaian Aset Tetap Independen (KJPP)', 'SERVICE', 'Konsultansi Keuangan', 'Paket', 115000000, '5110305', 'Penilaian nilai wajar aset untuk penghapusan & revaluasi neraca'],
            ['JSA-SDM-096', 'Jasa Pelatihan & Sertifikasi Ahli Pengadaan Barang/Jasa (PBJ Level 1-2)', 'SERVICE', 'Pelatihan SDM', 'Pax', 7500000, '5150103', 'Pelatihan intensif 4 hari + ujian sertifikasi kompetensi nasional'],
            ['JSA-SDM-097', 'Jasa Pelatihan Secure Coding OWASP Top 10 & ISO 27001 untuk Tim IT', 'SERVICE', 'Pelatihan SDM', 'Paket', 85000000, '5150103', 'In-house workshop 25 developer, hands-on lab mitigasi kerentanan API/Web'],
            ['JSA-SDM-098', 'Jasa Pelatihan & Sertifikasi Ahli K3 Umum Kemnaker RI', 'SERVICE', 'Pelatihan SDM', 'Pax', 9200000, '5150103', 'Sertifikat & SKP resmi Kemnaker untuk tim operasional & gudang'],
            ['JSA-SDM-099', 'Jasa Pelatihan Oracle Fusion Cloud Procurement & Accounts Payable', 'SERVICE', 'Pelatihan SDM', 'Paket', 98000000, '5150103', 'Untuk 20 staf Procurement & Finance (PR, PO, Receiving, 3-Way Match)'],
            ['JSA-SDM-100', 'Jasa Event Organizer Rapat Kerja Nasional & Vendor Gathering BUMN', 'SERVICE', 'Operasional Korporat', 'Paket', 180000000, '5150103', 'Venue, sistem registrasi digital, dokumentasi & publikasi vendor DPT'],
        ];

        $catalog = [];
        foreach ($catalogDefinitions as [$sku, $name, $type, $cat, $unit, $price, $coaCode, $spec]) {
            $catalog[$sku] = CatalogItem::create([
                'sku' => $sku,
                'name' => $name,
                'item_type' => $type,
                'category' => $cat,
                'unit' => $unit,
                'reference_price' => $price,
                'default_coa_id' => $coas[$coaCode]->id,
                'specification' => $spec,
                'is_active' => true,
            ]);
        }

        // Helper closure to build full or partial pipeline scenarios cleanly
        $rfqSeq = 0;
        $fpbjSeq = 0;
        $prSeq = 0;
        $poSeq = 0;
        $grSeq = 0;
        $invSeq = 0;

        $createScenario = function (array $cfg) use (
            &$rfqSeq, &$fpbjSeq, &$prSeq, &$poSeq, &$grSeq, &$invSeq,
            $users, $coas, $budgets, $vendors, $catalog, $oracle, $matcher, $audit
        ) {
            $rfqSeq++;
            $rfqNumber = sprintf('RFQ/2026/%04d', $rfqSeq);

            $hpsSubtotal = 0.0;
            $rfqItemPayloads = [];
            foreach ($cfg['items'] as $line) {
                $catItem = $catalog[$line['sku']];
                $hpsPrice = $line['hps_price'] ?? (float) $catItem->reference_price;
                $sub = round($line['qty'] * $hpsPrice, 2);
                $hpsSubtotal += $sub;
                $rfqItemPayloads[] = [
                    'catalog_item_id' => $catItem->id,
                    'item_type' => $catItem->item_type,
                    'item_name' => $catItem->name,
                    'specification' => $catItem->specification,
                    'quantity' => $line['qty'],
                    'unit' => $catItem->unit,
                    'hps_unit_price' => $hpsPrice,
                    'hps_subtotal' => $sub,
                ];
            }
            $hpsPpn = round($hpsSubtotal * 0.11, 2);
            $hpsGrand = round($hpsSubtotal + $hpsPpn, 2);

            $stage = $cfg['stage']; // RFQ_DRAFT | RFQ_PUBLISHED | RFQ_EVALUATION | RFQ_AWARDED | FPBJ_SUBMITTED | FPBJ_REJECTED | PR_ORACLE | PO_DRAFT | PO_ISSUED | GR_PENDING | GR_PARTIAL_MIX | GR_REJECTED | INV_VARIANCE | INV_VERIFIED | INV_POSTED | INV_PAID

            $rfqStatus = match ($stage) {
                'RFQ_DRAFT' => 'DRAFT',
                'RFQ_PUBLISHED' => 'PUBLISHED',
                'RFQ_EVALUATION' => 'EVALUATION',
                'RFQ_AWARDED' => 'AWARDED',
                default => 'CONVERTED_TO_FPBJ',
            };

            $winVendor = isset($cfg['winner_vendor']) ? $vendors[$cfg['winner_vendor']] : null;
            $daysAgo = $cfg['days_ago'] ?? 10;

            $rfq = Rfq::create([
                'rfq_number' => $rfqNumber,
                'title' => $cfg['title'],
                'procurement_type' => $cfg['type'],
                'procurement_method' => $cfg['method'] ?? 'SELEKSI_TERBATAS',
                'department' => $cfg['department'],
                'description' => $cfg['description'],
                'hps_total' => $hpsSubtotal,
                'hps_ppn' => $hpsPpn,
                'hps_grand_total' => $hpsGrand,
                'hps_basis' => $cfg['hps_basis'] ?? 'Survei Harga Pasar 3 Vendor & E-Katalog LKPP 2026',
                'submission_deadline' => now()->subDays(max(0, $daysAgo - 5))->addDays($stage === 'RFQ_PUBLISHED' ? 12 : 0)->toDateString(),
                'status' => $rfqStatus,
                'selected_vendor_id' => in_array($rfqStatus, ['AWARDED', 'CONVERTED_TO_FPBJ'], true) ? $winVendor?->id : null,
                'created_by' => $users['procurement']->id,
            ]);
            $rfq->items()->createMany($rfqItemPayloads);

            // Quotations
            $winningRatio = $cfg['win_ratio'] ?? 0.95;
            $winningSubtotal = round($hpsSubtotal * $winningRatio, 2);
            if (! empty($cfg['quotations'])) {
                foreach ($cfg['quotations'] as $qIdx => $qCfg) {
                    $qVendor = $vendors[$qCfg['vendor']];
                    $qAmt = round($hpsSubtotal * $qCfg['ratio'], 2);
                    $qPpn = round($qAmt * 0.11, 2);
                    $exceeds = $qAmt > $hpsSubtotal;
                    $isWin = ($qCfg['winner'] ?? false) && ! $exceeds && in_array($rfqStatus, ['AWARDED', 'CONVERTED_TO_FPBJ'], true);

                    $qRec = $rfq->quotations()->create([
                        'vendor_id' => $qVendor->id,
                        'quotation_number' => sprintf('QUO/%s/2026/%03d', substr($qVendor->vendor_code, -3), $rfqSeq * 10 + $qIdx + 1),
                        'quoted_amount' => $qAmt,
                        'quoted_ppn' => $qPpn,
                        'quoted_grand_total' => round($qAmt + $qPpn, 2),
                        'delivery_days' => $qCfg['days'] ?? 14,
                        'validity_days' => 45,
                        'technical_score' => $qCfg['tech'] ?? 90,
                        'commercial_score' => $exceeds ? 50 : min(100, round(($hpsSubtotal / max(1, $qAmt)) * 88, 2)),
                        'exceeds_hps' => $exceeds,
                        'notes' => $exceeds ? 'Melebihi batas pagu HPS — gugur evaluasi harga otomatis.' : ($qCfg['notes'] ?? 'Memenuhi seluruh syarat teknis & garansi.'),
                        'status' => $exceeds ? 'REJECTED' : ($isWin ? 'WINNER' : ($rfqStatus === 'EVALUATION' ? 'SUBMITTED' : 'REJECTED')),
                        'submitted_at' => now()->subDays($daysAgo),
                    ]);

                    if ($isWin) {
                        $rfq->update(['selected_quotation_id' => $qRec->id]);
                        $winningSubtotal = $qAmt;
                    }
                }
            }

            if (in_array($stage, ['RFQ_DRAFT', 'RFQ_PUBLISHED', 'RFQ_EVALUATION', 'RFQ_AWARDED'], true)) {
                $audit->log('RFQ_CREATED', 'INFO', $users['procurement'], 'Rfq', $rfq->id, $rfq->rfq_number, ['status' => $rfq->status, 'hps_grand_total' => $hpsGrand]);
                return;
            }

            // --- FPBJ ---
            $fpbjSeq++;
            $fpbjNumber = sprintf('FPBJ/2026/%04d', $fpbjSeq);
            $budget = $budgets[$cfg['budget']];
            $coa = $coas[$cfg['coa']];
            $requesterUser = $users[$cfg['requester'] ?? 'requester'];
            $approverUser = $users[$cfg['approver'] ?? 'approver'];

            $fpbjSubtotal = 0.0;
            $fpbjItems = [];
            foreach ($cfg['items'] as $line) {
                $catItem = $catalog[$line['sku']];
                $unitPrice = round(($line['hps_price'] ?? (float) $catItem->reference_price) * $winningRatio, 2);
                $sub = round($line['qty'] * $unitPrice, 2);
                $fpbjSubtotal += $sub;
                $fpbjItems[] = [
                    'catalog_item_id' => $catItem->id,
                    'coa_id' => $coa->id,
                    'item_type' => $catItem->item_type,
                    'item_name' => $catItem->name,
                    'specification' => $catItem->specification,
                    'quantity' => $line['qty'],
                    'unit' => $catItem->unit,
                    'unit_price' => $unitPrice,
                    'subtotal' => $sub,
                ];
            }
            $fpbjPpn = round($fpbjSubtotal * 0.11, 2);
            $fpbjTotal = round($fpbjSubtotal + $fpbjPpn, 2);

            $fpbjStatus = match ($stage) {
                'FPBJ_SUBMITTED' => 'SUBMITTED',
                'FPBJ_REJECTED' => 'REJECTED',
                default => 'PR_CREATED',
            };

            $fpbj = Fpbj::create([
                'fpbj_number' => $fpbjNumber,
                'rfq_id' => $rfq->id,
                'title' => $cfg['title'],
                'procurement_type' => $cfg['type'],
                'department' => $cfg['department'],
                'cost_center' => $budget->cost_center,
                'coa_id' => $coa->id,
                'budget_id' => $budget->id,
                'preferred_vendor_id' => $winVendor?->id,
                'justification' => $cfg['justification'] ?? 'Pemenuhan target RKAP 2026 dan peningkatan keandalan operasional BUMN.',
                'needed_by_date' => now()->addDays(15)->toDateString(),
                'estimated_subtotal' => $fpbjSubtotal,
                'ppn_amount' => $fpbjPpn,
                'estimated_total' => $fpbjTotal,
                'status' => $fpbjStatus,
                'requested_by' => $requesterUser->id,
                'approved_by' => in_array($fpbjStatus, ['PR_CREATED', 'REJECTED'], true) ? $approverUser->id : null,
                'approved_at' => in_array($fpbjStatus, ['PR_CREATED', 'REJECTED'], true) ? now()->subDays(max(1, $daysAgo - 2)) : null,
                'rejection_reason' => $fpbjStatus === 'REJECTED' ? ($cfg['rejection_reason'] ?? 'Perlu rasionalisasi kuantitas & revisi KAK agar lebih efisien.') : null,
            ]);
            $fpbj->items()->createMany($fpbjItems);

            if ($stage === 'FPBJ_SUBMITTED') {
                $audit->log('FPBJ_CREATED', 'INFO', $requesterUser, 'Fpbj', $fpbj->id, $fpbj->fpbj_number, ['status' => 'SUBMITTED', 'estimated_total' => $fpbjTotal]);
                return;
            }
            if ($stage === 'FPBJ_REJECTED') {
                $audit->log('FPBJ_REJECTED', 'WARNING', $approverUser, 'Fpbj', $fpbj->id, $fpbj->fpbj_number, ['reason' => $fpbj->rejection_reason]);
                return;
            }

            // --- ORACLE ERP PURCHASE REQUISITION ---
            $prSeq++;
            $prNumber = sprintf('PR/2026/%04d', $prSeq);
            $pr = PurchaseRequisition::create([
                'pr_number' => $prNumber,
                'fpbj_id' => $fpbj->id,
                'oracle_idempotency_key' => (string) Str::uuid(),
                'coa_id' => $coa->id,
                'budget_id' => $budget->id,
                'department' => $fpbj->department,
                'cost_center' => $fpbj->cost_center,
                'subtotal' => $fpbjSubtotal,
                'ppn_amount' => $fpbjPpn,
                'total_amount' => $fpbjTotal,
                'budget_encumbered' => true,
                'status' => 'OPEN',
                'created_by' => $approverUser->id,
            ]);
            foreach ($fpbj->items as $it) {
                $pr->items()->create([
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
            $oracle->syncPurchaseRequisition($pr);
            $budget->increment('committed_amount', $fpbjTotal);

            $audit->log('FPBJ_APPROVED_AND_ORACLE_PR_CREATED', 'INFO', $approverUser, 'Fpbj', $fpbj->id, $fpbj->fpbj_number, [
                'oracle_pr_number' => $pr->fresh()->oracle_pr_number,
                'encumbered_amount' => $fpbjTotal,
            ]);

            if ($stage === 'PR_ORACLE') {
                return;
            }

            // --- PURCHASE ORDER & CONTRACT / SPK ---
            $poSeq++;
            $poNumber = sprintf('PO/2026/%04d', $poSeq);
            $contractType = $cfg['contract_type'] ?? ($cfg['type'] === 'SERVICE' ? 'SPK' : 'LUMP_SUM');
            $contractPrefix = $contractType === 'SPK' ? 'SPK' : 'KTR';
            $contractNumber = sprintf('%s/BUMN/2026/%04d', $contractPrefix, $poSeq);

            $po = PurchaseOrder::create([
                'po_number' => $poNumber,
                'oracle_po_number' => sprintf('ORA-PO-2026-%05d', 50000 + $poSeq),
                'purchase_requisition_id' => $pr->id,
                'vendor_id' => $winVendor->id,
                'coa_id' => $coa->id,
                'budget_id' => $budget->id,
                'contract_number' => $contractNumber,
                'contract_type' => $contractType,
                'contract_start_date' => now()->subDays(max(2, $daysAgo - 3))->toDateString(),
                'contract_end_date' => now()->addMonths(6)->toDateString(),
                'delivery_date' => now()->addDays(10)->toDateString(),
                'delivery_location' => $cfg['delivery_location'] ?? 'Kantor Pusat BUMN — Gedung Utama Jakarta',
                'payment_terms' => $cfg['payment_terms'] ?? 'NET_30',
                'sla_penalty_clause' => 'Denda keterlambatan 1‰ per hari kalender, maksimal 5% nilai kontrak.',
                'subtotal' => $fpbjSubtotal,
                'ppn_amount' => $fpbjPpn,
                'total_amount' => $fpbjTotal,
                'status' => $stage === 'PO_DRAFT' ? 'DRAFT' : 'ISSUED',
                'created_by' => $users['procurement']->id,
                'approved_by' => $stage === 'PO_DRAFT' ? null : $approverUser->id,
                'issued_at' => $stage === 'PO_DRAFT' ? null : now()->subDays(max(2, $daysAgo - 3)),
            ]);

            $poItems = [];
            foreach ($pr->items as $it) {
                $poItems[] = $po->items()->create([
                    'catalog_item_id' => $it->catalog_item_id,
                    'coa_id' => $it->coa_id,
                    'item_type' => $it->item_type,
                    'item_name' => $it->item_name,
                    'specification' => $it->specification,
                    'quantity' => $it->quantity,
                    'received_quantity' => 0,
                    'accepted_quantity' => 0,
                    'unit' => $it->unit,
                    'unit_price' => $it->unit_price,
                    'subtotal' => $it->subtotal,
                ]);
            }
            $pr->update(['status' => 'PO_CREATED']);
            $audit->log('PO_AND_CONTRACT_CREATED', 'INFO', $users['procurement'], 'PurchaseOrder', $po->id, $po->po_number, [
                'contract_number' => $po->contract_number,
                'total_amount' => $fpbjTotal,
            ]);

            if (in_array($stage, ['PO_DRAFT', 'PO_ISSUED'], true)) {
                return;
            }

            // --- RECEIVING (PARTIAL / FULL / PENDING / REJECTED) ---
            $receiptType = $cfg['type'] === 'SERVICE' ? 'SERVICE' : 'GOODS';
            $rcPrefix = $receiptType === 'SERVICE' ? 'BAPP' : 'GRN';

            if ($stage === 'GR_PARTIAL_MIX') {
                // Batch 1: Partial Receiving (60%) PASSED & BAST Issued + Invoice VERIFIED
                $grSeq++;
                $gr1 = GoodsReceipt::create([
                    'receipt_number' => sprintf('%s/2026/%04d', $rcPrefix, $grSeq),
                    'bast_number' => sprintf('BAST/2026/%04d', $grSeq),
                    'receipt_type' => $receiptType,
                    'purchase_order_id' => $po->id,
                    'vendor_id' => $po->vendor_id,
                    'delivery_note_number' => sprintf('SJ-PART1/2026/%04d', $grSeq),
                    'received_date' => now()->subDays(5)->toDateString(),
                    'received_by' => $users['warehouse']->id,
                    'inspection_status' => 'INSPECTION_PASSED',
                    'inspected_by' => $approverUser->id,
                    'inspected_at' => now()->subDays(4),
                    'inspection_checklist_json' => json_encode([
                        'specification_match' => true,
                        'quantity_verified' => true,
                        'physical_or_deliverable_ok' => true,
                        'documentation_complete' => true,
                        'function_or_uat_passed' => true,
                    ]),
                    'inspection_notes' => 'Penerimaan parsial Tahap 1 lolos inspeksi PPHP 100%.',
                    'oracle_receipt_number' => sprintf('ORA-RCV-2026-%05d', 70000 + $grSeq),
                ]);

                $accSub1 = 0.0;
                $invBilled1 = [];
                foreach ($poItems as $pi) {
                    $qty1 = max(1, floor((float) $pi->quantity * 0.6));
                    $gr1->items()->create([
                        'purchase_order_item_id' => $pi->id,
                        'item_type' => $pi->item_type,
                        'item_name' => $pi->item_name,
                        'unit' => $pi->unit,
                        'ordered_qty' => $pi->quantity,
                        'received_qty' => $qty1,
                        'accepted_qty' => $qty1,
                        'rejected_qty' => 0,
                        'unit_price' => $pi->unit_price,
                        'condition_status' => 'GOOD',
                        'inspection_remark' => 'Parsial Tahap 1 — kondisi baik',
                    ]);
                    $pi->update(['received_quantity' => $qty1, 'accepted_quantity' => $qty1]);
                    $accSub1 += round($qty1 * (float) $pi->unit_price, 2);
                    $invBilled1[] = ['po_item' => $pi, 'qty' => $qty1];
                }
                $gr1->update(['accepted_total_amount' => round($accSub1 * 1.11, 2)]);
                $po->update(['status' => 'PARTIALLY_RECEIVED']);

                // Create Invoice for Partial Batch 1 (status VERIFIED ready to Post Oracle AP)
                $invSeq++;
                $invPpn1 = round($accSub1 * 0.11, 2);
                $pphType1 = $receiptType === 'SERVICE' ? 'PPH_23' : 'PPH_22';
                $pphRate1 = $receiptType === 'SERVICE' ? 2.0 : 1.5;
                $invPph1 = round($accSub1 * ($pphRate1 / 100), 2);
                $match1 = $matcher->evaluate($po, $gr1, collect($invBilled1)->map(fn ($b) => [
                    'purchase_order_item_id' => $b['po_item']->id,
                    'billed_qty' => $b['qty'],
                    'unit_price' => (float) $b['po_item']->unit_price,
                ])->all());

                $invPart = Invoice::create([
                    'invoice_number' => sprintf('INV/2026/%04d', $invSeq),
                    'vendor_invoice_number' => sprintf('VINV-PART1-%04d', $invSeq),
                    'faktur_pajak_number' => sprintf('010.004-26.%08d', 88000000 + $invSeq),
                    'purchase_order_id' => $po->id,
                    'goods_receipt_id' => $gr1->id,
                    'vendor_id' => $po->vendor_id,
                    'coa_id' => $coa->id,
                    'budget_id' => $budget->id,
                    'invoice_date' => now()->subDays(3)->toDateString(),
                    'due_date' => now()->addDays(27)->toDateString(),
                    'subtotal' => $accSub1,
                    'ppn_rate' => 11.0,
                    'ppn_amount' => $invPpn1,
                    'pph_type' => $pphType1,
                    'pph_rate' => $pphRate1,
                    'pph_amount' => $invPph1,
                    'net_payable_amount' => round($accSub1 + $invPpn1 - $invPph1, 2),
                    'three_way_match_status' => $match1['status'],
                    'three_way_match_details_json' => json_encode($match1, JSON_PRETTY_PRINT),
                    'status' => 'VERIFIED',
                    'created_by' => $users['finance']->id,
                    'notes' => 'Invoice termin parsial tahap 1 — lolos 3-Way Match, siap diposting ke Oracle AP.',
                ]);
                foreach ($invBilled1 as $b) {
                    $invPart->items()->create([
                        'purchase_order_item_id' => $b['po_item']->id,
                        'coa_id' => $b['po_item']->coa_id,
                        'item_name' => $b['po_item']->item_name,
                        'unit' => $b['po_item']->unit,
                        'billed_qty' => $b['qty'],
                        'unit_price' => $b['po_item']->unit_price,
                        'subtotal' => round($b['qty'] * (float) $b['po_item']->unit_price, 2),
                    ]);
                }

                // Batch 2: Remaining 40% recorded and PENDING_INSPECTION (Check Terima Barang)
                $grSeq++;
                $gr2 = GoodsReceipt::create([
                    'receipt_number' => sprintf('%s/2026/%04d', $rcPrefix, $grSeq),
                    'receipt_type' => $receiptType,
                    'purchase_order_id' => $po->id,
                    'vendor_id' => $po->vendor_id,
                    'delivery_note_number' => sprintf('SJ-PART2/2026/%04d', $grSeq),
                    'received_date' => now()->toDateString(),
                    'received_by' => $users['warehouse']->id,
                    'inspection_status' => 'PENDING_INSPECTION',
                ]);
                foreach ($poItems as $pi) {
                    $remQty = max(1, (float) $pi->quantity - (float) $pi->accepted_quantity);
                    $gr2->items()->create([
                        'purchase_order_item_id' => $pi->id,
                        'item_type' => $pi->item_type,
                        'item_name' => $pi->item_name,
                        'unit' => $pi->unit,
                        'ordered_qty' => $pi->quantity,
                        'received_qty' => $remQty,
                        'accepted_qty' => 0,
                        'rejected_qty' => 0,
                        'unit_price' => $pi->unit_price,
                        'condition_status' => 'PENDING',
                    ]);
                }

                $audit->log('GOODS_RECEIPT_INSPECTED', 'INFO', $approverUser, 'GoodsReceipt', $gr1->id, $gr1->bast_number, ['mode' => 'PARTIAL_BATCH_1']);
                return;
            }

            // Standard single receipt for GR_PENDING / GR_PARTIALLY_ACCEPTED / GR_REJECTED / INV_*
            $grSeq++;
            $isPending = $stage === 'GR_PENDING';
            $isRejected = $stage === 'GR_REJECTED';
            $isPartiallyAccepted = $stage === 'GR_PARTIALLY_ACCEPTED';

            $inspStatus = match ($stage) {
                'GR_PENDING' => 'PENDING_INSPECTION',
                'GR_REJECTED' => 'REJECTED',
                'GR_PARTIALLY_ACCEPTED' => 'PARTIALLY_ACCEPTED',
                default => 'INSPECTION_PASSED',
            };

            $gr = GoodsReceipt::create([
                'receipt_number' => sprintf('%s/2026/%04d', $rcPrefix, $grSeq),
                'bast_number' => (! $isPending && ! $isRejected) ? sprintf('BAST/2026/%04d', $grSeq) : null,
                'receipt_type' => $receiptType,
                'purchase_order_id' => $po->id,
                'vendor_id' => $po->vendor_id,
                'delivery_note_number' => sprintf('%s/VND/2026/%04d', $receiptType === 'SERVICE' ? 'BA-DELIV' : 'SJ', $grSeq),
                'received_date' => now()->subDays(max(1, $daysAgo - 5))->toDateString(),
                'received_by' => $users['warehouse']->id,
                'inspection_status' => $inspStatus,
                'inspected_by' => $isPending ? null : $approverUser->id,
                'inspected_at' => $isPending ? null : now()->subDays(max(1, $daysAgo - 6)),
                'inspection_checklist_json' => $isPending ? null : json_encode([
                    'specification_match' => ! $isRejected,
                    'quantity_verified' => true,
                    'physical_or_deliverable_ok' => ! $isRejected && ! $isPartiallyAccepted,
                    'documentation_complete' => ! $isRejected,
                    'function_or_uat_passed' => ! $isRejected,
                ]),
                'inspection_notes' => $isPending
                    ? null
                    : ($isRejected
                        ? 'Ditolak PPHP: spesifikasi fisik/hasil uji tidak sesuai KAK kontrak. Dikembalikan ke vendor.'
                        : ($isPartiallyAccepted
                            ? 'Sebagian unit mengalami kerusakan kemasan saat pengiriman; unit baik diterbitkan BAST parsial.'
                            : 'Seluruh item lolos uji fungsi, burn-in/UAT, dan diverifikasi 100% sesuai kontrak.')),
                'oracle_receipt_number' => (! $isPending && ! $isRejected) ? sprintf('%s-2026-%05d', $receiptType === 'SERVICE' ? 'ORA-SES' : 'ORA-RCV', 70000 + $grSeq) : null,
            ]);

            $accSubtotal = 0.0;
            foreach ($poItems as $pi) {
                $qty = (float) $pi->quantity;
                $accQty = $isPending || $isRejected ? 0 : ($isPartiallyAccepted ? max(1, $qty - 2) : $qty);
                $rejQty = $isPending ? 0 : ($isRejected ? $qty : ($qty - $accQty));

                $gr->items()->create([
                    'purchase_order_item_id' => $pi->id,
                    'item_type' => $pi->item_type,
                    'item_name' => $pi->item_name,
                    'unit' => $pi->unit,
                    'ordered_qty' => $qty,
                    'received_qty' => $qty,
                    'accepted_qty' => $accQty,
                    'rejected_qty' => $rejQty,
                    'unit_price' => $pi->unit_price,
                    'condition_status' => $isPending ? 'PENDING' : ($isRejected ? 'NON_COMPLIANT' : ($rejQty > 0 ? 'DAMAGED' : 'GOOD')),
                    'inspection_remark' => $isPending ? null : ($isRejected ? 'Tidak lolos uji spek' : ($rejQty > 0 ? "{$rejQty} unit rusak saat transit" : 'Lolos PPHP 100%')),
                ]);

                if (! $isPending) {
                    $pi->update(['received_quantity' => $qty, 'accepted_quantity' => $accQty]);
                }
                $accSubtotal += round($accQty * (float) $pi->unit_price, 2);
            }

            $gr->update(['accepted_total_amount' => round($accSubtotal * 1.11, 2)]);
            if ($inspStatus === 'INSPECTION_PASSED') {
                $po->update(['status' => 'FULLY_RECEIVED']);
            } elseif ($inspStatus === 'PARTIALLY_ACCEPTED') {
                $po->update(['status' => 'PARTIALLY_RECEIVED']);
            }

            if (in_array($stage, ['GR_PENDING', 'GR_REJECTED', 'GR_PARTIALLY_ACCEPTED'], true)) {
                $audit->log(
                    $isPending ? 'GOODS_RECEIPT_RECORDED' : 'GOODS_RECEIPT_INSPECTED',
                    $isRejected ? 'WARNING' : 'INFO',
                    $isPending ? $users['warehouse'] : $approverUser,
                    'GoodsReceipt',
                    $gr->id,
                    $gr->bast_number ?? $gr->receipt_number,
                    ['inspection_status' => $inspStatus]
                );
                return;
            }

            // --- INVOICE & 3-WAY MATCHING ---
            $invSeq++;
            $isVariance = $stage === 'INV_VARIANCE';
            $billedLines = collect($poItems)->map(fn ($pi) => [
                'purchase_order_item_id' => $pi->id,
                'billed_qty' => (float) $pi->quantity,
                // Simulate price discrepancy (+5%) for INV_VARIANCE demo!
                'unit_price' => $isVariance ? round((float) $pi->unit_price * 1.05, 2) : (float) $pi->unit_price,
            ])->all();

            $matchRes = $matcher->evaluate($po, $gr, $billedLines);
            $invSub = collect($billedLines)->sum(fn ($l) => round($l['billed_qty'] * $l['unit_price'], 2));
            $invPpn = round($invSub * 0.11, 2);
            $pphType = $cfg['pph_type'] ?? ($receiptType === 'SERVICE' ? 'PPH_23' : 'PPH_22');
            $pphRate = match ($pphType) {
                'PPH_22' => 1.5,
                'PPH_23' => 2.0,
                'PPH_4_2' => 2.65,
                default => 0.0,
            };
            $invPph = round($invSub * ($pphRate / 100), 2);
            $netPay = round($invSub + $invPpn - $invPph, 2);

            $invStatus = match ($stage) {
                'INV_VARIANCE' => 'DRAFT',
                'INV_VERIFIED' => 'VERIFIED',
                'INV_POSTED' => 'POSTED_TO_ORACLE_AP',
                'INV_PAID' => 'PAID',
                default => 'VERIFIED',
            };

            $inv = Invoice::create([
                'invoice_number' => sprintf('INV/2026/%04d', $invSeq),
                'vendor_invoice_number' => sprintf('VINV/%s/2026/%04d', substr($winVendor->vendor_code, -3), $invSeq),
                'faktur_pajak_number' => sprintf('010.004-26.%08d', 88100000 + $invSeq),
                'purchase_order_id' => $po->id,
                'goods_receipt_id' => $gr->id,
                'vendor_id' => $po->vendor_id,
                'coa_id' => $coa->id,
                'budget_id' => $budget->id,
                'invoice_date' => now()->subDays(max(1, $daysAgo - 7))->toDateString(),
                'due_date' => now()->addDays(24)->toDateString(),
                'subtotal' => $invSub,
                'ppn_rate' => 11.0,
                'ppn_amount' => $invPpn,
                'pph_type' => $pphType,
                'pph_rate' => $pphRate,
                'pph_amount' => $invPph,
                'net_payable_amount' => $netPay,
                'three_way_match_status' => $matchRes['status'],
                'three_way_match_details_json' => json_encode($matchRes, JSON_PRETTY_PRINT),
                'status' => $invStatus,
                'oracle_ap_invoice_id' => in_array($invStatus, ['POSTED_TO_ORACLE_AP', 'PAID'], true) ? sprintf('ORA-AP-2026-%05d', 90000 + $invSeq) : null,
                'created_by' => $users['finance']->id,
                'verified_by' => in_array($invStatus, ['POSTED_TO_ORACLE_AP', 'PAID'], true) ? $users['finance']->id : null,
                'verified_at' => in_array($invStatus, ['POSTED_TO_ORACLE_AP', 'PAID'], true) ? now()->subDays(3) : null,
                'paid_at' => $invStatus === 'PAID' ? now()->subDay() : null,
                'notes' => $isVariance
                    ? 'PERHATIAN: Harga tagihan vendor (+5%) tidak cocok dengan PO. Ditahan otomatis oleh mesin 3-Way Matching.'
                    : 'Verifikasi faktur pajak & 3-Way Matching selesai.',
            ]);

            foreach ($billedLines as $idx => $bl) {
                $pi = $poItems[$idx];
                $inv->items()->create([
                    'purchase_order_item_id' => $pi->id,
                    'coa_id' => $pi->coa_id,
                    'item_name' => $pi->item_name,
                    'unit' => $pi->unit,
                    'billed_qty' => $bl['billed_qty'],
                    'unit_price' => $bl['unit_price'],
                    'subtotal' => round($bl['billed_qty'] * $bl['unit_price'], 2),
                ]);
            }

            if (in_array($invStatus, ['POSTED_TO_ORACLE_AP', 'PAID'], true)) {
                $grossRealized = round($invSub + $invPpn, 2);
                $budget->decrement('committed_amount', min((float) $budget->fresh()->committed_amount, $grossRealized));
                $budget->increment('realized_amount', $grossRealized);
                $audit->log('INVOICE_POSTED_TO_ORACLE_AP', 'INFO', $users['finance'], 'Invoice', $inv->id, $inv->invoice_number, [
                    'oracle_ap_invoice_id' => $inv->oracle_ap_invoice_id,
                    'net_payable_amount' => $netPay,
                ]);
            }

            if ($invStatus === 'PAID') {
                $po->update(['status' => 'CLOSED']);
                $audit->log('INVOICE_PAID', 'INFO', $users['finance'], 'Invoice', $inv->id, $inv->invoice_number, ['status' => 'PAID']);
            } elseif ($isVariance) {
                $audit->log('INVOICE_3WAY_VARIANCE_BLOCKED', 'WARNING', $users['finance'], 'Invoice', $inv->id, $inv->invoice_number, ['reason' => 'price_variance_5_percent']);
            }
        };

        // =========================================================================
        // 6. 20 COMPREHENSIVE END-TO-END SAMPLING TRANSACTIONS ACROSS EVERY STAGE
        // =========================================================================
        $scenarios = [
            // --- A. COMPLETE PAID TRANSACTIONS (GOODS & SERVICES) ---
            [
                'stage' => 'INV_PAID',
                'title' => 'Pengadaan Server Blade & Core Switch Modernisasi Data Center',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Digital',
                'description' => 'Pengadaan perangkat server & core switch HA untuk sistem ERP dan portal BUMN.',
                'coa' => '1210402',
                'budget' => 'RKAP-2026-CAPEX-TI-01',
                'winner_vendor' => 'VND-DPT-001',
                'win_ratio' => 0.96,
                'days_ago' => 30,
                'items' => [
                    ['sku' => 'BRG-TI-001', 'qty' => 2],
                    ['sku' => 'BRG-NET-013', 'qty' => 2],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.96, 'winner' => true, 'tech' => 95, 'days' => 14],
                    ['vendor' => 'VND-DPT-003', 'ratio' => 1.04, 'tech' => 88, 'days' => 21],
                ],
            ],
            [
                'stage' => 'INV_PAID',
                'title' => 'Jasa Assessment Good Corporate Governance (GCG) & ESG BUMN 2026',
                'type' => 'SERVICE',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Sekretariat Perusahaan & GCG',
                'description' => 'Penilaian implementasi GCG tahunan dan penyusunan Sustainability Report GRI/POJK 51.',
                'coa' => '5110305',
                'budget' => 'RKAP-2026-OPEX-GCG-01',
                'winner_vendor' => 'VND-DPT-009',
                'win_ratio' => 0.94,
                'days_ago' => 28,
                'pph_type' => 'PPH_23',
                'items' => [
                    ['sku' => 'JSA-GCG-091', 'qty' => 1],
                    ['sku' => 'JSA-GCG-092', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-009', 'ratio' => 0.94, 'winner' => true, 'tech' => 97, 'days' => 30],
                    ['vendor' => 'VND-DPT-005', 'ratio' => 0.98, 'tech' => 89, 'days' => 35],
                ],
            ],
            [
                'stage' => 'INV_PAID',
                'title' => 'Pengadaan Sistem Fire Suppression FM-200 & APAR Gedung Pusat',
                'type' => 'GOODS',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi Umum, K3 & Logistik',
                'requester' => 'requester_ops',
                'description' => 'Peningkatan sistem proteksi kebakaran otomatis ruang server dan koridor gedung.',
                'coa' => '1210701',
                'budget' => 'RKAP-2026-CAPEX-K3-01',
                'winner_vendor' => 'VND-DPT-007',
                'win_ratio' => 0.95,
                'days_ago' => 26,
                'items' => [
                    ['sku' => 'BRG-K3-041', 'qty' => 1],
                    ['sku' => 'BRG-K3-042', 'qty' => 4],
                    ['sku' => 'BRG-K3-044', 'qty' => 2],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-007', 'ratio' => 0.95, 'winner' => true, 'tech' => 94, 'days' => 18],
                    ['vendor' => 'VND-DPT-004', 'ratio' => 1.03, 'tech' => 85, 'days' => 25],
                ],
            ],

            // --- B. INVOICE POSTED TO ORACLE AP (READY TO MARK PAID) ---
            [
                'stage' => 'INV_POSTED',
                'title' => 'Pengadaan Next-Gen Firewall HA Cluster & WAF Keamanan Siber',
                'type' => 'GOODS',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi TI & Digital',
                'description' => 'Penguatan perimeter keamanan jaringan dan proteksi OWASP WAF aplikasi publik.',
                'coa' => '1210403',
                'budget' => 'RKAP-2026-CAPEX-TI-02',
                'winner_vendor' => 'VND-DPT-001',
                'win_ratio' => 0.93,
                'days_ago' => 22,
                'items' => [
                    ['sku' => 'BRG-NET-014', 'qty' => 1],
                    ['sku' => 'BRG-NET-021', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.93, 'winner' => true, 'tech' => 96, 'days' => 14],
                    ['vendor' => 'VND-DPT-005', 'ratio' => 0.97, 'tech' => 91, 'days' => 20],
                ],
            ],
            [
                'stage' => 'INV_POSTED',
                'title' => 'Jasa Pelatihan & Sertifikasi PBJ, OWASP Secure Coding & Oracle ERP',
                'type' => 'SERVICE',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi Human Capital',
                'description' => 'Peningkatan kompetensi tim pengadaan, developer, dan finance.',
                'coa' => '5150103',
                'budget' => 'RKAP-2026-OPEX-SDM-01',
                'winner_vendor' => 'VND-DPT-012',
                'win_ratio' => 0.97,
                'days_ago' => 20,
                'pph_type' => 'PPH_23',
                'items' => [
                    ['sku' => 'JSA-SDM-096', 'qty' => 12],
                    ['sku' => 'JSA-SDM-097', 'qty' => 1],
                    ['sku' => 'JSA-SDM-099', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-012', 'ratio' => 0.97, 'winner' => true, 'tech' => 95, 'days' => 15],
                ],
            ],

            // --- C. INVOICE VERIFIED (3-WAY MATCHED, READY FOR FINANCE POST ORACLE AP) ---
            [
                'stage' => 'INV_VERIFIED',
                'title' => 'Langganan Lisensi EDR 150 Endpoint & SIEM Enterprise 2026',
                'type' => 'SERVICE',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Digital',
                'description' => 'Perlindungan endpoint menyeluruh dan sentralisasi log keamanan 365 hari.',
                'coa' => '5130101',
                'budget' => 'RKAP-2026-OPEX-SW-01',
                'winner_vendor' => 'VND-DPT-005',
                'win_ratio' => 0.95,
                'days_ago' => 18,
                'items' => [
                    ['sku' => 'JSA-CLD-071', 'qty' => 150],
                    ['sku' => 'JSA-CLD-075', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-005', 'ratio' => 0.95, 'winner' => true, 'tech' => 93, 'days' => 7],
                    ['vendor' => 'VND-DPT-010', 'ratio' => 1.02, 'tech' => 90, 'days' => 10],
                ],
            ],

            // --- D. INVOICE WITH 3-WAY MATCHING VARIANCE DETECTED (DEMO FINANCE CONTROL) ---
            [
                'stage' => 'INV_VARIANCE',
                'title' => 'Pengadaan Furnitur Workstation & Kursi Ergonomis Ruang Operasi',
                'type' => 'GOODS',
                'method' => 'PENGADAAN_LANGSUNG',
                'department' => 'Divisi Umum, K3 & Logistik',
                'requester' => 'requester_ops',
                'description' => 'Penggantian meja workstation dan kursi ergonomis staf lantai 4.',
                'coa' => '1210602',
                'budget' => 'RKAP-2026-CAPEX-UMM-01',
                'winner_vendor' => 'VND-DPT-008',
                'win_ratio' => 0.96,
                'days_ago' => 16,
                'items' => [
                    ['sku' => 'BRG-FUR-048', 'qty' => 6],
                    ['sku' => 'BRG-FUR-049', 'qty' => 24],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-008', 'ratio' => 0.96, 'winner' => true, 'tech' => 91, 'days' => 14],
                ],
            ],

            // --- E. PARTIAL RECEIVING (BATCH 1 PASSED+INVOICED, BATCH 2 PENDING CHECK TERIMA!) ---
            [
                'stage' => 'GR_PARTIAL_MIX',
                'title' => 'Pengadaan 20 Unit Laptop Enterprise & 20 Monitor 27" (Pengiriman Parsial)',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Digital',
                'description' => 'Pengadaan bertahap perangkat kerja pegawai divisi operasional & engineering.',
                'coa' => '1210405',
                'budget' => 'RKAP-2026-CAPEX-TI-03',
                'winner_vendor' => 'VND-DPT-003',
                'win_ratio' => 0.95,
                'days_ago' => 15,
                'items' => [
                    ['sku' => 'BRG-LPT-023', 'qty' => 20],
                    ['sku' => 'BRG-LPT-027', 'qty' => 20],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-003', 'ratio' => 0.95, 'winner' => true, 'tech' => 93, 'days' => 12],
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.99, 'tech' => 92, 'days' => 15],
                ],
            ],

            // --- F. PARTIALLY ACCEPTED QC INSPECTION (SEBAGIAN DITERIMA, SEBAGIAN RUSAK/REJECTED) ---
            [
                'stage' => 'GR_PARTIALLY_ACCEPTED',
                'title' => 'Pengadaan 10 Tablet Rugged Gudang & 6 Handheld RFID Scanner',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi Umum, K3 & Logistik',
                'requester' => 'requester_ops',
                'description' => 'Digitalisasi proses pencatatan receiving dan stok gudang logistik.',
                'coa' => '1210405',
                'budget' => 'RKAP-2026-CAPEX-TI-03',
                'winner_vendor' => 'VND-DPT-013',
                'win_ratio' => 0.94,
                'days_ago' => 14,
                'items' => [
                    ['sku' => 'BRG-LPT-028', 'qty' => 10],
                    ['sku' => 'BRG-LOG-055', 'qty' => 6],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-013', 'ratio' => 0.94, 'winner' => true, 'tech' => 90, 'days' => 10],
                ],
            ],

            // --- G. RECEIVING PENDING CHECK TERIMA BARANG / QC (SERVICE BAPP & GOODS GRN) ---
            [
                'stage' => 'GR_PENDING',
                'title' => 'Pengadaan Jasa VAPT OWASP ASVS & Surveillance Audit ISO 27001',
                'type' => 'SERVICE',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Keamanan Informasi',
                'description' => 'Pengujian penetrasi aplikasi inti BUMN dan surveillance audit ISO/IEC 27001:2022.',
                'coa' => '5110201',
                'budget' => 'RKAP-2026-OPEX-SEC-01',
                'winner_vendor' => 'VND-DPT-002',
                'win_ratio' => 0.95,
                'days_ago' => 12,
                'items' => [
                    ['sku' => 'JSA-SEC-061', 'qty' => 1],
                    ['sku' => 'JSA-SEC-062', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-002', 'ratio' => 0.95, 'winner' => true, 'tech' => 96, 'days' => 30],
                    ['vendor' => 'VND-DPT-005', 'ratio' => 1.05, 'tech' => 88, 'days' => 35],
                ],
            ],
            [
                'stage' => 'GR_PENDING',
                'title' => 'Pengadaan Access Switch 48-Port PoE+ & Enterprise Wi-Fi 7 Gedung',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Digital',
                'description' => 'Peremajaan infrastruktur jaringan akses lantai 1 hingga lantai 8.',
                'coa' => '1210403',
                'budget' => 'RKAP-2026-CAPEX-TI-02',
                'winner_vendor' => 'VND-DPT-010',
                'win_ratio' => 0.94,
                'days_ago' => 11,
                'items' => [
                    ['sku' => 'BRG-NET-015', 'qty' => 8],
                    ['sku' => 'BRG-NET-017', 'qty' => 16],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-010', 'ratio' => 0.94, 'winner' => true, 'tech' => 94, 'days' => 14],
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.98, 'tech' => 92, 'days' => 14],
                ],
            ],

            // --- H. RECEIVING REJECTED BY QC (DEMO REJECTION HANDLING) ---
            [
                'stage' => 'GR_REJECTED',
                'title' => 'Pengadaan Paket ATK, Kertas FSC & Toner Original Triwulan II',
                'type' => 'GOODS',
                'method' => 'PENGADAAN_LANGSUNG',
                'department' => 'Divisi Umum, K3 & Logistik',
                'requester' => 'requester_ops',
                'description' => 'Kebutuhan operasional rutin perkantoran dan ruang cetak.',
                'coa' => '5140202',
                'budget' => 'RKAP-2026-OPEX-LOG-01',
                'winner_vendor' => 'VND-DPT-014',
                'win_ratio' => 0.96,
                'days_ago' => 10,
                'items' => [
                    ['sku' => 'BRG-ATK-056', 'qty' => 4],
                    ['sku' => 'BRG-ATK-057', 'qty' => 3],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-014', 'ratio' => 0.96, 'winner' => true, 'tech' => 86, 'days' => 5],
                ],
            ],

            // --- I. PO ISSUED (READY TO RECORD NEW RECEIVING!) ---
            [
                'stage' => 'PO_ISSUED',
                'title' => 'Kontrak Integrasi API Oracle Fusion ERP Procurement & Dashboard BI',
                'type' => 'SERVICE',
                'method' => 'TENDER_TERBUKA',
                'contract_type' => 'LUMP_SUM',
                'department' => 'Divisi TI & Digital',
                'approver' => 'approver_dir',
                'description' => 'Implementasi konektor Oracle OIC untuk sinkronisasi otomatis PR, PO, GRN & AP Invoice.',
                'coa' => '1220101',
                'budget' => 'RKAP-2026-CAPEX-ERP-01',
                'winner_vendor' => 'VND-DPT-005',
                'win_ratio' => 0.95,
                'days_ago' => 9,
                'items' => [
                    ['sku' => 'JSA-ERP-066', 'qty' => 1],
                    ['sku' => 'JSA-ERP-067', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-005', 'ratio' => 0.95, 'winner' => true, 'tech' => 96, 'days' => 60],
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.99, 'tech' => 92, 'days' => 65],
                ],
            ],
            [
                'stage' => 'PO_ISSUED',
                'title' => 'Pengadaan UPS Modular 100kVA & Bank Baterai VRLA Data Center',
                'type' => 'GOODS',
                'method' => 'TENDER_TERBUKA',
                'contract_type' => 'HARGA_SATUAN',
                'department' => 'Divisi Operasi & Teknik',
                'requester' => 'requester_ops',
                'description' => 'Upgrade sistem kelistrikan backup Data Center Utama.',
                'coa' => '1210501',
                'budget' => 'RKAP-2026-CAPEX-ENG-01',
                'winner_vendor' => 'VND-DPT-006',
                'win_ratio' => 0.96,
                'days_ago' => 8,
                'items' => [
                    ['sku' => 'BRG-ENG-033', 'qty' => 1],
                    ['sku' => 'BRG-ENG-038', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-006', 'ratio' => 0.96, 'winner' => true, 'tech' => 95, 'days' => 25],
                ],
            ],

            // --- J. ORACLE PR APPROVED (READY TO CONVERT TO PO & CONTRACT!) ---
            [
                'stage' => 'PR_ORACLE',
                'title' => 'Pengadaan Electric Forklift 2 Ton & Heavy Duty Pallet Racking Gudang',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi Operasi & Teknik',
                'requester' => 'requester_ops',
                'description' => 'Peningkatan kapasitas penyimpanan dan efisiensi bongkar muat gudang pusat.',
                'coa' => '1210501',
                'budget' => 'RKAP-2026-CAPEX-ENG-01',
                'winner_vendor' => 'VND-DPT-011',
                'win_ratio' => 0.94,
                'days_ago' => 7,
                'items' => [
                    ['sku' => 'BRG-LOG-052', 'qty' => 1],
                    ['sku' => 'BRG-LOG-053', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-011', 'ratio' => 0.94, 'winner' => true, 'tech' => 91, 'days' => 21],
                ],
            ],
            [
                'stage' => 'PR_ORACLE',
                'title' => 'Kontrak Layanan Managed SOC 24/7 (6 Bulan) & DevSecOps Review',
                'type' => 'SERVICE',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Keamanan Informasi',
                'description' => 'Pemantauan insiden siber 24/7 dan pengerasan pipeline CI/CD aplikasi internal.',
                'coa' => '5110201',
                'budget' => 'RKAP-2026-OPEX-SEC-01',
                'winner_vendor' => 'VND-DPT-002',
                'win_ratio' => 0.96,
                'days_ago' => 6,
                'items' => [
                    ['sku' => 'JSA-SEC-063', 'qty' => 6],
                    ['sku' => 'JSA-SEC-064', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-002', 'ratio' => 0.96, 'winner' => true, 'tech' => 97, 'days' => 10],
                ],
            ],

            // --- K. FPBJ SUBMITTED (MENUNGGU APPROVAL VP APPROVER -> ORACLE PR) ---
            [
                'stage' => 'FPBJ_SUBMITTED',
                'title' => 'Pengadaan 15 Unit Laptop Enterprise & 2 Video Conference Bar 4K',
                'type' => 'GOODS',
                'method' => 'PENGADAAN_LANGSUNG',
                'department' => 'Divisi TI & Digital',
                'description' => 'Peremajaan perangkat kerja tim digital dan ruang rapat hybrid.',
                'coa' => '1210405',
                'budget' => 'RKAP-2026-CAPEX-TI-03',
                'winner_vendor' => 'VND-DPT-003',
                'win_ratio' => 0.97,
                'days_ago' => 5,
                'items' => [
                    ['sku' => 'BRG-LPT-023', 'qty' => 15],
                    ['sku' => 'BRG-LPT-031', 'qty' => 2],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-003', 'ratio' => 0.97, 'winner' => true, 'tech' => 92, 'days' => 10],
                ],
            ],
            [
                'stage' => 'FPBJ_SUBMITTED',
                'title' => 'Renovasi & Fit-Out Command Center BUMN (80 m2) + Smart Display 75"',
                'type' => 'MIXED',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi Umum, K3 & Logistik',
                'requester' => 'requester_ops',
                'description' => 'Pembangunan ruang pemantauan terpadu operasi dan pengadaan BUMN.',
                'coa' => '1210602',
                'budget' => 'RKAP-2026-CAPEX-UMM-01',
                'winner_vendor' => 'VND-DPT-015',
                'win_ratio' => 0.95,
                'days_ago' => 4,
                'items' => [
                    ['sku' => 'JSA-KST-086', 'qty' => 80],
                    ['sku' => 'BRG-LPT-032', 'qty' => 2],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-015', 'ratio' => 0.95, 'winner' => true, 'tech' => 93, 'days' => 45],
                ],
            ],

            // --- L. FPBJ REJECTED (CONTOH PENOLAKAN APPROVAL) ---
            [
                'stage' => 'FPBJ_REJECTED',
                'title' => 'Pengadaan 10 Unit Mobile Workstation Engineering 16" Tahap Awal',
                'type' => 'GOODS',
                'method' => 'SELEKSI_TERBATAS',
                'department' => 'Divisi TI & Digital',
                'description' => 'Pengajuan perangkat komputasi tinggi untuk simulasi data.',
                'coa' => '1210405',
                'budget' => 'RKAP-2026-CAPEX-TI-03',
                'winner_vendor' => 'VND-DPT-003',
                'win_ratio' => 0.98,
                'days_ago' => 4,
                'rejection_reason' => 'Ditolak sementara: spesifikasi GPU terlalu tinggi untuk 6 user non-CAD; harap ajukan ulang dengan rasionalisasi 4 Workstation + 6 Laptop Enterprise.',
                'items' => [
                    ['sku' => 'BRG-LPT-024', 'qty' => 10],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-003', 'ratio' => 0.98, 'winner' => true, 'tech' => 91, 'days' => 14],
                ],
            ],

            // --- M. RFQ AWARDED (SIAP 1-KLIK LANJUT KE FPBJ!) ---
            [
                'stage' => 'RFQ_AWARDED',
                'title' => 'Paket Panel Surya Rooftop (PLTS) 50kWp & 2 EV Charging Station',
                'type' => 'GOODS',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi Operasi & Teknik',
                'description' => 'Inisiatif transisi energi bersih (Net Zero Emission) gedung kantor pusat BUMN.',
                'coa' => '1210501',
                'budget' => 'RKAP-2026-CAPEX-ENG-01',
                'winner_vendor' => 'VND-DPT-006',
                'win_ratio' => 0.93,
                'days_ago' => 3,
                'items' => [
                    ['sku' => 'BRG-ENG-037', 'qty' => 1],
                    ['sku' => 'BRG-ENG-040', 'qty' => 2],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-006', 'ratio' => 0.93, 'winner' => true, 'tech' => 96, 'days' => 40],
                    ['vendor' => 'VND-DPT-013', 'ratio' => 0.98, 'tech' => 89, 'days' => 45],
                    ['vendor' => 'VND-DPT-004', 'ratio' => 1.06, 'tech' => 85, 'days' => 50],
                ],
            ],

            // --- N. RFQ IN EVALUATION (PERBANDINGAN PENAWARAN VS HPS, ADA YANG > HPS!) ---
            [
                'stage' => 'RFQ_EVALUATION',
                'title' => 'Kontrak Pemeliharaan Preventive Precision AC & UPS Data Center (12 Bulan)',
                'type' => 'SERVICE',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi Umum, K3 & Logistik',
                'description' => 'Pemeliharaan berkala 12 bulan untuk 4 unit Precision AC dan 2 unit UPS 100kVA.',
                'coa' => '5120304',
                'budget' => 'RKAP-2026-OPEX-FAC-01',
                'days_ago' => 2,
                'items' => [
                    ['sku' => 'JSA-MNT-079', 'qty' => 12],
                    ['sku' => 'JSA-MNT-080', 'qty' => 4],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-004', 'ratio' => 0.94, 'tech' => 92, 'days' => 7, 'notes' => 'Teknisi bersertifikat K3 Listrik standby 24/7.'],
                    ['vendor' => 'VND-DPT-006', 'ratio' => 0.97, 'tech' => 94, 'days' => 10, 'notes' => 'Termasuk sparepart filter & laporan termografi kuartalan.'],
                    ['vendor' => 'VND-DPT-005', 'ratio' => 1.07, 'tech' => 87, 'days' => 14],
                ],
            ],
            [
                'stage' => 'RFQ_EVALUATION',
                'title' => 'Pengadaan All-Flash SAN Storage 100TB & HSM Kriptografi FIPS 140-3',
                'type' => 'GOODS',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi TI & Digital',
                'description' => 'Ekspansi storage database core dan pengamanan kunci kriptografi nasional.',
                'coa' => '1210402',
                'budget' => 'RKAP-2026-CAPEX-TI-01',
                'days_ago' => 1,
                'items' => [
                    ['sku' => 'BRG-TI-003', 'qty' => 1],
                    ['sku' => 'BRG-TI-010', 'qty' => 1],
                ],
                'quotations' => [
                    ['vendor' => 'VND-DPT-001', 'ratio' => 0.95, 'tech' => 95, 'days' => 21],
                    ['vendor' => 'VND-DPT-005', 'ratio' => 1.04, 'tech' => 90, 'days' => 30],
                ],
            ],

            // --- O. RFQ PUBLISHED (MENUNGGU PENAWARAN VENDOR DPT) ---
            [
                'stage' => 'RFQ_PUBLISHED',
                'title' => 'Pengadaan Jasa Kebersihan (Facility Management) & Pengamanan Gedung 6 Bulan',
                'type' => 'SERVICE',
                'method' => 'TENDER_TERBUKA',
                'department' => 'Divisi Umum, K3 & Logistik',
                'description' => 'Layanan terpadu kebersihan dan keamanan fisik Kantor Pusat & Gudang Logistik.',
                'coa' => '5120304',
                'budget' => 'RKAP-2026-OPEX-FAC-01',
                'days_ago' => 0,
                'items' => [
                    ['sku' => 'JSA-MNT-082', 'qty' => 6],
                    ['sku' => 'JSA-MNT-083', 'qty' => 6],
                ],
                'quotations' => [],
            ],
        ];

        foreach ($scenarios as $scenario) {
            $createScenario($scenario);
        }

        // Final bootstrap audit entry
        $audit->log('DEMO_DATASET_SEEDED', 'INFO', $users['admin'], 'System', 1, 'DEMO-100-ITEMS', [
            'catalog_items' => count($catalog),
            'coas' => count($coas),
            'budgets' => count($budgets),
            'vendors' => count($vendors),
            'scenarios' => count($scenarios),
        ]);
    }
}
