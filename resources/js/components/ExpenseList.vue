<script setup lang="ts">
import ReasonModal from '@/components/ReasonModal.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import type { ExpenseRow } from '@/types';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { route } from 'ziggy-js';

/** Tabel pengeluaran dengan tombol setujui/tolak; dipakai di halaman Pengeluaran dan Dashboard. */
defineProps<{ expenses: ExpenseRow[]; hideStatus?: boolean }>();

const rejecting = ref<ExpenseRow | null>(null);
const busy = ref<number | null>(null);
function approve(e: ExpenseRow) {
    busy.value = e.id;
    router.post(route('expenses.approve', e.id), {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}
</script>

<template>
    <div class="overflow-x-auto">
        <table class="table-base">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th class="min-w-56">Keperluan</th>
                    <th>Akun</th>
                    <th v-if="!hideStatus">Status</th>
                    <th class="text-right">Jumlah</th>
                    <th><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="e in expenses" :key="e.id" :data-expense="e.number">
                    <td class="whitespace-nowrap">
                        <span class="font-medium">{{ e.number }}</span>
                        <span class="block text-xs text-slate-500">{{ formatDate(e.date) }}</span>
                    </td>
                    <td>
                        {{ e.description }}
                        <span class="block text-xs text-slate-500">{{ e.vendor }} · diajukan {{ e.creator }}</span>
                        <span v-if="e.review_note" class="block text-xs text-rose-600">Ditolak {{ e.reviewer }}: {{ e.review_note }}</span>
                    </td>
                    <td class="min-w-40 text-slate-600">
                        {{ e.account }}
                        <span class="block text-xs text-slate-500">dari {{ e.cash_account }}</span>
                    </td>
                    <td v-if="!hideStatus"><StatusBadge :status="e.status" :label="e.status_label" /></td>
                    <td class="text-right whitespace-nowrap tabular-nums">{{ formatRupiah(e.amount) }}</td>
                    <td class="text-right whitespace-nowrap">
                        <template v-if="e.can_review">
                            <button type="button" class="btn-secondary px-2.5 py-1 text-xs" @click="rejecting = e">Tolak</button>
                            <button type="button" class="ml-1.5 btn-primary px-2.5 py-1 text-xs" :disabled="busy === e.id" @click="approve(e)">Setujui</button>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>
        <ReasonModal
            :show="rejecting !== null"
            :title="`Tolak ${rejecting?.number ?? ''}`"
            :url="rejecting ? route('expenses.reject', rejecting.id) : ''"
            text="Pengaju menerima notifikasi berisi alasan ini. Pengeluaran yang ditolak tidak dijurnal."
            action="Tolak pengeluaran"
            field="note"
            @close="rejecting = null"
        />
    </div>
</template>
