<script setup lang="ts">
import { formatAccounting } from '@/lib/format';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

/** Satu kelompok di laba rugi / neraca: judul, baris akun, lalu subtotal. */
defineProps<{ title: string; rows: { id?: number; code?: string; name: string; balance: number }[]; totalLabel: string; total: number }>();
</script>

<template>
    <tbody>
        <tr>
            <th colspan="2" scope="colgroup" class="pt-5! text-sm! font-semibold! text-ink!">{{ title }}</th>
        </tr>
        <tr v-for="r in rows" :key="r.code ?? r.name">
            <td class="py-1.5! pl-8!">
                <Link v-if="r.id" :href="route('accounts.ledger', r.id)" class="hover:text-brand-600"
                    ><span class="mr-2 text-slate-400 tabular-nums">{{ r.code }}</span
                    >{{ r.name }}</Link
                >
                <template v-else>{{ r.name }}</template>
            </td>
            <td class="py-1.5! text-right whitespace-nowrap tabular-nums">{{ formatAccounting(r.balance) }}</td>
        </tr>
        <tr class="border-t border-slate-200 font-medium">
            <td class="pl-8!">{{ totalLabel }}</td>
            <td class="text-right whitespace-nowrap tabular-nums">{{ formatAccounting(total) }}</td>
        </tr>
    </tbody>
</template>
