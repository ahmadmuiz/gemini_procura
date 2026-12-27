# AGENT.md — Panduan AI Coding Agent & Developer Guidelines

Dokumen ini menjadi kontrak kerja wajib bagi AI Coding Agent maupun developer manusia yang mengembangkan repositori **PROCURA BUMN** (Enterprise e-Procurement & Oracle ERP Gateway).

## 1. Gambaran Sistem & Stack
- **Backend**: Laravel (PHP 8.3+) REST API (`/api/v1/*`) dengan Laravel Sanctum, terletak di `backend/`.
- **Frontend**: React + TypeScript + Vite + Vanilla CSS Design System (mobile-first), terletak di `frontend/`.
- **Database**: SQLite (`backend/database/database.sqlite`) untuk development/staging ringan; skema migrasi kompatibel dengan PostgreSQL/MySQL/Oracle DB untuk produksi.
- **Standar Proses Bisnis**: Pengadaan Barang & Jasa BUMN end-to-end dengan integrasi **Oracle ERP (Fusion/EBS Procurement & AP)**:
  1. `RFQ & Estimasi HPS` (Harga Perkiraan Sendiri + Evaluasi Penawaran Vendor)
  2. `FPBJ` (Formulir Permintaan Barang & Jasa + pemilihan Akun COA + kontrol Pagu RKAP)
  3. `Purchase Requisition (PR)` di sisi Oracle ERP (Charge Account GL Combination + Budget Encumbrance)
  4. `Purchase Order (PO) & Kontrak / SPK`
  5. `Receiving` (Barang `GRN/BAPB` & Jasa `BAPP/SES`) + mekanisme `Check Terima Barang` (Inspeksi PPHP / QC -> penerbitan `BAST`)
  6. `Invoice` + `3-Way Matching` (PO vs BAST Accepted Qty vs Invoice) + Realisasi RKAP + Posting `Oracle AP`

## 2. Peta Direktori Penting
- `backend/database/migrations/` — Skema relasional lengkap termasuk tabel `audit_logs` berantai hash SHA-256.
- `backend/app/Models/` — Eloquent models dengan mass-assignment `$fillable` eksplisit.
- `backend/app/Services/`:
  - `BudgetService.php` — Pengecekan ketersediaan RKAP, `encumber()` saat PR, dan `realize()` saat Invoice posted.
  - `OracleErpAdapterService.php` — Pembentuk payload JSON standar Oracle Fusion Procurement REST API & generator referensi Oracle.
  - `ThreeWayMatchService.php` — Mesin verifikasi 3-Way Matching otomatis (`PO` vs `BAST Accepted Qty` vs `Invoice`).
  - `AuditService.php` — Logger audit trail immutable dengan rantai kriptografi SHA-256 (`prev_hash` -> `record_hash`).
- `backend/app/Http/Middleware/`:
  - `SecurityHeadersMiddleware.php` — Header keamanan OWASP/ISO (`CSP`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `HSTS`).
  - `RoleMiddleware.php` — Enforcement RBAC ketat pada setiap route API.
- `backend/app/Http/Controllers/Api/V1/` — Controller modular per domain pengadaan.
- `frontend/src/styles/design-system.css` — Token warna, tipografi, komponen responsif (jangan pakai Tailwind ad-hoc kecuali diminta).
- `frontend/src/pages/` — Halaman terpisah per tahap proses bisnis.

## 3. Aturan Wajib Keamanan (ISO/IEC 27001 & OWASP ASVS L2)
Setiap perubahan kode oleh agent **WAJIB** mematuhi aturan berikut:
1. **Jangan pernah mematikan Segregation of Duties (SoD)**:
   - Pemohon FPBJ (`requested_by`) tidak boleh menyetujui FPBJ miliknya sendiri (`FpbjController::approve`).
   - Penawaran vendor di atas HPS (`exceeds_hps = true`) tidak boleh ditetapkan sebagai pemenang RFQ.
   - Invoice tidak boleh dibuat dari penerimaan yang belum lulus `Check Terima Barang` (`PENDING_INSPECTION` / `REJECTED`).
   - Posting ke Oracle AP wajib mensyaratkan `three_way_match_status === 'MATCHED'`.
2. **Validasi Input & Proteksi Injeksi (OWASP A03)**:
   - Gunakan `$request->validate(...)` atau FormRequest untuk semua endpoint mutasi.
   - Gunakan Eloquent ORM / parameter binding; **dilarang keras** menggabungkan input pengguna ke raw SQL.
3. **Kredensial & Rahasia (OWASP A02 / A07)**:
   - Pertahankan hashing default `argon2id` di `backend/config/hashing.php`.
   - Jangan pernah mencetak password, bearer token, atau secret di log/audit metadata (`AuditService::sanitizeMetadata` harus tetap aktif).
   - Jangan pernah commit file `.env` yang berisi secret produksi.
4. **Audit Trail Immutable (OWASP A09 / ISO 27001 A.8.15)**:
   - Setiap aksi mutasi bisnis (create, approve, reject, inspect, post, pay) dan aksi autentikasi wajib memanggil `AuditService::log(...)`.
   - Jangan pernah menambahkan endpoint `UPDATE` atau `DELETE` pada tabel `audit_logs`.
5. **Integritas Keuangan & Anggaran**:
   - Semua operasi yang menyentuh saldo anggaran (`BudgetService`) dan status lintas tabel wajib dibungkus `DB::transaction(...)`.

## 4. Perintah Pengembangan & Pengujian
```bash
# Backend (dari direktori backend/)
php artisan migrate:fresh --seed
php artisan test
php artisan serve --host=127.0.0.1 --port=8000

# Frontend (dari direktori frontend/)
npm install
npm run dev
npm run build
```

## 5. Konvensi Penambahan Fitur Baru
1. Tambahkan migrasi baru secara inkremental (hindari mengubah migrasi lama yang sudah dirilis).
2. Daftarkan route baru di `backend/routes/api.php` lengkap dengan middleware `auth:sanctum`, `throttle`, dan `role:...`.
3. Pastikan setiap fitur baru memiliki test feature PHPUnit di `backend/tests/Feature/` yang menguji **happy path**, **RBAC/SoD negative path**, dan **integritas audit trail**.
4. Perbarui `ARCHITECTURE.md` dan `SECURITY.md` jika menambah entitas data atau integrasi eksternal baru.
