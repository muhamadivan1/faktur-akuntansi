<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatAccounting, formatDate, formatNumber } from '@/lib/format';
import type { AccountOption } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    account: AccountOption & { type_label: string };
    accounts: AccountOption[];
    filters: { from: string; to: string };
    ledger: {
        opening: number;
        closing: number;
        rows: {
            id: number;
            entry_id: number;
            number: string;
            date: string;
            description: string;
            memo: string | null;
            debit: number;
            credit: number;
            balance: number;
        }[];
    };
}>();
const accountId = ref(props.account.id);
const f = reactive({ ...props.filters });
const apply = () => router.get(route('accounts.ledger', accountId.value), { from: f.from, to: f.to }, { replace: true });
</script>

<template>
    <Head :title="`Buku besar ${account.name}`" />
    <PageHeader :title="`${account.code} ${account.name}`" :subtitle="`Buku besar · ${account.type_label}`">
        <Link :href="route('accounts.index')" class="btn-secondary">Semua akun</Link>
    </PageHeader>
    <Card flush>
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3 text-sm" @submit.prevent="apply">
            <select v-model="accountId" class="input w-auto max-w-full" aria-label="Akun" @change="apply">
                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} · {{ a.name }}</option>
            </select>
            <input v-model="f.from" type="date" class="input w-auto" aria-label="Dari tanggal" />
            <span class="text-slate-500">s.d.</span>
            <input v-model="f.to" type="date" class="input w-auto" aria-label="Sampai tanggal" />
            <button type="submit" class="btn-secondary">Terapkan</button>
        </form>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jurnal</th>
                        <th class="min-w-64">Keterangan</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Kredit</th>
                        <th class="text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr class="bg-slate-50 font-medium">
                        <td colspan="5">Saldo awal</td>
                        <td class="text-right tabular-nums">{{ formatAccounting(ledger.opening) }}</td>
                    </tr>
                    <tr v-for="r in ledger.rows" :key="r.id" class="hover:bg-slate-50">
                        <td class="whitespace-nowrap text-slate-600">{{ formatDate(r.date) }}</td>
                        <td class="whitespace-nowrap">
                            <Link :href="route('journals.show', r.entry_id)" class="text-ink hover:text-brand-600">{{ r.number }}</Link>
                        </td>
                        <td>
                            {{ r.description }}<span v-if="r.memo" class="block text-xs text-slate-500">{{ r.memo }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ r.debit ? formatNumber(r.debit) : '' }}</td>
                        <td class="text-right tabular-nums">{{ r.credit ? formatNumber(r.credit) : '' }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums" :class="r.balance < 0 ? 'text-red-600' : ''">
                            {{ formatAccounting(r.balance) }}
                        </td>
                    </tr>
                    <tr class="bg-slate-50 font-semibold">
                        <td colspan="5">Saldo akhir</td>
                        <td class="text-right tabular-nums" data-testid="closing">{{ formatAccounting(ledger.closing) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>
</template>
