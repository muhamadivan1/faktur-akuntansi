<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import type { InvoiceRow } from '@/types';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

/** Tabel faktur; kolom pelanggan disembunyikan di halaman detail pelanggan. */
defineProps<{ invoices: InvoiceRow[]; hideCustomer?: boolean }>();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th v-if="!hideCustomer">Pelanggan</th>
                    <th>Tanggal</th>
                    <th>Jatuh tempo</th>
                    <th>Status</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Sisa</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="i in invoices" :key="i.id" class="hover:bg-slate-50">
                    <td class="whitespace-nowrap">
                        <Link :href="route('invoices.show', i.id)" class="font-medium text-ink hover:text-brand-600">{{ i.number ?? 'Draf' }}</Link>
                    </td>
                    <td v-if="!hideCustomer" class="min-w-48">{{ i.customer.name }}</td>
                    <td class="whitespace-nowrap text-slate-600">{{ formatDate(i.issue_date) }}</td>
                    <td class="whitespace-nowrap" :class="i.is_overdue ? 'font-medium text-rose-600' : 'text-slate-600'">{{ formatDate(i.due_date) }}</td>
                    <td><StatusBadge :status="i.status" :label="i.status_label" :overdue="i.is_overdue" /></td>
                    <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(i.total) }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums">
                        <span v-if="i.outstanding">{{ formatRupiah(i.outstanding) }}</span>
                        <span v-else class="text-slate-400">-</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
