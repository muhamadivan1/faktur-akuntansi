<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchInput from '@/components/SearchInput.vue';
import { formatRupiah } from '@/lib/format';
import type { Paginated } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

interface CustomerRow {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    tax_number: string | null;
    payment_terms: number;
    is_active: boolean;
    outstanding: number;
}
const props = defineProps<{ customers: Paginated<CustomerRow>; filters: { q: string }; default_terms: number }>();

const q = ref(props.filters.q);
const apply = () => router.get(route('customers.index'), { q: q.value || undefined }, { preserveState: true, replace: true });

const open = ref(false);
const editing = ref<CustomerRow | null>(null);
const blank = () => ({ name: '', email: '', phone: '', address: '', tax_number: '', payment_terms: props.default_terms, is_active: true });
const form = useForm(blank());
function openForm(c: CustomerRow | null) {
    editing.value = c;
    form.clearErrors();
    Object.assign(form, blank(), c ? { ...c, email: c.email ?? '', phone: c.phone ?? '', address: c.address ?? '', tax_number: c.tax_number ?? '' } : {});
    open.value = true;
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('customers.update', editing.value.id), opts);
    else form.post(route('customers.store'), opts);
}
</script>

<template>
    <Head title="Pelanggan" />
    <PageHeader title="Pelanggan" subtitle="Termin pembayaran menentukan jatuh tempo otomatis pada faktur baru.">
        <button type="button" class="btn-primary" @click="openForm(null)"><Plus class="h-4 w-4" /> Pelanggan baru</button>
    </PageHeader>

    <Card flush>
        <form class="border-b border-slate-100 p-3" @submit.prevent="apply">
            <SearchInput v-model="q" placeholder="Cari nama, lalu Enter" label="Cari pelanggan" />
        </form>
        <div v-if="customers.data.length" class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th>Pelanggan</th>
                        <th>Telepon</th>
                        <th>Termin</th>
                        <th class="text-right">Belum dibayar</th>
                        <th><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="c in customers.data" :key="c.id" class="hover:bg-slate-50" :class="c.is_active ? '' : 'opacity-60'">
                        <td>
                            <Link :href="route('customers.show', c.id)" class="font-medium text-ink hover:text-brand-600">{{ c.name }}</Link>
                            <span class="block text-xs text-slate-500">{{ c.email ?? '-' }}<template v-if="!c.is_active"> · nonaktif</template></span>
                        </td>
                        <td class="whitespace-nowrap text-slate-600">{{ c.phone ?? '-' }}</td>
                        <td class="whitespace-nowrap text-slate-600">{{ c.payment_terms }} hari</td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            <span v-if="c.outstanding">{{ formatRupiah(c.outstanding) }}</span>
                            <span v-else class="text-slate-400">-</span>
                        </td>
                        <td class="text-right"><button type="button" class="text-sm text-brand-700 hover:underline" @click="openForm(c)">Ubah</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else title="Pelanggan tidak ditemukan" text="Coba kata kunci lain, atau tambahkan pelanggan baru." />
        <Pagination :links="customers.links" :from="customers.from" :to="customers.to" :total="customers.total" />
    </Card>

    <Modal :show="open" :title="editing ? 'Ubah pelanggan' : 'Pelanggan baru'" @close="open = false">
        <form class="space-y-4" @submit.prevent="submit">
            <FormField label="Nama perusahaan" for="c-name" :error="form.errors.name"><input id="c-name" v-model="form.name" class="input" /></FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Email penagihan" for="c-email" :error="form.errors.email">
                    <input id="c-email" v-model="form.email" type="email" class="input" />
                </FormField>
                <FormField label="Telepon" for="c-phone" :error="form.errors.phone"><input id="c-phone" v-model="form.phone" class="input" /></FormField>
                <FormField label="NPWP (opsional)" for="c-tax" :error="form.errors.tax_number">
                    <input id="c-tax" v-model="form.tax_number" class="input" />
                </FormField>
                <FormField label="Termin (hari)" for="c-terms" :error="form.errors.payment_terms">
                    <input id="c-terms" v-model.number="form.payment_terms" type="number" min="0" max="180" class="input" />
                </FormField>
            </div>
            <FormField label="Alamat" for="c-address" :error="form.errors.address">
                <textarea id="c-address" v-model="form.address" rows="2" class="input" />
            </FormField>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.is_active" type="checkbox" class="accent-brand-600" /> Aktif (bisa dipilih di faktur baru)</label
            >
            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <button type="button" class="btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn-primary" :disabled="form.processing">Simpan</button>
            </div>
        </form>
    </Modal>
</template>
