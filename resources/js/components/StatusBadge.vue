<script setup lang="ts">
import { computed } from 'vue';

/** Badge status faktur dan pengeluaran. Faktur terlambat ditandai khusus walau statusnya masih "Terbit". */
const props = defineProps<{ status: string; label: string; overdue?: boolean }>();

const tones: Record<string, string> = {
    draft: 'bg-slate-100 text-slate-700 ring-slate-200',
    issued: 'bg-sky-50 text-sky-700 ring-sky-200',
    partial: 'bg-violet-50 text-violet-700 ring-violet-200',
    paid: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    void: 'bg-slate-50 text-slate-500 ring-slate-200 line-through',
    submitted: 'bg-amber-50 text-amber-800 ring-amber-200',
    approved: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    rejected: 'bg-rose-50 text-rose-700 ring-rose-200',
    overdue: 'bg-rose-50 text-rose-700 ring-rose-200',
};
const base = 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset';
const tone = computed(() => tones[props.status] ?? tones.draft);
</script>

<template>
    <span class="inline-flex flex-wrap gap-1">
        <span :class="[base, tone]" :data-status="status">{{ label }}</span>
        <span v-if="overdue" :class="[base, tones.overdue]">Jatuh tempo</span>
    </span>
</template>
