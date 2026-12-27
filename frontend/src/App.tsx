import { useState } from 'react';
import {
  Database,
  FileCheck2,
  FileSignature,
  FileSpreadsheet,
  LayoutDashboard,
  Layers,
  LogOut,
  Menu,
  PackageCheck,
  Receipt,
  ShieldCheck,
  X,
} from 'lucide-react';
import { AuthProvider, useAuth } from './context/AuthContext';
import { LoginPage } from './pages/LoginPage';
import { DashboardPage } from './pages/DashboardPage';
import { RfqPage } from './pages/RfqPage';
import { FpbjPage } from './pages/FpbjPage';
import { PurchaseRequisitionPage } from './pages/PurchaseRequisitionPage';
import { PurchaseOrderPage } from './pages/PurchaseOrderPage';
import { ReceivingPage } from './pages/ReceivingPage';
import { InvoicePage } from './pages/InvoicePage';
import { MasterDataPage } from './pages/MasterDataPage';
import { AuditSecurityPage } from './pages/AuditSecurityPage';

interface ToastItem {
  id: number;
  message: string;
  isError?: boolean;
}

const NAV_WORKFLOW = [
  { id: 'dashboard', label: 'Executive Overview', icon: LayoutDashboard },
  { id: 'rfq', label: 'RFQ & Estimasi HPS', icon: FileSpreadsheet, step: '01' },
  { id: 'fpbj', label: 'FPBJ (COA & RKAP)', icon: FileCheck2, step: '02' },
  { id: 'pr', label: 'Purchase Requisition', icon: Database, step: '03' },
  { id: 'po', label: 'PO & Kontrak / SPK', icon: FileSignature, step: '04' },
  { id: 'receiving', label: 'Receiving & Check BAST', icon: PackageCheck, step: '05' },
  { id: 'invoice', label: 'Invoice & 3-Way Match', icon: Receipt, step: '06' },
];

const NAV_GOVERNANCE = [
  { id: 'master', label: 'Master COA, RKAP & DPT', icon: Layers },
  { id: 'audit', label: 'Keamanan & Audit Trail', icon: ShieldCheck },
];

const PAGE_HEADERS: Record<string, { title: string; subtitle: string }> = {
  dashboard: {
    title: 'Dashboard Eksekutif Pengadaan BUMN',
    subtitle: 'Ringkasan alur Procure-to-Pay, pagu RKAP, integrasi Oracle ERP & keamanan audit',
  },
  rfq: {
    title: 'Request for Quotation (RFQ) & Estimasi HPS',
    subtitle: 'Penyusunan Harga Perkiraan Sendiri dan evaluasi penawaran vendor DPT',
  },
  fpbj: {
    title: 'Formulir Permintaan Barang & Jasa (FPBJ)',
    subtitle: 'Validasi Akun COA, kontrol anggaran RKAP, dan approval menuju Oracle PR',
  },
  pr: {
    title: 'Purchase Requisition — Oracle ERP Gateway',
    subtitle: 'Pelacakan PR sisi Oracle ERP, GL Charge Account, dan status encumbrance',
  },
  po: {
    title: 'Purchase Order (PO) & Kontrak / SPK',
    subtitle: 'Penerbitan PO resmi, nomor kontrak, term of payment, dan SLA vendor',
  },
  receiving: {
    title: 'Receiving (Barang & Jasa) & Check Terima Barang',
    subtitle: 'Pencatatan GRN/BAPP dan verifikasi inspeksi PPHP untuk penerbitan BAST',
  },
  invoice: {
    title: 'Invoice & Automated 3-Way Matching',
    subtitle: 'Pencocokan PO vs BAST vs Invoice, PPN/PPh, realisasi RKAP & Oracle AP',
  },
  master: {
    title: 'Master Data Keuangan & Pengadaan',
    subtitle: 'Chart of Accounts (COA), RKAP Budget, Daftar Penyedia Terseleksi & Katalog',
  },
  audit: {
    title: 'Postur Keamanan ISO 27001 / OWASP & Audit Trail',
    subtitle: 'Rantai hash SHA-256 anti-tamper dan pengelolaan kredensial aman',
  },
};

