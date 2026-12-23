<script setup lang="ts">
import AgingBar from '@/components/AgingBar.vue';
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import ExpenseList from '@/components/ExpenseList.vue';
import StatCard from '@/components/StatCard.vue';
import { formatDate, formatMonth, formatRupiah, formatRupiahShort } from '@/lib/format';
import type { AgingTotals, ExpenseRow, InvoiceRow, SharedProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { BarElement, CategoryScale, Chart as ChartJS, Legend, LinearScale, Tooltip } from 'chart.js';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import { route } from 'ziggy-js';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip, Legend);

const props = defineProps<{
    summary: { period: string; cash: number; receivable: number; overdue: number; revenue: number; net_income: number; draft_count: number };
    cash_accounts: { id: number; name: string; balance: number }[];
    monthly: { period: string; revenue: number; expense: number }[];
    aging: AgingTotals;
    overdue_invoices: InvoiceRow[];
    pending_count: number;
    pending_expenses: ExpenseRow[];
}>();

const user = computed(() => usePage<SharedProps>().props.auth.user!);
const greeting = computed(() => {
    const h = Number(new Intl.DateTimeFormat('id-ID', { hour: 'numeric', hour12: false, timeZone: 'Asia/Jakarta' }).format(new Date()));
    return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
});

const chartData = computed(() => ({
    labels: props.monthly.map((m) => formatMonth(m.period)),
    datasets: [
        { label: 'Pendapatan', data: props.monthly.map((m) => m.revenue), backgroundColor: '#0f766e', borderRadius: 4 },
        { label: 'Beban', data: props.monthly.map((m) => m.expense), backgroundColor: '#f59e0b', borderRadius: 4 },
    ],
}));
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: 'bottom' as const, labels: { boxWidth: 12 } },
        tooltip: {
            callbacks: { label: (c: { dataset: { label?: string }; parsed: { y: number | null } }) => `${c.dataset.label}: ${formatRupiah(c.parsed.y ?? 0)}` },
        },
    },
    scales: { x: { grid: { display: false } }, y: { ticks: { callback: (v: string | number) => formatRupiahShort(Number(v)) } } },
};
</script>

<template>
    <Head title="Dashboard" />
    <div class="mb-6">
        <h1 class="text-xl font-semibold">{{ greeting }}, {{ user.name.split(' ')[0] }}</h1>
        <p class="mt-1 text-sm text-slate-500">Posisi keuangan per hari ini · {{ formatMonth(summary.period, true) }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Kas & bank" :value="formatRupiahShort(summary.cash)" :hint="`${cash_accounts.length} rekening`" />
        <StatCard
            label="Piutang"
            :value="formatRupiahShort(summary.receivable)"
            :hint="summary.draft_count ? `${summary.draft_count} draf faktur belum terbit` : 'Semua faktur sudah terbit'"
            :href="route('reports.index', { tab: 'aging' })"
        />
        <StatCard
            label="Lewat jatuh tempo"
            :value="formatRupiahShort(summary.overdue)"
            :tone="summary.overdue ? 'danger' : 'success'"
            hint="Perlu ditagih"
            :href="route('invoices.index', { status: 'overdue' })"
        />
        <StatCard
            label="Laba bulan ini"
            :value="formatRupiahShort(summary.net_income)"
            :tone="summary.net_income < 0 ? 'danger' : 'default'"
            :hint="`Pendapatan ${formatRupiahShort(summary.revenue)}`"
            :href="route('reports.index')"
        />
    </div>

    <Card v-if="pending_count" class="mt-6" :title="`Pengeluaran menunggu persetujuan (${pending_count})`" flush>
        <template #action>
            <Link :href="route('expenses.index', { status: 'submitted' })" class="text-sm text-brand-700 hover:underline">Lihat semua</Link>
        </template>
        <ExpenseList :expenses="pending_expenses" hide-status />
    </Card>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <Card class="xl:col-span-2" title="Pendapatan dan beban (6 bulan)">
            <div class="h-72"><Bar :data="chartData" :options="chartOptions" /></div>
        </Card>
        <Card title="Umur piutang"><AgingBar :totals="aging" /></Card>

        <Card class="xl:col-span-2" title="Faktur paling lama terlambat" flush>
            <ul v-if="overdue_invoices.length" class="divide-y divide-slate-100">
                <li v-for="i in overdue_invoices" :key="i.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-sm">
                    <div class="min-w-0 flex-1">
                        <Link :href="route('invoices.show', i.id)" class="font-medium text-ink hover:text-brand-600">{{ i.customer.name }}</Link>
                        <p class="text-xs text-slate-500">
                            {{ i.number }} · jatuh tempo <span class="text-rose-600">{{ formatDate(i.due_date) }}</span>
                        </p>
                    </div>
                    <span class="font-medium tabular-nums">{{ formatRupiah(i.outstanding) }}</span>
                    <Link :href="route('payments.create', { invoice: i.id })" class="btn-secondary px-2.5 py-1 text-xs">Catat bayar</Link>
                </li>
            </ul>
            <EmptyState v-else title="Tidak ada faktur terlambat" text="Semua pelanggan membayar tepat waktu." />
        </Card>
        <Card title="Saldo kas & bank" flush>
            <ul class="divide-y divide-slate-100 text-sm">
                <li v-for="a in cash_accounts" :key="a.id" class="flex justify-between gap-3 px-5 py-3">
                    <Link :href="route('accounts.ledger', a.id)" class="text-ink hover:text-brand-600">{{ a.name }}</Link>
                    <span class="font-medium tabular-nums" :class="a.balance < 0 ? 'text-red-600' : ''">{{ formatRupiah(a.balance) }}</span>
                </li>
            </ul>
        </Card>
    </div>
</template>
