# SECURITY.md — Pedoman Keamanan Aplikasi (ISO/IEC 27001 & OWASP ASVS / Top 10)

Dokumen ini menjadi acuan kontrol keamanan yang telah diimplementasikan dan pedoman *secure coding* bagi pengembangan lanjutan **PROCURA BUMN**.

---

## 1. Matriks Kepatuhan ISO/IEC 27001:2022 & OWASP Top 10 (2021) / ASVS L2

| Standar / Kontrol | Risiko yang Dimigasi | Implementasi pada Repositori |
| :--- | :--- | :--- |
| **OWASP A01** — Broken Access Control / **ISO A.5.3** | Privilege escalation, persetujuan sepihak (fraud) | `RoleMiddleware` pada seluruh route mutasi; **Segregation of Duties (SoD)** mencegah requester menyetujui FPBJ sendiri; pengecekan batas kewenangan **DoA (`approval_limit`)**. |
| **OWASP A02** — Cryptographic Failures / **ISO A.8.24** | Kebocoran hash sandi & lemahnya penyimpanan kredensial | Hashing **Argon2id** (`backend/config/hashing.php`, memory 64MB, time 4) sesuai OWASP Password Storage Cheat Sheet; tidak ada rahasia hardcoded di kode sumber. |
| **OWASP A03** — Injection / **ASVS V5** | SQL Injection, XSS, Mass Assignment | Eloquent ORM parameterized queries; validasi input ketat pada setiap endpoint; `$fillable` eksplisit di semua Model; React auto-escaping untuk mencegah XSS. |
| **OWASP A04** — Insecure Design / **ISO A.8.25** | Manipulasi HPS, over-budget, tagihan fiktif | Validasi bisnis server-side: penawaran `> HPS` ditolak otomatis; `BudgetService` mengecek & mengunci saldo RKAP dalam `DB::transaction`; `ThreeWayMatchService` memverifikasi `PO` vs `BAST Accepted Qty` vs `Invoice`. |
| **OWASP A05** — Security Misconfiguration / **ASVS V14** | Clickjacking, MIME sniffing, CORS terbuka, info leak | `SecurityHeadersMiddleware` (`CSP`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `HSTS`, penghapusan `X-Powered-By`); CORS allowlist ketat (`backend/config/cors.php`). |
| **OWASP A07** — Identification & Auth Failures / **ISO A.8.5** | Brute force, credential stuffing, session hijacking | Rate limiting (`throttle:10,1`) pada login; **Account Lockout** 15 menit setelah 5 gagal login; pesan error generik anti-enumerasi akun; Sanctum token expiry **120 menit** + prefix `bumn_eproc_`; rotasi sandi mencabut sesi lain. |
| **OWASP A09** — Security Logging & Monitoring / **ISO A.8.15** | Penghapusan/manipulasi jejak audit pengadaan | `AuditService` menulis tabel `audit_logs` bersifat append-only dengan **SHA-256 hash chain (`prev_hash` -> `record_hash`)** + redaksi otomatis field sensitif (`password`, `token`, `secret`). |

---

## 2. Kebijakan Kredensial & Manajemen Sesi

1. **Kompleksitas Kata Sandi (OWASP ASVS V2.1)**:
   - Minimal 12 karakter, wajib memuat huruf besar, huruf kecil, angka, dan karakter simbol (`Password::min(12)->mixedCase()->numbers()->symbols()`).
   - Wajib berbeda dari kata sandi sebelumnya saat penggantian.
2. **Penyimpanan Token di Frontend**:
   - Token akses disimpan pada `sessionStorage` (bukan `localStorage` permanen) dan otomatis dihapus saat logout atau tab ditutup.
   - Untuk deployment satu domain (same-site), disarankan mengaktifkan mode **Sanctum Stateful Cookie (`HttpOnly`, `Secure`, `SameSite=Strict`)** untuk mitigasi XSS lebih lanjut.
3. **Pengelolaan Rahasia (Secrets Management)**:
   - `APP_KEY`, kredensial database produksi, dan kredensial OAuth Oracle ERP wajib dikelola melalui secret manager (Vault / KMS / environment variable terenkripsi), tidak pernah ditulis ke Git.

---

## 3. Checklist Secure Coding untuk Pengembangan Berikutnya

- [ ] Setiap endpoint baru wajib dilindungi `auth:sanctum` dan middleware `role:...` sesuai prinsip *least privilege*.
- [ ] Setiap perubahan state dokumen pengadaan wajib memverifikasi state sebelumnya (*state-machine guard*) dan dibungkus `DB::transaction`.
- [ ] Jika menambahkan fitur upload lampiran (PDF kontrak, faktur pajak, foto BAST):
  - Validasi MIME type aktual (magic bytes), bukan hanya ekstensi file.
  - Batasi ukuran file (mis. maks 10MB), simpan di luar direktori publik `public/`, dan hasilkan nama file acak (UUID).
- [ ] Jalankan pemindaian dependensi berkala: `composer audit` dan `npm audit` pada pipeline CI/CD.
- [ ] Pastikan `APP_DEBUG=false` pada seluruh environment non-lokal agar stack trace tidak terekspos ke klien.
