import { useEffect, useState } from 'react';
import { ArrowRight, Code2, RefreshCw, X } from 'lucide-react';
import { apiRequest, formatDate, formatIDR, statusBadgeClass } from '../api/client';

interface PurchaseRequisitionPageProps {
  notify: (msg: string, isError?: boolean) => void;
  onCreatePoFromPr: (pr: any) => void;
}

export function PurchaseRequisitionPage({ notify, onCreatePoFromPr }: PurchaseRequisitionPageProps) {
  const [prs, setPrs] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [inspectPr, setInspectPr] = useState<any | null>(null);

  const loadData = async () => {
    setLoading(true);
    try {
      const res = await apiRequest('/purchase-requisitions');
      setPrs(res.data || []);
    } catch (err: any) {
      notify(err.message, true);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleInspect = async (prId: number) => {
    try {
      const res = await apiRequest(`/purchase-requisitions/${prId}`);
      setInspectPr(res);
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleResync = async (prId: number) => {
    try {
      const res = await apiRequest(`/purchase-requisitions/${prId}/resync-oracle`, { method: 'POST' });
      notify(res.message);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>Step 3 — Purchase Requisition (Integrasi Oracle ERP)</h2>
          <p className="muted">
            PR otomatis terbentuk dari FPBJ yang disetujui, lengkap dengan Charge Account GL Combination, Encumbrance RKAP, dan payload Oracle Fusion REST API
          </p>
        </div>
      </div>

      {loading ? (
        <div className="card"><div className="card-body">Memuat Purchase Requisitions...</div></div>
      ) : (
        <div className="card">
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>PR Lokal & Oracle PR</th>
                  <th>Referensi FPBJ</th>
                  <th>Akun COA (Oracle GL) & Budget</th>
                  <th className="text-right">Nilai Encumbrance</th>
                  <th>Status Oracle Sync</th>
                  <th className="text-right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {prs.map((pr) => (
                  <tr key={pr.id}>
                    <td>
                      <div className="mono" style={{ fontWeight: 700, color: 'var(--brand-900)' }}>{pr.pr_number}</div>
                      <div className="mono" style={{ fontSize: 12, color: 'var(--accent-700)', fontWeight: 700 }}>
                        {pr.oracle_pr_number || 'PENDING'}
                      </div>
                      <div className="muted">Synced: {formatDate(pr.oracle_synced_at)}</div>
                    </td>
                    <td>
                      <div className="mono" style={{ fontWeight: 600 }}>{pr.fpbj?.fpbj_number}</div>
                      <div style={{ fontSize: 13 }}>{pr.fpbj?.title}</div>
                      <div className="muted">{pr.department} · {pr.cost_center}</div>
                    </td>
                    <td>
                      <div className="mono" style={{ fontSize: 12, fontWeight: 700 }}>{pr.coa?.oracle_gl_combination}</div>
                      <div className="muted">COA {pr.coa?.code} — {pr.coa?.name}</div>
                      <div className="mono muted">{pr.budget?.budget_code}</div>
                    </td>
                    <td className="text-right num">
                      <div style={{ fontWeight: 800 }}>{formatIDR(pr.total_amount)}</div>
                      <span className="badge badge-success">FUNDS RESERVED</span>
                    </td>
                    <td>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 4, alignItems: 'flex-start' }}>
                        <span className={statusBadgeClass(pr.oracle_sync_status)}>{pr.oracle_sync_status}</span>
                        <span className={statusBadgeClass(pr.status)}>{pr.status}</span>
                      </div>
                    </td>
                    <td className="text-right">
                      <div className="flex-row" style={{ justifyContent: 'flex-end' }}>
                        <button className="btn btn-secondary btn-sm" onClick={() => handleInspect(pr.id)}>
                          <Code2 size={14} /> Oracle Payload
                        </button>
                        <button className="btn btn-secondary btn-sm" onClick={() => handleResync(pr.id)} title="Idempotent Re-sync">
                          <RefreshCw size={14} />
                        </button>
                        {!pr.purchase_order && pr.status !== 'CANCELLED' && (
                          <button className="btn btn-accent btn-sm" onClick={() => onCreatePoFromPr(pr)}>
                            Buat PO & Kontrak <ArrowRight size={14} />
                          </button>
                        )}
                        {pr.purchase_order && (
                          <span className="badge badge-info mono">{pr.purchase_order.po_number}</span>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Oracle ERP Payload Inspector Modal */}
      {inspectPr && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">
                  Oracle ERP Integration Inspector — {inspectPr.data?.oracle_pr_number}
                </h3>
                <p className="muted mono">Idempotency Key: {inspectPr.data?.oracle_idempotency_key}</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setInspectPr(null)}>
                <X size={15} />
              </button>
            </div>
            <div className="modal-body">
              <div>
                <strong style={{ fontSize: 13 }}>Outbound Request Payload (Oracle Fusion Procurement REST API)</strong>
                <pre className="code-block" style={{ marginTop: 8 }}>
                  {JSON.stringify(inspectPr.oracle_payload, null, 2)}
                </pre>
              </div>
              <div>
                <strong style={{ fontSize: 13 }}>Oracle ERP Response</strong>
                <pre className="code-block" style={{ marginTop: 8 }}>
                  {JSON.stringify(inspectPr.oracle_response, null, 2)}
                </pre>
              </div>
            </div>
            <div className="modal-footer">
              <button className="btn btn-primary" onClick={() => setInspectPr(null)}>Tutup</button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
