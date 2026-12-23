/**
 * Aturan pembukuan versi TypeScript untuk MODE DEMO.
 * Setiap metode di sini adalah salinan dari service Laravel (app/Services):
 *   LedgerService, InvoiceService, PaymentService, ExpenseService, PeriodService, FinancialReports.
 * Jika aturan di PHP berubah, ubah juga di sini (dan tes di __tests__/demo-domain.test.ts).
 */
import { addDays } from '@/lib/format';
import { invoiceTotals } from '@/lib/invoice';
import type { AccountType, ExpenseStatus, InvoiceStatus, JournalSource, Role } from '@/types';
import type { AccountRow, DemoDb, ExpenseRowDb, InvoiceRowDb, JournalRowDb, PaymentRowDb, UserRow } from './types';

/** Error validasi (setara ValidationException::withMessages). */
export class DomainError extends Error {
    constructor(
        public field: string,
        message: string,
    ) {
        super(message);
    }
}

export const ROLE_LABEL: Record<Role, string> = { manager: 'Manajer Keuangan', finance: 'Staf Keuangan' };
export const ACCOUNT_LABEL: Record<AccountType, string> = {
    asset: 'Aset',
    liability: 'Liabilitas',
    equity: 'Ekuitas',
    revenue: 'Pendapatan',
    expense: 'Beban',
};
export const INVOICE_LABEL: Record<InvoiceStatus, string> = { draft: 'Draf', issued: 'Terbit', partial: 'Dibayar Sebagian', paid: 'Lunas', void: 'Batal' };
export const EXPENSE_LABEL: Record<ExpenseStatus, string> = { submitted: 'Menunggu Persetujuan', approved: 'Disetujui', rejected: 'Ditolak' };

