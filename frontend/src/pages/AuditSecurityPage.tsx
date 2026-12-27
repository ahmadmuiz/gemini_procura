import React, { useEffect, useState } from 'react';
import { KeyRound, ShieldCheck, ShieldAlert } from 'lucide-react';
import { apiRequest, formatDate, statusBadgeClass } from '../api/client';

interface AuditSecurityPageProps {
  notify: (msg: string, isError?: boolean) => void;
}

export function AuditSecurityPage({ notify }: AuditSecurityPageProps) {
  const [data, setData] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [savingPw, setSavingPw] = useState(false);

  const loadData = () => {
    setLoading(true);
    apiRequest('/audit-logs')
      .then(setData)
      .catch((err) => notify(err.message, true))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadData();
  }, []);

  const handlePasswordChange = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingPw(true);
    try {
      const res = await apiRequest('/auth/change-password', {
        method: 'POST',
        body: JSON.stringify({
          current_password: currentPassword,
          new_password: newPassword,
          new_password_confirmation: confirmPassword,
        }),
      });
      notify(res.message);
      setCurrentPassword('');
      setNewPassword('');
      setConfirmPassword('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    } finally {
      setSavingPw(false);
    }
  };

  return (
    <>
      <div>
        <h2 style={{ fontSize: 17, fontWeight: 800 }}>Keamanan Sistem & Immutable Audit Trail (ISO 27001 & OWASP ASVS)</h2>
        <p className="muted">
          Verifikasi rantai hash SHA-256 anti-manipulasi, postur kontrol keamanan aplikasi, dan rotasi kredensial standar ISO
        </p>
      </div>

      {data && (
        <div className="grid-2">
          <div className="card">
            <div className="card-header">
              <div>
                <h3 className="card-title">Kontrol Keamanan Aktif (ISO/IEC 27001 & OWASP Top 10)</h3>
                <p className="card-subtitle">Status baseline secure coding & credential management</p>
              </div>
              {data.chain_integrity?.chain_valid ? (
                <span className="badge badge-success">
                  <ShieldCheck size={13} /> HASH CHAIN VALID ({data.chain_integrity.total_records} records)
                </span>
              ) : (
                <span className="badge badge-danger">
                  <ShieldAlert size={13} /> INTEGRITY ALERT
                </span>
              )}
            </div>
            <div className="card-body" style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              {Object.entries(data.security_controls || {}).map(([key, val]) => (
                <div
                  key={key}
                  className="flex-between"
                  style={{ paddingBottom: 8, borderBottom: '1px solid var(--border-subtle)' }}
                >
                  <span style={{ fontWeight: 600, fontSize: 12.5, textTransform: 'uppercase', color: 'var(--text-secondary)' }}>
                    {key.replace(/_/g, ' ')}
                  </span>
                  <span className="mono" style={{ fontSize: 12, textAlign: 'right', maxWidth: '62%' }}>
                    {String(val)}
                  </span>
                </div>
              ))}
              <div className="muted mono" style={{ fontSize: 11, wordBreak: 'break-all' }}>
                Latest SHA-256 Chain Head: {data.chain_integrity?.latest_hash}
              </div>
            </div>
          </div>

          <div className="card">
            <div className="card-header">
              <div>
                <h3 className="card-title">Rotasi Kata Sandi Standar ISO / OWASP ASVS V2.1</h3>
                <p className="card-subtitle">Minimal 12 karakter, huruf besar/kecil, angka, dan simbol; mencabut sesi lain</p>
              </div>
              <KeyRound size={18} color="#0c2d48" />
            </div>
            <div className="card-body">
              <form onSubmit={handlePasswordChange} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                <div className="form-group">
                  <label className="form-label">Kata Sandi Saat Ini</label>
                  <input
                    type="password"
                    className="form-input"
                    value={currentPassword}
                    onChange={(e) => setCurrentPassword(e.target.value)}
                    required
                  />
                </div>
                <div className="form-group">
                  <label className="form-label">Kata Sandi Baru (Min. 12 Karakter Kompleks)</label>
                  <input
                    type="password"
                    className="form-input"
                    value={newPassword}
                    onChange={(e) => setNewPassword(e.target.value)}
                    required
                    minLength={12}
                  />
                </div>
                <div className="form-group">
                  <label className="form-label">Konfirmasi Kata Sandi Baru</label>
                  <input
                    type="password"
                    className="form-input"
                    value={confirmPassword}
                    onChange={(e) => setConfirmPassword(e.target.value)}
                    required
                    minLength={12}
                  />
                </div>
                <button type="submit" className="btn btn-primary" disabled={savingPw}>
                  {savingPw ? 'Memperbarui dengan Argon2id...' : 'Perbarui Kata Sandi & Cabut Sesi Lain'}
                </button>
              </form>
            </div>
          </div>
        </div>
      )}

      <div className="card">
        <div className="card-header">
          <div>
            <h3 className="card-title">Immutable Audit Log Ledger</h3>
            <p className="card-subtitle">Setiap entri terhubung secara kriptografis melalui SHA-256 (prev_hash → record_hash)</p>
          </div>
        </div>
        {loading ? (
          <div className="card-body">Memuat audit log...</div>
        ) : (
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>ID & Waktu</th>
                  <th>Event & Severity</th>
                  <th>Aktor & IP</th>
                  <th>Entitas</th>
                  <th>Record Hash (SHA-256)</th>
                </tr>
              </thead>
              <tbody>
                {(data?.data || []).map((log: any) => (
                  <tr key={log.id}>
                    <td className="mono" style={{ fontSize: 11.5 }}>
                      #{log.id}
                      <div className="muted">{formatDate(log.created_at)}</div>
                    </td>
                    <td>
                      <div style={{ fontWeight: 700, fontSize: 12.5 }}>{log.event_type}</div>
                      <span className={statusBadgeClass(log.severity)}>{log.severity}</span>
                    </td>
                    <td>
                      <div style={{ fontSize: 12.5 }}>{log.user_email}</div>
                      <div className="muted mono">{log.user_role} · {log.ip_address || 'local'}</div>
                    </td>
                    <td className="mono" style={{ fontSize: 12 }}>
                      {log.entity_type || '-'} {log.entity_number ? `(${log.entity_number})` : ''}
                    </td>
                    <td className="mono" style={{ fontSize: 11, color: 'var(--accent-700)' }}>
                      {String(log.record_hash).slice(0, 20)}...
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </>
  );
}
