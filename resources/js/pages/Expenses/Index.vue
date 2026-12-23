<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import ExpenseList from '@/components/ExpenseList.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchInput from '@/components/SearchInput.vue';
import type { AccountOption, ExpenseRow, Option, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { reactive, ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    expenses: Paginated<ExpenseRow>;
    filters: { status: string | null; q: string };
    statuses: Option[];
    accounts: AccountOption[];
    cash_accounts: AccountOption[];
    today: string;
}>();

const f = reactive({ ...props.filters });
const apply = () => router.get(route('expenses.index'), { status: f.status || undefined, q: f.q || undefined }, { preserveState: true, replace: true });

const open = ref(false);
const form = useForm({
    date: props.today,
    vendor: '',
    description: '',
    account_id: null as number | null,
    cash_account_id: props.cash_accounts[0]?.id ?? null,
    amount: null as number | null,
});
const submit = () =>
    form.post(route('expenses.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
</script>

<template>
    <Head title="Pengeluaran" />
    <PageHeader title="Pengeluaran" subtitle="Kas baru berkurang setelah manajer menyetujui. Pengaju tidak bisa menyetujui pengajuannya sendiri.">
        <button type="button" class="btn-primary" @click="open = true"><Plus class="h-4 w-4" /> Ajukan pengeluaran</button>
    </PageHeader>
    <Card flush>
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3" @submit.prevent="apply">
            <SearchInput v-model="f.q" placeholder="Nomor, penerima, keperluan" label="Cari pengeluaran" />
            <select v-model="f.status" class="input w-auto" aria-label="Filter status" @change="apply">
                <option :value="null">Semua status</option>
                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
        </form>
        <ExpenseList v-if="expenses.data.length" :expenses="expenses.data" />
        <EmptyState v-else title="Tidak ada pengeluaran" text="Ubah filter, atau ajukan pengeluaran baru." />
        <Pagination :links="expenses.links" :from="expenses.from" :to="expenses.to" :total="expenses.total" />
    </Card>

    <Modal :show="open" title="Ajukan pengeluaran" @close="open = false">
        <form class="space-y-4" @submit.prevent="submit">
            <FormField label="Keperluan" for="e-desc" :error="form.errors.description">
                <input id="e-desc" v-model="form.description" class="input" placeholder="Contoh: Tagihan internet Desember" />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Dibayarkan kepada" for="e-vendor" :error="form.errors.vendor"
                    ><input id="e-vendor" v-model="form.vendor" class="input"
                /></FormField>
                <FormField label="Jumlah (Rp)" for="e-amount" :error="form.errors.amount"><MoneyInput id="e-amount" v-model="form.amount" /></FormField>
                <FormField label="Akun beban" for="e-account" :error="form.errors.account_id">
                    <select id="e-account" v-model="form.account_id" class="input">
                        <option :value="null" disabled>Pilih akun</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </FormField>
                <FormField label="Dibayar dari" for="e-cash" :error="form.errors.cash_account_id">
                    <select id="e-cash" v-model="form.cash_account_id" class="input">
                        <option v-for="a in cash_accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </FormField>
                <FormField label="Tanggal" for="e-date" :error="form.errors.date"
                    ><input id="e-date" v-model="form.date" type="date" :max="today" class="input"
                /></FormField>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Ajukan</button>
            </div>
        </form>
    </Modal>
</template>
