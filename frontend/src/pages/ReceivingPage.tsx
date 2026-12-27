import React, { useEffect, useState } from 'react';
import { ArrowRight, ClipboardCheck, PackagePlus, X } from 'lucide-react';
import { apiRequest, formatDate, formatIDR, statusBadgeClass } from '../api/client';

interface ReceivingPageProps {
  notify: (msg: string, isError?: boolean) => void;
  prefillPo?: any | null;
  clearPrefillPo: () => void;
  onCreateInvoiceFromReceipt: (receipt: any) => void;
}

export function ReceivingPage({
  notify,
  prefillPo,
  clearPrefillPo,
  onCreateInvoiceFromReceipt,
}: ReceivingPageProps) {
  const [receipts, setReceipts] = useState<any[]>([]);
  const [statusFilter, setStatusFilter] = useState<string>('ALL');
  const [activePos, setActivePos] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [showCreate, setShowCreate] = useState(false);
  const [inspectReceipt, setInspectReceipt] = useState<any | null>(null);

  // Create Receiving state
  const [selectedPoId, setSelectedPoId] = useState('');
  const [receiptType, setReceiptType] = useState<'GOODS' | 'SERVICE'>('GOODS');
  const [deliveryNote, setDeliveryNote] = useState('');
  const [receivedDate, setReceivedDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [receiveLines, setReceiveLines] = useState<any[]>([]);

  // Check Terima Barang (QC Inspection / BAST) state
  const [checklist, setChecklist] = useState({
    specification_match: true,
    quantity_verified: true,
    physical_or_deliverable_ok: true,
    documentation_complete: true,
    function_or_uat_passed: true,
  });
  const [inspectionNotes, setInspectionNotes] = useState('');
  const [inspectLines, setInspectLines] = useState<any[]>([]);

  const loadData = async () => {
    setLoading(true);
    try {
      const [grRes, poRes] = await Promise.all([
        apiRequest('/goods-receipts'),
        apiRequest('/purchase-orders'),
      ]);
      setReceipts(grRes.data || []);
      const openPos = (poRes.data || []).filter((p: any) => ['ISSUED', 'PARTIALLY_RECEIVED'].includes(p.status));
      setActivePos(openPos);
    } catch (err: any) {
      notify(err.message, true);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const populatePoLines = (po: any) => {
    setSelectedPoId(String(po.id));
    const hasService = po.items?.some((it: any) => it.item_type === 'SERVICE');
    setReceiptType(hasService ? 'SERVICE' : 'GOODS');
    setReceiveLines(
      (po.items || [])
        .map((it: any) => ({
          purchase_order_item_id: it.id,
          item_name: it.item_name,
          unit: it.unit,
          ordered_qty: Number(it.quantity),
          remaining_qty: Math.max(0, Number(it.quantity) - Number(it.accepted_quantity)),
          received_qty: Math.max(0, Number(it.quantity) - Number(it.accepted_quantity)),
        }))
        .filter((x: any) => x.remaining_qty > 0)
    );
  };

  useEffect(() => {
    if (prefillPo) {
      populatePoLines(prefillPo);
      setShowCreate(true);
      clearPrefillPo();
    }
  }, [prefillPo]);

  const handleCreateReceipt = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await apiRequest('/goods-receipts', {
        method: 'POST',
        body: JSON.stringify({
          purchase_order_id: Number(selectedPoId),
          receipt_type: receiptType,
          delivery_note_number: deliveryNote,
          received_date: receivedDate,
          items: receiveLines
            .filter((l) => Number(l.received_qty) > 0)
            .map((l) => ({
              purchase_order_item_id: l.purchase_order_item_id,
              received_qty: Number(l.received_qty),
            })),
        }),
      });
      notify(res.message);
      setShowCreate(false);
      setDeliveryNote('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const openInspectionModal = (gr: any) => {
    setInspectReceipt(gr);
    setChecklist({
      specification_match: true,
      quantity_verified: true,
      physical_or_deliverable_ok: true,
      documentation_complete: true,
      function_or_uat_passed: true,
    });
    setInspectionNotes('Seluruh barang/hasil jasa telah diperiksa oleh Tim PPHP sesuai spesifikasi kontrak.');
    setInspectLines(
      (gr.items || []).map((it: any) => ({
        goods_receipt_item_id: it.id,
        item_name: it.item_name,
        unit: it.unit,
        received_qty: Number(it.received_qty),
        accepted_qty: Number(it.received_qty),
        rejected_qty: 0,
        condition_status: 'GOOD',
        inspection_remark: 'Sesuai spesifikasi & lulus uji',
      }))
    );
  };

  const handleSubmitInspection = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!inspectReceipt) return;
    try {
      const res = await apiRequest(`/goods-receipts/${inspectReceipt.id}/inspect`, {
        method: 'POST',
        body: JSON.stringify({
          checklist,
          inspection_notes: inspectionNotes,
          items: inspectLines.map((l) => ({
            goods_receipt_item_id: l.goods_receipt_item_id,
            accepted_qty: Number(l.accepted_qty),
            rejected_qty: Number(l.rejected_qty),
            condition_status: l.condition_status,
            inspection_remark: l.inspection_remark,
          })),
        }),
      });
      notify(res.message);
      setInspectReceipt(null);
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>
            Step 5 — Receiving (Barang & Jasa) & Mekanisme Check Terima Barang (BAST)
          </h2>
          <p className="muted">
            Catat penerimaan Barang (GRN/BAPB) atau Jasa (BAPP/SES), lalu jalankan inspeksi kualitas Tim PPHP untuk menerbitkan BAST
          </p>
        </div>
        <button
          className="btn btn-primary"
          onClick={() => {
            if (activePos[0]) populatePoLines(activePos[0]);
            setShowCreate(true);
          }}
          disabled={activePos.length === 0}
        >
          <PackagePlus size={16} /> Catat Penerimaan Baru
        </button>
      </div>

      <div className="flex-row">
        {['ALL', 'PENDING_INSPECTION', 'INSPECTION_PASSED', 'PARTIALLY_ACCEPTED', 'REJECTED'].map((st) => {
          const count = st === 'ALL' ? receipts.length : receipts.filter((g) => g.inspection_status === st).length;
          return (
            <button
              key={st}
              type="button"
              className={`btn btn-sm ${statusFilter === st ? 'btn-primary' : 'btn-secondary'}`}
              onClick={() => setStatusFilter(st)}
            >
              {st} ({count})
            </button>
          );
        })}
      </div>

      {loading ? (
        <div className="card"><div className="card-body">Memuat data penerimaan...</div></div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {receipts.filter((g) => statusFilter === 'ALL' || g.inspection_status === statusFilter).map((gr) => (
            <div key={gr.id} className="card">
              <div className="card-header">
                <div>
                  <div className="flex-row">
                    <span className="mono" style={{ fontWeight: 800, color: 'var(--brand-900)' }}>{gr.receipt_number}</span>
                    <span className="badge badge-neutral">{gr.receipt_type === 'SERVICE' ? 'JASA (BAPP/SES)' : 'BARANG (GRN)'}</span>
                    <span className={statusBadgeClass(gr.inspection_status)}>{gr.inspection_status}</span>
                    {gr.bast_number && (
                      <span className="badge badge-success mono">BAST: {gr.bast_number}</span>
                    )}
                  </div>
                  <div style={{ fontWeight: 700, marginTop: 6 }}>
                    PO: <span className="mono">{gr.purchase_order?.po_number}</span> · {gr.vendor?.name}
                  </div>
                  <div className="muted">
                    Surat Jalan / BA Pekerjaan: <span className="mono">{gr.delivery_note_number}</span> · Diterima:{' '}
                    {formatDate(gr.received_date)} oleh {gr.receiver?.name}
                  </div>
                </div>
                <div className="text-right">
                  <div className="muted">Nilai Diterima (BAST)</div>
                  <div className="num" style={{ fontSize: 17, fontWeight: 800 }}>
                    {formatIDR(gr.accepted_total_amount)}
                  </div>
                  {gr.oracle_receipt_number && (
                    <div className="muted mono">Oracle: {gr.oracle_receipt_number}</div>
                  )}
                </div>
              </div>

              <div className="card-body" style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                <div className="table-wrap">
                  <table className="data-table">
                    <thead>
                      <tr>
                        <th>Item</th>
                        <th className="text-right">Qty PO</th>
                        <th className="text-right">Diterima</th>
                        <th className="text-right">Accepted (Lolos QC)</th>
                        <th className="text-right">Rejected</th>
                        <th>Kondisi</th>
                        <th>Catatan Pemeriksa</th>
                      </tr>
                    </thead>
                    <tbody>
                      {gr.items?.map((it: any) => (
                        <tr key={it.id}>
                          <td style={{ fontWeight: 600 }}>{it.item_name}</td>
                          <td className="text-right num">{it.ordered_qty} {it.unit}</td>
                          <td className="text-right num">{it.received_qty} {it.unit}</td>
                          <td className="text-right num" style={{ fontWeight: 700, color: 'var(--accent-700)' }}>
                            {it.accepted_qty} {it.unit}
                          </td>
                          <td className="text-right num" style={{ color: Number(it.rejected_qty) > 0 ? '#b91c1c' : undefined }}>
                            {it.rejected_qty} {it.unit}
                          </td>
                          <td><span className={statusBadgeClass(it.condition_status)}>{it.condition_status}</span></td>
                          <td className="muted">{it.inspection_remark || '-'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                <div className="flex-between">
                  <div className="muted">
                    {gr.inspector
                      ? `Diperiksa oleh: ${gr.inspector.name} (${gr.inspector.job_title}) — ${gr.inspection_notes || ''}`
                      : 'Menunggu mekanisme Check Terima Barang / Inspeksi QC oleh Tim Pemeriksa (PPHP).'}
                  </div>
                  <div className="flex-row">
                    {gr.inspection_status === 'PENDING_INSPECTION' && (
                      <button className="btn btn-primary btn-sm" onClick={() => openInspectionModal(gr)}>
                        <ClipboardCheck size={14} /> Jalankan Check Terima Barang (QC & BAST)
                      </button>
                    )}
                    {['INSPECTION_PASSED', 'PARTIALLY_ACCEPTED'].includes(gr.inspection_status) && !gr.invoice && (
                      <button className="btn btn-accent btn-sm" onClick={() => onCreateInvoiceFromReceipt(gr)}>
                        Proses ke Invoice (3-Way Match) <ArrowRight size={14} />
                      </button>
                    )}
                    {gr.invoice && (
                      <span className="badge badge-info mono">Invoice: {gr.invoice.invoice_number}</span>
                    )}
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Create Receiving Modal */}
      {showCreate && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Catat Penerimaan Barang (GRN) / Jasa (BAPP-SES)</h3>
                <p className="muted">Setelah dicatat, dokumen masuk antrean Check Terima Barang / QC Inspection</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setShowCreate(false)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleCreateReceipt}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Pilih Purchase Order Aktif</label>
                    <select
                      className="form-select"
                      value={selectedPoId}
                      onChange={(e) => {
                        const po = activePos.find((x) => String(x.id) === e.target.value);
                        if (po) populatePoLines(po);
                      }}
                      required
                    >
                      {activePos.map((po) => (
                        <option key={po.id} value={po.id}>
                          {po.po_number} ({po.contract_number}) — {po.vendor?.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Jenis Penerimaan</label>
                    <select className="form-select" value={receiptType} onChange={(e) => setReceiptType(e.target.value as any)}>
                      <option value="GOODS">Barang — GRN / BAPB</option>
                      <option value="SERVICE">Jasa — BAPP / Service Entry Sheet</option>
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Tanggal Diterima</label>
                    <input type="date" className="form-input" value={receivedDate} onChange={(e) => setReceivedDate(e.target.value)} required />
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">No. Surat Jalan / Berita Acara Deliverable Vendor</label>
                    <input
                      className="form-input"
                      value={deliveryNote}
                      onChange={(e) => setDeliveryNote(e.target.value)}
                      required
                      placeholder="Contoh: SJ/VND/2026/0512 atau BA-DELIVERABLE/2026/01"
                    />
                  </div>
                </div>

                <div className="line-items-box">
                  <strong style={{ fontSize: 13 }}>Kuantitas yang Diterima (Mendukung Partial Receiving)</strong>
                  {receiveLines.map((l, idx) => (
                    <div key={l.purchase_order_item_id} className="line-item-row">
                      <div className="flex-between">
                        <div>
                          <div style={{ fontWeight: 600 }}>{l.item_name}</div>
                          <div className="muted">Sisa belum diterima: {l.remaining_qty} {l.unit} (dari {l.ordered_qty})</div>
                        </div>
                        <div style={{ width: 150 }}>
                          <label className="form-label">Qty Diterima</label>
                          <input
                            type="number"
                            min={0}
                            max={l.remaining_qty}
                            step="any"
                            className="form-input"
                            value={l.received_qty}
                            onChange={(e) =>
                              setReceiveLines((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, received_qty: Number(e.target.value) } : r))
                              )
                            }
                          />
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setShowCreate(false)}>Batal</button>
                <button type="submit" className="btn btn-primary">Simpan Penerimaan</button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Check Terima Barang (QC Inspection / BAST) Modal */}
      {inspectReceipt && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">
                  Mekanisme Check Terima Barang / Inspeksi PPHP — {inspectReceipt.receipt_number}
                </h3>
                <p className="muted">Verifikasi spesifikasi, kuantitas, fungsi/UAT untuk menerbitkan BAST & Oracle Receipt</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setInspectReceipt(null)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleSubmitInspection}>
              <div className="modal-body">
                <div style={{ display: 'grid', gap: 8 }}>
                  <strong style={{ fontSize: 13 }}>Checklist Verifikasi Fisik / Hasil Pekerjaan</strong>
                  {[
                    ['specification_match', 'Spesifikasi barang/jasa 100% sesuai kontrak & KAK/TOR'],
                    ['quantity_verified', 'Kuantitas & satuan telah dihitung ulang sesuai Surat Jalan / BA'],
                    ['physical_or_deliverable_ok', 'Kondisi fisik barang baik / dokumen deliverable jasa lengkap & rapi'],
                    ['documentation_complete', 'Kelengkapan garansi, sertifikat, manual, atau laporan akhir terlampir'],
                    ['function_or_uat_passed', 'Lulus uji fungsi (Burn-in / UAT / Review Teknis User)'],
                  ].map(([key, label]) => (
                    <label key={key} className="checklist-item">
                      <input
                        type="checkbox"
                        checked={(checklist as any)[key]}
                        onChange={(e) => setChecklist((prev) => ({ ...prev, [key]: e.target.checked }))}
                      />
                      <span>{label}</span>
                    </label>
                  ))}
                </div>

                <div className="line-items-box">
                  <strong style={{ fontSize: 13 }}>Penetapan Qty Accepted vs Rejected per Item</strong>
                  {inspectLines.map((l, idx) => (
                    <div key={l.goods_receipt_item_id} className="line-item-row">
                      <div style={{ fontWeight: 700 }}>{l.item_name} (Diterima: {l.received_qty} {l.unit})</div>
                      <div className="form-grid-3">
                        <div className="form-group">
                          <label className="form-label">Accepted Qty (Lolos QC)</label>
                          <input
                            type="number"
                            min={0}
                            max={l.received_qty}
                            step="any"
                            className="form-input"
                            value={l.accepted_qty}
                            onChange={(e) => {
                              const acc = Math.min(l.received_qty, Math.max(0, Number(e.target.value)));
                              setInspectLines((prev) =>
                                prev.map((r, i) =>
                                  i === idx ? { ...r, accepted_qty: acc, rejected_qty: Number((l.received_qty - acc).toFixed(2)) } : r
                                )
                              );
                            }}
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Rejected Qty</label>
                          <input
                            type="number"
                            min={0}
                            max={l.received_qty}
                            step="any"
                            className="form-input"
                            value={l.rejected_qty}
                            readOnly
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Kondisi</label>
                          <select
                            className="form-select"
                            value={l.condition_status}
                            onChange={(e) =>
                              setInspectLines((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, condition_status: e.target.value } : r))
                              )
                            }
                          >
                            <option value="GOOD">GOOD (Baik / Sesuai)</option>
                            <option value="DAMAGED">DAMAGED (Rusak)</option>
                            <option value="NON_COMPLIANT">NON_COMPLIANT (Tidak Sesuai Spek)</option>
                          </select>
                        </div>
                      </div>
                      <div className="form-group">
                        <label className="form-label">Catatan Item</label>
                        <input
                          className="form-input"
                          value={l.inspection_remark}
                          onChange={(e) =>
                            setInspectLines((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, inspection_remark: e.target.value } : r))
                            )
                          }
                        />
                      </div>
                    </div>
                  ))}
                </div>

                <div className="form-group">
                  <label className="form-label">Kesimpulan & Catatan Berita Acara (BAST)</label>
                  <textarea className="form-textarea" value={inspectionNotes} onChange={(e) => setInspectionNotes(e.target.value)} />
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setInspectReceipt(null)}>Batal</button>
                <button type="submit" className="btn btn-accent">Sahkan Check Terima & Terbitkan BAST</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
