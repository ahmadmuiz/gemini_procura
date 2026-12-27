import React, { useEffect, useState } from 'react';
import { Award, Plus, FilePlus2, AlertTriangle, ArrowRight, X } from 'lucide-react';
import { apiRequest, type CatalogItem, formatDate, formatIDR, statusBadgeClass, type Vendor } from '../api/client';

interface RfqPageProps {
  notify: (msg: string, isError?: boolean) => void;
  onConvertToFpbj: (rfq: any) => void;
}

export function RfqPage({ notify, onConvertToFpbj }: RfqPageProps) {
  const [rfqs, setRfqs] = useState<any[]>([]);
  const [statusFilter, setStatusFilter] = useState<string>('ALL');
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [catalog, setCatalog] = useState<CatalogItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [showCreate, setShowCreate] = useState(false);
  const [quoteModalRfq, setQuoteModalRfq] = useState<any | null>(null);

  // Create RFQ Form State
  const [title, setTitle] = useState('');
  const [procurementType, setProcurementType] = useState<'GOODS' | 'SERVICE' | 'MIXED'>('GOODS');
  const [procurementMethod, setProcurementMethod] = useState('SELEKSI_TERBATAS');
  const [department, setDepartment] = useState('Divisi TI & Digital');
  const [hpsBasis, setHpsBasis] = useState('Survei Harga Pasar 3 Vendor & E-Katalog LKPP 2026');
  const [deadline, setDeadline] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 14);
    return d.toISOString().slice(0, 10);
  });
  const [description, setDescription] = useState('');
  const [items, setItems] = useState([
    { catalog_item_id: '', item_type: 'GOODS', item_name: '', specification: '', quantity: 1, unit: 'Unit', hps_unit_price: 0 },
  ]);

  // Quotation Modal Form
  const [qVendorId, setQVendorId] = useState('');
  const [qNumber, setQNumber] = useState('');
  const [qAmount, setQAmount] = useState('');
  const [qDeliveryDays, setQDeliveryDays] = useState('14');
  const [qTechScore, setQTechScore] = useState('90');
  const [qNotes, setQNotes] = useState('');

  const loadData = async () => {
    setLoading(true);
    try {
      const [rfqRes, vRes, cRes] = await Promise.all([
        apiRequest('/rfqs'),
        apiRequest('/master/vendors'),
        apiRequest('/master/catalog-items'),
      ]);
      setRfqs(rfqRes.data || []);
      setVendors(vRes.data || []);
      setCatalog(cRes.data || []);
    } catch (err: any) {
      notify(err.message, true);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const hpsSubtotal = items.reduce((sum, it) => sum + Number(it.quantity || 0) * Number(it.hps_unit_price || 0), 0);
  const hpsPpn = Math.round(hpsSubtotal * 0.11);
  const hpsGrandTotal = hpsSubtotal + hpsPpn;

  const handleCatalogPick = (index: number, catalogId: string) => {
    const picked = catalog.find((c) => String(c.id) === catalogId);
    setItems((prev) =>
      prev.map((row, idx) =>
        idx !== index
          ? row
          : picked
          ? {
              ...row,
              catalog_item_id: String(picked.id),
              item_type: picked.item_type,
              item_name: picked.name,
              specification: picked.specification || '',
              unit: picked.unit,
              hps_unit_price: Number(picked.reference_price),
            }
          : { ...row, catalog_item_id: '' }
      )
    );
  };

  const handleCreateRfq = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      await apiRequest('/rfqs', {
        method: 'POST',
        body: JSON.stringify({
          title,
          procurement_type: procurementType,
          procurement_method: procurementMethod,
          department,
          description,
          hps_basis: hpsBasis,
          submission_deadline: deadline,
          items: items.map((it) => ({
            ...it,
            catalog_item_id: it.catalog_item_id ? Number(it.catalog_item_id) : null,
            quantity: Number(it.quantity),
            hps_unit_price: Number(it.hps_unit_price),
          })),
        }),
      });
      notify('RFQ dan Estimasi HPS berhasil diterbitkan.');
      setShowCreate(false);
      setTitle('');
      setDescription('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleAddQuotation = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!quoteModalRfq) return;
    try {
      const res = await apiRequest(`/rfqs/${quoteModalRfq.id}/quotations`, {
        method: 'POST',
        body: JSON.stringify({
          vendor_id: Number(qVendorId),
          quotation_number: qNumber,
          quoted_amount: Number(qAmount),
          delivery_days: Number(qDeliveryDays),
          technical_score: Number(qTechScore),
          notes: qNotes,
        }),
      });
      notify(res.warning || 'Penawaran vendor berhasil dicatat.', Boolean(res.warning));
      setQuoteModalRfq(null);
      setQNumber('');
      setQAmount('');
      setQNotes('');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  const handleAward = async (rfqId: number, quotationId: number) => {
    try {
      await apiRequest(`/rfqs/${rfqId}/award`, {
        method: 'POST',
        body: JSON.stringify({ quotation_id: quotationId }),
      });
      notify('Pemenang penawaran ditetapkan. RFQ siap dilanjutkan ke proses FPBJ.');
      loadData();
    } catch (err: any) {
      notify(err.message, true);
    }
  };

  return (
    <>
      <div className="flex-between">
        <div>
          <h2 style={{ fontSize: 17, fontWeight: 800 }}>Step 1 — Request for Quotation (RFQ) & Estimasi HPS</h2>
          <p className="muted">
            Susun Harga Perkiraan Sendiri (HPS), evaluasi penawaran vendor DPT terhadap batas HPS, dan tetapkan pemenang
          </p>
        </div>
        <button id="btn-new-rfq" className="btn btn-primary" onClick={() => setShowCreate(true)}>
          <Plus size={16} /> Buat RFQ & Estimasi HPS
        </button>
      </div>

      <div className="flex-row">
        {['ALL', 'PUBLISHED', 'EVALUATION', 'AWARDED', 'CONVERTED_TO_FPBJ'].map((st) => {
          const count = st === 'ALL' ? rfqs.length : rfqs.filter((r) => r.status === st).length;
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
        <div className="card"><div className="card-body">Memuat data RFQ...</div></div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
          {rfqs.filter((r) => statusFilter === 'ALL' || r.status === statusFilter).map((rfq) => (
            <div key={rfq.id} className="card">
              <div className="card-header">
                <div>
                  <div className="flex-row">
                    <span className="mono" style={{ fontWeight: 700, color: 'var(--brand-900)' }}>{rfq.rfq_number}</span>
                    <span className={statusBadgeClass(rfq.status)}>{rfq.status}</span>
                    <span className="badge badge-neutral">{rfq.procurement_type}</span>
                    <span className="badge badge-neutral">{rfq.procurement_method}</span>
                  </div>
                  <div className="card-title" style={{ marginTop: 6 }}>{rfq.title}</div>
                  <div className="muted">
                    {rfq.department} · Dasar HPS: {rfq.hps_basis} · Batas Penawaran: {formatDate(rfq.submission_deadline)}
                  </div>
                </div>

                <div className="text-right">
                  <div className="muted">Total Estimasi HPS (incl. PPN 11%)</div>
                  <div className="num" style={{ fontSize: 18, fontWeight: 800, color: 'var(--brand-900)' }}>
                    {formatIDR(rfq.hps_grand_total)}
                  </div>
                  <div className="muted num">DPP HPS: {formatIDR(rfq.hps_total)}</div>
                </div>
              </div>

              <div className="card-body" style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
                {/* Line Items */}
                <div className="table-wrap">
                  <table className="data-table">
                    <thead>
                      <tr>
                        <th>Tipe</th>
                        <th>Item Barang / Jasa & Spesifikasi</th>
                        <th className="text-right">Qty</th>
                        <th className="text-right">HPS Satuan</th>
                        <th className="text-right">Subtotal HPS</th>
                      </tr>
                    </thead>
                    <tbody>
                      {rfq.items?.map((it: any) => (
                        <tr key={it.id}>
                          <td><span className="badge badge-neutral">{it.item_type}</span></td>
                          <td>
                            <div style={{ fontWeight: 600 }}>{it.item_name}</div>
                            {it.specification && <div className="muted">{it.specification}</div>}
                          </td>
                          <td className="text-right num">{it.quantity} {it.unit}</td>
                          <td className="text-right num">{formatIDR(it.hps_unit_price)}</td>
                          <td className="text-right num" style={{ fontWeight: 700 }}>{formatIDR(it.hps_subtotal)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Vendor Quotations Comparison */}
                <div>
                  <div className="flex-between" style={{ marginBottom: 10 }}>
                    <h3 style={{ fontSize: 13.5, fontWeight: 700 }}>
                      Evaluasi Penawaran Vendor vs HPS ({rfq.quotations?.length || 0} Penawaran)
                    </h3>
                    <div className="flex-row">
                      {['DRAFT', 'PUBLISHED', 'EVALUATION'].includes(rfq.status) && (
                        <button
                          className="btn btn-secondary btn-sm"
                          onClick={() => {
                            setQuoteModalRfq(rfq);
                            setQVendorId(vendors[0] ? String(vendors[0].id) : '');
                          }}
                        >
                          <FilePlus2 size={14} /> Input Penawaran Vendor
                        </button>
                      )}
                      {rfq.status === 'AWARDED' && !rfq.fpbj && (
                        <button className="btn btn-accent btn-sm" onClick={() => onConvertToFpbj(rfq)}>
                          Lanjut ke FPBJ <ArrowRight size={14} />
                        </button>
                      )}
                      {rfq.fpbj && (
                        <span className="badge badge-info mono">Terhubung: {rfq.fpbj.fpbj_number}</span>
                      )}
                    </div>
                  </div>

                  {rfq.quotations?.length > 0 ? (
                    <div className="table-wrap">
                      <table className="data-table">
                        <thead>
                          <tr>
                            <th>Vendor DPT</th>
                            <th>No. Penawaran</th>
                            <th className="text-right">Nilai Penawaran (DPP)</th>
                            <th className="text-right">Selisih vs HPS</th>
                            <th className="text-right">Skor Teknis / Harga</th>
                            <th>Status</th>
                            <th className="text-right">Aksi</th>
                          </tr>
                        </thead>
                        <tbody>
                          {rfq.quotations.map((q: any) => {
                            const diff = Number(rfq.hps_total) - Number(q.quoted_amount);
                            return (
                              <tr key={q.id}>
                                <td>
                                  <div style={{ fontWeight: 600 }}>{q.vendor?.name}</div>
                                  <div className="muted mono">{q.vendor?.vendor_code} · Kirim {q.delivery_days} hari</div>
                                </td>
                                <td className="mono">{q.quotation_number}</td>
                                <td className="text-right num" style={{ fontWeight: 700 }}>
                                  {formatIDR(q.quoted_amount)}
                                  <div className="muted">Incl. PPN: {formatIDR(q.quoted_grand_total)}</div>
                                </td>
                                <td className="text-right num">
                                  {q.exceeds_hps ? (
                                    <span className="badge badge-danger">
                                      <AlertTriangle size={12} /> +{formatIDR(Math.abs(diff))} (&gt; HPS)
                                    </span>
                                  ) : (
                                    <span className="badge badge-success">Efisiensi {formatIDR(diff)}</span>
                                  )}
                                </td>
                                <td className="text-right mono">
                                  {q.technical_score} / {q.commercial_score}
                                </td>
                                <td><span className={statusBadgeClass(q.status)}>{q.status}</span></td>
                                <td className="text-right">
                                  {['PUBLISHED', 'EVALUATION'].includes(rfq.status) && !q.exceeds_hps && (
                                    <button
                                      className="btn btn-primary btn-sm"
                                      onClick={() => handleAward(rfq.id, q.id)}
                                    >
                                      <Award size={13} /> Tetapkan Pemenang
                                    </button>
                                  )}
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
                    </div>
                  ) : (
                    <div className="alert alert-info">Belum ada penawaran vendor yang tercatat pada RFQ ini.</div>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Create RFQ Modal */}
      {showCreate && (
        <div className="modal-overlay">
          <div className="modal-dialog wide">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Buat Request for Quotation (RFQ) & Estimasi HPS</h3>
                <p className="muted">Tentukan spesifikasi barang/jasa dan estimasi Harga Perkiraan Sendiri</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setShowCreate(false)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleCreateRfq}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Judul Paket Pengadaan</label>
                    <input className="form-input" value={title} onChange={(e) => setTitle(e.target.value)} required placeholder="Contoh: Pengadaan Firewall Next-Gen Data Center" />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Jenis Pengadaan</label>
                    <select className="form-select" value={procurementType} onChange={(e) => setProcurementType(e.target.value as any)}>
                      <option value="GOODS">Barang (GOODS)</option>
                      <option value="SERVICE">Jasa (SERVICE)</option>
                      <option value="MIXED">Barang & Jasa (MIXED)</option>
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Metode Pengadaan BUMN</label>
                    <select className="form-select" value={procurementMethod} onChange={(e) => setProcurementMethod(e.target.value)}>
                      <option value="TENDER_TERBUKA">Tender Terbuka</option>
                      <option value="SELEKSI_TERBATAS">Seleksi Terbatas (DPT)</option>
                      <option value="PENGADAAN_LANGSUNG">Pengadaan Langsung</option>
                      <option value="PENUNJUKAN_LANGSUNG">Penunjukan Langsung</option>
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Unit / Divisi Pemohon</label>
                    <input className="form-input" value={department} onChange={(e) => setDepartment(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Batas Pemasukan Penawaran</label>
                    <input type="date" className="form-input" value={deadline} onChange={(e) => setDeadline(e.target.value)} required />
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Dasar Penyusunan HPS</label>
                    <input className="form-input" value={hpsBasis} onChange={(e) => setHpsBasis(e.target.value)} required />
                  </div>
                </div>

                <div className="line-items-box">
                  <div className="flex-between">
                    <strong style={{ fontSize: 13 }}>Rincian Item & Estimasi HPS</strong>
                    <button
                      type="button"
                      className="btn btn-secondary btn-sm"
                      onClick={() =>
                        setItems((prev) => [
                          ...prev,
                          { catalog_item_id: '', item_type: 'GOODS', item_name: '', specification: '', quantity: 1, unit: 'Unit', hps_unit_price: 0 },
                        ])
                      }
                    >
                      <Plus size={14} /> Tambah Baris
                    </button>
                  </div>

                  {items.map((row, idx) => (
                    <div key={idx} className="line-item-row">
                      <div className="form-grid-3">
                        <div className="form-group">
                          <label className="form-label">Pilih dari Katalog (Opsional)</label>
                          <select className="form-select" value={row.catalog_item_id} onChange={(e) => handleCatalogPick(idx, e.target.value)}>
                            <option value="">-- Input Manual --</option>
                            {catalog.map((c) => (
                              <option key={c.id} value={c.id}>
                                [{c.item_type}] {c.sku} — {c.name}
                              </option>
                            ))}
                          </select>
                        </div>
                        <div className="form-group">
                          <label className="form-label">Tipe Item</label>
                          <select
                            className="form-select"
                            value={row.item_type}
                            onChange={(e) =>
                              setItems((p) => p.map((r, i) => (i === idx ? { ...r, item_type: e.target.value } : r)))
                            }
                          >
                            <option value="GOODS">GOODS (Barang)</option>
                            <option value="SERVICE">SERVICE (Jasa)</option>
                          </select>
                        </div>
                        <div className="form-group">
                          <label className="form-label">Nama Item</label>
                          <input
                            className="form-input"
                            value={row.item_name}
                            onChange={(e) =>
                              setItems((p) => p.map((r, i) => (i === idx ? { ...r, item_name: e.target.value } : r)))
                            }
                            required
                          />
                        </div>
                      </div>
                      <div className="form-grid-3">
                        <div className="form-group">
                          <label className="form-label">Quantity</label>
                          <input
                            type="number"
                            min={1}
                            className="form-input"
                            value={row.quantity}
                            onChange={(e) =>
                              setItems((p) => p.map((r, i) => (i === idx ? { ...r, quantity: Number(e.target.value) } : r)))
                            }
                            required
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Satuan</label>
                          <input
                            className="form-input"
                            value={row.unit}
                            onChange={(e) =>
                              setItems((p) => p.map((r, i) => (i === idx ? { ...r, unit: e.target.value } : r)))
                            }
                            required
                          />
                        </div>
                        <div className="form-group">
                          <label className="form-label">Harga Satuan HPS (IDR)</label>
                          <input
                            type="number"
                            min={1}
                            className="form-input"
                            value={row.hps_unit_price}
                            onChange={(e) =>
                              setItems((p) => p.map((r, i) => (i === idx ? { ...r, hps_unit_price: Number(e.target.value) } : r)))
                            }
                            required
                          />
                        </div>
                      </div>
                    </div>
                  ))}

                  <div className="flex-between" style={{ paddingTop: 8, borderTop: '1px solid var(--border-subtle)' }}>
                    <span className="muted">DPP HPS: {formatIDR(hpsSubtotal)} · PPN 11%: {formatIDR(hpsPpn)}</span>
                    <strong className="num" style={{ fontSize: 15, color: 'var(--brand-900)' }}>
                      Grand Total HPS: {formatIDR(hpsGrandTotal)}
                    </strong>
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setShowCreate(false)}>Batal</button>
                <button type="submit" className="btn btn-primary">Terbitkan RFQ & HPS</button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Record Vendor Quotation Modal */}
      {quoteModalRfq && (
        <div className="modal-overlay">
          <div className="modal-dialog">
            <div className="modal-header">
              <div>
                <h3 className="card-title">Input Penawaran Vendor — {quoteModalRfq.rfq_number}</h3>
                <p className="muted">Batas DPP HPS: {formatIDR(quoteModalRfq.hps_total)} (Penawaran &gt; HPS otomatis ditolak)</p>
              </div>
              <button className="btn btn-secondary btn-sm" onClick={() => setQuoteModalRfq(null)}>
                <X size={15} />
              </button>
            </div>
            <form onSubmit={handleAddQuotation}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group span-2">
                    <label className="form-label">Vendor DPT</label>
                    <select className="form-select" value={qVendorId} onChange={(e) => setQVendorId(e.target.value)} required>
                      {vendors.map((v) => (
                        <option key={v.id} value={v.id}>{v.vendor_code} — {v.name} ({v.qualification})</option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label className="form-label">Nomor Penawaran Vendor</label>
                    <input className="form-input" value={qNumber} onChange={(e) => setQNumber(e.target.value)} required placeholder="QUO/VND/2026/001" />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Nilai Penawaran DPP (Sebelum PPN)</label>
                    <input type="number" min={1} className="form-input" value={qAmount} onChange={(e) => setQAmount(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Estimasi Pengiriman (Hari)</label>
                    <input type="number" min={1} className="form-input" value={qDeliveryDays} onChange={(e) => setQDeliveryDays(e.target.value)} required />
                  </div>
                  <div className="form-group">
                    <label className="form-label">Skor Evaluasi Teknis (0-100)</label>
                    <input type="number" min={0} max={100} className="form-input" value={qTechScore} onChange={(e) => setQTechScore(e.target.value)} required />
                  </div>
                  <div className="form-group span-2">
                    <label className="form-label">Catatan Evaluasi</label>
                    <textarea className="form-textarea" value={qNotes} onChange={(e) => setQNotes(e.target.value)} />
                  </div>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary" onClick={() => setQuoteModalRfq(null)}>Batal</button>
                <button type="submit" className="btn btn-primary">Simpan Penawaran</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
