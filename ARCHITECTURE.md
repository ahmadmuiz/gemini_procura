# ARCHITECTURE.md — Arsitektur Sistem PROCURA BUMN

Dokumen ini menjelaskan arsitektur teknis, alur proses bisnis BUMN, integrasi Oracle ERP, skema data (ERD), dan arsitektur keamanan sebagai pedoman pengembangan lanjutan.

---

## 1. Arsitektur Tingkat Tinggi (High-Level System Architecture)

```mermaid
flowchart LR
    subgraph Client["Presentation Layer (Responsive Web & Mobile)"]
        ReactSPA["React + TypeScript SPA\n(Vite + Vanilla CSS Design System)"]
    end

    subgraph Backend["Application Layer (Laravel REST API v1)"]
        SecMW["SecurityHeaders + RateLimit + Sanctum Auth + RBAC Middleware"]
        Controllers["Domain Controllers\n(RFQ, FPBJ, PR, PO, Receiving, Invoice, Master, Audit)"]
        subgraph Services["Core Domain Services"]
            BudgetSvc["BudgetService\n(RKAP Control, Encumber, Realize)"]
            OracleSvc["OracleErpAdapterService\n(Fusion/EBS REST Payload & Sync)"]
            MatchSvc["ThreeWayMatchService\n(PO vs BAST vs Invoice)"]
            AuditSvc["AuditService\n(SHA-256 Tamper-Evident Chain)"]
        end
    end

    subgraph Storage["Data Persistence Layer"]
        SQLite[("SQLite Database\n(Dev/Staging)\nUpgradeable to PostgreSQL/Oracle DB")]
    end

    subgraph External["Enterprise Ecosystem"]
        OracleERP["Oracle ERP Cloud / EBS\n(Procurement PR/PO, Receiving, AP & GL)"]
    end

    ReactSPA -->|"HTTPS / JSON + Bearer Token"| SecMW
    SecMW --> Controllers
    Controllers --> BudgetSvc
    Controllers --> OracleSvc
    Controllers --> MatchSvc
    Controllers --> AuditSvc
    BudgetSvc --> SQLite
    MatchSvc --> SQLite
    AuditSvc --> SQLite
    OracleSvc -->|"REST API + Idempotency Key\n(Simulator / Production Adapter)"| OracleERP
```

---

## 2. Alur Proses Bisnis & State Machine (Procure-to-Pay BUMN)

```mermaid
sequenceDiagram
    autonumber
    actor Req as Requester / User
    actor Proc as Procurement Officer
    actor Appr as VP Approver (DoA)
    participant App as PROCURA BUMN (Laravel)
    participant Ora as Oracle ERP (PR/PO/AP)
    actor Wh as Tim PPHP / Gudang
    actor Fin as Finance / AP

    Proc->>App: Buat RFQ + Estimasi HPS (Barang/Jasa)
    Proc->>App: Input Penawaran Vendor DPT (validasi otomatis <= HPS)
    Proc->>App: Tetapkan Pemenang RFQ (AWARDED)
    Req->>App: Buat FPBJ (Pilih Akun COA + Pos Anggaran RKAP + Item)
    App-->>Req: Live Budget Check (Available >= Total FPBJ)
    Appr->>App: Approve FPBJ (Cek SoD != Requester & DoA Limit)
    App->>App: Encumber / Commit Saldo Anggaran RKAP
    App->>Ora: Sinkronisasi Purchase Requisition (PR + Oracle GL Charge Account)
    Ora-->>App: Return ORA-PR-YYYY-XXXXX (Funds Reserved)
    Proc->>App: Konversi PR -> PO & Kontrak / SPK (ISSUED)
    Wh->>App: Catat Receiving Barang (GRN) / Jasa (BAPP-SES)
    Wh->>App: Jalankan Check Terima Barang (Checklist QC + Accepted/Rejected Qty)
    App-->>Wh: Terbitkan BAST + Oracle Receipt Number
    Fin->>App: Buat Invoice dari BAST (Automated 3-Way Match + PPN/PPh)
    Fin->>App: Verifikasi & Posting ke Oracle AP
    App->>App: Realisasi Anggaran RKAP (Committed -> Realized)
    App->>Ora: Post AP Invoice (ORA-AP-YYYY-XXXXX)
    Fin->>App: Catat Pembayaran Lunas (PAID) & Tutup PO (CLOSED)
```

---