function AuthenticatedShell() {
  const { user, logout } = useAuth();
  const [activeTab, setActiveTab] = useState('dashboard');
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [toasts, setToasts] = useState<ToastItem[]>([]);

  // Cross-step handoff state
  const [prefillRfq, setPrefillRfq] = useState<any | null>(null);
  const [prefillPr, setPrefillPr] = useState<any | null>(null);
  const [prefillPo, setPrefillPo] = useState<any | null>(null);
  const [prefillReceipt, setPrefillReceipt] = useState<any | null>(null);

  const notify = (message: string, isError = false) => {
    const id = Date.now() + Math.random();
    setToasts((prev) => [...prev, { id, message, isError }]);
    setTimeout(() => {
      setToasts((prev) => prev.filter((t) => t.id !== id));
    }, 5200);
  };

  const navigateTo = (tab: string) => {
    setActiveTab(tab);
    setMobileMenuOpen(false);
  };

  const header = PAGE_HEADERS[activeTab] || PAGE_HEADERS.dashboard;
  const initials = (user?.name || 'U')
    .split(' ')
    .slice(0, 2)
    .map((w) => w[0])
    .join('')
    .toUpperCase();

  return (
    <div className="app-shell">
      <div
        className={`sidebar-backdrop ${mobileMenuOpen ? 'open' : ''}`}
        onClick={() => setMobileMenuOpen(false)}
      />

      <aside className={`sidebar ${mobileMenuOpen ? 'open' : ''}`} aria-label="Main navigation">
        <div className="sidebar-brand">
          <div className="brand-mark">PB</div>
          <div>
            <div className="brand-title">PROCURA BUMN</div>
            <span className="brand-sub">e-Procurement & Oracle ERP</span>
          </div>
        </div>

        <nav className="sidebar-nav">
          <div className="nav-section-label">Procure-to-Pay Workflow</div>
          {NAV_WORKFLOW.map((item) => {
            const Icon = item.icon;
            return (
              <button
                key={item.id}
                type="button"
                id={`nav-${item.id}`}
                className={`nav-item ${activeTab === item.id ? 'active' : ''}`}
                onClick={() => navigateTo(item.id)}
              >
                <Icon size={17} />
                <span>{item.label}</span>
                {item.step && <span className="nav-step-num">{item.step}</span>}
              </button>
            );
          })}

          <div className="nav-section-label">Governance & Master</div>
          {NAV_GOVERNANCE.map((item) => {
            const Icon = item.icon;
            return (
              <button
                key={item.id}
                type="button"
                id={`nav-${item.id}`}
                className={`nav-item ${activeTab === item.id ? 'active' : ''}`}
                onClick={() => navigateTo(item.id)}
              >
                <Icon size={17} />
                <span>{item.label}</span>
              </button>
            );
          })}
        </nav>

        <div className="sidebar-footer">
          <div className="user-pill">
            <div className="user-avatar">{initials}</div>
            <div className="user-meta">
              <div className="user-name">{user?.name}</div>
              <div className="user-role-tag">{user?.role} · {user?.nip}</div>
            </div>
          </div>
          <button type="button" className="btn btn-secondary btn-sm btn-full" onClick={logout}>
            <LogOut size={14} /> Keluar (Cabut Token)
          </button>
        </div>
      </aside>

      <div className="main-area">
        <header className="topbar">
          <div className="topbar-left">
            <button
              type="button"
              className="menu-toggle"
              aria-label="Toggle navigation menu"
              onClick={() => setMobileMenuOpen((v) => !v)}
            >
              {mobileMenuOpen ? <X size={19} /> : <Menu size={19} />}
            </button>
            <div className="page-title-block">
              <h1>{header.title}</h1>
              <p>{header.subtitle}</p>
            </div>
          </div>

          <div className="topbar-right">
            <span className="security-chip">
              <ShieldCheck size={14} /> ISO 27001 · OWASP ASVS
            </span>
          </div>
        </header>

        <main className="content-container">
          {activeTab === 'dashboard' && <DashboardPage onNavigate={navigateTo} />}
          {activeTab === 'rfq' && (
            <RfqPage
              notify={notify}
              onConvertToFpbj={(rfq) => {
                setPrefillRfq(rfq);
                navigateTo('fpbj');
              }}
            />
          )}
          {activeTab === 'fpbj' && (
            <FpbjPage
              notify={notify}
              prefillRfq={prefillRfq}
              clearPrefillRfq={() => setPrefillRfq(null)}
              onNavigate={navigateTo}
            />
          )}
          {activeTab === 'pr' && (
            <PurchaseRequisitionPage
              notify={notify}
              onCreatePoFromPr={(pr) => {
                setPrefillPr(pr);
                navigateTo('po');
              }}
            />
          )}
          {activeTab === 'po' && (
            <PurchaseOrderPage
              notify={notify}
              prefillPr={prefillPr}
              clearPrefillPr={() => setPrefillPr(null)}
              onReceiveFromPo={(po) => {
                setPrefillPo(po);
                navigateTo('receiving');
              }}
            />
          )}
          {activeTab === 'receiving' && (
            <ReceivingPage
              notify={notify}
              prefillPo={prefillPo}
              clearPrefillPo={() => setPrefillPo(null)}
              onCreateInvoiceFromReceipt={(gr) => {
                setPrefillReceipt(gr);
                navigateTo('invoice');
              }}
            />
          )}
          {activeTab === 'invoice' && (
            <InvoicePage
              notify={notify}
              prefillReceipt={prefillReceipt}
              clearPrefillReceipt={() => setPrefillReceipt(null)}
            />
          )}
          {activeTab === 'master' && <MasterDataPage notify={notify} />}
          {activeTab === 'audit' && <AuditSecurityPage notify={notify} />}
        </main>
      </div>

      <div className="toast-container" aria-live="polite">
        {toasts.map((t) => (
          <div key={t.id} className={`toast ${t.isError ? 'error' : ''}`}>
            <span>{t.message}</span>
            <button
              type="button"
              onClick={() => setToasts((prev) => prev.filter((x) => x.id !== t.id))}
              style={{ background: 'none', border: 'none', color: '#fff', cursor: 'pointer' }}
            >
              <X size={14} />
            </button>
          </div>
        ))}
      </div>
    </div>
  );
}

function AppContent() {
  const { user, loading } = useAuth();
  if (loading) {
    return (
      <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: '#0c2d48', fontWeight: 700 }}>
        Memverifikasi sesi PROCURA BUMN...
      </div>
    );
  }
  return user ? <AuthenticatedShell /> : <LoginPage />;
}

export default function App() {
  return (
    <AuthProvider>
      <AppContent />
    </AuthProvider>
  );
}
