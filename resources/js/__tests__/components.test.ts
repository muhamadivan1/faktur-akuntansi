import InvoiceLinesEditor from '@/components/InvoiceLinesEditor.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import type { AccountOption, InvoiceLine } from '@/types';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

describe('MoneyInput', () => {
    it('menampilkan pemisah ribuan dan mengirim angka utuh', async () => {
        const w = mount(MoneyInput, { props: { modelValue: 1_500_000 } });
        expect((w.element as HTMLInputElement).value).toBe('1.500.000');

        await w.find('input').setValue('2.750.000');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([2_750_000]);
    });
    it('membuang huruf dan menjadi null bila dikosongkan', async () => {
        const w = mount(MoneyInput, { props: { modelValue: null } });
        await w.find('input').setValue('12a3');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([123]);
        await w.find('input').setValue('');
        expect(w.emitted('update:modelValue')!.at(-1)).toEqual([null]);
    });
});

describe('StatusBadge', () => {
    it('menambah tanda jatuh tempo tanpa mengganti status', () => {
        const w = mount(StatusBadge, { props: { status: 'partial', label: 'Dibayar Sebagian', overdue: true } });
        expect(w.text()).toContain('Dibayar Sebagian');
        expect(w.text()).toContain('Jatuh tempo');
    });
});

describe('InvoiceLinesEditor', () => {
    const accounts: AccountOption[] = [{ id: 1, code: '4110', name: 'Pendapatan Lisensi', type: 'revenue' }];
    const build = (withTax: boolean, lines: InvoiceLine[]) =>
        mount(InvoiceLinesEditor, {
            props: { modelValue: reactive(lines), withTax, accounts, taxRate: 11, maxLines: 2, errors: { 'items.0.description': 'Uraian wajib diisi.' } },
        });

    it('menghitung total dengan dan tanpa PPN', () => {
        const line = { account_id: 1, description: 'Lisensi', quantity: 2, unit_price: 1_000_000 };
        expect(build(true, [line]).get('[data-testid="grand-total"]').text()).toBe('Rp 2.220.000');
        expect(build(false, [line]).get('[data-testid="grand-total"]').text()).toBe('Rp 2.000.000');
    });
    it('menampilkan error per baris dan membatasi jumlah baris', async () => {
        const w = build(true, [{ account_id: 1, description: '', quantity: 1, unit_price: null }]);
        expect(w.text()).toContain('Uraian wajib diisi.');
        expect(w.get('[aria-label="Hapus baris 1"]').attributes('disabled')).toBeDefined();

        const add = w.findAll('button').find((b) => b.text().includes('Tambah baris'))!;
        await add.trigger('click');
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(add.attributes('disabled')).toBeDefined();
    });
});
