# PROCURA BUMN — Aplikasi e-Procurement Standar BUMN & Oracle ERP Gateway

Aplikasi **Procure-to-Pay (P2P)** enterprise berbasis standar tata kelola pengadaan barang dan jasa BUMN (Good Corporate Governance), dibangun menggunakan **Laravel (REST API)**, **React + TypeScript (Responsive Web & Mobile UI)**, dan **SQLite**, dengan baseline keamanan mengacu pada **ISO/IEC 27001** dan **OWASP ASVS / Top 10**.

---

## Alur Proses Bisnis (End-to-End BUMN Procurement)

1. **RFQ (Request for Quotation) & Estimasi HPS**
   - Penyusunan paket pengadaan Barang (`GOODS`), Jasa (`SERVICE`), atau Campuran (`MIXED`) beserta rincian item dan **Harga Perkiraan Sendiri (HPS)** termasuk PPN 11%.
   - Pencatatan dan perbandingan penawaran dari vendor **DPT (Daftar Penyedia Terseleksi)** terhadap batas HPS.
   - Penawaran yang melebihi HPS otomatis ditandai `exceeds_hps = true` (`REJECTED`) dan dicegah untuk dimenangkan.
2. **FPBJ (Formulir Permintaan Barang dan Jasa) + COA & Budget RKAP**
   - Konversi langsung dari RFQ yang dimenangkan atau pengajuan baru.
   - Pemilihan wajib **Akun COA (Chart of Accounts)** lengkap dengan **Oracle GL Charge Account Combination** serta **Pos Anggaran RKAP / Cost Center**.
   - Pengecekan ketersediaan pagu anggaran secara real-time sebelum FPBJ dapat diajukan.
   - Persetujuan berjenjang dengan kontrol **Segregation of Duties (SoD)** (pemohon tidak boleh menyetujui FPBJ miliknya sendiri) dan batas **Delegation of Authority (DoA)**.
3. **Purchase Requisition (PR) — Integrasi Sisi Oracle ERP**
   - Persetujuan FPBJ otomatis melakukan *encumbrance* (komitmen anggaran RKAP) dan membentuk **Purchase Requisition** sekaligus menyinkronkannya ke sisi **Oracle ERP** (`ORA-PR-YYYY-XXXXX`).
   - Dilengkapi **Oracle ERP Integration Inspector** untuk meninjau payload JSON standar Oracle Fusion Procurement REST API beserta idempotency key.
4. **Purchase Order (PO) & Kontrak / SPK**
   - Pembentukan PO resmi (`PO/YYYY/XXXX` & `ORA-PO-YYYY-XXXXX`) serta dokumen **Kontrak / SPK** (`LUMP_SUM`, `HARGA_SATUAN`, `KONTRAK_PAYUNG`, `SPK`), lengkap dengan masa berlaku, Term of Payment (TOP), lokasi serah terima, dan klausul SLA/denda.
5. **Receiving (Barang & Jasa) + Mekanisme Check Terima Barang (QC / BAST)**
   - Mendukung penerimaan **Barang (`GRN/BAPB`)** dan **Jasa (`BAPP/SES - Service Entry Sheet`)**, termasuk *partial receiving*.
   - **Mekanisme Check Terima Barang (Inspeksi Tim PPHP / QC)**: checklist 5 poin verifikasi (spesifikasi, kuantitas, kondisi fisik/deliverable, kelengkapan dokumen, uji fungsi/UAT), penetapan `Accepted Qty` vs `Rejected Qty`, hingga penerbitan otomatis **BAST (Berita Acara Serah Terima)** dan referensi Oracle Receipt.
6. **Invoice & 3-Way Matching -> Oracle AP**
   - Pembuatan Invoice hanya diizinkan dari penerimaan yang telah lolos Check Terima Barang (`BAST` terbit), berdasarkan `Accepted Qty`.
   - **Automated 3-Way Matching Engine** memverifikasi kecocokan `PO` vs `BAST Accepted Qty` vs `Invoice Vendor`.
   - Perhitungan otomatis **PPN 11%** dan **PPh Pasal 22 / 23 / 4(2)**, verifikasi Finance, pemindahan saldo anggaran dari `committed` menjadi `realized`, dan posting ke **Oracle Accounts Payable (`ORA-AP-YYYY-XXXXX`)**.

