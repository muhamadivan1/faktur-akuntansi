<script setup lang="ts">
import AgingBar from '@/components/AgingBar.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import ReportSection from '@/components/ReportSection.vue';
import { formatAccounting, formatDate, formatNumber } from '@/lib/format';
import type { Aging, BalanceSheet, IncomeStatement, TrialBalance } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { CheckCircle2, Download, Printer, XCircle } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { route } from 'ziggy-js';

type Tab = 'income' | 'balance' | 'trial' | 'aging';
const props = defineProps<{
    filters: { tab: Tab; from: string; to: string };
    income: IncomeStatement | null;
    balance: BalanceSheet | null;
    trial: TrialBalance | null;
    aging: Aging | null;
    company: string;
}>();

const tabs: { value: Tab; label: string }[] = [
    { value: 'income', label: 'Laba rugi' },
    { value: 'balance', label: 'Neraca' },
    { value: 'trial', label: 'Neraca saldo' },
    { value: 'aging', label: 'Umur piutang' },
];
const f = reactive({ from: props.filters.from, to: props.filters.to });
const go = (tab: Tab) => router.get(route('reports.index'), { tab, from: f.from, to: f.to }, { preserveState: true, replace: true });
const title = computed(() => tabs.find((t) => t.value === props.filters.tab)!.label);
const period = computed(() =>
    props.filters.tab === 'income'
        ? `${formatDate(props.filters.from)} s.d. ${formatDate(props.filters.to)}`
        : props.filters.tab === 'aging'
          ? 'Per hari ini'
          : `Per ${formatDate(props.filters.to)}`,
);
// Laba tidak dijurnal ke ekuitas, jadi ditambahkan sebagai baris hitungan
const equityRows = computed(() =>
    props.balance
        ? [
              ...props.balance.equity,
              { name: 'Laba ditahan (tahun sebelumnya)', balance: props.balance.retained_earnings },
              { name: 'Laba tahun berjalan', balance: props.balance.current_earnings },
          ]
        : [],
);
const buckets = ['current', 'd30', 'd60', 'd90', 'over90'] as const;
const printPage = () => window.print();
</script>

