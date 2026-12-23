<script setup lang="ts">
import { formatDate, formatNumber, formatPercent, formatRupiah } from '@/lib/format';
import type { InvoiceDetail } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from 'lucide-vue-next';
import { computed } from 'vue';
import { route } from 'ziggy-js';

/** Faktur versi cetak A4 (tanpa layout aplikasi). Simpan sebagai PDF lewat dialog cetak browser. */
const props = defineProps<{
    invoice: InvoiceDetail;
    customer: { name: string; address: string | null; email: string | null; phone: string | null; tax_number: string | null };
    company: { name: string; address: string; contact: string; bank: string };
}>();

// Tanda air agar draf atau faktur batal tidak terkirim sebagai tagihan resmi
const watermark = computed(() => ({ draft: 'DRAF', void: 'BATAL', paid: 'LUNAS' })[props.invoice.status as string] ?? null);
const printPage = () => window.print();
</script>

<template>
    <Head :title="invoice.number ?? 'Draf faktur'" />
    <div class="min-h-screen bg-slate-100 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-between px-4 print:hidden">
            <Link :href="route('invoices.show', invoice.id)" class="btn-secondary"><ArrowLeft class="h-4 w-4" /> Kembali</Link>
            <button type="button" class="btn-primary" @click="printPage"><Printer class="h-4 w-4" /> Cetak / simpan PDF</button>
        </div>
        <article class="relative mx-auto max-w-[210mm] overflow-hidden bg-white p-6 text-sm shadow-sm sm:p-12 print:p-0 print:shadow-none">
            <p
                v-if="watermark"
                class="pointer-events-none absolute inset-0 grid -rotate-12 place-items-center text-8xl font-bold text-slate-900/5"
                aria-hidden="true"
            >
                {{ watermark }}
            </p>
            <header class="flex flex-wrap justify-between gap-6 border-b-2 border-brand-600 pb-6">
                <div>
                    <p class="text-lg font-semibold text-ink">{{ company.name }}</p>
                    <p class="mt-1 max-w-xs text-slate-600">{{ company.address }}</p>
                    <p class="text-slate-600">{{ company.contact }}</p>
                </div>
                <div class="sm:text-right">
                    <h1 class="text-2xl font-semibold text-brand-700">FAKTUR</h1>
                    <p class="mt-1 font-medium">{{ invoice.number ?? 'Belum bernomor' }}</p>
                    <p class="text-slate-600">Tanggal {{ formatDate(invoice.issue_date) }}</p>
                    <p class="text-slate-600">Jatuh tempo {{ formatDate(invoice.due_date) }}</p>
                </div>
            </header>
            <section class="mt-6">
                <p class="text-slate-500">Ditagihkan kepada</p>
                <p class="font-semibold text-ink">{{ customer.name }}</p>
                <p class="text-slate-600">{{ customer.address }}</p>
                <p v-if="customer.tax_number" class="text-slate-600">NPWP {{ customer.tax_number }}</p>
            </section>
            <table class="mt-6 w-full">
                <thead class="border-b border-slate-300 text-left text-slate-500">
                    <tr>
                        <th class="py-2 font-medium">Uraian</th>
                        <th class="py-2 text-right font-medium">Jumlah</th>
                        <th class="py-2 text-right font-medium">Harga</th>
                        <th class="py-2 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="i in invoice.items" :key="i.id">
                        <td class="py-2.5 pr-4">{{ i.description }}</td>
                        <td class="py-2.5 text-right tabular-nums">{{ formatNumber(i.quantity) }}</td>
                        <td class="py-2.5 pl-4 text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.unit_price) }}</td>
                        <td class="py-2.5 pl-4 text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.line_total) }}</td>
                    </tr>
                </tbody>
            </table>
            <dl class="mt-4 ml-auto w-full max-w-xs space-y-1.5 border-t border-slate-300 pt-3">
                <div class="flex justify-between">
                    <dt class="text-slate-600">Subtotal</dt>
                    <dd class="tabular-nums">{{ formatRupiah(invoice.subtotal) }}</dd>
                </div>
                <div v-if="invoice.tax_amount" class="flex justify-between">
                    <dt class="text-slate-600">PPN {{ formatPercent(invoice.tax_rate) }}</dt>
                    <dd class="tabular-nums">{{ formatRupiah(invoice.tax_amount) }}</dd>
                </div>
                <div class="flex justify-between text-base font-semibold">
                    <dt>Total</dt>
                    <dd class="tabular-nums">{{ formatRupiah(invoice.total) }}</dd>
                </div>
                <div v-if="invoice.paid_amount && invoice.outstanding" class="flex justify-between">
                    <dt class="text-slate-600">Sisa tagihan</dt>
                    <dd class="tabular-nums">{{ formatRupiah(invoice.outstanding) }}</dd>
                </div>
            </dl>
            <footer class="mt-10 border-t border-slate-200 pt-4 text-slate-600">
                <p>
                    Pembayaran ke <b class="text-ink">{{ company.bank }}</b>
                </p>
                <p v-if="invoice.notes" class="mt-1">{{ invoice.notes }}</p>
            </footer>
        </article>
    </div>
</template>
