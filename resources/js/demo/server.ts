/**
 * "Backend" mode demo: menjawab request Inertia di dalam browser.
 *
 * Setiap handler di sini meniru satu controller Laravel (app/Http/Controllers)
 * dan menghasilkan props dengan bentuk yang SAMA (app/Support/Present.php), sehingga
 * halaman Vue yang dipakai di demo adalah halaman yang sama persis dengan aplikasi aslinya.
 */
import type { AccountType, ExpenseStatus, InvoiceStatus, Role } from '@/types';
import { ACCOUNT_LABEL, Books, DomainError, EXPENSE_LABEL, INVOICE_LABEL, ROLE_LABEL, todayWib } from './domain';
import type { AccountRow, CustomerRow, DemoDb, ExpenseRowDb, InvoiceRowDb, JournalRowDb, PaymentRowDb, UserRow } from './types';

export interface DemoRequest {
    method: string;
    path: string;
    query: URLSearchParams;
    data: Record<string, unknown>;
    files: Record<string, File[]>;
    partial: string[] | null;
}
type Props = Record<string, unknown>;
type Flash = { success?: string; error?: string };
type Result =
    | { page: string; props: Props }
    | { redirect: string; flash?: Flash }
    | { back: true; flash?: Flash }
    | { errors: Record<string, string> }
    | { status: number };

class Forbidden extends Error {}
class NotFound extends Error {}

const iso = (t: number | null | undefined) => (t ? new Date(t).toISOString() : null);
const str = (v: unknown) => (typeof v === 'string' ? v.trim() : v === null || v === undefined ? '' : String(v));
const nullable = (v: unknown) => str(v) || null;
const num = (v: unknown) => (v === null || v === undefined || v === '' ? null : Number(v));
const bool = (v: unknown) => v === true || v === 1 || v === '1' || v === 'true';
const byName = <T extends { name: string }>(a: T, b: T) => a.name.localeCompare(b.name, 'id');
const like = (hay: string | null | undefined, q: string) => (hay ?? '').toLowerCase().includes(q.toLowerCase());
const isEmail = (v: string) => /^\S+@\S+\.\S+$/.test(v);
const isDate = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v) && !Number.isNaN(Date.parse(v));

export class DemoServer {
    books: Books;
    private flash: Flash = {};
    /** URL halaman terakhir (untuk "redirect back"). */
    lastPath = '/';

    constructor(public db: DemoDb) {
        this.books = new Books(db);
    }

    /** Ganti seluruh data (tombol "Reset" di bilah demo). */
    reset(db: DemoDb) {
        this.db = db;
        this.books = new Books(db);
        this.lastPath = '/';
    }

    // ================= Infrastruktur =================
    private me(): UserRow | undefined {
        return this.db.users.find((u) => u.id === this.db.sessionUserId && u.is_active);
    }
    private isManager() {
        return this.me()!.role === 'manager';
    }
    private only(...roles: Role[]): true {
        if (!roles.includes(this.me()!.role)) throw new Forbidden();
        return true;
    }
    private find<T extends { id: number }>(rows: T[], id: string | number): T {
        const row = rows.find((x) => x.id === Number(id));
        if (!row) throw new NotFound();
        return row;
    }

