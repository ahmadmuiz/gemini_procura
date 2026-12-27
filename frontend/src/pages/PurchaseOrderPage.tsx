import React, { useEffect, useState } from 'react';
import { ArrowRight, FileSignature, Plus, X } from 'lucide-react';
import { apiRequest, formatDate, formatIDR, statusBadgeClass, type Vendor } from '../api/client';

interface PurchaseOrderPageProps {
  notify: (msg: string, isError?: boolean) => void;
  prefillPr?: any | null;
  clearPrefillPr: () => void;
  onReceiveFromPo: (po: any) => void;
}

export function PurchaseOrderPage({ notify, prefillPr, clearPrefillPr, onReceiveFromPo }: PurchaseOrderPageProps) {
  const [pos, setPos] = useState<any[]>([]);
  const [availablePrs, setAvailablePrs] = useState<any[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [loading, setLoading] = useState(true);
  const [showCreate, setShowCreate] = useState(false);

  // Create PO & Contract form
  const [prId, setPrId] = useState('');
  const [vendorId, setVendorId] = useState('');
  const [contractType, setContractType] = useState('LUMP_SUM');
  const [contractStart, setContractStart] = useState(() => new Date().toISOString().slice(0, 10));
  const [contractEnd, setContractEnd] = useState(() => {
    const d = new Date();
    d.setMonth(d.getMonth() + 6);
    return d.toISOString().slice(0, 10);
  });
  const [deliveryDate, setDeliveryDate] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 21);
    return d.toISOString().slice(0, 10);
  });
  const [deliveryLocation, setDeliveryLocation] = useState('Kantor Pusat BUMN - Gudang Logistik Jakarta');
  const [paymentTerms, setPaymentTerms] = useState('NET_30');
  const [slaClause, setSlaClause] = useState('Denda keterlambatan 1‰ per hari kalender, maksimal 5% dari nilai kontrak.');

  const loadData = async () => {
    setLoading(true);
    try {
      const [poRes, prRes, vRes] = await Promise.all([
        apiRequest('/purchase-orders'),
        apiRequest('/purchase-requisitions'),
        apiRequest('/master/vendors'),
      ]);
      setPos(poRes.data || []);
      const readyPrs = (prRes.data || []).filter((p: any) => !p.purchase_order && p.status !== 'CANCELLED');
      setAvailablePrs(readyPrs);
      setVendors(vRes.data || []);
      if (!vendorId && vRes.data?.[0]) setVendorId(String(vRes.data[0].id));
      if (!prId && readyPrs[0]) setPrId(String(readyPrs[0].id));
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
    if (prefillPr) {
      setPrId(String(prefillPr.id));
      if (prefillPr.fpbj?.preferred_vendor_id) {
        setVendorId(String(prefillPr.fpbj.preferred_vendor_id));
      }
      setShowCreate(true);
      clearPrefillPr();
    }
  }, [prefillPr]);

  const handleCreatePo = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await apiRequest('/purchase-orders/from-pr', {
        method: 'POST',
        body: JSON.stringify({
          purchase_requisition_id: Number(prId),
          vendor_id: Number(vendorId),
          contract_type: contractType,
          contract_start_date: contractStart,
          contract_end_date: contractEnd,
          delivery_date: deliveryDate,
          delivery_location: deliveryLocation,
          payment_terms: paymentTerms,
          sla_penalty_clause: slaClause,
          issue_immediately: true,
        }),
      });
      notify(res.message);
      setShowCreate(false);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>Step 4 — Purchase Order (PO) & Kontrak / SPK</h2>
          <p className="muted">
            Konversi Purchase Requisition Oracle menjadi PO resmi & Perjanjian Kontrak/SPK beserta ketentuan TOP dan SLA
          </p>
        </div>
        <button className="btn btn-primary" onClick={() => setShowCreate(true)} disabled={availablePrs.length === 0}>
          <Plus size={16} /> Terbitkan PO & Kontrak dari PR
        </button>
      </div>

      {loading ? (
        <div className="card"><div className="card-body">Memuat daftar PO & Kontrak...</div></div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {pos.map((po) => (
            <div key={po.id} className="card">
              <div className="card-header">
                <div>
                  <div className="flex-row">
                    <span className="mono" style={{ fontWeight: 800, color: 'var(--brand-900)' }}>{po.po_number}</span>
                    <span className="badge badge-info mono">
                      <FileSignature size={12} /> {po.contract_number} ({po.contract_type})
                    </span>
                    <span className={statusBadgeClass(po.status)}>{po.status}</span>
                  </div>
                  <div style={{ fontWeight: 700, fontSize: 14.5, marginTop: 6 }}>{po.vendor?.name}</div>
                  <div className="muted">
                    Oracle PO: <span className="mono">{po.oracle_po_number}</span> · Ref PR:{' '}
                    <span className="mono">{po.purchase_requisition?.oracle_pr_number}</span> · TOP: {po.payment_terms}
                  </div>
                </div>
                <div className="text-right">
                  <div className="num" style={{ fontSize: 18, fontWeight: 800 }}>{formatIDR(po.total_amount)}</div>
                  <div className="muted mono">
                    COA {po.coa?.code} · {po.budget?.budget_code}
                  </div>
                  <div className="muted">
                    Kontrak: {formatDate(po.contract_start_date)} – {formatDate(po.contract_end_date)}
                  </div>
                </div>
              </div>

              <div className="card-body" style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                <div className="table-wrap">
                  <table className="data-table">
                    <thead>
                      <tr>
                        <th>Tipe</th>
                        <th>Item Barang / Jasa</th>
                        <th className="text-right">Qty PO</th>
                        <th className="text-right">Lolos QC (BAST)</th>
                        <th className="text-right">Harga Satuan</th>
                        <th className="text-right">Subtotal</th>
                      </tr>
                    </thead>
                    <tbody>
                      {po.items?.map((it: any) => (
                        <tr key={it.id}>
                          <td><span className="badge badge-neutral">{it.item_type}</span></td>
                          <td>
                            <div style={{ fontWeight: 600 }}>{it.item_name}</div>
                            <div className="muted mono">COA {it.coa?.code}</div>
                          </td>
                          <td className="text-right num">{it.quantity} {it.unit}</td>
                          <td className="text-right num" style={{ fontWeight: 700, color: 'var(--accent-700)' }}>
                            {it.accepted_quantity} {it.unit}
                          </td>
                          <td className="text-right num">{formatIDR(it.unit_price)}</td>
                          <td className="text-right num" style={{ fontWeight: 700 }}>{formatIDR(it.subtotal)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                <div className="flex-between">
                  <div className="muted">
                    <strong>Lokasi Kirim:</strong> {po.delivery_location} · <strong>SLA:</strong> {po.sla_penalty_clause}
                  </div>
                  <div className="flex-row">
                    {['ISSUED', 'PARTIALLY_RECEIVED'].includes(po.status) && (
                      <button className="btn btn-accent btn-sm" onClick={() => onReceiveFromPo(po)}>
                        Catat Penerimaan (GRN/BAPP) <ArrowRight size={14} />
                      </button>
                    )}
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {showCreate && (
        <div className="modal-overlay">
          <div className="modal-dialog">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Terbitkan Purchase Order & Kontrak / SPK</h3>
                <p className="muted">Konversi PR Oracle yang sudah encumber menjadi PO & dokumen kontrak resmi</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setShowCreate(false)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleCreatePo}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Pilih Purchase Requisition (Oracle PR)</label>
                    <select className="form-select" value={prId} onChange={(e) => setPrId(e.target.value)} required>
                      <option value="">-- Pilih PR Siap PO --</option>
                      {availablePrs.map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.oracle_pr_number} ({p.pr_number}) — {p.fpbj?.title} ({formatIDR(p.total_amount)})
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Vendor Pemenang (DPT)</label>
                    <select className="form-select" value={vendorId} onChange={(e) => setVendorId(e.target.value)} required>
                      {vendors.map((v) => (
                        <option key={v.id} value={v.id}>{v.vendor_code} — {v.name} (NPWP: {v.npwp})</option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Jenis Kontrak / SPK</label>
                    <select className="form-select" value={contractType} onChange={(e) => setContractType(e.target.value)}>
                      <option value="LUMP_SUM">Kontrak Lump Sum</option>
                      <option value="HARGA_SATUAN">Kontrak Harga Satuan</option>
                      <option value="KONTRAK_PAYUNG">Kontrak Payung (Framework)</option>
                      <option value="SPK">Surat Perintah Kerja (SPK)</option>
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Term of Payment (TOP)</label>
                    <select className="form-select" value={paymentTerms} onChange={(e) => setPaymentTerms(e.target.value)}>
                      <option value="NET_30">NET 30 Hari setelah BAST</option>
                      <option value="NET_14">NET 14 Hari setelah BAST</option>
                      <option value="TERMIN_50_50">Termin 50% / 50%</option>
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Mulai Kontrak</label>
                    <input type="date" className="form-input" value={contractStart} onChange={(e) => setContractStart(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Akhir Kontrak</label>
                    <input type="date" className="form-input" value={contractEnd} onChange={(e) => setContractEnd(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Target Tanggal Pengiriman / Serah Terima</label>
                    <input type="date" className="form-input" value={deliveryDate} onChange={(e) => setDeliveryDate(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Lokasi Penyerahan</label>
                    <input className="form-input" value={deliveryLocation} onChange={(e) => setDeliveryLocation(e.target.value)} required />
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Klausul SLA & Denda Keterlambatan</label>
                    <textarea className="form-textarea" value={slaClause} onChange={(e) => setSlaClause(e.target.value)} />
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setShowCreate(false)}>Batal</button>
                <button type="submit" className="btn btn-primary">Terbitkan PO & Kontrak</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
