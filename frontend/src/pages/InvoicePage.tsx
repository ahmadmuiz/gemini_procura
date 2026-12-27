import React, { useEffect, useState } from 'react';
import { CheckCircle2, CreditCard, Eye, Plus, Send, X } from 'lucide-react';
import { apiRequest, formatDate, formatIDR, statusBadgeClass } from '../api/client';

interface InvoicePageProps {
  notify: (msg: string, isError?: boolean) => void;
  prefillReceipt?: any | null;
  clearPrefillReceipt: () => void;
}

export function InvoicePage({ notify, prefillReceipt, clearPrefillReceipt }: InvoicePageProps) {
  const [invoices, setInvoices] = useState<any[]>([]);
  const [statusFilter, setStatusFilter] = useState<string>('ALL');
  const [readyReceipts, setReadyReceipts] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [showCreate, setShowCreate] = useState(false);
  const [matchDetailInvoice, setMatchDetailInvoice] = useState<any | null>(null);

  // Create Invoice form
  const [receiptId, setReceiptId] = useState('');
  const [vendorInvoiceNo, setVendorInvoiceNo] = useState('');
  const [fakturPajakNo, setFakturPajakNo] = useState('010.004-26.');
  const [invoiceDate, setInvoiceDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [dueDate, setDueDate] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 30);
    return d.toISOString().slice(0, 10);
  });
  const [pphType, setPphType] = useState('PPH_23');
  const [notes, setNotes] = useState('');

  const loadData = async () => {
    setLoading(true);
    try {
      const [invRes, grRes] = await Promise.all([
        apiRequest('/invoices'),
        apiRequest('/goods-receipts'),
      ]);
      setInvoices(invRes.data || []);
      const eligible = (grRes.data || []).filter(
        (g: any) => ['INSPECTION_PASSED', 'PARTIALLY_ACCEPTED'].includes(g.inspection_status) && !g.invoice
      );
      setReadyReceipts(eligible);
      if (!receiptId && eligible[0]) setReceiptId(String(eligible[0].id));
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
    if (prefillReceipt) {
      setReceiptId(String(prefillReceipt.id));
      setPphType(prefillReceipt.receipt_type === 'SERVICE' ? 'PPH_23' : 'PPH_22');
      setShowCreate(true);
      clearPrefillReceipt();
    }
  }, [prefillReceipt]);

  const handleCreateInvoice = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await apiRequest('/invoices/from-receipt', {
        method: 'POST',
        body: JSON.stringify({
          goods_receipt_id: Number(receiptId),
          vendor_invoice_number: vendorInvoiceNo,
          faktur_pajak_number: fakturPajakNo,
          invoice_date: invoiceDate,
          due_date: dueDate,
          pph_type: pphType,
          notes,
        }),
      });
      notify(res.message);
      setShowCreate(false);
      setVendorInvoiceNo('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleVerifyPost = async (invoiceId: number) => {
    try {
      const res = await apiRequest(`/invoices/${invoiceId}/verify-post`, { method: 'POST' });
      notify(res.message);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleMarkPaid = async (invoiceId: number) => {
    try {
      const res = await apiRequest(`/invoices/${invoiceId}/mark-paid`, { method: 'POST' });
      notify(res.message);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const inspectThreeWay = async (invoiceId: number) => {
    try {
      const res = await apiRequest(`/invoices/${invoiceId}`);
      setMatchDetailInvoice(res);
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>Step 6 — Invoice, 3-Way Matching & Realisasi Anggaran</h2>
          <p className="muted">
            Verifikasi otomatis PO vs BAST Accepted Qty vs Invoice Vendor, pemotongan PPN/PPh, realisasi COA/RKAP, dan posting ke Oracle AP
          </p>
        </div>
        <button className="btn btn-primary" onClick={() => setShowCreate(true)} disabled={readyReceipts.length === 0}>
          <Plus size={16} /> Buat Invoice dari BAST
        </button>
      </div>

      <div className="flex-row">
        {['ALL', 'DRAFT', 'VERIFIED', 'POSTED_TO_ORACLE_AP', 'PAID'].map((st) => {
          const count = st === 'ALL' ? invoices.length : invoices.filter((i) => i.status === st).length;
          return (
            <button
              key={st}
              type="button"
              className={`btn btn-sm ${statusFilter === st ? 'btn-primary' : 'btn-secondary'}`}
              onClick={() => setStatusFilter(st)}
            >
              {st === 'DRAFT' ? 'DRAFT / VARIANCE' : st} ({count})
            </button>
          );
        })}
      </div>

      {loading ? (
        <div className="card"><div className="card-body">Memuat daftar invoice...</div></div>
      ) : (
        <div className="card">
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>No. Invoice & Faktur Pajak</th>
                  <th>Referensi PO & BAST</th>
                  <th>Akun COA & Budget RKAP</th>
                  <th className="text-right">DPP / PPN / PPh / Net Payable</th>
                  <th>3-Way Match & Status</th>
                  <th className="text-right">Aksi Finance</th>
                </tr>
              </thead>
              <tbody>
                {invoices.filter((inv) => statusFilter === 'ALL' || inv.status === statusFilter).map((inv) => (
                  <tr key={inv.id}>
                    <td>
                      <div className="mono" style={{ fontWeight: 800, color: 'var(--brand-900)' }}>{inv.invoice_number}</div>
                      <div className="muted mono">Vendor Inv: {inv.vendor_invoice_number}</div>
                      {inv.faktur_pajak_number && <div className="muted mono">FP: {inv.faktur_pajak_number}</div>}
                      <div className="muted">Jatuh Tempo: {formatDate(inv.due_date)}</div>
                    </td>
                    <td>
                      <div style={{ fontWeight: 600 }}>{inv.vendor?.name}</div>
                      <div className="muted mono">
                        PO: {inv.purchase_order?.po_number} · BAST: {inv.goods_receipt?.bast_number}
                      </div>
                      {inv.oracle_ap_invoice_id && (
                        <div className="mono" style={{ fontSize: 11.5, color: 'var(--accent-700)', fontWeight: 700 }}>
                          Oracle AP: {inv.oracle_ap_invoice_id}
                        </div>
                      )}
                    </td>
                    <td>
                      <div className="mono" style={{ fontSize: 12, fontWeight: 700 }}>COA {inv.coa?.code}</div>
                      <div className="muted">{inv.coa?.name}</div>
                      <div className="muted mono">{inv.budget?.budget_code}</div>
                    </td>
                    <td className="text-right num">
                      <div style={{ fontWeight: 800, fontSize: 14.5 }}>{formatIDR(inv.net_payable_amount)}</div>
                      <div className="muted">DPP: {formatIDR(inv.subtotal)} + PPN: {formatIDR(inv.ppn_amount)}</div>
                      <div className="muted">{inv.pph_type} ({inv.pph_rate}%): -{formatIDR(inv.pph_amount)}</div>
                    </td>
                    <td>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 4, alignItems: 'flex-start' }}>
                        <span className={statusBadgeClass(inv.three_way_match_status)}>
                          3-WAY: {inv.three_way_match_status}
                        </span>
                        <span className={statusBadgeClass(inv.status)}>{inv.status}</span>
                      </div>
                    </td>
                    <td className="text-right">
                      <div className="flex-row" style={{ justifyContent: 'flex-end' }}>
                        <button className="btn btn-secondary btn-sm" onClick={() => inspectThreeWay(inv.id)}>
                          <Eye size={13} /> 3-Way Detail
                        </button>
                        {['DRAFT', 'VERIFIED', 'APPROVED'].includes(inv.status) && inv.three_way_match_status === 'MATCHED' && (
                          <button className="btn btn-accent btn-sm" onClick={() => handleVerifyPost(inv.id)}>
                            <Send size={13} /> Posting Oracle AP
                          </button>
                        )}
                        {inv.status === 'POSTED_TO_ORACLE_AP' && (
                          <button className="btn btn-primary btn-sm" onClick={() => handleMarkPaid(inv.id)}>
                            <CreditCard size={13} /> Bayar (PAID)
                          </button>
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

      {/* Create Invoice Modal */}
      {showCreate && (
        <div className="modal-overlay">
          <div className="modal-dialog">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Buat Invoice dari BAST (Automated 3-Way Matching)</h3>
                <p className="muted">Item, COA, dan Budget diambil otomatis dari PO & BAST yang lolos Check Terima Barang</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setShowCreate(false)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleCreateInvoice}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Pilih Dokumen BAST (Lolos Check Terima Barang)</label>
                    <select className="form-select" value={receiptId} onChange={(e) => setReceiptId(e.target.value)} required>
                      {readyReceipts.map((g) => (
                        <option key={g.id} value={g.id}>
                          {g.bast_number} ({g.receipt_number}) — {g.vendor?.name} ({formatIDR(g.accepted_total_amount)})
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Nomor Invoice Vendor</label>
                    <input
                      className="form-input"
                      value={vendorInvoiceNo}
                      onChange={(e) => setVendorInvoiceNo(e.target.value)}
                      required
                      placeholder="INV-VND-2026-0091"
                    />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Nomor Seri Faktur Pajak (e-Faktur)</label>
                    <input className="form-input mono" value={fakturPajakNo} onChange={(e) => setFakturPajakNo(e.target.value)} />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Tanggal Invoice</label>
                    <input type="date" className="form-input" value={invoiceDate} onChange={(e) => setInvoiceDate(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Tanggal Jatuh Tempo</label>
                    <input type="date" className="form-input" value={dueDate} onChange={(e) => setDueDate(e.target.value)} required />
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Pemotongan Pajak Penghasilan (PPh)</label>
                    <select className="form-select" value={pphType} onChange={(e) => setPphType(e.target.value)}>
                      <option value="PPH_22">PPh Pasal 22 — Pengadaan Barang BUMN (1,5%)</option>
                      <option value="PPH_23">PPh Pasal 23 — Pengadaan Jasa (2,0%)</option>
                      <option value="PPH_4_2">PPh Pasal 4(2) — Jasa Konstruksi Final (2,65%)</option>
                      <option value="NONE">Bebas PPh / SKB (0%)</option>
                    </select>
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Catatan Verifikasi</label>
                    <textarea className="form-textarea" value={notes} onChange={(e) => setNotes(e.target.value)} />
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setShowCreate(false)}>Batal</button>
                <button type="submit" className="btn btn-primary">Jalankan 3-Way Match & Buat Invoice</button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* 3-Way Matching Detail Modal */}
      {matchDetailInvoice && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">
                  Matriks 3-Way Matching — {matchDetailInvoice.data?.invoice_number}
                </h3>
                <p className="muted mono">
                  PO: {matchDetailInvoice.three_way_match_details?.po_number} vs BAST:{' '}
                  {matchDetailInvoice.three_way_match_details?.bast_number}
                </p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setMatchDetailInvoice(null)}>
                <X size={15} />
              </button>
            </div>
            <div className="modal-body">
              <div className="alert alert-success">
                <CheckCircle2 size={18} />
                <span>
                  Status Verifikasi: <strong>{matchDetailInvoice.three_way_match_details?.status}</strong> — Harga & Kuantitas
                  tertagih telah dicocokkan terhadap PO dan hasil Check Terima Barang (BAST).
                </span>
              </div>
              <div className="table-wrap">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Item</th>
                      <th className="text-right">Qty PO</th>
                      <th className="text-right">Qty BAST Accepted</th>
                      <th className="text-right">Qty Invoice</th>
                      <th className="text-right">Harga PO</th>
                      <th className="text-right">Harga Invoice</th>
                      <th>Hasil</th>
                    </tr>
                  </thead>
                  <tbody>
                    {matchDetailInvoice.three_way_match_details?.lines?.map((ln: any, idx: number) => (
                      <tr key={idx}>
                        <td style={{ fontWeight: 600 }}>{ln.item_name}</td>
                        <td className="text-right num">{ln.po_qty}</td>
                        <td className="text-right num">{ln.gr_accepted_qty}</td>
                        <td className="text-right num">{ln.invoice_billed_qty}</td>
                        <td className="text-right num">{formatIDR(ln.po_unit_price)}</td>
                        <td className="text-right num">{formatIDR(ln.invoice_unit_price)}</td>
                        <td><span className={statusBadgeClass(ln.status)}>{ln.status}</span></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
            <div className="modal-footer">
              <button className="btn btn-primary" onClick={() => setMatchDetailInvoice(null)}>Tutup</button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
