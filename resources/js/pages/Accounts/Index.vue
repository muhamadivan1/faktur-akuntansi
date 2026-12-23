<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatAccounting } from '@/lib/format';
import type { AccountBalance, AccountType, Option, SharedProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

type Row = AccountBalance & { is_cash: boolean; is_active: boolean; is_system: boolean };
const props = defineProps<{ accounts: Row[]; types: Option<AccountType>[] }>();

const isManager = computed(() => usePage<SharedProps>().props.auth.user!.role === 'manager');
const groups = computed(() => props.types.map((t) => ({ ...t, rows: props.accounts.filter((a) => a.type === t.value) })));

const open = ref(false);
const editing = ref<Row | null>(null);
const blank = { code: '', name: '', type: 'expense' as AccountType, is_cash: false, is_active: true };
const form = useForm({ ...blank });
function openForm(a: Row | null) {
    editing.value = a;
    form.clearErrors();
    Object.assign(form, a ? { code: a.code, name: a.name, type: a.type, is_cash: a.is_cash, is_active: a.is_active } : blank);
    open.value = true;
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('accounts.update', editing.value.id), opts);
    else form.post(route('accounts.store'), opts);
}
</script>

<template>
    <Head title="Akun & Buku Besar" />
    <PageHeader title="Akun & buku besar" subtitle="Klik nama akun untuk melihat mutasi dan saldo berjalannya.">
        <button v-if="isManager" type="button" class="btn-primary" @click="openForm(null)"><Plus class="h-4 w-4" /> Akun baru</button>
    </PageHeader>
    <Card flush>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th class="w-20">Kode</th>
                        <th>Akun</th>
                        <th class="text-right">Saldo (Rp)</th>
                        <th v-if="isManager"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody v-for="g in groups" :key="g.value" class="divide-y divide-slate-100 border-t border-slate-100">
                    <tr class="bg-slate-50">
                        <th :colspan="isManager ? 4 : 3" scope="colgroup" class="font-semibold! text-slate-700!">{{ g.label }}</th>
                    </tr>
                    <tr v-for="a in g.rows" :key="a.id" class="hover:bg-slate-50" :class="a.is_active ? '' : 'opacity-60'">
                        <td class="text-slate-500 tabular-nums">{{ a.code }}</td>
                        <td>
                            <Link :href="route('accounts.ledger', a.id)" class="font-medium text-ink hover:text-brand-600">{{ a.name }}</Link>
                            <span v-if="a.is_cash" class="ml-2 rounded bg-brand-50 px-1.5 py-0.5 text-xs text-brand-700">Kas/bank</span>
                            <span v-if="a.is_system" class="ml-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Sistem</span>
                            <span v-if="!a.is_active" class="ml-2 text-xs text-slate-500">nonaktif</span>
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums" :class="a.balance ? '' : 'text-slate-400'">{{ formatAccounting(a.balance) }}</td>
                        <td v-if="isManager" class="text-right">
                            <button type="button" class="text-sm text-brand-700 hover:underline" @click="openForm(a)">Ubah</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Card>

    <Modal :show="open" :title="editing ? `Ubah akun ${editing.code}` : 'Akun baru'" @close="open = false">
        <form class="space-y-4" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-[7rem_1fr]">
                <FormField label="Kode" for="a-code" :error="form.errors.code"><input id="a-code" v-model="form.code" maxlength="4" class="input" /></FormField>
                <FormField label="Nama akun" for="a-name" :error="form.errors.name"><input id="a-name" v-model="form.name" class="input" /></FormField>
            </div>
            <FormField label="Jenis" for="a-type" :error="form.errors.type" hint="Menentukan akun ini muncul di neraca atau laba rugi.">
                <select id="a-type" v-model="form.type" class="input">
                    <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                </select>
            </FormField>
            <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                <label class="flex items-center gap-2"><input v-model="form.is_cash" type="checkbox" class="accent-brand-600" /> Akun kas/bank</label>
                <label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox" class="accent-brand-600" /> Aktif</label>
            </div>
            <p v-if="form.errors.is_cash" class="text-xs text-red-600">{{ form.errors.is_cash }}</p>
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>