---

## Fitur Keamanan (ISO/IEC 27001 & OWASP Top 10 / ASVS)

- **Kredensial Kuat**: Hashing password menggunakan **Argon2id** (`config/hashing.php`), kebijakan kompleksitas kata sandi minimal 12 karakter (huruf besar, kecil, angka, simbol), serta pencabutan token sesi lain saat rotasi sandi.
- **Proteksi Brute-Force (OWASP A07)**: Rate limiting pada `/api/v1/auth/login` + penguncian akun otomatis 15 menit setelah 5 kali percobaan gagal beruntun.
- **Session & Token Hardening**: Laravel Sanctum Bearer Token dengan masa berlaku terbatas (`120 menit`), prefix deteksi secret (`bumn_eproc_`), dan pencabutan eksplisit saat logout.
- **RBAC & Segregation of Duties (OWASP A01 / ISO 27001 A.5.3)**: Enam peran terpisah (`admin`, `requester`, `procurement`, `approver`, `warehouse`, `finance`) + pemisahan tegas pemohon vs penyetuju.
- **HTTP Security Headers**: Middleware khusus yang menambahkan `Content-Security-Policy`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, dan `Strict-Transport-Security`.
- **Tamper-Evident Immutable Audit Log (OWASP A09 / ISO 27001 A.8.15)**: Setiap aksi login dan transaksi bisnis dicatat pada tabel `audit_logs` dengan rantai hash kriptografi **SHA-256 (`prev_hash` -> `record_hash`)** yang dapat diverifikasi integritasnya secara real-time.

Detail lengkap tersedia di [ARCHITECTURE.md](./ARCHITECTURE.md), [SECURITY.md](./SECURITY.md), dan [AGENT.md](./AGENT.md).

---

## Cara Menjalankan Secara Lokal

### Prasyarat
- PHP `>= 8.3` dengan ekstensi `pdo_sqlite`, `sqlite3`, `sodium`, `mbstring`, `openssl`
- Composer `>= 2.x`
- Node.js `>= 20.x` & npm

### 1. Setup & Jalankan Backend Laravel (SQLite)
```bash
cd backend
composer install
cp .env.example .env   # (jika belum ada .env)
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

### 2. Setup & Jalankan Frontend React (Vite)
```bash
cd frontend
npm install
npm run dev
```
Akses aplikasi melalui `http://localhost:5173` (Vite otomatis meneruskan panggilan `/api/*` ke backend Laravel di port `8000`).

### 3. Menjalankan Automated Tests (PHPUnit)
```bash
cd backend
php artisan test
```

---

## Akun Demo RBAC (Environment Development / Seeder)

> **Catatan Keamanan**: Kredensial berikut hanya untuk environment pengembangan/demo lokal yang dihasilkan oleh `ProcurementSeeder`. Pada environment produksi, seeder demo wajib dinonaktifkan dan akun harus diprovisioning melalui SSO/LDAP korporat atau rotasi sandi wajib saat login pertama.

Password default seeder (`SEED_DEFAULT_PASSWORD`): `BumnProc#2026!`

