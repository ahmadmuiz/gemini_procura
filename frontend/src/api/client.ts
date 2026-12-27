export interface User {
  id: number;
  nip: string;
  name: string;
  email: string;
  role: 'admin' | 'requester' | 'procurement' | 'approver' | 'warehouse' | 'finance' | 'auditor';
  department: string;
  job_title: string;
  approval_limit: number;
  last_login_at?: string | null;
  password_changed_at?: string | null;
}

export interface ChartOfAccount {
  id: number;
  code: string;
  name: string;
  account_type: 'OPEX' | 'CAPEX';
  category: string;
  oracle_gl_combination: string;
  is_active: boolean;
}

export interface Budget {
  id: number;
  budget_code: string;
  fiscal_year: number;
  name: string;
  department: string;
  cost_center: string;
  coa_id: number;
  coa?: ChartOfAccount;
  total_amount: number;
  committed_amount: number;
  realized_amount: number;
  available_amount: number;
  utilization_percent: number;
  status: string;
}

export interface Vendor {
  id: number;
  vendor_code: string;
  name: string;
  npwp?: string;
  nib?: string;
  category: 'GOODS' | 'SERVICE' | 'BOTH';
  qualification: 'BESAR' | 'MENENGAH' | 'KECIL';
  email: string;
  phone?: string;
  address?: string;
  bank_name?: string;
  bank_account_number?: string;
  oracle_vendor_id?: string;
  rating: number;
  is_active: boolean;
}

export interface CatalogItem {
  id: number;
  sku: string;
  name: string;
  item_type: 'GOODS' | 'SERVICE';
  category: string;
  unit: string;
  reference_price: number;
  default_coa_id?: number;
  default_coa?: ChartOfAccount;
  specification?: string;
}

export interface ApiError extends Error {
  status?: number;
  code?: string;
  errors?: Record<string, string[]>;
}

const TOKEN_STORAGE_KEY = 'bumn_eproc_token';

export function getStoredToken(): string | null {
  return sessionStorage.getItem(TOKEN_STORAGE_KEY);
}

export function setStoredToken(token: string | null): void {
  if (token) {
    sessionStorage.setItem(TOKEN_STORAGE_KEY, token);
  } else {
    sessionStorage.removeItem(TOKEN_STORAGE_KEY);
  }
}

export async function apiRequest<T = any>(
  path: string,
  options: RequestInit = {}
): Promise<T> {
  const token = getStoredToken();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    ...(options.headers as Record<string, string> | undefined),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(`/api/v1${path}`, {
    ...options,
    headers,
  });

  const payload = await response.json().catch(() => ({}));

  if (!response.ok) {
    const err: ApiError = new Error(
      payload?.message ||
        (payload?.errors
          ? Object.values(payload.errors).flat().join(' ')
          : `Request failed (${response.status})`)
    );
    err.status = response.status;
    err.code = payload?.code;
    err.errors = payload?.errors;
    throw err;
  }

  return payload as T;
}

export function formatIDR(amount: number | string | null | undefined): string {
  const num = Number(amount ?? 0);
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number.isFinite(num) ? num : 0);
}

export function formatDate(dateStr?: string | null): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(d);
}

export function statusBadgeClass(status?: string): string {
  const s = (status || '').toUpperCase();
  if (
    ['PAID', 'INSPECTION_PASSED', 'MATCHED', 'APPROVED', 'ORACLE_APPROVED', 'APPROVED_IN_ORACLE', 'WINNER', 'CLOSED', 'FULLY_RECEIVED', 'ACTIVE', 'POSTED_TO_ORACLE_AP'].includes(s)
  ) {
    return 'badge badge-success';
  }
  if (
    ['SUBMITTED', 'EVALUATION', 'PENDING_INSPECTION', 'PARTIALLY_RECEIVED', 'PARTIALLY_ACCEPTED', 'OPEN', 'VERIFIED', 'WARNING'].includes(s)
  ) {
    return 'badge badge-warning';
  }
  if (
    ['REJECTED', 'CANCELLED', 'VARIANCE_DETECTED', 'FAILED', 'HIGH', 'CRITICAL', 'DAMAGED', 'NON_COMPLIANT'].includes(s)
  ) {
    return 'badge badge-danger';
  }
  if (['PUBLISHED', 'AWARDED', 'CONVERTED_TO_FPBJ', 'PR_CREATED', 'PO_CREATED', 'ISSUED', 'SYNCED', 'INFO'].includes(s)) {
    return 'badge badge-info';
  }
  return 'badge badge-neutral';
}
