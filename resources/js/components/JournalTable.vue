<script setup lang="ts">
import { formatDate, formatRupiah } from '@/lib/format';
import type { JournalRow } from '@/types';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

/** Daftar jurnal ringkas; dipakai di halaman jurnal serta detail faktur dan pembayaran. */
defineProps<{ journals: JournalRow[] }>();

const sourceLabel = { invoice: 'Faktur', payment: 'Pembayaran', expense: 'Pengeluaran' };
</script>

<template>
    <div class="overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Tanggal</th>
                    <th class="min-w-64">Keterangan</th>
                    <th>Asal</th>
                    <th class="text-right">Jumlah</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="j in journals" :key="j.id" class="hover:bg-slate-50">
                    <td class="whitespace-nowrap">
                        <Link :href="route('journals.show', j.id)" class="font-medium text-ink hover:text-brand-600">{{ j.number }}</Link>
                    </td>
                    <td class="whitespace-nowrap text-slate-600">{{ formatDate(j.date) }}</td>
                    <td>
                        {{ j.description }}
                        <span v-if="j.is_reversal" class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-800">Pembalik</span>
                    </td>
                    <td class="whitespace-nowrap text-slate-600">{{ j.source_type ? sourceLabel[j.source_type] : 'Jurnal umum' }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(j.total) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
