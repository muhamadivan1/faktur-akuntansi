<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

/**
 * Dialog "wajib isi alasan" untuk aksi yang mengoreksi pembukuan:
 * batalkan faktur, batalkan pembayaran, balik jurnal, tolak pengeluaran.
 */
const props = withDefaults(defineProps<{ show: boolean; title: string; url: string; text: string; action: string; field?: 'reason' | 'note' }>(), {
    field: 'reason',
});
const emit = defineEmits<{ close: [] }>();

const form = useForm({ reason: '' });
// Server memakai nama kolom berbeda (reason/note), pesan error dibaca dari nama yang dikirim
const error = computed(() => {
    const e = form.errors as Record<string, string | undefined>;
    return e[props.field] ?? e.status ?? e.date;
});
watch(
    () => props.show,
    (open) => {
        if (!open) return;
        form.reset();
        form.clearErrors();
    },
);
const submit = () => form.transform((d) => ({ [props.field]: d.reason })).post(props.url, { preserveScroll: true, onSuccess: () => emit('close') });
</script>

<template>
    <Modal :show="show" :title="title" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="submit">
            <p class="text-sm text-slate-600">{{ text }}</p>
            <FormField label="Alasan" for="reason" :error="error" hint="Minimal 5 karakter, tersimpan di riwayat.">
                <textarea id="reason" v-model="form.reason" rows="2" class="input" required />
            </FormField>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-secondary" @click="emit('close')">Kembali</button>
                <button type="submit" class="btn-danger" :disabled="form.processing">{{ action }}</button>
            </div>
        </form>
    </Modal>
</template>
