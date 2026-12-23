<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import InvoiceTable from '@/components/InvoiceTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchInput from '@/components/SearchInput.vue';
import type { InvoiceRow, Option, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ invoices: Paginated<InvoiceRow>; filters: { status: string | null; q: string }; statuses: Option[] }>();

const f = reactive({ ...props.filters });
const tabs = computed(() => [{ value: null, label: 'Semua' }, { value: 'overdue', label: 'Jatuh tempo' }, ...props.statuses]);
const apply = () => router.get(route('invoices.index'), { status: f.status || undefined, q: f.q || undefined }, { preserveState: true, replace: true });
function pick(status: string | null) {
    f.status = status;
    apply();
}
</script>

<template>
    <Head title="Faktur" />
    <PageHeader title="Faktur" subtitle="Draf bebas diubah. Setelah terbit, isi faktur terkunci dan otomatis dijurnal.">
        <Link :href="route('invoices.create')" class="btn-primary"><Plus class="h-4 w-4" /> Faktur baru</Link>
    </PageHeader>
    <Card flush>
        <form class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-3" @submit.prevent="apply">
            <SearchInput v-model="f.q" placeholder="Nomor atau pelanggan" label="Cari faktur" />
            <div class="flex flex-wrap gap-1 text-sm" role="group" aria-label="Filter status">
                <button
                    v-for="t in tabs"
                    :key="t.label"
                    type="button"
                    class="rounded-full px-3 py-1"
                    :class="f.status === t.value ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                    :aria-pressed="f.status === t.value"
                    @click="pick(t.value)"
                >
                    {{ t.label }}
                </button>
            </div>
        </form>
        <InvoiceTable v-if="invoices.data.length" :invoices="invoices.data" />
        <EmptyState v-else title="Tidak ada faktur" text="Ubah filter, atau buat faktur baru." />
        <Pagination :links="invoices.links" :from="invoices.from" :to="invoices.to" :total="invoices.total" />
    </Card>
</template>
