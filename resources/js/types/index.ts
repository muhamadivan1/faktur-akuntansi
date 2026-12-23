/** Tipe data yang dikirim controller Laravel ke halaman Vue (lihat app/Support/Present.php). */
export type Role = 'manager' | 'finance';
export type AccountType = 'asset' | 'liability' | 'equity' | 'revenue' | 'expense';
export type InvoiceStatus = 'draft' | 'issued' | 'partial' | 'paid' | 'void';
export type ExpenseStatus = 'submitted' | 'approved' | 'rejected';
export type JournalSource = 'invoice' | 'payment' | 'expense';

export interface Option<T = string> {
    value: T;
    label: string;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    department: string | null;
}

export interface SharedProps {
    app: { name: string };
    auth: { user: AuthUser | null };
    unreadNotifications: number;
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

/** Hasil ->paginate() Laravel (tanpa API Resource). */
export interface Paginated<T> {
    data: T[];
    links: PageLink[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface PageLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Ref {
    id: number;
    name: string;
}

/** Satu baris faktur (Present::invoice). */
export interface InvoiceRow {
    id: number;
    number: string | null;
    customer: Ref;
    issue_date: string;
    due_date: string;
    status: InvoiceStatus;
    status_label: string;
    is_overdue: boolean;
    total: number;
    paid_amount: number;
    outstanding: number;
}

/** Faktur lengkap dengan baris dan rincian total (halaman detail & cetak). */
export interface InvoiceDetail extends InvoiceRow {
    subtotal: number;
    tax_rate: number;
    tax_amount: number;
    notes: string | null;
    items: { id: number; description: string; quantity: number; unit_price: number; line_total: number; account: string }[];
}

/** Satu baris pembayaran masuk (Present::payment). */
export interface PaymentRow {
    id: number;
    number: string;
    date: string;
    customer: Ref;
    account: string;
    amount: number;
    reference: string | null;
    is_void: boolean;
}

/** Satu baris pengeluaran (Present::expense). */
export interface ExpenseRow {
    id: number;
    number: string;
    date: string;
    vendor: string;
    description: string;
    account: string;
    cash_account: string;
    amount: number;
    status: ExpenseStatus;
    status_label: string;
    creator: string;
    reviewer: string | null;
    review_note: string | null;
    can_review: boolean;
}

/** Satu baris jurnal (Present::journal). */
export interface JournalRow {
    id: number;
    number: string;
    date: string;
    description: string;
    source_type: JournalSource | null;
    source_id: number | null;
    is_reversal: boolean;
    total: number;
}

export interface AccountOption {
    id: number;
    code: string;
    name: string;
    type: AccountType;
}

export interface CustomerOption extends Ref {
    payment_terms: number;
}

/** Satu baris di form faktur. */
export interface InvoiceLine {
    account_id: number | null;
    description: string;
    quantity: number | null;
    unit_price: number | null;
}

/** Saldo satu akun di laporan. */
export interface AccountBalance extends AccountOption {
    balance: number;
}

export interface IncomeStatement {
    revenue: AccountBalance[];
    expense: AccountBalance[];
    total_revenue: number;
    total_expense: number;
    net_income: number;
}

export interface BalanceSheet {
    assets: AccountBalance[];
    liabilities: AccountBalance[];
    equity: AccountBalance[];
    retained_earnings: number;
    current_earnings: number;
    total_assets: number;
    total_liabilities: number;
    total_equity: number;
    is_balanced: boolean;
}

export interface TrialBalance {
    rows: (AccountBalance & { debit: number; credit: number })[];
    total_debit: number;
    total_credit: number;
}

/** Umur piutang: belum jatuh tempo, 1-30, 31-60, 61-90, lebih dari 90 hari. */
export interface AgingTotals {
    current: number;
    d30: number;
    d60: number;
    d90: number;
    over90: number;
    total: number;
}
export interface Aging {
    rows: (AgingTotals & { customer_id: number; customer: string })[];
    totals: AgingTotals;
}
