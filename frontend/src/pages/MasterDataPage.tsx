import { useEffect, useState } from 'react';
import { apiRequest, type Budget, type CatalogItem, type ChartOfAccount, formatIDR, statusBadgeClass, type Vendor } from '../api/client';

interface MasterDataPageProps {
  notify: (msg: string, isError?: boolean) => void;
}

export function MasterDataPage({ notify }: MasterDataPageProps) {
  const [subTab, setSubTab] = useState<'budgets' | 'coas' | 'vendors' | 'catalog'>('budgets');
  const [coas, setCoas] = useState<ChartOfAccount[]>([]);
  const [budgets, setBudgets] = useState<Budget[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [catalog, setCatalog] = useState<CatalogItem[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      apiRequest('/master/coas'),
      apiRequest('/master/budgets'),
      apiRequest('/master/vendors'),
      apiRequest('/master/catalog-items'),
    ])
      .then(([cRes, bRes, vRes, catRes]) => {
        setCoas(cRes.data || []);
        setBudgets(bRes.data || []);
        setVendors(vRes.data || []);
        setCatalog(catRes.data || []);
      })
      .catch((err) => notify(err.message, true))
      .finally(() => setLoading(false));
  }, []);

  return (
    <>
      <div>
        <h2 style={{ fontSize: 17, fontWeight: 800 }}>Master Data Pengadaan & Keuangan (COA, RKAP, DPT, Katalog)</h2>
        <p className="muted">Referensi akun GL Oracle, pagu anggaran RKAP, Daftar Penyedia Terseleksi (DPT), dan katalog barang/jasa</p>
      </div>

      <div className="card">
        <div className="tabs-bar" style={{ padding: '0 16px' }}>
          <button className={`tab-btn ${subTab === 'budgets' ? 'active' : ''}`} onClick={() => setSubTab('budgets')}>
            Anggaran / RKAP ({budgets.length})
          </button>
          <button className={`tab-btn ${subTab === 'coas' ? 'active' : ''}`} onClick={() => setSubTab('coas')}>
            Chart of Accounts / COA ({coas.length})
          </button>
          <button className={`tab-btn ${subTab === 'vendors' ? 'active' : ''}`} onClick={() => setSubTab('vendors')}>
            Vendor DPT ({vendors.length})
          </button>
          <button className={`tab-btn ${subTab === 'catalog' ? 'active' : ''}`} onClick={() => setSubTab('catalog')}>
            Katalog Barang & Jasa ({catalog.length})
          </button>
        </div>

        {loading ? (
          <div className="card-body">Memuat master data...</div>
        ) : (
          <div className="table-wrap">
            {subTab === 'budgets' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Kode RKAP & Cost Center</th>
                    <th>Nama Pos Anggaran</th>
                    <th>Akun COA</th>
                    <th className="text-right">Total Pagu</th>
                    <th className="text-right">Committed</th>
                    <th className="text-right">Realized</th>
                    <th className="text-right">Tersedia</th>
                  </tr>
                </thead>
                <tbody>
                  {budgets.map((b) => (
                    <tr key={b.id}>
                      <td>
                        <div className="mono" style={{ fontWeight: 700 }}>{b.budget_code}</div>
                        <div className="muted mono">{b.cost_center} · FY {b.fiscal_year}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{b.name}</div>
                        <div className="muted">{b.department}</div>
                      </td>
                      <td className="mono">{b.coa?.code} ({b.coa?.account_type})</td>
                      <td className="text-right num">{formatIDR(b.total_amount)}</td>
                      <td className="text-right num" style={{ color: '#b45309' }}>{formatIDR(b.committed_amount)}</td>
                      <td className="text-right num" style={{ color: '#065f46' }}>{formatIDR(b.realized_amount)}</td>
                      <td className="text-right num" style={{ fontWeight: 800 }}>{formatIDR(b.available_amount)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {subTab === 'coas' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Kode Akun COA</th>
                    <th>Nama Akun</th>
                    <th>Tipe</th>
                    <th>Kategori</th>
                    <th>Oracle GL Charge Account Combination</th>
                  </tr>
                </thead>
                <tbody>
                  {coas.map((c) => (
                    <tr key={c.id}>
                      <td className="mono" style={{ fontWeight: 700 }}>{c.code}</td>
                      <td style={{ fontWeight: 600 }}>{c.name}</td>
                      <td><span className={statusBadgeClass(c.account_type === 'CAPEX' ? 'INFO' : 'ACTIVE')}>{c.account_type}</span></td>
                      <td className="muted">{c.category}</td>
                      <td className="mono" style={{ color: 'var(--brand-800)' }}>{c.oracle_gl_combination}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {subTab === 'vendors' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Kode DPT & Oracle ID</th>
                    <th>Nama Perusahaan Penyedia</th>
                    <th>NPWP / NIB</th>
                    <th>Kategori & Kualifikasi</th>
                    <th>Rekening Pembayaran</th>
                    <th className="text-right">Rating</th>
                  </tr>
                </thead>
                <tbody>
                  {vendors.map((v) => (
                    <tr key={v.id}>
                      <td>
                        <div className="mono" style={{ fontWeight: 700 }}>{v.vendor_code}</div>
                        <div className="muted mono">{v.oracle_vendor_id}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{v.name}</div>
                        <div className="muted">{v.email} · {v.phone}</div>
                      </td>
                      <td className="mono" style={{ fontSize: 12 }}>
                        <div>{v.npwp}</div>
                        <div className="muted">NIB: {v.nib}</div>
                      </td>
                      <td>
                        <span className="badge badge-info">{v.category}</span>{' '}
                        <span className="badge badge-neutral">{v.qualification}</span>
                      </td>
                      <td className="muted">
                        <div>{v.bank_name}</div>
                        <div className="mono">{v.bank_account_number}</div>
                      </td>
                      <td className="text-right mono" style={{ fontWeight: 700 }}>★ {v.rating}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {subTab === 'catalog' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>SKU</th>
                    <th>Tipe</th>
                    <th>Nama Item & Spesifikasi</th>
                    <th>Default COA</th>
                    <th className="text-right">Harga Acuan HPS</th>
                  </tr>
                </thead>
                <tbody>
                  {catalog.map((it) => (
                    <tr key={it.id}>
                      <td className="mono" style={{ fontWeight: 700 }}>{it.sku}</td>
                      <td><span className="badge badge-neutral">{it.item_type}</span></td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{it.name}</div>
                        <div className="muted">{it.specification}</div>
                      </td>
                      <td className="mono">{it.default_coa?.code || '-'}</td>
                      <td className="text-right num" style={{ fontWeight: 700 }}>
                        {formatIDR(it.reference_price)} / {it.unit}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}
      </div>
    </>
  );
}
