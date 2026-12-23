<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import ReasonModal from '@/components/ReasonModal.vue';
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import type { JournalRow } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ExternalLink, Undo2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    journal: JournalRow & {
        creator: string;
        created_at: string;
        reversal_of: { id: number; number: string } | null;
        reversed_by: { id: number; number: string } | null;
        lines: { id: number; debit: number; credit: number; memo: string | null; account: { id: number; code: string; name: string } }[];
    };
    can: { reverse: boolean };
}>();
const reversing = ref(false);
const sourceHref = computed(() => {
    const j = props.journal;
    if (j.source_type === 'invoice') return route('invoices.show', j.source_id!);
    if (j.source_type === 'payment') return route('payments.show', j.source_id!);
    // Pengeluaran tidak punya halaman detail, jadi buka daftarnya dengan pencarian nomor
    return j.source_type === 'expense' ? route('expenses.index', { q: j.description.match(/EXP-\d+-\d+/)?.[0] }) : null;
});
</script>

<template>
    <Head :title="journal.number" />
    <PageHeader :title="journal.number" :subtitle="journal.description">
        <Link v-if="sourceHref" :href="sourceHref" class="btn-secondary"><ExternalLink class="h-4 w-4" /> Buka dokumen asal</Link>
        <button v-if="can.reverse" type="button" class="btn-secondary" @click="reversing = true"><Undo2 class="h-4 w-4" /> Balik jurnal</button>
    </PageHeader>
    <p v-if="journal.reversed_by" class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Jurnal ini sudah dibalik oleh
        <Link :href="route('journals.show', journal.reversed_by.id)" class="font-medium underline">{{ journal.reversed_by.number }}</Link>.
    </p>
    <p v-if="journal.reversal_of" class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Jurnal pembalik untuk
        <Link :href="route('journals.show', journal.reversal_of.id)" class="font-medium underline">{{ journal.reversal_of.number }}</Link>.
    </p>
    <Card flush>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Akun</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Kredit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="l in journal.lines" :key="l.id">
                        <!-- Baris kredit menjorok ke dalam, sesuai kebiasaan penulisan jurnal -->
                        <td :class="l.credit ? 'pl-12!' : ''">
                            <Link :href="route('accounts.ledger', l.account.id)" class="hover:text-brand-600"
                                ><span class="text-slate-500 tabular-nums">{{ l.account.code }}</span> {{ l.account.name }}</Link
                            >
                            <span v-if="l.memo" class="block text-xs text-slate-500">{{ l.memo }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ l.debit ? formatNumber(l.debit) : '' }}</td>
                        <td class="text-right tabular-nums">{{ l.credit ? formatNumber(l.credit) : '' }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t border-slate-200 font-semibold">
                        <td>Total</td>
                        <td class="text-right tabular-nums">{{ formatNumber(journal.total) }}</td>
                        <td class="text-right tabular-nums">{{ formatNumber(journal.total) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </Card>
    <p class="mt-3 text-xs text-slate-500">
        Tanggal {{ formatDate(journal.date) }} · diposting {{ journal.creator }}, {{ formatDateTime(journal.created_at) }}
    </p>
    <ReasonModal
        :show="reversing"
        :title="`Balik ${journal.number}`"
        :url="route('journals.reverse', journal.id)"
        text="Sistem membuat jurnal baru dengan debit dan kredit ditukar, bertanggal hari ini. Jurnal asal tetap ada."
        action="Buat jurnal pembalik"
        @close="reversing = false"
    />
</template>
