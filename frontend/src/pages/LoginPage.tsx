import React, { useState } from 'react';
import { Eye, EyeOff, Lock, ShieldCheck, Building2, CheckCircle2 } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const DEMO_ACCOUNTS = [
  { role: 'admin', label: 'Admin Sistem', email: 'admin@bumn-eproc.id', desc: 'Akses penuh & konfigurasi' },
  { role: 'requester', label: 'Requester (TI)', email: 'requester@bumn-eproc.id', desc: 'Buat RFQ & FPBJ' },
  { role: 'procurement', label: 'Procurement Officer', email: 'procurement@bumn-eproc.id', desc: 'RFQ, HPS, PO & Kontrak' },
  { role: 'approver', label: 'VP Approver (DoA)', email: 'approver@bumn-eproc.id', desc: 'Approve FPBJ -> Oracle PR' },
  { role: 'warehouse', label: 'Tim PPHP / Gudang', email: 'warehouse@bumn-eproc.id', desc: 'Receiving & Check Terima' },
  { role: 'finance', label: 'Finance & AP', email: 'finance@bumn-eproc.id', desc: 'Invoice 3-Way Match & AP' },
];

export function LoginPage() {
  const { login } = useAuth();
  const [email, setEmail] = useState('admin@bumn-eproc.id');
  const [password, setPassword] = useState('BumnProc#2026!');
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      await login(email, password);
    } catch (err: any) {
      setError(err?.message || 'Gagal melakukan autentikasi.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="login-page">
      <section className="login-hero">
        <div>
          <div className="flex-row" style={{ marginBottom: 28 }}>
            <div className="brand-mark">PB</div>
            <div>
              <div style={{ fontWeight: 800, fontSize: 18, letterSpacing: '-0.02em' }}>PROCURA BUMN</div>
              <div style={{ fontSize: 12, color: 'rgba(255,255,255,0.72)' }}>
                Enterprise e-Procurement & Oracle ERP Gateway
              </div>
            </div>
          </div>

          <h1 style={{ fontSize: 32, fontWeight: 800, lineHeight: 1.2, letterSpacing: '-0.03em', marginBottom: 16 }}>
            Tata Kelola Pengadaan Barang & Jasa BUMN End-to-End
          </h1>
          <p style={{ color: 'rgba(255,255,255,0.82)', fontSize: 14.5, maxWidth: 520, lineHeight: 1.65 }}>
            Mengintegrasikan proses pengadaan standar BUMN mulai dari RFQ & Estimasi HPS, FPBJ berbasis COA & Pagu RKAP,
            pembentukan Purchase Requisition di Oracle ERP, PO & Kontrak, Receiving (Barang/Jasa) dengan mekanisme Check
            Terima Barang (BAST), hingga 3-Way Matching Invoice.
          </p>

          <div style={{ display: 'grid', gap: 12, marginTop: 32, maxWidth: 520 }}>
            {[
              'Kontrol Anggaran RKAP & Akun COA (Oracle GL Combination) sejak FPBJ/PR',
              'Segregation of Duties (SoD) & Delegation of Authority (DoA) otomatis',
              'Keamanan ISO/IEC 27001 & OWASP ASVS (Argon2id, Lockout, Hash-Chained Audit)',
            ].map((item) => (
              <div key={item} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13.5 }}>
                <CheckCircle2 size={18} color="#34d399" style={{ flexShrink: 0 }} />
                <span>{item}</span>
              </div>
            ))}
          </div>
        </div>

        <div
          style={{
            marginTop: 36,
            paddingTop: 18,
            borderTop: '1px solid rgba(255,255,255,0.14)',
            fontSize: 12,
            color: 'rgba(255,255,255,0.68)',
            display: 'flex',
            justifyContent: 'space-between',
            flexWrap: 'wrap',
            gap: 8,
          }}
        >
          <span>Backend: Laravel API + SQLite</span>
          <span>Security Baseline: ISO 27001 · OWASP Top 10</span>
        </div>
      </section>

      <section className="login-panel">
        <div className="login-card">
          <div className="flex-between" style={{ marginBottom: 18 }}>
            <div>
              <h2 style={{ fontSize: 20, fontWeight: 800, letterSpacing: '-0.02em' }}>Masuk ke Portal</h2>
              <p className="muted">Gunakan kredensial korporat BUMN Anda</p>
            </div>
            <Building2 size={24} color="#0c2d48" />
          </div>

          {error && (
            <div className="alert alert-danger" style={{ marginBottom: 16 }}>
              <span>{error}</span>
            </div>
          )}

          <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
            <div className="form-group">
              <label className="form-label" htmlFor="login-email">
                Email Korporat
              </label>
              <input
                id="login-email"
                type="email"
                className="form-input"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                required
                autoComplete="username"
              />
            </div>

            <div className="form-group">
              <label className="form-label" htmlFor="login-password">
                Kata Sandi
              </label>
              <div style={{ position: 'relative' }}>
                <input
                  id="login-password"
                  type={showPassword ? 'text' : 'password'}
                  className="form-input"
                  style={{ paddingRight: 40 }}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  required
                  autoComplete="current-password"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label="Toggle password visibility"
                  style={{
                    position: 'absolute',
                    right: 10,
                    top: '50%',
                    transform: 'translateY(-50%)',
                    background: 'none',
                    border: 'none',
                    cursor: 'pointer',
                    color: '#64748b',
                  }}
                >
                  {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                </button>
              </div>
            </div>

            <button
              id="login-submit-btn"
              type="submit"
              className="btn btn-primary btn-full"
              disabled={submitting}
              style={{ padding: '11px 16px', marginTop: 4 }}
            >
              <Lock size={15} />
              {submitting ? 'Memverifikasi Kredensial...' : 'Masuk dengan Autentikasi Aman'}
            </button>
          </form>

          <div
            style={{
              marginTop: 20,
              paddingTop: 16,
              borderTop: '1px solid var(--border-subtle)',
            }}
          >
            <div className="flex-between">
              <span style={{ fontSize: 12, fontWeight: 700, color: 'var(--text-secondary)' }}>
                Akun Demo RBAC (Uji Segregation of Duties)
              </span>
              <span className="mono" style={{ fontSize: 11, color: 'var(--text-muted)' }}>
                Pass: BumnProc#2026!
              </span>
            </div>
            <div className="demo-roles-grid">
              {DEMO_ACCOUNTS.map((acc) => (
                <button
                  key={acc.role}
                  type="button"
                  className="demo-role-btn"
                  onClick={() => {
                    setEmail(acc.email);
                    setPassword('BumnProc#2026!');
                  }}
                >
                  <div style={{ fontSize: 12, fontWeight: 700, color: 'var(--brand-900)' }}>{acc.label}</div>
                  <div style={{ fontSize: 11, color: 'var(--text-muted)' }}>{acc.desc}</div>
                </button>
              ))}
            </div>
          </div>

          <div
            className="flex-row"
            style={{
              marginTop: 16,
              padding: '10px 12px',
              background: 'var(--accent-50)',
              borderRadius: 'var(--radius-sm)',
              fontSize: 11.5,
              color: 'var(--accent-700)',
            }}
          >
            <ShieldCheck size={16} style={{ flexShrink: 0 }} />
            <span>Dilindungi Argon2id, Rate Limiting, Lockout 5x gagal (OWASP A07), & Token TTL 120 menit.</span>
          </div>
        </div>
      </section>
    </div>
  );
}
