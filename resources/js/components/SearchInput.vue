<script setup lang="ts">
import { Search } from 'lucide-vue-next';

defineProps<{ placeholder: string; label: string }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="relative min-w-56 flex-1 sm:max-w-xs">
        <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
        <input v-model="model" class="input pl-9" :placeholder="placeholder" :aria-label="label" />
    </div>
</template>