<template>
    <Head :title="title" />
    <PageHeader class="print:hidden" title="Laporan keuangan" subtitle="Dihitung langsung dari jurnal, jadi selalu cocok dengan buku besar.">
        <a :href="route('reports.journals', { from: filters.from, to: filters.to })" class="btn-secondary"><Download class="h-4 w-4" /> Jurnal CSV</a>
        <button type="button" class="btn-secondary" @click="printPage"><Printer class="h-4 w-4" /> Cetak</button>
    </PageHeader>

    <div class="mb-4 flex flex-wrap items-center gap-3 print:hidden">
        <div class="flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-1 text-sm" role="tablist">
            <button
                v-for="t in tabs"
                :key="t.value"
                type="button"
                role="tab"
                :aria-selected="filters.tab === t.value"
                class="rounded-md px-3 py-1.5"
                :class="filters.tab === t.value ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                @click="go(t.value)"
            >
                {{ t.label }}
            </button>
        </div>
        <form v-if="filters.tab !== 'aging'" class="flex flex-wrap items-center gap-2 text-sm" @submit.prevent="go(filters.tab)">
            <template v-if="filters.tab === 'income'">
                <input v-model="f.from" type="date" class="input w-auto" aria-label="Dari tanggal" />
                <span class="text-slate-500">s.d.</span>
            </template>
            <input v-model="f.to" type="date" class="input w-auto" aria-label="Sampai tanggal" />
            <button type="submit" class="btn-secondary">Terapkan</button>
        </form>
    </div>

    <Card flush>
        <header class="border-b border-slate-100 px-5 py-5 text-center">
            <p class="text-sm text-slate-500">{{ company }}</p>
            <h2 class="text-lg font-semibold">{{ title }}</h2>
            <p class="text-sm text-slate-500">{{ period }} · dalam rupiah</p>
        </header>

        <div v-if="income" class="mx-auto max-w-3xl overflow-x-auto pb-6">
            <table class="table-base w-full divide-y-0!">
                <ReportSection title="Pendapatan" :rows="income.revenue" total-label="Total pendapatan" :total="income.total_revenue" />
                <ReportSection title="Beban" :rows="income.expense" total-label="Total beban" :total="income.total_expense" />
                <tbody>
                    <tr class="border-y-2 border-slate-300 text-base font-semibold">
                        <td>{{ income.net_income < 0 ? 'Rugi bersih' : 'Laba bersih' }}</td>
                        <td
                            class="text-right whitespace-nowrap tabular-nums"
                            :class="income.net_income < 0 ? 'text-red-600' : 'text-brand-700'"
                            data-testid="net-income"
                        >
                            {{ formatAccounting(income.net_income) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else-if="balance" class="mx-auto max-w-3xl overflow-x-auto pb-6">
            <table class="table-base w-full divide-y-0!">
                <ReportSection title="Aset" :rows="balance.assets" total-label="Total aset" :total="balance.total_assets" />
                <ReportSection title="Liabilitas" :rows="balance.liabilities" total-label="Total liabilitas" :total="balance.total_liabilities" />
                <ReportSection title="Ekuitas" :rows="equityRows" total-label="Total ekuitas" :total="balance.total_equity" />
                <tbody>
                    <tr class="border-y-2 border-slate-300 text-base font-semibold">
                        <td>Total liabilitas + ekuitas</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ formatAccounting(balance.total_liabilities + balance.total_equity) }}</td>
                    </tr>
                </tbody>
            </table>
            <p class="flex items-center gap-2 px-4 pt-3 text-sm" :class="balance.is_balanced ? 'text-emerald-700' : 'text-red-600'" data-testid="balanced">
                <component :is="balance.is_balanced ? CheckCircle2 : XCircle" class="h-4 w-4" />
                {{ balance.is_balanced ? 'Seimbang: aset = liabilitas + ekuitas' : 'Tidak seimbang, jalankan php artisan ledger:check' }}
            </p>
        </div>

        <div v-else-if="trial" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Akun</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Kredit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="r in trial.rows" :key="r.id">
                        <td class="text-slate-500 tabular-nums">{{ r.code }}</td>
                        <td>
                            <Link :href="route('accounts.ledger', r.id)" class="hover:text-brand-600">{{ r.name }}</Link>
                        </td>
                        <td class="text-right tabular-nums">{{ r.debit ? formatNumber(r.debit) : '' }}</td>
                        <td class="text-right tabular-nums">{{ r.credit ? formatNumber(r.credit) : '' }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-slate-300 font-semibold">
                        <td colspan="2">Total</td>
                        <td class="text-right tabular-nums">{{ formatNumber(trial.total_debit) }}</td>
                        <td class="text-right tabular-nums">{{ formatNumber(trial.total_credit) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <template v-else-if="aging">
            <div class="mx-auto max-w-xl p-5"><AgingBar :totals="aging.totals" /></div>
            <div v-if="aging.rows.length" class="overflow-x-auto border-t border-slate-100">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Pelanggan</th>
                            <th class="text-right">Belum jatuh tempo</th>
                            <th class="text-right">1–30</th>
                            <th class="text-right">31–60</th>
                            <th class="text-right">61–90</th>
                            <th class="text-right">&gt; 90</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in aging.rows" :key="r.customer_id">
                            <td class="min-w-48">
                                <Link :href="route('customers.show', r.customer_id)" class="hover:text-brand-600">{{ r.customer }}</Link>
                            </td>
                            <td v-for="k in buckets" :key="k" class="text-right tabular-nums" :class="r[k] ? '' : 'text-slate-300'">
                                {{ r[k] ? formatNumber(r[k]) : '-' }}
                            </td>
                            <td class="text-right font-medium tabular-nums">{{ formatNumber(r.total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else title="Tidak ada piutang" text="Semua faktur sudah lunas." />
        </template>
    </Card>
</template>
