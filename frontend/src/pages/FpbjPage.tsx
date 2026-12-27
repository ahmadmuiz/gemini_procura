import React, { useEffect, useState } from 'react';
import { CheckCircle2, Plus, ShieldAlert, X, XCircle } from 'lucide-react';
import {
  apiRequest,
  type Budget,
  type CatalogItem,
  type ChartOfAccount,
  formatDate,
  formatIDR,
  statusBadgeClass,
  type Vendor,
} from '../api/client';
import { useAuth } from '../context/AuthContext';

interface FpbjPageProps {
  notify: (msg: string, isError?: boolean) => void;
  prefillRfq?: any | null;
  clearPrefillRfq: () => void;
  onNavigate: (tab: string) => void;
}

export function FpbjPage({ notify, prefillRfq, clearPrefillRfq, onNavigate }: FpbjPageProps) {
  const { user } = useAuth();
  const [fpbjs, setFpbjs] = useState<any[]>([]);
  const [coas, setCoas] = useState<ChartOfAccount[]>([]);
  const [budgets, setBudgets] = useState<Budget[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [catalog, setCatalog] = useState<CatalogItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [showCreate, setShowCreate] = useState(false);

  // Create FPBJ form state
  const [rfqId, setRfqId] = useState<number | null>(null);
  const [title, setTitle] = useState('');
  const [procurementType, setProcurementType] = useState<'GOODS' | 'SERVICE' | 'MIXED'>('GOODS');
  const [department, setDepartment] = useState('Divisi TI & Digital');
  const [costCenter, setCostCenter] = useState('CC-4100');
  const [coaId, setCoaId] = useState('');
  const [budgetId, setBudgetId] = useState('');
  const [preferredVendorId, setPreferredVendorId] = useState('');
  const [justification, setJustification] = useState('');
  const [neededByDate, setNeededByDate] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 21);
    return d.toISOString().slice(0, 10);
  });
  const [items, setItems] = useState([
    { catalog_item_id: '', item_type: 'GOODS', item_name: '', specification: '', quantity: 1, unit: 'Unit', unit_price: 0 },
  ]);

  const loadData = async () => {
    setLoading(true);
    try {
      const [fRes, coaRes, bRes, vRes, cRes] = await Promise.all([
        apiRequest('/fpbjs'),
        apiRequest('/master/coas'),
        apiRequest('/master/budgets'),
        apiRequest('/master/vendors'),
        apiRequest('/master/catalog-items'),
      ]);
      setFpbjs(fRes.data || []);
      setCoas(coaRes.data || []);
      setBudgets(bRes.data || []);
      setVendors(vRes.data || []);
      setCatalog(cRes.data || []);
      if (!coaId && coaRes.data?.[0]) setCoaId(String(coaRes.data[0].id));
      if (!budgetId && bRes.data?.[0]) {
        setBudgetId(String(bRes.data[0].id));
        setCostCenter(bRes.data[0].cost_center);
      }
    } catch (err: any) {
      notify(err.message, true);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  useEffect(() => {
    if (prefillRfq) {
      setRfqId(prefillRfq.id);
      setTitle(prefillRfq.title);
      setProcurementType(prefillRfq.procurement_type);
      setDepartment(prefillRfq.department);
      setPreferredVendorId(prefillRfq.selected_vendor_id ? String(prefillRfq.selected_vendor_id) : '');
      setJustification(`Pengadaan berdasarkan hasil evaluasi RFQ ${prefillRfq.rfq_number} (dibawah estimasi HPS).`);
      if (prefillRfq.items?.length) {
        setItems(
          prefillRfq.items.map((it: any) => ({
            catalog_item_id: it.catalog_item_id ? String(it.catalog_item_id) : '',
            item_type: it.item_type,
            item_name: it.item_name,
            specification: it.specification || '',
            quantity: Number(it.quantity),
            unit: it.unit,
            unit_price: Number(it.hps_unit_price),
          }))
        );
      }
      setShowCreate(true);
      clearPrefillRfq();
    }
  }, [prefillRfq]);

  const selectedBudget = budgets.find((b) => String(b.id) === budgetId);
  const subtotal = items.reduce((sum, it) => sum + Number(it.quantity || 0) * Number(it.unit_price || 0), 0);
  const ppn = Math.round(subtotal * 0.11);
  const grandTotal = subtotal + ppn;
  const exceedsBudget = selectedBudget ? grandTotal > Number(selectedBudget.available_amount) : false;

  const handleBudgetChange = (newBudgetId: string) => {
    setBudgetId(newBudgetId);
    const b = budgets.find((x) => String(x.id) === newBudgetId);
    if (b) {
      setCostCenter(b.cost_center);
      setCoaId(String(b.coa_id));
      setDepartment(b.department);
    }
  };

  const handleCreateFpbj = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/fpbjs', {
        method: 'POST',
        body: JSON.stringify({
          rfq_id: rfqId,
          title,
          procurement_type: procurementType,
          department,
          cost_center: costCenter,
          coa_id: Number(coaId),
          budget_id: Number(budgetId),
          preferred_vendor_id: preferredVendorId ? Number(preferredVendorId) : null,
          justification,
          needed_by_date: neededByDate,
          submit_immediately: true,
          items: items.map((it) => ({
            ...it,
            catalog_item_id: it.catalog_item_id ? Number(it.catalog_item_id) : null,
            coa_id: Number(coaId),
            quantity: Number(it.quantity),
            unit_price: Number(it.unit_price),
          })),
        }),
      });
      notify('FPBJ berhasil diajukan dengan validasi COA & Pagu RKAP.');
      setShowCreate(false);
      setRfqId(null);
      setTitle('');
      setJustification('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleApprove = async (fpbj: any) => {
    try {
      const res = await apiRequest(`/fpbjs/${fpbj.id}/approve`, { method: 'POST' });
      notify(res.message);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleReject = async (fpbj: any) => {
    const reason = window.prompt(`Masukkan alasan penolakan untuk ${fpbj.fpbj_number}:`);
    if (!reason) return;
    try {
      await apiRequest(`/fpbjs/${fpbj.id}/reject`, {
        method: 'POST',
        body: JSON.stringify({ rejection_reason: reason }),
      });
      notify(`FPBJ ${fpbj.fpbj_number} ditolak.`);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>Step 2 — FPBJ (Formulir Permintaan Barang & Jasa)</h2>
          <p className="muted">
            Pemilihan akun COA, pengecekan pagu anggaran RKAP secara live, persetujuan berjenjang (SoD/DoA), dan pembentukan otomatis Oracle ERP PR
          </p>
        </div>
        <button id="btn-new-fpbj" className="btn btn-primary" onClick={() => setShowCreate(true)}>
          <Plus size={16} /> Buat FPBJ Baru
        </button>
      </div>

      {loading ? (
        <div className="card"><div className="card-body">Memuat daftar FPBJ...</div></div>
      ) : (
        <div className="card">
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>No. FPBJ & RFQ</th>
                  <th>Kebutuhan Barang / Jasa</th>
                  <th>Akun COA & Anggaran RKAP</th>
                  <th className="text-right">Total (incl. PPN)</th>
                  <th>Status & Oracle PR</th>
                  <th className="text-right">Aksi Persetujuan</th>
                </tr>
              </thead>
              <tbody>
                {fpbjs.map((f) => {
                  const canApproveRole = user && ['admin', 'approver'].includes(user.role);
                  const isSelfRequest = user && f.requested_by === user.id;
                  return (
                    <tr key={f.id}>
                      <td>
                        <div className="mono" style={{ fontWeight: 700, color: 'var(--brand-900)' }}>{f.fpbj_number}</div>
                        {f.rfq && <div className="muted mono">Ref: {f.rfq.rfq_number}</div>}
                        <div className="muted">Pemohon: {f.requester?.name}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{f.title}</div>
                        <div className="muted">{f.department} · {f.cost_center} · Butuh: {formatDate(f.needed_by_date)}</div>
                        <div className="muted" style={{ marginTop: 4 }}>
                          {f.items?.map((it: any) => `${it.item_name} (${it.quantity} ${it.unit})`).join(', ')}
                        </div>
                      </td>
                      <td>
                        <div className="mono" style={{ fontSize: 12, fontWeight: 700 }}>
                          COA {f.coa?.code} ({f.coa?.account_type})
                        </div>
                        <div className="muted">{f.coa?.name}</div>
                        <div className="mono" style={{ fontSize: 11.5, color: 'var(--accent-700)', marginTop: 3 }}>
                          {f.budget?.budget_code} · Sisa: {formatIDR(f.budget?.available_amount)}
                        </div>
                      </td>
                      <td className="text-right num">
                        <div style={{ fontWeight: 800 }}>{formatIDR(f.estimated_total)}</div>
                        <div className="muted">DPP: {formatIDR(f.estimated_subtotal)}</div>
                      </td>
                      <td>
                        <span className={statusBadgeClass(f.status)}>{f.status}</span>
                        {f.purchase_requisition && (
                          <div style={{ marginTop: 5 }}>
                            <button
                              className="btn btn-secondary btn-sm mono"
                              onClick={() => onNavigate('pr')}
                            >
                              {f.purchase_requisition.oracle_pr_number}
                            </button>
                          </div>
                        )}
                      </td>
                      <td className="text-right">
                        {['DRAFT', 'SUBMITTED'].includes(f.status) && canApproveRole && (
                          <div className="flex-row" style={{ justifyContent: 'flex-end' }}>
                            <button
                              className="btn btn-accent btn-sm"
                              onClick={() => handleApprove(f)}
                              title={isSelfRequest ? 'Akan dicegah oleh kontrol Segregation of Duties (SoD)' : 'Setujui FPBJ & buat PR di Oracle ERP'}
                            >
                              <CheckCircle2 size={14} /> Approve → Oracle PR
                            </button>
                            <button className="btn btn-danger btn-sm" onClick={() => handleReject(f)}>
                              <XCircle size={14} /> Tolak
                            </button>
                          </div>
                        )}
                        {f.status === 'SUBMITTED' && !canApproveRole && (
                          <span className="muted">Menunggu VP Approver</span>
                        )}
                        {f.approver && (
                          <div className="muted" style={{ marginTop: 4 }}>
                            Oleh: {f.approver.name}
                          </div>
                        )}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Create FPBJ Modal */}
      {showCreate && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Buat FPBJ (Dengan Validasi COA & Budget RKAP)</h3>
                <p className="muted">Pilih akun COA & pos anggaran RKAP yang akan di-encumber saat PR Oracle terbentuk</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setShowCreate(false)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleCreateFpbj}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Judul FPBJ</label>
                    <input className="form-input" value={title} onChange={(e) => setTitle(e.target.value)} required />
                  </div>

                  <div className="form-group">
                    <label className="form-label">Pos Anggaran / Budget RKAP *</label>
                    <select className="form-select" value={budgetId} onChange={(e) => handleBudgetChange(e.target.value)} required>
                      {budgets.map((b) => (
                        <option key={b.id} value={b.id}>
                          {b.budget_code} — {b.name} (Sisa: {formatIDR(b.available_amount)})
                        </option>
                      ))}
                    </select>
                  </div>

                  <div className="form-group">
                    <label className="form-label">Akun COA (Oracle GL Combination) *</label>
                    <select className="form-select" value={coaId} onChange={(e) => setCoaId(e.target.value)} required>
                      {coas.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.code} [{c.account_type}] — {c.name} ({c.oracle_gl_combination})
                        </option>
                      ))}
                    </select>
                  </div>

                  <div className="form-group">
                    <label className="form-label">Cost Center</label>
                    <input className="form-input mono" value={costCenter} onChange={(e) => setCostCenter(e.target.value)} required />
                  </div>

                  <div className="form-group">
                    <label className="form-label">Divisi Pemohon</label>
                    <input className="form-input" value={department} onChange={(e) => setDepartment(e.target.value)} required />
                  </div>

                  <div className="form-group">
                    <label className="form-label">Vendor Rekomendasi (DPT)</label>
                    <select className="form-select" value={preferredVendorId} onChange={(e) => setPreferredVendorId(e.target.value)}>
                      <option value="">-- Pilih Vendor DPT --</option>
                      {vendors.map((v) => (
                        <option key={v.id} value={v.id}>{v.vendor_code} — {v.name}</option>
                      ))}
                    </select>
                  </div>

                  <div className="form-group">
                    <label className="form-label">Tanggal Dibutuhkan</label>
                    <input type="date" className="form-input" value={neededByDate} onChange={(e) => setNeededByDate(e.target.value)} required />
                  </div>

                  <div className="form-group span-2">
                    <label className="form-label">Justifikasi Bisnis & Urgensi</label>
                    <textarea className="form-textarea" value={justification} onChange={(e) => setJustification(e.target.value)} required />
                  </div>
                </div>

                {selectedBudget && (
                  <div className={`alert ${exceedsBudget ? 'alert-danger' : 'alert-success'}`}>
                    <ShieldAlert size={18} style={{ flexShrink: 0 }} />
                    <div>
                      <strong>Live Budget Check ({selectedBudget.budget_code}):</strong> Pagu tersedia{' '}
                      <strong>{formatIDR(selectedBudget.available_amount)}</strong> vs Estimasi FPBJ{' '}
                      <strong>{formatIDR(grandTotal)}</strong>.{' '}
                      {exceedsBudget ? 'PAGU TIDAK MENCUKUPI — pengajuan akan ditolak oleh Budget Control!' : 'Anggaran mencukupi.'}
                    </div>
                  </div>
                )}

                <div className="line-items-box">
                  <div className="flex-between">
                    <strong style={{ fontSize: 13 }}>Item Barang / Jasa pada FPBJ</strong>
                    <button
                      type="button"
                      className="btn btn-secondary btn-sm"
                      onClick={() =>
                        setItems((p) => [
                          ...p,
                          { catalog_item_id: '', item_type: 'GOODS', item_name: '', specification: '', quantity: 1, unit: 'Unit', unit_price: 0 },
                        ])
                      }
                    >
                      <Plus size={14} /> Tambah Item
                    </button>
                  </div>
                  {items.map((it, idx) => (
                    <div key={idx} className="line-item-row">
                      <div className="form-grid-3">
                        <div className="form-group">
                          <label className="form-label">Katalog (Opsional)</label>
                          <select
                            className="form-select"
                            value={it.catalog_item_id}
                            onChange={(e) => {
                              const picked = catalog.find((c) => String(c.id) === e.target.value);
                              setItems((prev) =>
                                prev.map((r, i) =>
                                  i !== idx
                                    ? r
                                    : picked
                                    ? {
                                        ...r,
                                        catalog_item_id: String(picked.id),
                                        item_type: picked.item_type,
                                        item_name: picked.name,
                                        specification: picked.specification || '',
                                        unit: picked.unit,
                                        unit_price: Number(picked.reference_price),
                                      }
                                    : { ...r, catalog_item_id: '' }
                                )
                              );
                            }}
                          >
                            <option value="">-- Manual --</option>
                            {catalog.map((c) => (
                              <option key={c.id} value={c.id}>{c.sku} — {c.name}</option>
                            ))}
                          </select>
                        </div>
                        <div className="form-group">
                          <label className="form-label">Nama Item</label>
                          <input
                            className="form-input"
                            value={it.item_name}
                            onChange={(e) => setItems((p) => p.map((r, i) => (i === idx ? { ...r, item_name: e.target.value } : r)))}
                            required
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Tipe</label>
                          <select
                            className="form-select"
                            value={it.item_type}
                            onChange={(e) => setItems((p) => p.map((r, i) => (i === idx ? { ...r, item_type: e.target.value } : r)))}
                          >
                            <option value="GOODS">GOODS</option>
                            <option value="SERVICE">SERVICE</option>
                          </select>
                        </div>
                      </div>
                      <div className="form-grid-3">
                        <div className="form-group">
                          <label className="form-label">Qty</label>
                          <input
                            type="number"
                            min={1}
                            className="form-input"
                            value={it.quantity}
                            onChange={(e) => setItems((p) => p.map((r, i) => (i === idx ? { ...r, quantity: Number(e.target.value) } : r)))}
                            required
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Satuan</label>
                          <input
                            className="form-input"
                            value={it.unit}
                            onChange={(e) => setItems((p) => p.map((r, i) => (i === idx ? { ...r, unit: e.target.value } : r)))}
                            required
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Harga Satuan (IDR)</label>
                          <input
                            type="number"
                            min={1}
                            className="form-input"
                            value={it.unit_price}
                            onChange={(e) => setItems((p) => p.map((r, i) => (i === idx ? { ...r, unit_price: Number(e.target.value) } : r)))}
                            required
                          />
                        </div>
                      </div>
                    </div>
                  ))}
                  <div className="flex-between">
                    <span className="muted">DPP: {formatIDR(subtotal)} · PPN 11%: {formatIDR(ppn)}</span>
                    <strong className="num">Grand Total FPBJ: {formatIDR(grandTotal)}</strong>
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setShowCreate(false)}>Batal</button>
                <button type="submit" className="btn btn-primary" disabled={exceedsBudget}>
                  Ajukan FPBJ
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
