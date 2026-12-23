<script setup lang="ts">
import { formatDate, formatRupiah } from '@/lib/format';
import type { PaymentRow } from '@/types';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

defineProps<{ payments: PaymentRow[]; hideCustomer?: boolean }>();
</script>

<template>
    <div class="overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Tanggal</th>
                    <th v-if="!hideCustomer">Pelanggan</th>
                    <th>Masuk ke</th>
                    <th>Referensi</th>
                    <th class="text-right">Jumlah</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="p in payments" :key="p.id" class="hover:bg-slate-50">
                    <td class="whitespace-nowrap">
                        <Link :href="route('payments.show', p.id)" class="font-medium text-ink hover:text-brand-600">{{ p.number }}</Link>
                        <span v-if="p.is_void" class="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-500">Batal</span>
                    </td>
                    <td class="whitespace-nowrap text-slate-600">{{ formatDate(p.date) }}</td>
                    <td v-if="!hideCustomer" class="min-w-48">{{ p.customer.name }}</td>
                    <td class="whitespace-nowrap text-slate-600">{{ p.account }}</td>
                    <td class="text-slate-600">{{ p.reference ?? '-' }}</td>
                    <td class="text-right whitespace-nowrap tabular-nums" :class="p.is_void ? 'text-slate-400 line-through' : ''">
                        {{ formatRupiah(p.amount) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
