/**
 * Hitungan di sisi browser, HANYA untuk pratinjau dan kemudahan mengisi form.
 * Angka resmi selalu dihitung ulang server saat disimpan.
 */
export interface CalcLine {
    quantity: number | null;
    unit_price: number | null;
}

/** Salinan InvoiceService::totals(): PPN dihitung sekali dari subtotal, dibulatkan setengah ke atas. */
export function invoiceTotals(lines: CalcLine[], taxRate: number) {
    const subtotal = lines.reduce((sum, l) => sum + (l.quantity || 0) * (l.unit_price || 0), 0);
    const tax_amount = Math.round((subtotal * taxRate) / 100);
    return { subtotal, tax_amount, total: subtotal + tax_amount };
}

/**
 * Bagi satu transfer ke beberapa faktur, mulai dari urutan pertama (jatuh tempo paling awal).
 * Mengembalikan jumlah per faktur dan sisa uang yang tidak terpakai (lebih bayar).
 */
export function allocate(amount: number, invoices: { id: number; outstanding: number }[]) {
    let rest = Math.max(0, amount);
    const amounts: Record<number, number> = {};
    for (const inv of invoices) {
        amounts[inv.id] = Math.min(rest, inv.outstanding);
        rest -= amounts[inv.id];
    }
    return { amounts, rest };
}

/** Selisih debit dan kredit pada form jurnal umum (0 = seimbang). */
export function journalTotals(lines: { debit: number | null; credit: number | null }[]) {
    const debit = lines.reduce((s, l) => s + (l.debit || 0), 0);
    const credit = lines.reduce((s, l) => s + (l.credit || 0), 0);
    return { debit, credit, difference: debit - credit, balanced: debit > 0 && debit === credit };
}
