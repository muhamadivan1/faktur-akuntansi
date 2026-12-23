<script setup lang="ts">
import Card from '@/components/Card.vue';
import JournalTable from '@/components/JournalTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import ReasonModal from '@/components/ReasonModal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatDateTime, formatNumber, formatPercent, formatRupiah } from '@/lib/format';
import type { InvoiceDetail, JournalRow } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Copy, Pencil, Printer, Send, Trash2, Wallet, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    invoice: InvoiceDetail & { creator: string; issued_at: string | null; voided_at: string | null; void_reason: string | null };
    customer: { id: number; name: string; address: string | null; email: string | null; phone: string | null };
    payments: { id: number; number: string; date: string; account: string; amount: number; is_void: boolean }[];
    journals: JournalRow[];
    can: { edit: boolean; pay: boolean; void: boolean };
}>();

// Penerbitan bisa gagal dari server (mis. bulan sudah ditutup); pesannya ditampilkan di atas halaman
const errors = computed(() => Object.values(usePage().props.errors as Record<string, string>));
const voiding = ref(false);
const deleting = ref(false);
const act = (name: 'issue' | 'duplicate') => router.post(route(`invoices.${name}`, props.invoice.id), {}, { preserveScroll: true });
const remove = () => router.delete(route('invoices.destroy', props.invoice.id));
</script>

<template>
    <Head :title="invoice.number ?? 'Draf faktur'" />
    <PageHeader
        :title="invoice.number ?? 'Draf faktur'"
        :subtitle="`Dibuat ${invoice.creator}${invoice.issued_at ? ` · terbit ${formatDateTime(invoice.issued_at)}` : ''}`"
    >
        <template #before><StatusBadge class="mb-1" :status="invoice.status" :label="invoice.status_label" :overdue="invoice.is_overdue" /></template>
        <template v-if="can.edit">
            <template v-if="deleting">
                <button type="button" class="btn-secondary" @click="deleting = false">Tidak jadi</button>
                <button type="button" class="btn-danger" @click="remove">Ya, hapus draf</button>
            </template>
            <template v-else>
                <button type="button" class="btn-secondary" @click="deleting = true"><Trash2 class="h-4 w-4" /> Hapus</button>
                <Link :href="route('invoices.edit', invoice.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Ubah</Link>
                <button type="button" class="btn-primary" @click="act('issue')"><Send class="h-4 w-4" /> Terbitkan</button>
            </template>
        </template>
        <template v-else>
            <button v-if="can.void" type="button" class="btn-secondary" @click="voiding = true"><XCircle class="h-4 w-4" /> Batalkan</button>
            <button type="button" class="btn-secondary" @click="act('duplicate')"><Copy class="h-4 w-4" /> Duplikat</button>
            <Link :href="route('invoices.print', invoice.id)" class="btn-secondary"><Printer class="h-4 w-4" /> Cetak</Link>
            <Link v-if="can.pay" :href="route('payments.create', { invoice: invoice.id })" class="btn-primary"
                ><Wallet class="h-4 w-4" /> Catat pembayaran</Link
            >
        </template>
    </PageHeader>

    <p v-for="e in errors" :key="e" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ e }}</p>
    <p v-if="invoice.void_reason" class="mb-4 rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-700">
        Dibatalkan {{ formatDateTime(invoice.voided_at) }}: <b>{{ invoice.void_reason }}</b>
    </p>

    <div class="grid gap-6 lg:grid-cols-[1fr_19rem]">
        <Card title="Rincian" flush>
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="min-w-56">Uraian</th>
                            <th class="text-right">Jumlah</th>
                            <th class="text-right">Harga</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="i in invoice.items" :key="i.id">
                            <td>
                                {{ i.description }}<span class="block text-xs text-slate-500">{{ i.account }}</span>
                            </td>
                            <td class="text-right tabular-nums">{{ formatNumber(i.quantity) }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.unit_price) }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.line_total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t border-slate-200">
                        <tr>
                            <td colspan="3" class="text-right text-slate-500">Subtotal</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(invoice.subtotal) }}</td>
                        </tr>
                        <tr v-if="invoice.tax_amount">
                            <td colspan="3" class="pt-0! text-right text-slate-500">PPN {{ formatPercent(invoice.tax_rate) }}</td>
                            <td class="pt-0! text-right whitespace-nowrap tabular-nums">{{ formatRupiah(invoice.tax_amount) }}</td>
                        </tr>
                        <tr class="font-semibold">
                            <td colspan="3" class="pt-0! text-right">Total</td>
                            <td class="pt-0! text-right whitespace-nowrap tabular-nums">{{ formatRupiah(invoice.total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p v-if="invoice.notes" class="border-t border-slate-100 px-5 py-3 text-sm text-slate-600">{{ invoice.notes }}</p>
        </Card>

        <div class="space-y-6">
            <Card title="Pelanggan">
                <Link :href="route('customers.show', customer.id)" class="font-medium text-ink hover:text-brand-600">{{ customer.name }}</Link>
                <p class="mt-1 text-sm text-slate-500">{{ customer.address }}</p>
                <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Tanggal</dt>
                        <dd>{{ formatDate(invoice.issue_date) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Jatuh tempo</dt>
                        <dd :class="invoice.is_overdue ? 'font-medium text-rose-600' : ''">{{ formatDate(invoice.due_date) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Sudah dibayar</dt>
                        <dd class="tabular-nums">{{ formatRupiah(invoice.paid_amount) }}</dd>
                    </div>
                    <div class="flex justify-between font-semibold">
                        <dt>Sisa tagihan</dt>
                        <dd class="tabular-nums" data-testid="outstanding">{{ formatRupiah(invoice.outstanding) }}</dd>
                    </div>
                </dl>
            </Card>
            <Card v-if="payments.length" title="Pembayaran" flush>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="p in payments" :key="p.id" class="px-5 py-3" :class="p.is_void ? 'text-slate-400 line-through' : ''">
                        <div class="flex justify-between gap-2">
                            <Link :href="route('payments.show', p.id)" class="font-medium hover:text-brand-600">{{ p.number }}</Link>
                            <span class="tabular-nums">{{ formatRupiah(p.amount) }}</span>
                        </div>
                        <p class="text-xs text-slate-500">{{ formatDate(p.date) }} · {{ p.account }}</p>
                    </li>
                </ul>
            </Card>
        </div>
    </div>

    <Card v-if="journals.length" class="mt-6" title="Jurnal otomatis" flush><JournalTable :journals="journals" /></Card>

    <ReasonModal
        :show="voiding"
        :title="`Batalkan ${invoice.number}`"
        :url="route('invoices.void', invoice.id)"
        text="Sistem membuat jurnal pembalik bertanggal hari ini. Nomor faktur tetap tercatat dengan status Batal."
        action="Batalkan faktur"
        @close="voiding = false"
    />
</template>
