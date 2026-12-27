import { useEffect, useMemo, useState } from 'react';
import { Search } from 'lucide-react';
import { apiRequest, type Budget, type CatalogItem, type ChartOfAccount, formatIDR, statusBadgeClass, type Vendor } from '../api/client';

interface MasterDataPageProps {
  notify: (msg: string, isError?: boolean) => void;
}

export function MasterDataPage({ notify }: MasterDataPageProps) {
  const [subTab, setSubTab] = useState<'catalog' | 'budgets' | 'coas' | 'vendors'>('catalog');
  const [coas, setCoas] = useState<ChartOfAccount[]>([]);
  const [budgets, setBudgets] = useState<Budget[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [catalog, setCatalog] = useState<CatalogItem[]>([]);
  const [loading, setLoading] = useState(true);

  // Search & Filter Controls
  const [searchQuery, setSearchQuery] = useState('');
  const [itemTypeFilter, setItemTypeFilter] = useState<'ALL' | 'GOODS' | 'SERVICE'>('ALL');
  const [categoryFilter, setCategoryFilter] = useState('ALL');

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

  const categories = useMemo(
    () => ['ALL', ...Array.from(new Set(catalog.map((c) => c.category))).sort()],
    [catalog]
  );

  const q = searchQuery.trim().toLowerCase();

  const filteredCatalog = useMemo(() => {
    return catalog.filter((it) => {
      if (itemTypeFilter !== 'ALL' && it.item_type !== itemTypeFilter) return false;
      if (categoryFilter !== 'ALL' && it.category !== categoryFilter) return false;
      if (!q) return true;
      return (
        it.sku.toLowerCase().includes(q) ||
        it.name.toLowerCase().includes(q) ||
        it.category.toLowerCase().includes(q) ||
        it.unit.toLowerCase().includes(q) ||
        (it.specification || '').toLowerCase().includes(q) ||
        (it.default_coa?.code || '').toLowerCase().includes(q)
      );
    });
  }, [catalog, itemTypeFilter, categoryFilter, q]);

  const filteredBudgets = useMemo(
    () =>
      budgets.filter(
        (b) =>
          !q ||
          b.budget_code.toLowerCase().includes(q) ||
          b.name.toLowerCase().includes(q) ||
          b.department.toLowerCase().includes(q) ||
          b.cost_center.toLowerCase().includes(q) ||
          (b.coa?.code || '').toLowerCase().includes(q)
      ),
    [budgets, q]
  );

  const filteredCoas = useMemo(
    () =>
      coas.filter(
        (c) =>
          !q ||
          c.code.toLowerCase().includes(q) ||
          c.name.toLowerCase().includes(q) ||
          c.oracle_gl_combination.toLowerCase().includes(q) ||
          c.account_type.toLowerCase().includes(q)
      ),
    [coas, q]
  );

  const filteredVendors = useMemo(
    () =>
      vendors.filter(
        (v) =>
          !q ||
          v.vendor_code.toLowerCase().includes(q) ||
          v.name.toLowerCase().includes(q) ||
          (v.npwp || '').toLowerCase().includes(q) ||
          v.category.toLowerCase().includes(q)
      ),
    [vendors, q]
  );

  const goodsCount = catalog.filter((c) => c.item_type === 'GOODS').length;
  const servicesCount = catalog.filter((c) => c.item_type === 'SERVICE').length;

  return (
    <>
      <div>
        <h2 style={{ fontSize: 17, fontWeight: 800 }}>Master Data Pengadaan & Keuangan (COA, RKAP, DPT, 100+ Katalog)</h2>
        <p className="muted">
          Referensi {catalog.length} item barang & jasa ({goodsCount} Barang, {servicesCount} Jasa), {coas.length} akun COA Oracle GL,{' '}
          {budgets.length} pos anggaran kegiatan RKAP, dan {vendors.length} vendor DPT
        </p>
      </div>

      <div className="card">
        <div className="tabs-bar" style={{ padding: '0 16px' }}>
          <button className={`tab-btn ${subTab === 'catalog' ? 'active' : ''}`} onClick={() => setSubTab('catalog')}>
            Katalog Barang & Jasa ({catalog.length})
          </button>
          <button className={`tab-btn ${subTab === 'budgets' ? 'active' : ''}`} onClick={() => setSubTab('budgets')}>
            Akun Kegiatan / RKAP ({budgets.length})
          </button>
          <button className={`tab-btn ${subTab === 'coas' ? 'active' : ''}`} onClick={() => setSubTab('coas')}>
            Chart of Accounts / COA ({coas.length})
          </button>
          <button className={`tab-btn ${subTab === 'vendors' ? 'active' : ''}`} onClick={() => setSubTab('vendors')}>
            Vendor DPT ({vendors.length})
          </button>
        </div>

        {/* Search & Filter Toolbar */}
        <div className="card-header" style={{ background: 'var(--surface-subtle)' }}>
          <div className="flex-row" style={{ flex: 1, minWidth: 240 }}>
            <div style={{ position: 'relative', flex: 1, maxWidth: 380 }}>
              <Search size={15} style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)', color: '#64748b' }} />
              <input
                className="form-input"
                style={{ paddingLeft: 34 }}
                placeholder="Cari SKU, nama barang/jasa, COA, kode RKAP, vendor..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
            </div>

            {subTab === 'catalog' && (
              <>
                <select
                  className="form-select"
                  style={{ width: 'auto', minWidth: 150 }}
                  value={itemTypeFilter}
                  onChange={(e) => setItemTypeFilter(e.target.value as any)}
                >
                  <option value="ALL">Semua Tipe ({catalog.length})</option>
                  <option value="GOODS">Master Barang ({goodsCount})</option>
                  <option value="SERVICE">Master Jasa ({servicesCount})</option>
                </select>

                <select
                  className="form-select"
                  style={{ width: 'auto', minWidth: 190 }}
                  value={categoryFilter}
                  onChange={(e) => setCategoryFilter(e.target.value)}
                >
                  {categories.map((cat) => (
                    <option key={cat} value={cat}>
                      {cat === 'ALL' ? 'Semua Kategori' : cat}
                    </option>
                  ))}
                </select>
              </>
            )}
          </div>
          <div className="muted mono">
            {subTab === 'catalog' && `Menampilkan ${filteredCatalog.length} dari ${catalog.length} item`}
            {subTab === 'budgets' && `Menampilkan ${filteredBudgets.length} pos anggaran`}
            {subTab === 'coas' && `Menampilkan ${filteredCoas.length} akun COA`}
            {subTab === 'vendors' && `Menampilkan ${filteredVendors.length} vendor DPT`}
          </div>
        </div>

        {loading ? (
          <div className="card-body">Memuat master data...</div>
        ) : (
          <div className="table-wrap">
            {subTab === 'catalog' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>SKU</th>
                    <th>Tipe & Kategori</th>
                    <th>Nama Barang / Jasa & Spesifikasi</th>
                    <th>Satuan</th>
                    <th>Default COA</th>
                    <th className="text-right">Harga Acuan HPS</th>
                  </tr>
                </thead>
                <tbody>
                  {filteredCatalog.map((it) => (
                    <tr key={it.id}>
                      <td className="mono" style={{ fontWeight: 700, whiteSpace: 'nowrap' }}>{it.sku}</td>
                      <td>
                        <span className={statusBadgeClass(it.item_type === 'GOODS' ? 'INFO' : 'ACTIVE')}>
                          {it.item_type === 'GOODS' ? 'BARANG' : 'JASA'}
                        </span>
                        <div className="muted" style={{ marginTop: 3 }}>{it.category}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{it.name}</div>
                        <div className="muted">{it.specification}</div>
                      </td>
                      <td className="mono">{it.unit}</td>
                      <td className="mono">{it.default_coa?.code || '-'}</td>
                      <td className="text-right num" style={{ fontWeight: 700, whiteSpace: 'nowrap' }}>
                        {formatIDR(it.reference_price)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {subTab === 'budgets' && (
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Kode RKAP & Cost Center</th>
                    <th>Nama Akun Kegiatan / Pos Anggaran</th>
                    <th>Akun COA</th>
                    <th className="text-right">Total Pagu</th>
                    <th className="text-right">Committed</th>
                    <th className="text-right">Realized</th>
                    <th className="text-right">Tersedia</th>
                  </tr>
                </thead>
                <tbody>
                  {filteredBudgets.map((b) => (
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
                  {filteredCoas.map((c) => (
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
                  {filteredVendors.map((v) => (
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
          </div>
        )}
      </div>
    </>
  );
}
