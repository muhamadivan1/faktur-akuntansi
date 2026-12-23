import { addDays, formatAccounting } from '@/lib/format';
import { allocate, invoiceTotals, journalTotals } from '@/lib/invoice';
import { describe, expect, it } from 'vitest';

describe('invoiceTotals (angka sama dengan tests/Unit/AccountingRulesTest.php)', () => {
    const lines = [
        { quantity: 3, unit_price: 2_400_000 },
        { quantity: 1, unit_price: 4_500_000 },
    ];
    it('menghitung PPN sekali dari subtotal', () => {
        expect(invoiceTotals(lines, 11)).toEqual({ subtotal: 11_700_000, tax_amount: 1_287_000, total: 12_987_000 });
        expect(invoiceTotals(lines, 0).total).toBe(11_700_000);
    });
    it('membulatkan setengah ke atas dan mengabaikan baris kosong', () => {
        expect(invoiceTotals([{ quantity: 1, unit_price: 1_005 }], 11).tax_amount).toBe(111);
        expect(invoiceTotals([{ quantity: null, unit_price: null }], 11).total).toBe(0);
    });
});

describe('allocate', () => {
    const invoices = [
        { id: 1, outstanding: 100 },
        { id: 2, outstanding: 50 },
    ];
    it('melunasi faktur pertama dulu, sisanya ke faktur berikutnya', () => {
        expect(allocate(120, invoices)).toEqual({ amounts: { 1: 100, 2: 20 }, rest: 0 });
    });
    it('melaporkan kelebihan bayar', () => {
        expect(allocate(170, invoices)).toEqual({ amounts: { 1: 100, 2: 50 }, rest: 20 });
    });
});

describe('journalTotals', () => {
    it('hanya seimbang bila debit sama dengan kredit dan tidak nol', () => {
        expect(
            journalTotals([
                { debit: 5, credit: null },
                { debit: null, credit: 5 },
            ]).balanced,
        ).toBe(true);
        expect(
            journalTotals([
                { debit: 5, credit: null },
                { debit: null, credit: 3 },
            ]).difference,
        ).toBe(2);
        expect(journalTotals([{ debit: null, credit: null }]).balanced).toBe(false);
    });
});

describe('format akuntansi & tanggal', () => {
    it('menulis angka negatif di dalam kurung', () => {
        expect(formatAccounting(-10_000_000)).toBe('(10.000.000)');
        expect(formatAccounting(0)).toBe('0');
    });
    it('menambah hari melewati akhir tahun', () => {
        expect(addDays('2026-12-14', 30)).toBe('2027-01-13');
    });
});
