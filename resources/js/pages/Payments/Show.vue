<script setup lang="ts">
import Card from '@/components/Card.vue';
import JournalTable from '@/components/JournalTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import ReasonModal from '@/components/ReasonModal.vue';
import { formatDate, formatDateTime, formatRupiah } from '@/lib/format';
import type { JournalRow, PaymentRow } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { XCircle } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

defineProps<{
    payment: PaymentRow & { creator: string; created_at: string; voided_at: string | null; void_reason: string | null };
    allocations: { invoice_id: number; number: string; invoice_total: number; amount: number }[];
    journals: JournalRow[];
    can: { void: boolean };
}>();
const voiding = ref(false);
</script>

<template>
    <Head :title="payment.number" />
    <PageHeader :title="payment.number" :subtitle="`Dicatat ${payment.creator} · ${formatDateTime(payment.created_at)}`">
        <button v-if="can.void" type="button" class="btn-secondary" @click="voiding = true"><XCircle class="h-4 w-4" /> Batalkan</button>
    </PageHeader>
    <p v-if="payment.is_void" class="mb-4 rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-700">
        Dibatalkan {{ formatDateTime(payment.voided_at) }}: <b>{{ payment.void_reason }}</b>
    </p>
    <div class="grid gap-6 lg:grid-cols-[19rem_1fr]">
        <Card>
            <p class="text-xs font-medium text-slate-500">Jumlah diterima</p>
            <p class="text-2xl font-semibold tabular-nums" :class="payment.is_void ? 'text-slate-400 line-through' : 'text-ink'">
                {{ formatRupiah(payment.amount) }}
            </p>
            <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                <div>
                    <dt class="text-slate-500">Dari</dt>
                    <dd>
                        <Link :href="route('customers.show', payment.customer.id)" class="font-medium hover:text-brand-600">{{ payment.customer.name }}</Link>
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500">Masuk ke</dt>
                    <dd>{{ payment.account }}, {{ formatDate(payment.date) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">Referensi</dt>
                    <dd>{{ payment.reference ?? '-' }}</dd>
                </div>
            </dl>
        </Card>
        <Card title="Dialokasikan ke" flush>
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Faktur</th>
                            <th class="text-right">Total faktur</th>
                            <th class="text-right">Dibayar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="a in allocations" :key="a.invoice_id">
                            <td>
                                <Link :href="route('invoices.show', a.invoice_id)" class="font-medium text-ink hover:text-brand-600">{{ a.number }}</Link>
                            </td>
                            <td class="text-right whitespace-nowrap text-slate-600 tabular-nums">{{ formatRupiah(a.invoice_total) }}</td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(a.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </div>
    <Card class="mt-6" title="Jurnal otomatis" flush><JournalTable :journals="journals" /></Card>
    <ReasonModal
        :show="voiding"
        :title="`Batalkan ${payment.number}`"
        :url="route('payments.void', payment.id)"
        text="Sisa tagihan faktur dikembalikan dan kas dikoreksi dengan jurnal pembalik bertanggal hari ini."
        action="Batalkan pembayaran"
        @close="voiding = false"
    />
</template>
