<script setup lang="ts">
import Card from '@/components/Card.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDateTime, formatMonth } from '@/lib/format';
import { Head, router, usePage } from '@inertiajs/vue3';
import { AlertCircle, Lock, LockOpen } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

interface PeriodRow {
    period: string;
    journals: number;
    closed_at: string | null;
    closed_by: string | null;
    is_current: boolean;
    blockers: string[];
    can_reopen: boolean;
}
defineProps<{ periods: PeriodRow[] }>();

const errors = computed(() => Object.values(usePage().props.errors as Record<string, string>));
// Konfirmasi dua langkah di baris yang sama (tanpa dialog browser)
const confirming = ref<string | null>(null);
const send = (action: 'close' | 'reopen', period: string) =>
    router.post(route(`periods.${action}`), { period }, { preserveScroll: true, onFinish: () => (confirming.value = null) });
</script>

<template>
    <Head title="Tutup Buku" />
    <PageHeader title="Tutup buku" subtitle="Bulan yang ditutup tidak menerima transaksi baru, sehingga laporan yang sudah dikirim ke direksi tidak berubah." />
    <p v-for="e in errors" :key="e" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ e }}</p>
    <Card flush>
        <ul class="divide-y divide-slate-100">
            <li v-for="p in periods" :key="p.period" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4" :data-period="p.period">
                <span class="grid h-9 w-9 place-items-center rounded-lg" :class="p.closed_at ? 'bg-slate-100 text-slate-500' : 'bg-brand-50 text-brand-700'">
                    <component :is="p.closed_at ? Lock : LockOpen" class="h-4 w-4" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ formatMonth(p.period, true) }}</p>
                    <p class="text-xs text-slate-500">
                        {{ p.journals }} jurnal ·
                        <template v-if="p.closed_at">ditutup {{ p.closed_by }}, {{ formatDateTime(p.closed_at) }}</template>
                        <template v-else>{{ p.is_current ? 'bulan berjalan' : 'terbuka' }}</template>
                    </p>
                    <p v-for="b in p.blockers" :key="b" class="mt-1 flex items-center gap-1.5 text-xs text-amber-700">
                        <AlertCircle class="h-3.5 w-3.5" /> {{ b }}
                    </p>
                </div>
                <template v-if="confirming === p.period">
                    <button type="button" class="btn-secondary" @click="confirming = null">Tidak jadi</button>
                    <button v-if="p.closed_at" type="button" class="btn-danger" @click="send('reopen', p.period)">Ya, buka kembali</button>
                    <button v-else type="button" class="btn-primary" @click="send('close', p.period)">Ya, tutup buku</button>
                </template>
                <button v-else-if="p.can_reopen" type="button" class="btn-secondary" @click="confirming = p.period">Buka kembali</button>
                <button
                    v-else-if="!p.closed_at && !p.is_current"
                    type="button"
                    class="btn-primary"
                    :disabled="p.blockers.length > 0"
                    @click="confirming = p.period"
                >
                    Tutup buku
                </button>
            </li>
        </ul>
    </Card>
</template>