## 3. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ RFQS : creates
    USERS ||--o{ FPBJS : requests
    USERS ||--o{ FPBJS : approves
    USERS ||--o{ AUDIT_LOGS : triggers

    CHART_OF_ACCOUNTS ||--o{ BUDGETS : classifies
    CHART_OF_ACCOUNTS ||--o{ FPBJS : charges
    CHART_OF_ACCOUNTS ||--o{ PURCHASE_REQUISITIONS : charges
    CHART_OF_ACCOUNTS ||--o{ PURCHASE_ORDERS : charges
    CHART_OF_ACCOUNTS ||--o{ INVOICES : charges

    BUDGETS ||--o{ FPBJS : funds
    BUDGETS ||--o{ PURCHASE_REQUISITIONS : encumbers
    BUDGETS ||--o{ PURCHASE_ORDERS : tracks
    BUDGETS ||--o{ INVOICES : realizes

    VENDORS ||--o{ RFQ_QUOTATIONS : submits
    VENDORS ||--o{ PURCHASE_ORDERS : awarded
    VENDORS ||--o{ GOODS_RECEIPTS : delivers
    VENDORS ||--o{ INVOICES : bills

    RFQS ||--|{ RFQ_ITEMS : contains
    RFQS ||--o{ RFQ_QUOTATIONS : receives
    RFQS ||--o| FPBJS : converts_to

    FPBJS ||--|{ FPBJ_ITEMS : contains
    FPBJS ||--o| PURCHASE_REQUISITIONS : generates

    PURCHASE_REQUISITIONS ||--|{ PURCHASE_REQUISITION_ITEMS : contains
    PURCHASE_REQUISITIONS ||--o| PURCHASE_ORDERS : converts_to

    PURCHASE_ORDERS ||--|{ PURCHASE_ORDER_ITEMS : contains
    PURCHASE_ORDERS ||--o{ GOODS_RECEIPTS : fulfilled_by
    PURCHASE_ORDERS ||--o{ INVOICES : billed_by

    GOODS_RECEIPTS ||--|{ GOODS_RECEIPT_ITEMS : verifies
    GOODS_RECEIPTS ||--o| INVOICES : basis_for

    INVOICES ||--|{ INVOICE_ITEMS : details
```

---

## 4. Desain Integrasi Oracle ERP

Modul integrasi berada di `backend/app/Services/OracleErpAdapterService.php`. Dirancang dengan pola **Adapter Pattern** agar transisi dari mode `simulator` (pengembangan lokal/UAT) ke **Oracle Fusion Cloud REST API** atau **Oracle EBS Integrated SOA Gateway (ISG)** tidak memerlukan perubahan pada controller bisnis:

- **Idempotency**: Setiap Purchase Requisition menyimpan `oracle_idempotency_key` (UUID v4) agar mekanisme retry (`POST /purchase-requisitions/{id}/resync-oracle`) tidak menciptakan PR ganda di Oracle ERP.
- **Mapping GL Charge Account**: Setiap akun COA memiliki kolom `oracle_gl_combination` (format segmen contoh: `01.410.1210402.0000.000` -> `Company.Department.Account.SubAccount.Project`) yang dikirim pada setiap distribusi baris PR.
- **Auditability**: Payload request penuh (`oracle_payload_json`) dan response (`oracle_response_json`) disimpan agar tim finance/audit dapat menelusuri jejak integrasi per dokumen.
- **Ekstensi Produksi yang Disarankan**:
  - Tambahkan Laravel Queue (`jobs` table sudah siap) + exponential backoff untuk sinkronisasi asynchronous.
  - Gunakan OAuth 2.0 Client Credentials / mTLS antara Laravel API dan Oracle Integration Cloud (OIC).

---

## 5. Arsitektur Frontend Responsif (React + TypeScript)

- **Design System Berbasis Token CSS (`src/styles/design-system.css`)**:
  - Memisahkan warna brand, token status semantik, tipografi (`Plus Jakarta Sans` + `JetBrains Mono`), dan skala elevasi agar konsisten dan mudah di-theme sesuai identitas korporat BUMN tertentu.
- **Strategi Responsif Mobile-First**:
  - Desktop (`> 900px`): Fixed left navigation sidebar + sticky top bar + grid KPI 4 kolom + pipeline 6 langkah horizontal.
  - Tablet (`640px – 900px`): Collapsible off-canvas drawer sidebar + grid 2–3 kolom.
  - Mobile (`< 640px`): Drawer menu + tabel dengan smooth touch scrolling + modal adaptif + form 1 kolom untuk mendukung approval VP dan pencatatan Check Terima Barang di lapangan/gudang melalui ponsel.
- **Cross-Module Guided Handoff**:
  - Transisi dokumen terhubung langsung melalui tombol aksi kontekstual (`RFQ Awarded -> FPBJ`, `Oracle PR -> PO & Kontrak`, `PO -> Receiving`, `BAST -> Invoice 3-Way Match`) sehingga mengurangi kesalahan input manual.

---

## 6. Jalur Skalabilitas & Deployment Produksi

| Aspek | Konfigurasi Saat Ini (Repo Starter) | Rekomendasi Produksi BUMN |
| :--- | :--- | :--- |
| Database | SQLite (`database/database.sqlite`) | PostgreSQL 16 / Oracle DB dengan enkripsi at-rest (TDE) & replikasi HA |
| Cache & Queue | Database driver | Redis Sentinel untuk rate limiting terdistribusi, session, dan antrean Oracle sync |
| Autentikasi | Laravel Sanctum + Argon2id | Integrasi SSO Korporat (SAML 2.0 / OIDC Microsoft Entra ID / Keycloak) + MFA wajib untuk Approver & Finance |
| Penyimpanan Lampiran | Metadata terstruktur | Object Storage terenkripsi (S3/MinIO) + antivirus scanning (ClamAV) sebelum simpan dokumen kontrak/BAST/faktur |
| Observabilitas | Hash-chained `audit_logs` | Forwarding log terstruktur (JSON) ke SIEM korporat (Splunk / Elastic / QRadar) |
