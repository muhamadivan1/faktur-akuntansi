/**
 * "Tabel" in-memory mode demo, mengikuti skema MySQL (lihat migrasi).
 * Waktu disimpan sebagai epoch ms, tanggal tanpa jam sebagai "YYYY-MM-DD", uang sebagai rupiah utuh.
 */
import type { AccountType, ExpenseStatus, InvoiceStatus, JournalSource, Role } from '@/types';

export interface UserRow {
    id: number;
    name: string;
    email: string;
    password: string;
    role: Role;
    department: string | null;
    phone: string | null;
    is_active: boolean;
}
export interface AccountRow {
    id: number;
    code: string;
    name: string;
    type: AccountType;
    is_cash: boolean;
    is_active: boolean;
    system_key: string | null;
}
export interface CustomerRow {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    tax_number: string | null;
    payment_terms: number;
    is_active: boolean;
}
export interface InvoiceRowDb {
    id: number;
    number: string | null;
    customer_id: number;
    status: InvoiceStatus;
    issue_date: string;
    due_date: string;
    subtotal: number;
    tax_rate: number;
    tax_amount: number;
    total: number;
    paid_amount: number;
    notes: string | null;
    issued_at: number | null;
    voided_at: number | null;
    void_reason: string | null;
    created_by: number;
}
export interface InvoiceItemRow {
    id: number;
    invoice_id: number;
    account_id: number;
    description: string;
    quantity: number;
    unit_price: number;
    line_total: number;
}
export interface PaymentRowDb {
    id: number;
    number: string;
    customer_id: number;
    account_id: number;
    date: string;
    amount: number;
    reference: string | null;
    voided_at: number | null;
    void_reason: string | null;
    created_by: number;
    created_at: number;
}
export interface AllocationRow {
    id: number;
    payment_id: number;
    invoice_id: number;
    amount: number;
}
export interface ExpenseRowDb {
    id: number;
    number: string;
    date: string;
    vendor: string;
    description: string;
    account_id: number;
    cash_account_id: number;
    amount: number;
    status: ExpenseStatus;
    created_by: number;
    reviewed_by: number | null;
    review_note: string | null;
}
export interface JournalRowDb {
    id: number;
    number: string;
    date: string;
    description: string;
    source_type: JournalSource | null;
    source_id: number | null;
    reversal_of_id: number | null;
    created_by: number;
    created_at: number;
}
export interface LineRow {
    id: number;
    journal_entry_id: number;
    account_id: number;
    debit: number;
    credit: number;
    memo: string | null;
}
export interface PeriodRowDb {
    period: string;
    closed_at: number | null;
    closed_by: number | null;
}
export interface NotificationRow {
    id: string;
    user_id: number;
    data: { kind: string; title: string; message: string; route: string; params: Record<string, string | number> };
    read_at: number | null;
    created_at: number;
}

export interface DemoDb {
    config: {
        tax_rate: number;
        default_terms: number;
        max_lines: number;
        company: { name: string; address: string; contact: string; bank: string };
    };
    users: UserRow[];
    accounts: AccountRow[];
    customers: CustomerRow[];
    invoices: InvoiceRowDb[];
    invoice_items: InvoiceItemRow[];
    payments: PaymentRowDb[];
    allocations: AllocationRow[];
    expenses: ExpenseRowDb[];
    journals: JournalRowDb[];
    lines: LineRow[];
    periods: PeriodRowDb[];
    notifications: NotificationRow[];
    seq: number;
    sessionUserId: number | null;
}
