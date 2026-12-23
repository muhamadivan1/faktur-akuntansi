<script setup lang="ts">
import { formatNumber } from '@/lib/format';
import { computed } from 'vue';

/** Input rupiah dengan pemisah ribuan saat diketik. Nilainya tetap angka utuh (atau null bila kosong). */
defineProps<{ id?: string; label?: string; placeholder?: string }>();
const model = defineModel<number | null>({ required: true });

const show = (v: number | null | undefined) => (v === null || v === undefined ? '' : formatNumber(v));
const text = computed(() => show(model.value));

function onInput(e: Event) {
    const el = e.target as HTMLInputElement;
    const digits = el.value.replace(/\D/g, '').slice(0, 13);
    const value = digits ? Number(digits) : null;
    model.value = value;
    el.value = show(value); // huruf yang tidak sah langsung hilang walau nilainya tidak berubah
}
</script>

<template>
    <input
        :id="id"
        :value="text"
        inputmode="numeric"
        autocomplete="off"
        class="input text-right tabular-nums"
        :aria-label="label"
        :placeholder="placeholder ?? '0'"
        @input="onInput"
    />
</template>