/** Tanggal "YYYY-MM-DD" di WIB untuk saat ini atau epoch ms. */
export const todayWib = (now = Date.now()) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date(now));
export const shiftMonth = (period: string, months: number) => {
    const d = new Date(Date.UTC(Number(period.slice(0, 4)), Number(period.slice(5, 7)) - 1 + months, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
};
const daysBetween = (from: string, to: string) => Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000);
const rp = (n: number) => `Rp ${n.toLocaleString('id-ID')}`;
const sum = <T>(rows: T[], pick: (r: T) => number) => rows.reduce((s, r) => s + pick(r), 0);

/** Aset & beban bertambah di debit; liabilitas, ekuitas, pendapatan bertambah di kredit. */
export const isDebitNormal = (t: AccountType) => t === 'asset' || t === 'expense';
export const balanceOf = (t: AccountType, debit: number, credit: number) => (isDebitNormal(t) ? debit - credit : credit - debit);

export const agingBucket = (daysLate: number) =>
    daysLate <= 0 ? 'current' : daysLate <= 30 ? 'd30' : daysLate <= 60 ? 'd60' : daysLate <= 90 ? 'd90' : 'over90';

export interface JournalInput {
    account_id: number;
    debit?: number | null;
    credit?: number | null;
    memo?: string | null;
}
export interface InvoiceInput {
    customer_id: number;
    issue_date: string;
    due_date: string;
    with_tax: boolean;
    notes: string | null;
    items: { account_id: number; description: string; quantity: number; unit_price: number }[];
}

export class Books {
    constructor(public db: DemoDb) {}

    private id() {
        return this.db.seq++;
    }

    /** Semua perubahan atau tidak sama sekali (setara DB::transaction). */
    transaction<T>(fn: () => T): T {
        const backup = JSON.stringify(this.db);
        try {
            return fn();
        } catch (e) {
            Object.assign(this.db, JSON.parse(backup));
            throw e;
        }
    }

    // ------------------------------------------------------------ lookup
    user(id: number) {
        return this.db.users.find((u) => u.id === id)!;
    }
    customer(id: number) {
        return this.db.customers.find((c) => c.id === id)!;
    }
    account(id: number) {
        return this.db.accounts.find((a) => a.id === id)!;
    }
    system(key: string) {
        return this.db.accounts.find((a) => a.system_key === key)!;
    }
    linesOf(journalId: number) {
        return this.db.lines.filter((l) => l.journal_entry_id === journalId);
    }
    journalsOf(type: JournalSource, id: number) {
        return this.db.journals.filter((j) => j.source_type === type && j.source_id === id).sort((a, b) => a.id - b.id);
    }
    isOutstanding(i: InvoiceRowDb) {
        return i.status === 'issued' || i.status === 'partial';
    }
    outstanding(i: InvoiceRowDb) {
        return this.isOutstanding(i) ? i.total - i.paid_amount : 0;
    }
    isOverdue(i: InvoiceRowDb) {
        return this.isOutstanding(i) && i.due_date < todayWib();
    }

    /** INV-202612-0007: berurutan per bulan dokumen (DocumentNumber::next). */
    nextNumber(prefix: string, existing: { number: string | null }[], date: string) {
        const base = `${prefix}-${date.slice(0, 7).replace('-', '')}-`;
        const last = Math.max(0, ...existing.filter((d) => d.number?.startsWith(base)).map((d) => Number(d.number!.slice(base.length))));
        return base + String(last + 1).padStart(4, '0');
    }

    notify(userIds: number[], kind: string, title: string, message: string, params: Record<string, string | number> = {}) {
        for (const user_id of userIds) {
            if (!this.user(user_id)?.is_active) continue;
            this.db.notifications.push({
                id: `n${this.id()}`,
                user_id,
                data: { kind, title, message, route: 'expenses.index', params },
                read_at: null,
                created_at: Date.now(),
            });
        }
    }

    // ============================================================ LedgerService
    post(
        date: string,
        description: string,
        input: JournalInput[],
        by: UserRow,
        source: { type: JournalSource; id: number } | null = null,
        reversalOf: number | null = null,
    ) {
        const lines = input.map((l) => ({ account_id: l.account_id, debit: l.debit || 0, credit: l.credit || 0, memo: l.memo ?? null }));
        if (lines.some((l) => l.debit < 0 || l.credit < 0 || (l.debit === 0) === (l.credit === 0)))
            throw new DomainError('lines', 'Setiap baris harus berisi debit ATAU kredit, tidak keduanya dan tidak kosong.');
        if (lines.length < 2) throw new DomainError('lines', 'Jurnal minimal berisi dua baris.');
        const [debit, credit] = [sum(lines, (l) => l.debit), sum(lines, (l) => l.credit)];
        if (debit !== credit) throw new DomainError('lines', `Jurnal tidak seimbang: debit ${rp(debit)}, kredit ${rp(credit)}.`);
        this.ensurePeriodOpen(date);

        const entry: JournalRowDb = {
            id: this.id(),
            number: this.nextNumber('JRN', this.db.journals, date),
            date,
            description,
            source_type: source?.type ?? null,
            source_id: source?.id ?? null,
            reversal_of_id: reversalOf,
            created_by: by.id,
            created_at: Date.now(),
        };
        this.db.journals.push(entry);
        for (const l of lines) this.db.lines.push({ id: this.id(), journal_entry_id: entry.id, ...l });
        return entry;
    }

    reverse(entry: JournalRowDb, reason: string, by: UserRow) {
        if (entry.reversal_of_id) throw new DomainError('reason', 'Jurnal pembalik tidak bisa dibalik lagi. Buat jurnal baru.');
        if (this.db.journals.some((j) => j.reversal_of_id === entry.id)) throw new DomainError('reason', `Jurnal ${entry.number} sudah pernah dibalik.`);
        const lines = this.linesOf(entry.id).map((l) => ({ account_id: l.account_id, debit: l.credit, credit: l.debit, memo: l.memo }));
        const source = entry.source_type ? { type: entry.source_type, id: entry.source_id! } : null;
        return this.post(todayWib(), `Pembalik ${entry.number}: ${reason}`, lines, by, source, entry.id);
    }

    postManual(date: string, description: string, lines: JournalInput[], by: UserRow) {
        const receivable = this.system('receivable').id;
        const i = lines.findIndex((l) => l.account_id === receivable);
        if (i >= 0) throw new DomainError(`lines.${i}.account_id`, 'Akun piutang hanya boleh diisi lewat faktur dan pembayaran.');
        return this.post(date, description, lines, by);
    }

    ensurePeriodOpen(date: string) {
        const period = date.slice(0, 7);
        let row = this.db.periods.find((p) => p.period === period);
        if (!row) this.db.periods.push((row = { period, closed_at: null, closed_by: null }));
        if (row.closed_at) throw new DomainError('date', `Buku bulan ${period} sudah ditutup. Pakai tanggal di bulan yang masih terbuka.`);
    }

    // ============================================================ InvoiceService
    saveInvoice(invoice: InvoiceRowDb | null, data: InvoiceInput, by: UserRow): InvoiceRowDb {
        if (invoice && invoice.status !== 'draft') throw new DomainError('status', 'Faktur yang sudah terbit tidak bisa diubah.');
        const rate = data.with_tax ? invoice?.tax_rate || this.db.config.tax_rate : 0;
        const fields = {
            customer_id: data.customer_id,
            issue_date: data.issue_date,
            due_date: data.due_date,
            tax_rate: rate,
            notes: data.notes,
            ...invoiceTotals(data.items, rate),
        };
        if (invoice) {
            Object.assign(invoice, fields);
            this.db.invoice_items = this.db.invoice_items.filter((i) => i.invoice_id !== invoice!.id);
        } else {
            invoice = {
                id: this.id(),
                number: null,
                status: 'draft',
                paid_amount: 0,
                issued_at: null,
                voided_at: null,
                void_reason: null,
                created_by: by.id,
                ...fields,
            };
            this.db.invoices.push(invoice);
        }
        for (const i of data.items) this.db.invoice_items.push({ id: this.id(), invoice_id: invoice.id, ...i, line_total: i.quantity * i.unit_price });
        return invoice;
    }

    issueInvoice(invoice: InvoiceRowDb, by: UserRow) {
        if (invoice.status !== 'draft') throw new DomainError('status', 'Faktur ini sudah terbit.');
        if (invoice.total <= 0) throw new DomainError('items', 'Total faktur harus lebih dari nol.');
        Object.assign(invoice, { number: this.nextNumber('INV', this.db.invoices, invoice.issue_date), status: 'issued', issued_at: Date.now() });

        const perAccount = new Map<number, number>();
        for (const i of this.db.invoice_items.filter((x) => x.invoice_id === invoice.id))
            perAccount.set(i.account_id, (perAccount.get(i.account_id) ?? 0) + i.line_total);
        const lines: JournalInput[] = [{ account_id: this.system('receivable').id, debit: invoice.total }];
        perAccount.forEach((credit, account_id) => credit > 0 && lines.push({ account_id, credit }));
        if (invoice.tax_amount > 0) lines.push({ account_id: this.system('tax_payable').id, credit: invoice.tax_amount });
        this.post(invoice.issue_date, `Faktur ${invoice.number} · ${this.customer(invoice.customer_id).name}`, lines, by, { type: 'invoice', id: invoice.id });
        return invoice;
    }

    voidInvoice(invoice: InvoiceRowDb, reason: string, by: UserRow) {
        if (invoice.status !== 'issued')
            throw new DomainError(
                'reason',
                ['partial', 'paid'].includes(invoice.status)
                    ? 'Faktur sudah menerima pembayaran. Batalkan dulu pembayarannya.'
                    : 'Hanya faktur terbit yang bisa dibatalkan.',
            );
        this.reverse(this.journalsOf('invoice', invoice.id)[0], reason, by);
        Object.assign(invoice, { status: 'void', voided_at: Date.now(), void_reason: reason });
    }

    deleteDraft(invoice: InvoiceRowDb) {
        if (invoice.status !== 'draft') throw new DomainError('status', 'Faktur yang sudah terbit tidak bisa dihapus. Gunakan Batalkan.');
        this.db.invoices = this.db.invoices.filter((i) => i !== invoice);
        this.db.invoice_items = this.db.invoice_items.filter((i) => i.invoice_id !== invoice.id);
    }

    duplicateInvoice(invoice: InvoiceRowDb, by: UserRow) {
        const today = todayWib();
        return this.saveInvoice(
            null,
            {
                customer_id: invoice.customer_id,
                issue_date: today,
                due_date: addDays(today, this.customer(invoice.customer_id).payment_terms),
                with_tax: invoice.tax_rate > 0,
                notes: invoice.notes,
                items: this.db.invoice_items
                    .filter((i) => i.invoice_id === invoice.id)
                    .map(({ account_id, description, quantity, unit_price }) => ({ account_id, description, quantity, unit_price })),
            },
            by,
        );
    }

    // ============================================================ PaymentService
    recordPayment(
        data: { customer_id: number; account_id: number; date: string; reference: string | null },
        input: { invoice_id: number; amount: number }[],
        by: UserRow,
    ): PaymentRowDb {
        const allocations = input.filter((a) => a.amount > 0);
        if (!allocations.length) throw new DomainError('allocations', 'Isi jumlah bayar minimal untuk satu faktur.');
        const pairs = allocations.map((a) => ({ amount: a.amount, invoice: this.db.invoices.find((i) => i.id === a.invoice_id) }));
        if (pairs.some((p) => p.invoice?.customer_id !== data.customer_id)) throw new DomainError('allocations', 'Ada faktur yang bukan milik pelanggan ini.');
        for (const { amount, invoice } of pairs) {
            const left = this.outstanding(invoice!);
            if (amount > left) throw new DomainError('allocations', `Pembayaran untuk ${invoice!.number} melebihi sisa tagihan (${rp(left)}).`);
            if (invoice!.issue_date > data.date) throw new DomainError('date', `Tanggal bayar lebih awal dari tanggal faktur ${invoice!.number}.`);
        }

        const amount = sum(pairs, (p) => p.amount);
        const payment: PaymentRowDb = {
            id: this.id(),
            number: this.nextNumber('RCV', this.db.payments, data.date),
            ...data,
            amount,
            voided_at: null,
            void_reason: null,
            created_by: by.id,
            created_at: Date.now(),
        };
        this.db.payments.push(payment);
        for (const p of pairs) {
            this.db.allocations.push({ id: this.id(), payment_id: payment.id, invoice_id: p.invoice!.id, amount: p.amount });
            this.applyPaid(p.invoice!, p.invoice!.paid_amount + p.amount);
        }
        this.post(
            data.date,
            `Pembayaran ${payment.number} · ${this.customer(data.customer_id).name}`,
            [
                { account_id: data.account_id, debit: amount },
                { account_id: this.system('receivable').id, credit: amount },
            ],
            by,
            { type: 'payment', id: payment.id },
        );
        return payment;
    }

    voidPayment(payment: PaymentRowDb, reason: string, by: UserRow) {
        if (payment.voided_at) throw new DomainError('reason', 'Pembayaran ini sudah dibatalkan.');
        for (const a of this.db.allocations.filter((x) => x.payment_id === payment.id)) {
            const invoice = this.db.invoices.find((i) => i.id === a.invoice_id)!;
            this.applyPaid(invoice, invoice.paid_amount - a.amount);
        }
        this.reverse(this.journalsOf('payment', payment.id)[0], reason, by);
        Object.assign(payment, { voided_at: Date.now(), void_reason: reason });
    }

    private applyPaid(invoice: InvoiceRowDb, paid: number) {
        invoice.paid_amount = paid;
        invoice.status = paid <= 0 ? 'issued' : paid < invoice.total ? 'partial' : 'paid';
    }

    // ============================================================ ExpenseService
    submitExpense(data: Pick<ExpenseRowDb, 'date' | 'vendor' | 'description' | 'account_id' | 'cash_account_id' | 'amount'>, by: UserRow) {
        this.ensurePeriodOpen(data.date);
        const expense: ExpenseRowDb = {
            id: this.id(),
            number: this.nextNumber('EXP', this.db.expenses, data.date),
            ...data,
            status: 'submitted',
            created_by: by.id,
            reviewed_by: null,
            review_note: null,
        };
        this.db.expenses.push(expense);
        this.notify(
            this.db.users.filter((u) => u.role === 'manager' && u.id !== by.id).map((u) => u.id),
            'expense_submitted',
            'Pengeluaran menunggu persetujuan',
            `${by.name} mengajukan ${expense.number} (${expense.vendor}) ${rp(expense.amount)}.`,
            { status: 'submitted' },
        );
        return expense;
    }

    approveExpense(e: ExpenseRowDb, by: UserRow) {
        this.ensureReviewable(e, by);
        Object.assign(e, { status: 'approved', reviewed_by: by.id });
        this.post(
            e.date,
            `Pengeluaran ${e.number} · ${e.vendor}`,
            [
                { account_id: e.account_id, debit: e.amount, memo: e.description },
                { account_id: e.cash_account_id, credit: e.amount },
            ],
            by,
            { type: 'expense', id: e.id },
        );
        this.notify([e.created_by], 'expense_approved', 'Pengeluaran disetujui', `${by.name} menyetujui ${e.number}.`);
    }

    rejectExpense(e: ExpenseRowDb, note: string, by: UserRow) {
        this.ensureReviewable(e, by);
        Object.assign(e, { status: 'rejected', reviewed_by: by.id, review_note: note });
        this.notify([e.created_by], 'expense_rejected', 'Pengeluaran ditolak', `${by.name} menolak ${e.number}: ${note}`);
    }

    private ensureReviewable(e: ExpenseRowDb, by: UserRow) {
        if (e.status !== 'submitted') throw new DomainError('status', 'Pengeluaran ini sudah diputuskan.');
        if (e.created_by === by.id) throw new DomainError('status', 'Anda tidak boleh memutuskan pengeluaran yang Anda ajukan sendiri.');
    }

    // ============================================================ PeriodService
    closePeriod(period: string, by: UserRow) {
        if (period >= todayWib().slice(0, 7)) throw new DomainError('period', 'Hanya bulan yang sudah lewat yang bisa ditutup.');
        let row = this.db.periods.find((p) => p.period === period);
        if (!row) this.db.periods.push((row = { period, closed_at: null, closed_by: null }));
        if (row.closed_at) throw new DomainError('period', `Buku ${period} sudah ditutup.`);
        const blockers = this.blockers(period);
        if (blockers.length) throw new DomainError('period', blockers.join(' '));
        Object.assign(row, { closed_at: Date.now(), closed_by: by.id });
    }

    latestClosed() {
        return (
            this.db.periods
                .filter((p) => p.closed_at)
                .map((p) => p.period)
                .sort()
                .at(-1) ?? null
        );
    }

    reopenPeriod(period: string) {
        const latest = this.latestClosed();
        if (latest !== period)
            throw new DomainError('period', latest ? `Hanya bulan tertutup terakhir (${latest}) yang bisa dibuka kembali.` : 'Belum ada bulan yang ditutup.');
        Object.assign(
            this.db.periods.find((p) => p.period === period)!,
            { closed_at: null, closed_by: null },
        );
    }

    blockers(period: string): string[] {
        const closed = new Set(this.db.periods.filter((p) => p.closed_at).map((p) => p.period));
        const earlier = this.db.journals
            .map((j) => j.date.slice(0, 7))
            .filter((p) => p < period && !closed.has(p))
            .sort()[0];
        const drafts = this.db.invoices.filter((i) => i.status === 'draft' && i.issue_date.startsWith(period)).length;
        const pending = this.db.expenses.filter((e) => e.status === 'submitted' && e.date.startsWith(period)).length;
        return [
            earlier && `Tutup dulu bulan ${earlier}.`,
            drafts && `Masih ada ${drafts} faktur draf.`,
            pending && `Masih ada ${pending} pengeluaran menunggu persetujuan.`,
        ].filter((x): x is string => Boolean(x));
    }

    // ============================================================ FinancialReports
    /** Saldo semua akun pada rentang tanggal (from null = sejak awal). */
    balances(from: string | null, to: string) {
        const dates = new Map(this.db.journals.map((j) => [j.id, j.date]));
        const totals = new Map<number, [number, number]>();
        for (const l of this.db.lines) {
            const date = dates.get(l.journal_entry_id)!;
            if (date > to || (from && date < from)) continue;
            const t = totals.get(l.account_id) ?? [0, 0];
            totals.set(l.account_id, [t[0] + l.debit, t[1] + l.credit]);
        }
        return [...this.db.accounts]
            .sort((a, b) => a.code.localeCompare(b.code))
            .map((a) => ({ id: a.id, code: a.code, name: a.name, type: a.type, balance: balanceOf(a.type, ...(totals.get(a.id) ?? [0, 0])) }));
    }

    incomeStatement(from: string, to: string) {
        const rows = this.balances(from, to).filter((r) => r.balance !== 0);
        const revenue = rows.filter((r) => r.type === 'revenue');
        const expense = rows.filter((r) => r.type === 'expense');
        const [total_revenue, total_expense] = [sum(revenue, (r) => r.balance), sum(expense, (r) => r.balance)];
        return { revenue, expense, total_revenue, total_expense, net_income: total_revenue - total_expense };
    }

    balanceSheet(asOf: string) {
        const rows = this.balances(null, asOf).filter((r) => r.balance !== 0);
        const of = (t: AccountType) => rows.filter((r) => r.type === t);
        const total = (t: AccountType) => sum(of(t), (r) => r.balance);
        const current = this.incomeStatement(`${asOf.slice(0, 4)}-01-01`, asOf).net_income;
        const allTime = total('revenue') - total('expense');
        const equity = total('equity') + allTime;
        return {
            assets: of('asset'),
            liabilities: of('liability'),
            equity: of('equity'),
            retained_earnings: allTime - current,
            current_earnings: current,
            total_assets: total('asset'),
            total_liabilities: total('liability'),
            total_equity: equity,
            is_balanced: total('asset') === total('liability') + equity,
        };
    }

    trialBalance(asOf: string) {
        const rows = this.balances(null, asOf)
            .filter((r) => r.balance !== 0)
            .map((r) => {
                const debitSide = isDebitNormal(r.type) === r.balance > 0;
                return { ...r, debit: debitSide ? Math.abs(r.balance) : 0, credit: debitSide ? 0 : Math.abs(r.balance) };
            });
        return { rows, total_debit: sum(rows, (r) => r.debit), total_credit: sum(rows, (r) => r.credit) };
    }

    ledger(account: AccountRow, from: string, to: string) {
        const entries = new Map(this.db.journals.map((j) => [j.id, j]));
        const all = this.db.lines
            .filter((l) => l.account_id === account.id)
            .map((l) => ({ line: l, entry: entries.get(l.journal_entry_id)! }))
            .sort((a, b) => a.entry.date.localeCompare(b.entry.date) || a.line.id - b.line.id);
        const opening = sum(
            all.filter((x) => x.entry.date < from),
            (x) => balanceOf(account.type, x.line.debit, x.line.credit),
        );
        let balance = opening;
        const rows = all
            .filter((x) => x.entry.date >= from && x.entry.date <= to)
            .map(({ line, entry }) => ({
                id: line.id,
                entry_id: entry.id,
                number: entry.number,
                date: entry.date,
                description: entry.description,
                memo: line.memo,
                debit: line.debit,
                credit: line.credit,
                balance: (balance += balanceOf(account.type, line.debit, line.credit)),
            }));
        return { opening, rows, closing: balance };
    }

    receivableAging() {
        const empty = { current: 0, d30: 0, d60: 0, d90: 0, over90: 0, total: 0 };
        const rows = new Map<number, typeof empty & { customer_id: number; customer: string }>();
        for (const i of this.db.invoices.filter((x) => this.isOutstanding(x))) {
            const row = rows.get(i.customer_id) ?? { customer_id: i.customer_id, customer: this.customer(i.customer_id).name, ...empty };
            const left = this.outstanding(i);
            row[agingBucket(daysBetween(i.due_date, todayWib()))] += left;
            row.total += left;
            rows.set(i.customer_id, row);
        }
        const list = [...rows.values()].sort((a, b) => b.total - a.total);
        const keys = Object.keys(empty) as (keyof typeof empty)[];
        return { rows: list, totals: Object.fromEntries(keys.map((k) => [k, sum(list, (r) => r[k])])) as typeof empty };
    }

    monthly(months = 6) {
        const current = todayWib().slice(0, 7);
        return Array.from({ length: months }, (_, i) => {
            const period = shiftMonth(current, i - months + 1);
            const s = this.incomeStatement(`${period}-01`, period === current ? todayWib() : `${period}-31`);
            return { period, revenue: s.total_revenue, expense: s.total_expense };
        });
    }
}
