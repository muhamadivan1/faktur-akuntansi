<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import { allocate } from '@/lib/invoice';
import type { AccountOption, InvoiceRow } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    customer_id: number | null;
    invoice_id: number | null;
    today: string;
    cash_accounts: AccountOption[];
    open_invoices: InvoiceRow[];
}>();

const preset = props.open_invoices.find((i) => i.id === props.invoice_id);
const form = useForm({
    customer_id: preset?.customer.id ?? props.customer_id,
    account_id: (props.cash_accounts.find((a) => /bank/i.test(a.name)) ?? props.cash_accounts[0])?.id ?? null,
    date: props.today,
    reference: '',
});
const errors = computed(() => form.errors as Record<string, string | undefined>);

// Hanya pelanggan yang punya tagihan yang bisa dipilih
const customers = computed(() =>
    [...new Map(props.open_invoices.map((i) => [i.customer.id, i.customer])).values()].sort((a, b) => a.name.localeCompare(b.name, 'id')),
);
const invoices = computed(() => props.open_invoices.filter((i) => i.customer.id === form.customer_id));
const amounts = ref<Record<number, number | null>>(preset ? { [preset.id]: preset.outstanding } : {});
const received = ref<number | null>(null);
const total = computed(() => invoices.value.reduce((s, i) => s + (amounts.value[i.id] ?? 0), 0));
const rest = computed(() => (received.value === null ? 0 : allocate(received.value, invoices.value).rest));

function changeCustomer() {
    amounts.value = {};
    received.value = null;
}
/** Ketik jumlah transfer -> dibagi otomatis mulai dari faktur yang paling dulu jatuh tempo. */
function distribute(value: number | null) {
    received.value = value;
    amounts.value = allocate(value ?? 0, invoices.value).amounts;
}
const submit = () =>
    form
        .transform((d) => ({ ...d, allocations: invoices.value.map((i) => ({ invoice_id: i.id, amount: amounts.value[i.id] ?? 0 })) }))
        .post(route('payments.store'));
</script>

<template>
    <Head title="Catat pembayaran" />
    <PageHeader title="Catat pembayaran" subtitle="Isi jumlah transfer untuk dibagi otomatis, atau tentukan sendiri per faktur." />
    <form @submit.prevent="submit">
        <Card title="Pembayaran">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <FormField class="sm:col-span-2" label="Pelanggan" for="customer_id" :error="form.errors.customer_id">
                    <select id="customer_id" v-model="form.customer_id" class="input" @change="changeCustomer">
                        <option :value="null" disabled>Pilih pelanggan</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </FormField>
                <FormField label="Masuk ke" for="account_id" :error="form.errors.account_id">
                    <select id="account_id" v-model="form.account_id" class="input">
                        <option v-for="a in cash_accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </FormField>
                <FormField label="Tanggal bayar" for="date" :error="form.errors.date">
                    <input id="date" v-model="form.date" type="date" :max="today" class="input" />
                </FormField>
                <FormField class="sm:col-span-2" label="Jumlah transfer (opsional)" for="received" hint="Dibagi mulai dari jatuh tempo paling awal.">
                    <MoneyInput id="received" :model-value="received" @update:model-value="distribute" />
                </FormField>
                <FormField class="sm:col-span-2" label="Referensi" for="reference" :error="form.errors.reference">
                    <input id="reference" v-model="form.reference" class="input" placeholder="Nomor bukti transfer" />
                </FormField>
            </div>
        </Card>

        <Card class="mt-4" title="Faktur yang dibayar" flush>
            <div v-if="invoices.length" class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Faktur</th>
                            <th>Jatuh tempo</th>
                            <th class="text-right">Sisa tagihan</th>
                            <th class="w-52 text-right">Dibayar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="i in invoices" :key="i.id">
                            <td class="pt-5! font-medium whitespace-nowrap">{{ i.number }}</td>
                            <td class="pt-5! whitespace-nowrap" :class="i.is_overdue ? 'text-rose-600' : 'text-slate-600'">{{ formatDate(i.due_date) }}</td>
                            <td class="pt-5! text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.outstanding) }}</td>
                            <td>
                                <MoneyInput
                                    :model-value="amounts[i.id] ?? null"
                                    :label="`Dibayar untuk ${i.number}`"
                                    @update:model-value="(v) => (amounts[i.id] = v)"
                                />
                                <button
                                    type="button"
                                    class="mt-1 block w-full text-right text-xs text-brand-700 hover:underline"
                                    @click="amounts[i.id] = i.outstanding"
                                >
                                    Lunasi
                                </button>
                                <p v-if="(amounts[i.id] ?? 0) > i.outstanding" class="text-right text-xs text-red-600">Melebihi sisa tagihan</p>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-slate-200 font-semibold">
                            <td colspan="3" class="text-right">Total pembayaran</td>
                            <td class="text-right tabular-nums" data-testid="payment-total">{{ formatRupiah(total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <EmptyState
                v-else
                :title="open_invoices.length ? 'Pilih pelanggan dulu' : 'Semua faktur sudah lunas'"
                :text="open_invoices.length ? 'Faktur yang belum lunas akan muncul di sini.' : 'Tidak ada tagihan yang perlu dicatat pembayarannya.'"
            />
        </Card>
        <p v-if="rest" class="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Transfer lebih {{ formatRupiah(rest) }} dari seluruh tagihan. Yang dicatat hanya {{ formatRupiah(total) }}. Hubungi pelanggan untuk pengembaliannya.
        </p>
        <p v-if="errors.allocations" class="mt-3 text-sm text-red-600" role="alert">{{ errors.allocations }}</p>
        <div class="mt-4 flex justify-end gap-2">
            <Link :href="preset ? route('invoices.show', preset.id) : route('payments.index')" class="btn-secondary">Batal</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing || total === 0">Simpan pembayaran</button>
        </div>
    </form>
</template>
