<script setup lang="ts">
import { formatRupiahShort } from '@/lib/format';
import type { AgingTotals } from '@/types';
import { computed } from 'vue';

/** Batang umur piutang: makin merah makin lama terlambat. */
const props = defineProps<{ totals: AgingTotals }>();

const buckets = computed(() =>
    [
        { key: 'current', label: 'Belum jatuh tempo', value: props.totals.current, color: 'bg-teal-600' },
        { key: 'd30', label: 'Lewat 1–30 hari', value: props.totals.d30, color: 'bg-amber-400' },
        { key: 'd60', label: 'Lewat 31–60 hari', value: props.totals.d60, color: 'bg-orange-500' },
        { key: 'd90', label: 'Lewat 61–90 hari', value: props.totals.d90, color: 'bg-red-500' },
        { key: 'over90', label: 'Lebih dari 90 hari', value: props.totals.over90, color: 'bg-red-800' },
    ].map((b) => ({ ...b, width: props.totals.total ? (b.value / props.totals.total) * 100 : 0 })),
);
</script>

<template>
    <div>
        <div class="flex h-3 gap-0.5 overflow-hidden rounded-full bg-slate-100">
            <div v-for="b in buckets.filter((x) => x.value > 0)" :key="b.key" :class="b.color" :style="{ width: `${b.width}%` }" />
        </div>
        <ul class="mt-4 space-y-2 text-sm">
            <li v-for="b in buckets" :key="b.key" class="flex items-center gap-2">
                <span class="h-2.5 w-2.5 rounded-sm" :class="b.color" />
                <span class="text-slate-600">{{ b.label }}</span>
                <span class="ml-auto tabular-nums" :class="b.value ? '' : 'text-slate-400'">{{ formatRupiahShort(b.value) }}</span>
            </li>
        </ul>
    </div>
</template>
