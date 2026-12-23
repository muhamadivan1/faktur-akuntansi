<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import InvoiceLinesEditor from '@/components/InvoiceLinesEditor.vue';
import PageHeader from '@/components/PageHeader.vue';
import { addDays } from '@/lib/format';
import type { AccountOption, CustomerOption, InvoiceLine } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    invoice: { id: number; customer_id: number; issue_date: string; due_date: string; with_tax: boolean; notes: string | null; items: InvoiceLine[] } | null;
    preset_customer: number | null;
    today: string;
    customers: CustomerOption[];
    accounts: AccountOption[];
    tax_rate: number;
    max_lines: number;
}>();

const terms = (id: number | null) => props.customers.find((c) => c.id === id)?.payment_terms ?? 30;
const form = useForm({
    customer_id: props.invoice?.customer_id ?? props.preset_customer,
    issue_date: props.invoice?.issue_date ?? props.today,
    due_date: props.invoice?.due_date ?? addDays(props.today, terms(props.preset_customer)),
    with_tax: props.invoice?.with_tax ?? true,
    notes: props.invoice?.notes ?? 'Mohon cantumkan nomor faktur pada berita transfer.',
    items: (props.invoice?.items.map((i) => ({ ...i })) ?? [{ account_id: null, description: '', quantity: 1, unit_price: null }]) as InvoiceLine[],
    // Bukan `submit`, karena itu nama method bawaan useForm
    and_issue: false,
});
// Error per baris ("items.0.quantity") tidak ada di tipe form, jadi dibaca sebagai peta biasa
const errors = computed(() => form.errors as Record<string, string | undefined>);

/** Ganti pelanggan atau tanggal faktur -> jatuh tempo mengikuti termin pelanggan. */
function syncDueDate() {
    if (form.issue_date) form.due_date = addDays(form.issue_date, terms(form.customer_id));
}
function save(andIssue: boolean) {
    form.and_issue = andIssue;
    if (props.invoice) form.put(route('invoices.update', props.invoice.id));
    else form.post(route('invoices.store'));
}
</script>

<template>
    <Head :title="invoice ? 'Ubah draf faktur' : 'Faktur baru'" />
    <PageHeader
        :title="invoice ? 'Ubah draf faktur' : 'Faktur baru'"
        subtitle="Nomor faktur diberikan saat diterbitkan, sehingga urutannya tidak pernah bolong."
    />
    <form @submit.prevent="save(true)">
        <Card title="Tagihan untuk">
            <div class="grid gap-4 sm:grid-cols-[1.6fr_1fr_1fr]">
                <FormField label="Pelanggan" for="customer_id" :error="form.errors.customer_id">
                    <select id="customer_id" v-model="form.customer_id" class="input" @change="syncDueDate">
                        <option :value="null" disabled>Pilih pelanggan</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </FormField>
                <FormField label="Tanggal faktur" for="issue_date" :error="form.errors.issue_date ?? errors.date">
                    <input id="issue_date" v-model="form.issue_date" type="date" :max="today" class="input" @change="syncDueDate" />
                </FormField>
                <FormField
                    label="Jatuh tempo"
                    for="due_date"
                    :error="form.errors.due_date"
                    :hint="form.customer_id ? `Termin ${terms(form.customer_id)} hari` : undefined"
                >
                    <input id="due_date" v-model="form.due_date" type="date" :min="form.issue_date" class="input" />
                </FormField>
            </div>
        </Card>
        <Card class="mt-4" title="Rincian">
            <InvoiceLinesEditor
                v-model="form.items"
                v-model:with-tax="form.with_tax"
                :accounts="accounts"
                :tax-rate="tax_rate"
                :max-lines="max_lines"
                :errors="errors"
            />
        </Card>
        <Card class="mt-4">
            <FormField label="Catatan untuk pelanggan" for="notes" :error="form.errors.notes">
                <textarea id="notes" v-model="form.notes" rows="2" class="input" />
            </FormField>
            <p v-if="errors.status" class="mt-3 text-sm text-red-600">{{ errors.status }}</p>
        </Card>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <Link :href="invoice ? route('invoices.show', invoice.id) : route('invoices.index')" class="btn-secondary">Batal</Link>
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="save(false)">Simpan draf</button>
            <button type="submit" class="btn-primary" :disabled="form.processing">Simpan & terbitkan</button>
        </div>
    </form>
</template>