    shared(): Props {
        const u = this.me();
        const flash = { success: this.flash.success ?? null, error: this.flash.error ?? null };
        this.flash = {};
        return {
            app: { name: 'Faktur Akuntansi' },
            auth: { user: u ? { id: u.id, name: u.name, email: u.email, role: u.role, role_label: ROLE_LABEL[u.role], department: u.department } : null },
            unreadNotifications: u ? this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).length : 0,
            flash,
            errors: {},
        };
    }

    /** Proses satu request; hasilnya selalu halaman Inertia {component, props, path}. */
    handle(req: DemoRequest): { component: string; props: Props; path: string; status: number } {
        const guestOnly = req.path === '/login';
        if (!this.me() && !guestOnly) return this.render('/login');
        if (this.me() && guestOnly && req.method === 'GET') return this.render('/');

        let result: Result;
        try {
            // Request yang mengubah data dijalankan "dalam transaksi": gagal = tidak ada yang berubah
            result = req.method === 'GET' ? this.route(req) : this.books.transaction(() => this.route(req));
        } catch (e) {
            if (e instanceof DomainError) result = { errors: { [e.field]: e.message } };
            else if (e instanceof Forbidden) result = { status: 403 };
            else if (e instanceof NotFound) result = { status: 404 };
            else throw e;
        }

        if ('page' in result) {
            if (req.method === 'GET') this.lastPath = req.path + (req.query.toString() ? `?${req.query}` : '');
            const all = { ...this.shared(), ...result.props };
            const props = req.partial ? Object.fromEntries(Object.entries(all).filter(([k]) => req.partial!.includes(k) || k === 'errors')) : all;
            return { component: result.page, props, path: this.lastPath, status: 200 };
        }
        if ('errors' in result) {
            const page = this.render(this.lastPath);
            page.props.errors = result.errors;
            return page;
        }
        if ('status' in result) return { component: 'Error', props: { ...this.shared(), status: result.status }, path: req.path, status: result.status };
        if (result.flash) this.flash = result.flash;
        return this.render('redirect' in result ? result.redirect : this.lastPath);
    }

    private render(pathWithQuery: string) {
        const [path, qs] = pathWithQuery.split('?');
        return this.handle({ method: 'GET', path, query: new URLSearchParams(qs ?? ''), data: {}, files: {}, partial: null });
    }

    private route(r: DemoRequest): Result {
        const M = r.method;
        const is = (method: string, re: RegExp) => (M === method ? r.path.match(re) : null);
        let x: RegExpMatchArray | null;

        if (is('GET', /^\/login$/)) return { page: 'Auth/Login', props: {} };
        if (is('POST', /^\/login$/)) return this.login(r);
        if (is('POST', /^\/logout$/)) {
            this.db.sessionUserId = null;
            return { redirect: '/login' };
        }
        if (is('GET', /^\/$/)) return this.dashboard();

        if (is('GET', /^\/customers$/)) return this.customers(r);
        if (is('POST', /^\/customers$/)) return this.customerSave(null, r);
        if ((x = is('GET', /^\/customers\/(\d+)$/))) return this.customerShow(x[1]);
        if ((x = is('PUT', /^\/customers\/(\d+)$/))) return this.customerSave(x[1], r);

        if (is('GET', /^\/invoices$/)) return this.invoices(r);
        if (is('GET', /^\/invoices\/create$/)) return this.invoiceForm(null, num(r.query.get('customer')));
        if (is('POST', /^\/invoices$/)) return this.invoiceSave(null, r);
        if ((x = is('GET', /^\/invoices\/(\d+)$/))) return this.invoiceShow(x[1]);
        if ((x = is('GET', /^\/invoices\/(\d+)\/print$/))) return this.invoicePrint(x[1]);
        if ((x = is('GET', /^\/invoices\/(\d+)\/edit$/))) return this.invoiceForm(this.find(this.db.invoices, x[1]), null);
        if ((x = is('PUT', /^\/invoices\/(\d+)$/))) return this.invoiceSave(this.find(this.db.invoices, x[1]), r);
        if ((x = is('DELETE', /^\/invoices\/(\d+)$/))) {
            this.books.deleteDraft(this.find(this.db.invoices, x[1]));
            return { redirect: '/invoices', flash: { success: 'Draf faktur dihapus.' } };
        }
        if ((x = is('POST', /^\/invoices\/(\d+)\/issue$/))) {
            const i = this.books.issueInvoice(this.find(this.db.invoices, x[1]), this.me()!);
            return { back: true, flash: { success: `Faktur ${i.number} terbit dan sudah dijurnal.` } };
        }
        if ((x = is('POST', /^\/invoices\/(\d+)\/duplicate$/))) {
            const copy = this.books.duplicateInvoice(this.find(this.db.invoices, x[1]), this.me()!);
            return { redirect: `/invoices/${copy.id}/edit`, flash: { success: 'Draf baru dibuat dari faktur ini. Periksa lalu terbitkan.' } };
        }

        if (is('GET', /^\/payments$/)) return this.payments(r);
        if (is('GET', /^\/payments\/create$/)) return this.paymentForm(r);
        if (is('POST', /^\/payments$/)) return this.paymentSave(r);
        if ((x = is('GET', /^\/payments\/(\d+)$/))) return this.paymentShow(x[1]);

        if (is('GET', /^\/expenses$/)) return this.expenses(r);
        if (is('POST', /^\/expenses$/)) return this.expenseSave(r);

        if (is('GET', /^\/journals$/)) return this.journals(r);
        if (is('GET', /^\/journals\/create$/))
            return (
                this.only('manager') && {
                    page: 'Journals/Form',
                    props: { accounts: this.optAccounts(), today: todayWib(), max_lines: this.db.config.max_lines },
                }
            );
        if ((x = is('GET', /^\/journals\/(\d+)$/))) return this.journalShow(x[1]);
        if (is('GET', /^\/accounts$/)) return this.accounts();
        if ((x = is('GET', /^\/accounts\/(\d+)\/ledger$/))) return this.ledger(x[1], r);
        if (is('GET', /^\/reports$/)) return this.reports(r);

        if (is('GET', /^\/notifications$/)) return this.notifications(r);
        if (is('POST', /^\/notifications\/read-all$/)) return this.readAll();
        if ((x = is('GET', /^\/notifications\/([\w-]+)$/))) return this.openNotification(x[1]);
        if (is('GET', /^\/profile$/)) return this.profile();
        if (is('PUT', /^\/profile\/password$/)) return this.password(r);

        // Khusus manajer keuangan
        if ((x = is('POST', /^\/invoices\/(\d+)\/void$/))) {
            this.only('manager');
            const i = this.find(this.db.invoices, x[1]);
            this.books.voidInvoice(i, this.reason(r, 'reason'), this.me()!);
            return { back: true, flash: { success: `Faktur ${i.number} dibatalkan, jurnal pembalik dibuat.` } };
        }
        if ((x = is('POST', /^\/payments\/(\d+)\/void$/))) {
            this.only('manager');
            const p = this.find(this.db.payments, x[1]);
            this.books.voidPayment(p, this.reason(r, 'reason'), this.me()!);
            return { back: true, flash: { success: `Pembayaran ${p.number} dibatalkan, sisa tagihan faktur dikembalikan.` } };
        }
        if ((x = is('POST', /^\/expenses\/(\d+)\/(approve|reject)$/))) {
            this.only('manager');
            const e = this.find(this.db.expenses, x[1]);
            if (x[2] === 'approve') this.books.approveExpense(e, this.me()!);
            else this.books.rejectExpense(e, this.reason(r, 'note'), this.me()!);
            return { back: true, flash: { success: x[2] === 'approve' ? `${e.number} disetujui dan dijurnal.` : `${e.number} ditolak.` } };
        }
        if (is('POST', /^\/journals$/)) return this.only('manager') && this.journalSave(r);
        if ((x = is('POST', /^\/journals\/(\d+)\/reverse$/))) {
            this.only('manager');
            const j = this.find(this.db.journals, x[1]);
            const reason = this.reason(r, 'reason');
            if (j.source_type) return { errors: { reason: 'Jurnal otomatis dibatalkan lewat dokumen asalnya.' } };
            const reversal = this.books.reverse(j, reason, this.me()!);
            return { redirect: `/journals/${reversal.id}`, flash: { success: `Jurnal pembalik ${reversal.number} dibuat.` } };
        }
        if (is('POST', /^\/accounts$/)) return this.only('manager') && this.accountSave(null, r);
        if ((x = is('PUT', /^\/accounts\/(\d+)$/))) return this.only('manager') && this.accountSave(this.find(this.db.accounts, x[1]), r);
        if (is('GET', /^\/periods$/)) return this.only('manager') && this.periods();
        if ((x = is('POST', /^\/periods\/(close|reopen)$/))) {
            this.only('manager');
            const period = str(r.data.period);
            if (x[1] === 'close') this.books.closePeriod(period, this.me()!);
            else this.books.reopenPeriod(period);
            return { back: true, flash: { success: x[1] === 'close' ? `Buku ${period} ditutup.` : `Buku ${period} dibuka kembali.` } };
        }
        if (is('GET', /^\/admin\/users$/)) return this.only('manager') && this.users(r);
        if (is('POST', /^\/admin\/users$/)) return this.only('manager') && this.userSave(null, r);
        if ((x = is('PUT', /^\/admin\/users\/(\d+)$/))) return this.only('manager') && this.userSave(Number(x[1]), r);
        return { status: 404 };
    }

    /** Alasan wajib untuk pembatalan / penolakan. */
    private reason(r: DemoRequest, field: 'reason' | 'note') {
        const v = str(r.data[field]);
        if (!v) throw new DomainError(field, 'Alasan wajib diisi.');
        if (v.length < 5) throw new DomainError(field, 'Alasan minimal berisi 5 karakter.');
        return v;
    }

    /** Bentuk paginator Laravel: {data, links, current_page, last_page, total, from, to}. */
    private paginate<T>(rows: T[], r: DemoRequest, perPage: number, path: string) {
        const page = Math.max(1, Number(r.query.get('page') ?? 1));
        const last = Math.max(1, Math.ceil(rows.length / perPage));
        const data = rows.slice((page - 1) * perPage, page * perPage);
        const q = (p: number) => {
            const s = new URLSearchParams(r.query);
            s.set('page', String(p));
            return `${path}?${s}`;
        };
        const pages = Array.from({ length: last }, (_, i) => i + 1).filter((p) => p === 1 || p === last || Math.abs(p - page) <= 2);
        const links = [
            { url: page > 1 ? q(page - 1) : null, label: '&laquo; Sebelumnya', active: false },
            ...pages.map((p) => ({ url: q(p), label: String(p), active: p === page })),
            { url: page < last ? q(page + 1) : null, label: 'Berikutnya &raquo;', active: false },
        ];
        const from = rows.length ? (page - 1) * perPage + 1 : null;
        const to = rows.length ? Math.min(page * perPage, rows.length) : null;
        return { data, links, current_page: page, last_page: last, total: rows.length, from, to };
    }

    // ================= Pilihan dropdown (app/Support/Options.php) =================
    private accountOption(a: AccountRow) {
        return { id: a.id, code: a.code, name: a.name, type: a.type };
    }
    private sortedAccounts() {
        return [...this.db.accounts].sort((a, b) => a.code.localeCompare(b.code));
    }
    private optAccounts(type?: AccountType) {
        return this.sortedAccounts()
            .filter((a) => a.is_active && (!type || a.type === type))
            .map((a) => this.accountOption(a));
    }
    private optCash() {
        return this.sortedAccounts()
            .filter((a) => a.is_active && a.is_cash)
            .map((a) => this.accountOption(a));
    }
    private options<T extends string>(labels: Record<T, string>) {
        return (Object.keys(labels) as T[]).map((value) => ({ value, label: labels[value] }));
    }
    /** Sama dengan DateRange::from(): nilai tidak valid diganti awal bulan ini s.d. hari ini. */
    private range(q: URLSearchParams): [string, string] {
        const ok = (v: string | null) => (v && isDate(v) ? v : null);
        const to = ok(q.get('to')) ?? todayWib();
        const from = ok(q.get('from')) ?? `${to.slice(0, 7)}-01`;
        return from <= to ? [from, to] : [to, from];
    }

    // ================= Bentuk baris (app/Support/Present.php) =================
    private ref(customerId: number) {
        const c = this.books.customer(customerId);
        return { id: c.id, name: c.name };
    }
    private invoiceRow(i: InvoiceRowDb) {
        return {
            id: i.id,
            number: i.number,
            customer: this.ref(i.customer_id),
            issue_date: i.issue_date,
            due_date: i.due_date,
            status: i.status,
            status_label: INVOICE_LABEL[i.status],
            is_overdue: this.books.isOverdue(i),
            total: i.total,
            paid_amount: i.paid_amount,
            outstanding: this.books.outstanding(i),
        };
    }
    private paymentRow(p: PaymentRowDb) {
        return {
            id: p.id,
            number: p.number,
            date: p.date,
            customer: this.ref(p.customer_id),
            account: this.books.account(p.account_id).name,
            amount: p.amount,
            reference: p.reference,
            is_void: Boolean(p.voided_at),
        };
    }
    private expenseRow(e: ExpenseRowDb) {
        const me = this.me()!;
        return {
            id: e.id,
            number: e.number,
            date: e.date,
            vendor: e.vendor,
            description: e.description,
            account: this.books.account(e.account_id).name,
            cash_account: this.books.account(e.cash_account_id).name,
            amount: e.amount,
            status: e.status,
            status_label: EXPENSE_LABEL[e.status],
            creator: this.books.user(e.created_by).name,
            reviewer: e.reviewed_by ? this.books.user(e.reviewed_by).name : null,
            review_note: e.review_note,
            can_review: this.isManager() && e.status === 'submitted' && e.created_by !== me.id,
        };
    }
    private journalRow(j: JournalRowDb) {
        return {
            id: j.id,
            number: j.number,
            date: j.date,
            description: j.description,
            source_type: j.source_type,
            source_id: j.source_id,
            is_reversal: j.reversal_of_id !== null,
            total: this.books.linesOf(j.id).reduce((s, l) => s + l.debit, 0),
        };
    }
    /** Terbaru dulu: tanggal dokumen, lalu id. */
    private newest<T extends { id: number }>(rows: T[], date: (r: T) => string) {
        return [...rows].sort((a, b) => date(b).localeCompare(date(a)) || b.id - a.id);
    }

    // ================= Dashboard =================
    private dashboard(): Result {
        const today = todayWib();
        const cashIds = new Set(this.db.accounts.filter((a) => a.is_cash).map((a) => a.id));
        const cash = this.books.balances(null, today).filter((a) => cashIds.has(a.id));
        const aging = this.books.receivableAging().totals;
        const month = this.books.incomeStatement(`${today.slice(0, 7)}-01`, today);
        const pending = this.db.expenses.filter((e) => e.status === 'submitted').sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id);
        return {
            page: 'Dashboard',
            props: {
                summary: {
                    period: today.slice(0, 7),
                    cash: cash.reduce((s, a) => s + a.balance, 0),
                    receivable: aging.total,
                    overdue: aging.total - aging.current,
                    revenue: month.total_revenue,
                    net_income: month.net_income,
                    draft_count: this.db.invoices.filter((i) => i.status === 'draft').length,
                },
                cash_accounts: cash.map((a) => ({ id: a.id, name: a.name, balance: a.balance })),
                monthly: this.books.monthly(),
                aging,
                overdue_invoices: this.db.invoices
                    .filter((i) => this.books.isOverdue(i))
                    .sort((a, b) => a.due_date.localeCompare(b.due_date))
                    .slice(0, 6)
                    .map((i) => this.invoiceRow(i)),
                pending_count: pending.length,
                pending_expenses: pending.slice(0, 5).map((e) => this.expenseRow(e)),
            },
        };
    }

    // ================= Pelanggan =================
    private customers(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const rows = this.db.customers
            .filter((c) => !q || like(c.name, q))
            .sort(byName)
            .map((c) => ({ ...c, outstanding: this.db.invoices.filter((i) => i.customer_id === c.id).reduce((s, i) => s + this.books.outstanding(i), 0) }));
        return {
            page: 'Customers/Index',
            props: { customers: this.paginate(rows, r, 20, '/customers'), filters: { q }, default_terms: this.db.config.default_terms },
        };
    }
    private customerShow(id: string): Result {
        const c = this.find(this.db.customers, id);
        const invoices = this.newest(
            this.db.invoices.filter((i) => i.customer_id === c.id),
            (i) => i.issue_date,
        ).map((i) => this.invoiceRow(i));
        return {
            page: 'Customers/Show',
            props: {
                customer: c,
                invoices,
                payments: this.newest(
                    this.db.payments.filter((p) => p.customer_id === c.id),
                    (p) => p.date,
                ).map((p) => this.paymentRow(p)),
                outstanding: invoices.reduce((s, i) => s + i.outstanding, 0),
                overdue: invoices.filter((i) => i.is_overdue).reduce((s, i) => s + i.outstanding, 0),
            },
        };
    }
    private customerSave(id: string | null, r: DemoRequest): Result {
        const d = r.data;
        const existing = id ? this.find(this.db.customers, id) : null;
        const name = str(d.name);
        const terms = num(d.payment_terms);
        const errors: Record<string, string> = {};
        if (name.length < 2) errors.name = 'Nama pelanggan minimal berisi 2 karakter.';
        else if (this.db.customers.some((c) => c !== existing && c.name.toLowerCase() === name.toLowerCase())) errors.name = 'Nama pelanggan sudah digunakan.';
        if (str(d.email) && !isEmail(str(d.email))) errors.email = 'Email harus berupa alamat email yang valid.';
        if (terms === null || !Number.isInteger(terms) || terms < 0 || terms > 180) errors.payment_terms = 'Termin harus antara 0 dan 180.';
        if (Object.keys(errors).length) return { errors };
        const fields: Omit<CustomerRow, 'id'> = {
            name,
            email: nullable(d.email),
            phone: nullable(d.phone),
            address: nullable(d.address),
            tax_number: nullable(d.tax_number),
            payment_terms: terms!,
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (existing) Object.assign(existing, fields);
        else this.db.customers.push({ id: this.db.seq++, ...fields });
        return { back: true, flash: { success: existing ? 'Pelanggan diperbarui.' : 'Pelanggan ditambahkan.' } };
    }

    // ================= Faktur =================
    private invoices(r: DemoRequest): Result {
        const status = r.query.get('status') || null;
        const q = str(r.query.get('q'));
        const rows = this.db.invoices.filter(
            (i) =>
                (status === 'overdue' ? this.books.isOverdue(i) : !status || !(status in INVOICE_LABEL) || i.status === (status as InvoiceStatus)) &&
                (!q || like(i.number, q) || like(this.books.customer(i.customer_id).name, q)),
        );
        return {
            page: 'Invoices/Index',
            props: {
                invoices: this.paginate(
                    this.newest(rows, (i) => i.issue_date).map((i) => this.invoiceRow(i)),
                    r,
                    20,
                    '/invoices',
                ),
                filters: { status, q },
                statuses: this.options(INVOICE_LABEL),
            },
        };
    }
    private itemsOf(id: number) {
        return this.db.invoice_items.filter((i) => i.invoice_id === id);
    }
    private invoiceForm(invoice: InvoiceRowDb | null, preset: number | null): Result {
        if (invoice && invoice.status !== 'draft') throw new Forbidden();
        return {
            page: 'Invoices/Form',
            props: {
                invoice: invoice && {
                    id: invoice.id,
                    customer_id: invoice.customer_id,
                    issue_date: invoice.issue_date,
                    due_date: invoice.due_date,
                    with_tax: invoice.tax_rate > 0,
                    notes: invoice.notes,
                    items: this.itemsOf(invoice.id).map(({ account_id, description, quantity, unit_price }) => ({
                        account_id,
                        description,
                        quantity,
                        unit_price,
                    })),
                },
                preset_customer: preset,
                today: todayWib(),
                customers: this.db.customers
                    .filter((c) => c.is_active)
                    .sort(byName)
                    .map(({ id, name, payment_terms }) => ({ id, name, payment_terms })),
                accounts: this.optAccounts('revenue'),
                tax_rate: invoice?.tax_rate || this.db.config.tax_rate,
                max_lines: this.db.config.max_lines,
            },
        };
    }
    /** Tanggal dokumen: valid dan tidak di masa depan. */
    private checkDate(v: string, label: string) {
        if (!isDate(v)) return `${label} wajib diisi.`;
        return v > todayWib() ? `${label} tidak boleh lewat dari hari ini.` : null;
    }
    private invoiceSave(invoice: InvoiceRowDb | null, r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        const [issue, due] = [str(d.issue_date), str(d.due_date)];
        const customer = this.db.customers.find((c) => c.id === num(d.customer_id) && c.is_active);
        if (!customer) errors.customer_id = 'Pelanggan wajib diisi.';
        const dateError = this.checkDate(issue, 'Tanggal faktur');
        if (dateError) errors.issue_date = dateError;
        if (!isDate(due) || due < issue) errors.due_date = 'Jatuh tempo tidak boleh sebelum tanggal faktur.';
        const items = ((d.items as Record<string, unknown>[]) ?? []).map((i) => ({
            account_id: num(i.account_id) ?? 0,
            description: str(i.description),
            quantity: num(i.quantity) ?? 0,
            unit_price: num(i.unit_price),
        }));
        if (!items.length) errors.items = 'Faktur minimal berisi satu baris.';
        items.forEach((i, n) => {
            if (!this.db.accounts.some((a) => a.id === i.account_id && a.type === 'revenue' && a.is_active))
                errors[`items.${n}.account_id`] = 'Akun pendapatan wajib diisi.';
            if (!i.description) errors[`items.${n}.description`] = 'Uraian wajib diisi.';
            if (!Number.isInteger(i.quantity) || i.quantity < 1) errors[`items.${n}.quantity`] = 'Jumlah minimal 1.';
            if (i.unit_price === null || i.unit_price < 0 || i.unit_price > 9_999_999_999) errors[`items.${n}.unit_price`] = 'Harga wajib diisi.';
        });
        if (Object.keys(errors).length) return { errors };

        const saved = this.books.saveInvoice(
            invoice,
            {
                customer_id: customer!.id,
                issue_date: issue,
                due_date: due,
                with_tax: bool(d.with_tax),
                notes: nullable(d.notes),
                items: items.map((i) => ({ ...i, unit_price: i.unit_price! })),
            },
            this.me()!,
        );
        if (bool(d.and_issue)) this.books.issueInvoice(saved, this.me()!);
        return {
            redirect: `/invoices/${saved.id}`,
            flash: { success: saved.number ? `Faktur ${saved.number} terbit dan sudah dijurnal.` : 'Draf faktur disimpan.' },
        };
    }
    private invoiceDetail(i: InvoiceRowDb) {
        return {
            ...this.invoiceRow(i),
            subtotal: i.subtotal,
            tax_rate: i.tax_rate,
            tax_amount: i.tax_amount,
            notes: i.notes,
            items: this.itemsOf(i.id).map((x) => {
                const a = this.books.account(x.account_id);
                return {
                    id: x.id,
                    description: x.description,
                    quantity: x.quantity,
                    unit_price: x.unit_price,
                    line_total: x.line_total,
                    account: `${a.code} ${a.name}`,
                };
            }),
        };
    }
    private invoiceShow(id: string): Result {
        const i = this.find(this.db.invoices, id);
        return {
            page: 'Invoices/Show',
            props: {
                invoice: {
                    ...this.invoiceDetail(i),
                    creator: this.books.user(i.created_by).name,
                    issued_at: iso(i.issued_at),
                    voided_at: iso(i.voided_at),
                    void_reason: i.void_reason,
                },
                customer: this.books.customer(i.customer_id),
                payments: this.db.allocations
                    .filter((a) => a.invoice_id === i.id)
                    .map((a) => {
                        const p = this.find(this.db.payments, a.payment_id);
                        return {
                            id: p.id,
                            number: p.number,
                            date: p.date,
                            account: this.books.account(p.account_id).name,
                            amount: a.amount,
                            is_void: Boolean(p.voided_at),
                        };
                    }),
                journals: this.books.journalsOf('invoice', i.id).map((j) => this.journalRow(j)),
                can: { edit: i.status === 'draft', pay: this.books.isOutstanding(i), void: this.isManager() && i.status === 'issued' },
            },
        };
    }
    private invoicePrint(id: string): Result {
        const i = this.find(this.db.invoices, id);
        return {
            page: 'Invoices/Print',
            props: { invoice: this.invoiceDetail(i), customer: this.books.customer(i.customer_id), company: this.db.config.company },
        };
    }

    // ================= Pembayaran =================
    private payments(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const rows = this.db.payments.filter((p) => !q || like(p.number, q) || like(p.reference, q) || like(this.books.customer(p.customer_id).name, q));
        return {
            page: 'Payments/Index',
            props: {
                payments: this.paginate(
                    this.newest(rows, (p) => p.date).map((p) => this.paymentRow(p)),
                    r,
                    20,
                    '/payments',
                ),
                filters: { q },
            },
        };
    }
    private paymentForm(r: DemoRequest): Result {
        return {
            page: 'Payments/Form',
            props: {
                customer_id: num(r.query.get('customer')),
                invoice_id: num(r.query.get('invoice')),
                today: todayWib(),
                cash_accounts: this.optCash(),
                open_invoices: this.db.invoices
                    .filter((i) => this.books.isOutstanding(i))
                    .sort((a, b) => a.due_date.localeCompare(b.due_date) || a.id - b.id)
                    .map((i) => this.invoiceRow(i)),
            },
        };
    }
    private paymentSave(r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        const date = str(d.date);
        if (!this.db.customers.some((c) => c.id === num(d.customer_id))) errors.customer_id = 'Pelanggan wajib diisi.';
        if (!this.optCash().some((a) => a.id === num(d.account_id))) errors.account_id = 'Kas/bank wajib diisi.';
        const dateError = this.checkDate(date, 'Tanggal bayar');
        if (dateError) errors.date = dateError;
        if (Object.keys(errors).length) return { errors };
        const p = this.books.recordPayment(
            { customer_id: num(d.customer_id)!, account_id: num(d.account_id)!, date, reference: nullable(d.reference) },
            ((d.allocations as Record<string, unknown>[]) ?? []).map((a) => ({ invoice_id: num(a.invoice_id)!, amount: num(a.amount) ?? 0 })),
            this.me()!,
        );
        return { redirect: `/payments/${p.id}`, flash: { success: `Pembayaran ${p.number} dicatat.` } };
    }
    private paymentShow(id: string): Result {
        const p = this.find(this.db.payments, id);
        return {
            page: 'Payments/Show',
            props: {
                payment: {
                    ...this.paymentRow(p),
                    creator: this.books.user(p.created_by).name,
                    created_at: iso(p.created_at),
                    voided_at: iso(p.voided_at),
                    void_reason: p.void_reason,
                },
                allocations: this.db.allocations
                    .filter((a) => a.payment_id === p.id)
                    .map((a) => {
                        const i = this.find(this.db.invoices, a.invoice_id);
                        return { invoice_id: i.id, number: i.number, invoice_total: i.total, amount: a.amount };
                    }),
                journals: this.books.journalsOf('payment', p.id).map((j) => this.journalRow(j)),
                can: { void: this.isManager() && !p.voided_at },
            },
        };
    }

    // ================= Pengeluaran =================
    private expenses(r: DemoRequest): Result {
        const status = r.query.get('status') || null;
        const q = str(r.query.get('q'));
        const rows = this.db.expenses.filter(
            (e) =>
                (!status || !(status in EXPENSE_LABEL) || e.status === (status as ExpenseStatus)) &&
                (!q || like(e.number, q) || like(e.vendor, q) || like(e.description, q)),
        );
        return {
            page: 'Expenses/Index',
            props: {
                expenses: this.paginate(
                    this.newest(rows, (e) => e.date).map((e) => this.expenseRow(e)),
                    r,
                    20,
                    '/expenses',
                ),
                filters: { status, q },
                statuses: this.options(EXPENSE_LABEL),
                accounts: this.optAccounts('expense'),
                cash_accounts: this.optCash(),
                today: todayWib(),
            },
        };
    }
    private expenseSave(r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        const [date, vendor, description, amount] = [str(d.date), str(d.vendor), str(d.description), num(d.amount)];
        const dateError = this.checkDate(date, 'Tanggal');
        if (dateError) errors.date = dateError;
        if (vendor.length < 2) errors.vendor = 'Penerima wajib diisi.';
        if (description.length < 3) errors.description = 'Keperluan minimal berisi 3 karakter.';
        if (!this.optAccounts('expense').some((a) => a.id === num(d.account_id))) errors.account_id = 'Akun beban wajib diisi.';
        if (!this.optCash().some((a) => a.id === num(d.cash_account_id))) errors.cash_account_id = 'Kas/bank wajib diisi.';
        if (!amount || amount < 1) errors.amount = 'Jumlah wajib diisi.';
        else if (amount > 99_999_999_999) errors.amount = 'Jumlah maksimal 99.999.999.999.';
        if (Object.keys(errors).length) return { errors };
        const e = this.books.submitExpense(
            { date, vendor, description, account_id: num(d.account_id)!, cash_account_id: num(d.cash_account_id)!, amount: amount! },
            this.me()!,
        );
        return { back: true, flash: { success: `${e.number} diajukan dan menunggu persetujuan manajer.` } };
    }

    // ================= Jurnal, akun, laporan =================
    private journals(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const source = r.query.get('source') || null;
        const rows = this.db.journals.filter(
            (j) => (!source || (source === 'manual' ? !j.source_type : j.source_type === source)) && (!q || like(j.number, q) || like(j.description, q)),
        );
        return {
            page: 'Journals/Index',
            props: {
                journals: this.paginate(
                    this.newest(rows, (j) => j.date).map((j) => this.journalRow(j)),
                    r,
                    20,
                    '/journals',
                ),
                filters: { q, source },
            },
        };
    }
    private journalShow(id: string): Result {
        const j = this.find(this.db.journals, id);
        const pick = (x?: JournalRowDb) => (x ? { id: x.id, number: x.number } : null);
        const reversedBy = this.db.journals.find((x) => x.reversal_of_id === j.id);
        return {
            page: 'Journals/Show',
            props: {
                journal: {
                    ...this.journalRow(j),
                    creator: this.books.user(j.created_by).name,
                    created_at: iso(j.created_at),
                    reversal_of: pick(this.db.journals.find((x) => x.id === j.reversal_of_id)),
                    reversed_by: pick(reversedBy),
                    lines: this.books.linesOf(j.id).map((l) => {
                        const { id: accountId, code, name } = this.books.account(l.account_id);
                        return { id: l.id, debit: l.debit, credit: l.credit, memo: l.memo, account: { id: accountId, code, name } };
                    }),
                },
                can: { reverse: this.isManager() && !j.source_type && !j.reversal_of_id && !reversedBy },
            },
        };
    }
    private journalSave(r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        const [date, description] = [str(d.date), str(d.description)];
        const dateError = this.checkDate(date, 'Tanggal');
        if (dateError) errors.date = dateError;
        if (description.length < 5) errors.description = 'Keterangan minimal berisi 5 karakter.';
        const lines = ((d.lines as Record<string, unknown>[]) ?? []).map((l) => ({
            account_id: num(l.account_id) ?? 0,
            debit: num(l.debit) ?? 0,
            credit: num(l.credit) ?? 0,
        }));
        lines.forEach((l, i) => {
            if (!this.optAccounts().some((a) => a.id === l.account_id)) errors[`lines.${i}.account_id`] = 'Akun wajib diisi.';
        });
        if (Object.keys(errors).length) return { errors };
        const j = this.books.postManual(date, description, lines, this.me()!);
        return { redirect: `/journals/${j.id}`, flash: { success: `Jurnal ${j.number} diposting.` } };
    }
    private accounts(): Result {
        const balances = new Map(this.books.balances(null, '9999-12-31').map((b) => [b.id, b.balance]));
        return {
            page: 'Accounts/Index',
            props: {
                accounts: this.sortedAccounts().map((a) => ({
                    ...this.accountOption(a),
                    is_cash: a.is_cash,
                    is_active: a.is_active,
                    is_system: a.system_key !== null,
                    balance: balances.get(a.id) ?? 0,
                })),
                types: this.options(ACCOUNT_LABEL),
            },
        };
    }
    private accountSave(account: AccountRow | null, r: DemoRequest): Result {
        const d = r.data;
        const [code, name, type] = [str(d.code), str(d.name), str(d.type) as AccountType];
        const isCash = bool(d.is_cash);
        const isActive = d.is_active === undefined ? true : bool(d.is_active);
        const errors: Record<string, string> = {};
        if (!/^\d{4}$/.test(code)) errors.code = 'Kode akun harus 4 angka, contoh 5110.';
        else if (this.db.accounts.some((a) => a !== account && a.code === code)) errors.code = 'Kode sudah digunakan.';
        if (name.length < 2) errors.name = 'Nama akun minimal berisi 2 karakter.';
        if (!(type in ACCOUNT_LABEL)) errors.type = 'Jenis yang dipilih tidak valid.';
        if (isCash && type !== 'asset') errors.is_cash = 'Akun kas/bank harus berjenis Aset.';
        if (account && account.type !== type && this.db.lines.some((l) => l.account_id === account.id))
            errors.type = 'Jenis akun yang sudah punya jurnal tidak bisa diubah.';
        if (account?.system_key && (account.type !== type || !isActive))
            errors.type = 'Akun sistem dipakai jurnal otomatis, jadi jenis dan status aktifnya tidak bisa diubah.';
        if (Object.keys(errors).length) return { errors };
        const fields = { code, name, type, is_cash: isCash, is_active: isActive };
        if (account) Object.assign(account, fields);
        else this.db.accounts.push({ id: this.db.seq++, ...fields, system_key: null });
        return { back: true, flash: { success: account ? 'Akun diperbarui.' : 'Akun ditambahkan.' } };
    }
    private ledger(id: string, r: DemoRequest): Result {
        const a = this.find(this.db.accounts, id);
        const [from, to] = this.range(r.query);
        return {
            page: 'Accounts/Ledger',
            props: {
                account: { ...this.accountOption(a), type_label: ACCOUNT_LABEL[a.type] },
                accounts: this.optAccounts(),
                filters: { from, to },
                ledger: this.books.ledger(a, from, to),
            },
        };
    }
    private reports(r: DemoRequest): Result {
        const [from, to] = this.range(r.query);
        const raw = r.query.get('tab') ?? '';
        const tab = ['income', 'balance', 'trial', 'aging'].includes(raw) ? raw : 'income';
        return {
            page: 'Reports/Index',
            props: {
                filters: { tab, from, to },
                income: tab === 'income' ? this.books.incomeStatement(from, to) : null,
                balance: tab === 'balance' ? this.books.balanceSheet(to) : null,
                trial: tab === 'trial' ? this.books.trialBalance(to) : null,
                aging: tab === 'aging' ? this.books.receivableAging() : null,
                company: this.db.config.company.name,
            },
        };
    }
    /** Isi file CSV jurnal (ReportController::exportJournals). */
    exportCsv(query: URLSearchParams): { filename: string; text: string } {
        // Cegah CSV/formula injection seperti ReportController::safeCell
        const safe = (v: unknown) => {
            const s = String(v ?? '');
            const guarded = typeof v === 'string' && Number.isNaN(Number(v)) && /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
            return /[",\n;]/.test(guarded) ? `"${guarded.replace(/"/g, '""')}"` : guarded;
        };
        const line = (cells: unknown[]) => cells.map(safe).join(',');
        const [from, to] = this.range(query);
        const out = [line(['Tanggal', 'No. Jurnal', 'Keterangan', 'Kode Akun', 'Nama Akun', 'Debit', 'Kredit', 'Memo'])];
        for (const j of this.newest(this.db.journals, (x) => x.date).reverse()) {
            if (j.date < from || j.date > to) continue;
            for (const l of this.books.linesOf(j.id)) {
                const a = this.books.account(l.account_id);
                out.push(line([j.date, j.number, j.description, a.code, a.name, l.debit, l.credit, l.memo]));
            }
        }
        return { filename: `jurnal-${from}-sd-${to}.csv`, text: `\uFEFF${out.join('\n')}` };
    }
    private periods(): Result {
        const current = todayWib().slice(0, 7);
        const latest = this.books.latestClosed();
        return {
            page: 'Periods/Index',
            props: {
                periods: [...this.db.periods]
                    .sort((a, b) => b.period.localeCompare(a.period))
                    .map((p) => ({
                        period: p.period,
                        journals: this.db.journals.filter((j) => j.date.startsWith(p.period)).length,
                        closed_at: iso(p.closed_at),
                        closed_by: p.closed_by ? this.books.user(p.closed_by).name : null,
                        is_current: p.period >= current,
                        blockers: p.closed_at || p.period >= current ? [] : this.books.blockers(p.period),
                        can_reopen: p.period === latest,
                    })),
            },
        };
    }

    // ================= Auth & profil =================
    private login(r: DemoRequest): Result {
        const email = str(r.data.email).toLowerCase();
        const u = this.db.users.find((x) => x.email.toLowerCase() === email);
        const errors: Record<string, string> = {};
        if (!email) errors.email = 'Email wajib diisi.';
        if (!r.data.password) errors.password = 'Password wajib diisi.';
        if (Object.keys(errors).length) return { errors };
        if (!u || !u.is_active || u.password !== r.data.password) return { errors: { email: 'Email atau password salah.' } };
        this.db.sessionUserId = u.id;
        return { redirect: '/' };
    }
    private profile(): Result {
        const u = this.me()!;
        return {
            page: 'Profile/Edit',
            props: { profile: { name: u.name, email: u.email, department: u.department, phone: u.phone, role: ROLE_LABEL[u.role] } },
        };
    }
    private password(r: DemoRequest): Result {
        const u = this.me()!;
        const pw = str(r.data.password);
        if (r.data.current_password !== u.password) return { errors: { current_password: 'Password saat ini salah.' } };
        if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return { errors: { password: 'Password minimal 8 karakter, berisi huruf dan angka.' } };
        if (pw !== r.data.password_confirmation) return { errors: { password: 'Konfirmasi password tidak cocok.' } };
        u.password = pw;
        return { back: true, flash: { success: 'Password berhasil diganti.' } };
    }

    // ================= Notifikasi =================
    private notifications(r: DemoRequest): Result {
        const u = this.me()!;
        const rows = this.db.notifications
            .filter((n) => n.user_id === u.id)
            .sort((a, b) => b.created_at - a.created_at)
            .map((n) => ({ id: n.id, data: n.data, read: Boolean(n.read_at), created_at: iso(n.created_at) }));
        return { page: 'Notifications/Index', props: { notifications: this.paginate(rows, r, 20, '/notifications') } };
    }
    private readAll(): Result {
        const u = this.me()!;
        this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).forEach((n) => (n.read_at = Date.now()));
        return { back: true, flash: { success: 'Semua notifikasi ditandai sudah dibaca.' } };
    }
    private openNotification(id: string): Result {
        const n = this.db.notifications.find((x) => x.id === id && x.user_id === this.me()!.id);
        if (!n) throw new NotFound();
        n.read_at = Date.now();
        const status = n.data.params?.status;
        const path = n.data.route === 'invoices.index' ? '/invoices' : '/expenses';
        return { redirect: status ? `${path}?status=${status}` : path };
    }

    // ================= Pengguna =================
    private users(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const role = r.query.get('role') || null;
        const rows = this.db.users
            .filter((u) => (!q || like(u.name, q) || like(u.email, q)) && (!role || u.role === role))
            .sort(byName)
            .map((u) => ({
                id: u.id,
                name: u.name,
                email: u.email,
                department: u.department,
                phone: u.phone,
                is_active: u.is_active,
                role: u.role,
                role_label: ROLE_LABEL[u.role],
            }));
        return {
            page: 'Admin/Users',
            props: {
                users: this.paginate(rows, r, 15, '/admin/users'),
                filters: { q, role },
                roles: (Object.keys(ROLE_LABEL) as Role[]).map((value) => ({ value, label: ROLE_LABEL[value] })),
            },
        };
    }
    private userSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const me = this.me()!;
        const email = str(d.email).toLowerCase();
        const errors: Record<string, string> = {};
        if (str(d.name).length < 2) errors.name = 'Nama minimal 2 karakter.';
        if (!isEmail(email)) errors.email = 'Email harus berupa alamat email yang valid.';
        else if (this.db.users.some((u) => u.email === email && u.id !== id)) errors.email = 'Email sudah digunakan.';
        if (!(str(d.role) in ROLE_LABEL)) errors.role = 'Peran yang dipilih tidak valid.';
        const pw = str(d.password);
        if ((!id || pw) && (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw))) errors.password = 'Password minimal 8 karakter, berisi huruf dan angka.';
        if (id === me.id && (str(d.role) !== 'manager' || !bool(d.is_active ?? true)))
            errors.role = 'Tidak bisa menurunkan peran atau menonaktifkan akun sendiri.';
        if (Object.keys(errors).length) return { errors };
        const fields = {
            name: str(d.name),
            email,
            role: str(d.role) as Role,
            department: nullable(d.department),
            phone: nullable(d.phone),
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (id) {
            const u = this.find(this.db.users, id);
            Object.assign(u, fields, pw ? { password: pw } : {});
            return { back: true, flash: { success: 'Pengguna diperbarui.' } };
        }
        this.db.users.push({ id: this.db.seq++, ...fields, password: pw });
        return { back: true, flash: { success: 'Pengguna ditambahkan.' } };
    }
}
