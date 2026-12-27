import { useEffect, useState } from 'react';
import {
  ArrowRight,
  CheckCircle2,
  Database,
  FileCheck2,
  FileSpreadsheet,
  PackageCheck,
  Receipt,
  ShieldCheck,
  Wallet,
} from 'lucide-react';
import { apiRequest, formatDate, formatIDR, statusBadgeClass } from '../api/client';

interface DashboardPageProps {
  onNavigate: (tab: string) => void;
}

export function DashboardPage({ onNavigate }: DashboardPageProps) {
  const [data, setData] = useState<any>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    apiRequest('/dashboard/summary')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) {
    return (
      <div className="card">
        <div className="card-body">Memuat ringkasan eksekutif pengadaan BUMN...</div>
      </div>
    );
  }

  const b = data.budget_overview;
  const p = data.pipeline;

  const steps = [
    {
      num: '01',
      title: 'RFQ & Estimasi HPS',
      metric: `${p.rfq.total} RFQ · ${p.rfq.active} Aktif`,
      sub: `HPS: ${formatIDR(p.rfq.total_hps)}`,
      icon: FileSpreadsheet,
      tab: 'rfq',
    },
    {
      num: '02',
      title: 'FPBJ (COA & RKAP)',
      metric: `${p.fpbj.total} FPBJ · ${p.fpbj.pending_approval} Menunggu`,
      sub: `${p.fpbj.approved_or_pr} Disetujui`,
      icon: FileCheck2,
      tab: 'fpbj',
    },
    {
      num: '03',
      title: 'Oracle ERP PR',
      metric: `${p.purchase_requisitions.total} PR Terbentuk`,
      sub: `${p.purchase_requisitions.oracle_synced} Synced Oracle`,
      icon: Database,
      tab: 'pr',
    },
    {
      num: '04',
      title: 'PO & Kontrak / SPK',
      metric: `${p.purchase_orders.total} PO · ${p.purchase_orders.active} Aktif`,
      sub: formatIDR(p.purchase_orders.total_contract_value),
      icon: CheckCircle2,
      tab: 'po',
    },
    {
      num: '05',
      title: 'Receiving & Check BAST',
      metric: `${p.receiving.total} GRN/BAPP`,
      sub: `${p.receiving.pending_inspection} Menunggu QC`,
      icon: PackageCheck,
      tab: 'receiving',
    },
    {
      num: '06',
      title: 'Invoice 3-Way Match',
      metric: `${p.invoices.total} Invoice`,
      sub: `${p.invoices.posted_or_paid} Oracle AP / Paid`,
      icon: Receipt,
      tab: 'invoice',
    },
  ];

  return (
    <>
      <div className="kpi-grid">
        <div className="kpi-card">
          <div className="kpi-label">
            <span>Total Pagu RKAP 2026</span>
            <Wallet size={16} color="#185180" />
          </div>
          <div className="kpi-value">{formatIDR(b.total_budget)}</div>
          <div className="kpi-foot">Utilisasi Total: {b.utilization_percent}%</div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">
            <span>Anggaran Committed (PR/PO)</span>
            <Database size={16} color="#b45309" />
          </div>
          <div className="kpi-value">{formatIDR(b.total_committed)}</div>
          <div className="kpi-foot">Encumbrance aktif pada Oracle ERP</div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">
            <span>Realisasi (Invoice / AP)</span>
            <Receipt size={16} color="#0d7c66" />
          </div>
          <div className="kpi-value">{formatIDR(b.total_realized)}</div>
          <div className="kpi-foot">Sisa Tersedia: {formatIDR(b.total_available)}</div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">
            <span>Integritas Audit Chain</span>
            <ShieldCheck size={16} color="#0d7c66" />
          </div>
          <div className="kpi-value" style={{ color: data.audit_integrity.chain_valid ? '#065f46' : '#991b1b' }}>
            {data.audit_integrity.chain_valid ? 'VERIFIED' : 'ALERT'}
          </div>
          <div className="kpi-foot mono" style={{ fontSize: 11 }}>
            {data.audit_integrity.total_records} log · SHA-256 valid
          </div>
        </div>
      </div>

      {/* End-to-End Business Process Flow */}
      <div className="card">
        <div className="card-header">
          <div>
            <h2 className="card-title">Alur Proses Pengadaan Standar BUMN (End-to-End)</h2>
            <p className="card-subtitle">
              Klik salah satu tahap untuk langsung mengelola dokumen pada modul terkait
            </p>
          </div>
        </div>
        <div className="card-body">
          <div className="pipeline-track">
            {steps.map((st) => {
              const Icon = st.icon;
              return (
                <button
                  key={st.num}
                  type="button"
                  className="pipeline-step"
                  onClick={() => onNavigate(st.tab)}
                >
                  <div className="pipeline-step-head">
                    <span className="pipeline-index">STEP {st.num}</span>
                    <Icon size={16} color="#123c60" />
                  </div>
                  <div className="pipeline-name">{st.title}</div>
                  <div className="pipeline-metric">{st.metric}</div>
                  <div className="muted" style={{ marginTop: 4, display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                    <span>{st.sub}</span>
                    <ArrowRight size={13} />
                  </div>
                </button>
              );
            })}
          </div>
        </div>
      </div>

      <div className="grid-2">
        {/* Budget & COA Monitoring */}
        <div className="card">
          <div className="card-header">
            <div>
              <h2 className="card-title">Monitoring Anggaran RKAP & Akun COA</h2>
              <p className="card-subtitle">Real-time Budget Control (Realized vs Committed vs Available)</p>
            </div>
            <button className="btn btn-secondary btn-sm" onClick={() => onNavigate('master')}>
              Kelola Master
            </button>
          </div>
          <div className="card-body" style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
            {b.by_budget.map((item: any) => {
              const realizedPct = item.total_amount > 0 ? (item.realized_amount / item.total_amount) * 100 : 0;
              const committedPct = item.total_amount > 0 ? (item.committed_amount / item.total_amount) * 100 : 0;
              return (
                <div key={item.id} style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                  <div className="flex-between">
                    <div>
                      <span className="mono" style={{ fontWeight: 700, fontSize: 12, color: 'var(--brand-900)' }}>
                        {item.budget_code}
                      </span>{' '}
                      <span className="badge badge-neutral mono">COA {item.coa_code}</span>
                      <div style={{ fontSize: 13, fontWeight: 600, marginTop: 2 }}>{item.name}</div>
                    </div>
                    <div className="text-right">
                      <div className="num" style={{ fontWeight: 700, fontSize: 13 }}>
                        {formatIDR(item.available_amount)}
                      </div>
                      <div className="muted">Tersedia ({item.utilization_percent}% terpakai)</div>
                    </div>
                  </div>
                  <div className="progress-bar">
                    <div className="progress-realized" style={{ width: `${Math.min(100, realizedPct)}%` }} />
                    <div className="progress-committed" style={{ width: `${Math.min(100 - realizedPct, committedPct)}%` }} />
                  </div>
                  <div className="flex-between muted" style={{ fontSize: 11.5 }}>
                    <span>Realized: {formatIDR(item.realized_amount)} · Committed: {formatIDR(item.committed_amount)}</span>
                    <span>Pagu: {formatIDR(item.total_amount)}</span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        {/* Recent Tamper-Evident Audit Activity */}
        <div className="card">
          <div className="card-header">
            <div>
              <h2 className="card-title">Jejak Audit Terbaru (ISO 27001 / OWASP A09)</h2>
              <p className="card-subtitle">Setiap aksi kritikal tercatat permanen dengan SHA-256 hash chain</p>
            </div>
            <button className="btn btn-secondary btn-sm" onClick={() => onNavigate('audit')}>
              Lihat Semua
            </button>
          </div>
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Event</th>
                  <th>Dokumen</th>
                  <th>Aktor</th>
                  <th>Waktu</th>
                </tr>
              </thead>
              <tbody>
                {data.recent_activities.map((log: any) => (
                  <tr key={log.id}>
                    <td>
                      <div style={{ fontWeight: 600, fontSize: 12.5 }}>{log.event_type}</div>
                      <span className={statusBadgeClass(log.severity)}>{log.severity}</span>
                    </td>
                    <td className="mono" style={{ fontSize: 12 }}>
                      {log.entity_number || '-'}
                    </td>
                    <td>
                      <div style={{ fontSize: 12.5 }}>{log.user_email}</div>
                      <div className="muted">{log.user_role}</div>
                    </td>
                    <td className="muted">{formatDate(log.created_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </>
  );
}