| Peran (Role) | Email | Kewenangan Utama |
| :--- | :--- | :--- |
| `admin` | `admin@bumn-eproc.id` | Akses penuh sistem, master data, & audit keamanan (DoA Rp 25M) |
| `requester` | `requester@bumn-eproc.id` | Pengajuan RFQ & FPBJ Divisi TI & Digital |
| `requester` | `requester.ops@bumn-eproc.id` | Pengajuan RFQ & FPBJ Divisi Umum, K3 & Logistik |
| `procurement` | `procurement@bumn-eproc.id` | Evaluasi HPS/RFQ, penawaran vendor, penerbitan PO & Kontrak |
| `approver` | `approver@bumn-eproc.id` | VP Approver — Persetujuan FPBJ (DoA Rp 5 Miliar) -> Generate Oracle PR |
| `approver` | `direktur@bumn-eproc.id` | Direktur Keuangan — Persetujuan FPBJ (DoA Rp 25 Miliar) |
| `warehouse` | `warehouse@bumn-eproc.id` | Receiving (GRN/BAPP) & Check Terima Barang / PPHP (BAST) |
| `finance` | `finance@bumn-eproc.id` | Invoice 3-Way Matching, Posting Oracle AP, & Pembayaran |
| `auditor` | `spi@bumn-eproc.id` | Satuan Pengawasan Intern (SPI) — Audit GCG & SHA-256 Audit Trail |

### Dataset Sampling Demo (`ProcurementSeeder`)
- **100 Master Katalog Item**: 60 Master Barang (`GOODS`) + 40 Master Jasa (`SERVICE`) lintas 15+ kategori dan beragam satuan (`Unit`, `Set`, `Paket`, `Box`, `Lot`, `Bulan`, `Tahun`, `Lisensi`, `Orang-Hari`, `Kunjungan`, `m2`, `Pax`).
- **14 Akun COA** (CAPEX & OPEX dengan *Oracle GL Charge Account Combination*), **14 Akun Kegiatan / RKAP 2026** (Total Pagu Rp 34,7 Miliar), dan **16 Vendor DPT**.
- **23 Skenario Transaksi Lengkap**: RFQ (`PUBLISHED`, `EVALUATION` termasuk penawaran `> HPS`, `AWARDED`, `CONVERTED_TO_FPBJ`), FPBJ (`SUBMITTED`, `REJECTED`, `PR_CREATED`), Oracle PR (`ORACLE_APPROVED`, `PO_CREATED`), PO & Kontrak (`ISSUED`, `PARTIALLY_RECEIVED`, `FULLY_RECEIVED`, `CLOSED`), Receiving Parsial/Penuh/Partially Accepted/Rejected/Pending QC (Barang `GRN` & Jasa `BAPP/SES`), serta Invoice (`VARIANCE_DETECTED`, `VERIFIED`, `POSTED_TO_ORACLE_AP`, `PAID`).

---

## Daftar Endpoint API Utama (`/api/v1`)

| Modul | Method & Endpoint | Fungsi |
| :--- | :--- | :--- |
| Auth | `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/change-password` | Autentikasi, rotasi sandi, pencabutan token |
| Dashboard | `GET /dashboard/summary` | KPI pipeline, utilisasi RKAP, integritas audit chain |
| Master Data | `GET/POST /master/{coas,budgets,vendors,catalog-items}` | Master COA, RKAP, Vendor DPT, Katalog Barang/Jasa |
| RFQ & HPS | `GET/POST /rfqs`, `POST /rfqs/{id}/quotations`, `POST /rfqs/{id}/award` | Pengelolaan RFQ, HPS, & evaluasi penawaran |
| FPBJ | `GET/POST /fpbjs`, `POST /fpbjs/{id}/approve`, `POST /fpbjs/{id}/reject` | FPBJ dengan cek COA/RKAP & approval ke Oracle PR |
| Oracle PR | `GET /purchase-requisitions`, `GET /purchase-requisitions/{id}`, `POST /.../resync-oracle` | Pelacakan PR Oracle ERP & payload inspector |
| PO & Kontrak | `GET /purchase-orders`, `POST /purchase-orders/from-pr` | Penerbitan PO & Kontrak/SPK dari PR |
| Receiving & QC | `GET/POST /goods-receipts`, `POST /goods-receipts/{id}/inspect` | Receiving Barang/Jasa & Check Terima Barang (BAST) |
| Invoice | `GET /invoices`, `POST /invoices/from-receipt`, `POST /invoices/{id}/verify-post`, `POST /invoices/{id}/mark-paid` | 3-Way Matching, realisasi budget, Oracle AP, Paid |
| Audit | `GET /audit-logs` | Audit log immutable & verifikasi rantai hash SHA-256 |
