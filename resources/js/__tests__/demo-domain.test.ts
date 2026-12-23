import { agingBucket, Books, DomainError, todayWib } from '@/demo/domain';
import { freshSnapshot } from '@/demo/install';
import type { DemoDb } from '@/demo/types';
import { addDays } from '@/lib/format';
import { beforeEach, describe, expect, it } from 'vitest';

/**
 * Mode demo menjalankan aturan pembukuan di browser (resources/js/demo/domain.ts).
 * Tes ini memakai data seeder sungguhan dan memastikan aturannya sama dengan tes Pest di tests/Feature.
 */
let db: DemoDb;
let books: Books;
const manager = () => db.users[0];
const manager2 = () => db.users[1];
const staff = () => db.users[2];
const acc = (code: string) => db.accounts.find((a) => a.code === code)!.id;
const balance = (code: string) => books.balances(null, '9999-12-31').find((b) => b.code === code)!.balance;
const newInvoice = (price = 10_000_000) =>
    books.saveInvoice(
        null,
        {
            customer_id: db.customers[0].id,
            issue_date: todayWib(),
            due_date: addDays(todayWib(), 30),
            with_tax: true,
            notes: null,
            items: [{ account_id: acc('4120'), description: 'Jasa', quantity: 1, unit_price: price }],
        },
        staff(),
    );

/** Versi TypeScript dari LedgerAudit: jurnal seimbang dan piutang = sisa faktur. */
function audit() {
    for (const j of db.journals) {
        const lines = books.linesOf(j.id);
        expect(
            lines.reduce((s, l) => s + l.debit - l.credit, 0),
            j.number,
        ).toBe(0);
    }
    expect(balance('1210')).toBe(db.invoices.reduce((s, i) => s + books.outstanding(i), 0));
    expect(books.balanceSheet(todayWib()).is_balanced).toBe(true);
}

beforeEach(() => {
    db = freshSnapshot();
    books = new Books(db);
});

describe('pembukuan mode demo', () => {
    it('faktur → bayar sebagian → lunas, piutang selalu cocok', () => {
        const before = balance('1210');
        const invoice = books.issueInvoice(newInvoice(), staff());
        expect(invoice.number).toMatch(/^INV-\d{6}-\d{4}$/);
        expect(balance('1210')).toBe(before + 11_100_000);

        const pay = (amount: number) =>
            books.recordPayment(
                { customer_id: invoice.customer_id, account_id: acc('1120'), date: todayWib(), reference: null },
                [{ invoice_id: invoice.id, amount }],
                staff(),
            );
        pay(5_000_000);
        expect(invoice.status).toBe('partial');
        expect(() => pay(6_100_001)).toThrow(DomainError);
        const last = pay(6_100_000);
        expect(invoice.status).toBe('paid');

        books.voidPayment(last, 'Transfer ditolak', manager());
        expect(invoice.status).toBe('partial');
        audit();
    });

    it('faktur yang dibatalkan dibalik jurnalnya, bukan dihapus', () => {
        const invoice = books.issueInvoice(newInvoice(), staff());
        const count = db.journals.length;
        books.voidInvoice(invoice, 'Salah harga', manager());
        expect(invoice.status).toBe('void');
        expect(db.journals).toHaveLength(count + 1);
        audit();
    });

    it('menolak jurnal tidak seimbang, akun piutang, dan persetujuan sendiri', () => {
        const post = (code: string, credit: number) =>
            books.postManual(
                todayWib(),
                'Coba',
                [
                    { account_id: acc(code), debit: 10 },
                    { account_id: acc('3110'), credit },
                ],
                manager(),
            );
        expect(() => post('1120', 9)).toThrow('tidak seimbang');
        expect(() => post('1210', 10)).toThrow('Akun piutang');

        const own = db.expenses.find((e) => e.status === 'submitted' && e.created_by === manager().id)!;
        expect(() => books.approveExpense(own, manager())).toThrow('ajukan sendiri');
        books.approveExpense(own, manager2());
        expect(own.status).toBe('approved');
        audit();
    });

    it('bulan tertutup menolak transaksi dan hanya bulan tertutup terakhir yang bisa dibuka', () => {
        const latest = books.latestClosed()!;
        expect(() => books.ensurePeriodOpen(`${latest}-15`)).toThrow('sudah ditutup');
        const older = db.periods.filter((p) => p.closed_at && p.period < latest)[0].period;
        expect(() => books.reopenPeriod(older)).toThrow('bulan tertutup terakhir');
        books.reopenPeriod(latest);
        expect(() => books.ensurePeriodOpen(`${latest}-15`)).not.toThrow();
    });

    it('transaksi yang gagal tidak meninggalkan data setengah jadi', () => {
        const before = JSON.stringify(db.invoices);
        expect(() =>
            books.transaction(() => {
                newInvoice();
                throw new DomainError('x', 'gagal');
            }),
        ).toThrow();
        expect(JSON.stringify(db.invoices)).toBe(before);
    });

    it('batas umur piutang sama dengan server', () => {
        expect([0, 1, 30, 31, 60, 90, 91].map(agingBucket)).toEqual(['current', 'd30', 'd30', 'd60', 'd60', 'd90', 'over90']);
    });
});

describe('data demo yang digeser agar tetap segar', () => {
    it.each([0, 1, 5, 40])('tetap konsisten %i minggu setelah diekspor', (weeks) => {
        db = freshSnapshot(Date.now() + weeks * 7 * 86_400_000);
        books = new Books(db);
        audit();
        for (const rows of [db.invoices.filter((i) => i.number), db.payments, db.expenses, db.journals]) {
            expect(new Set(rows.map((r) => r.number)).size).toBe(rows.length);
        }
        // Nomor memuat bulan dokumennya, dan keterangan jurnal menyebut nomor faktur yang benar
        for (const i of db.invoices.filter((x) => x.number)) {
            expect(i.number!.slice(4, 10)).toBe(i.issue_date.slice(0, 7).replace('-', ''));
            expect(books.journalsOf('invoice', i.id)[0].description).toContain(i.number!);
        }
    });
});
