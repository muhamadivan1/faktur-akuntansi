<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import JournalTable from '@/components/JournalTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchInput from '@/components/SearchInput.vue';
import type { JournalRow, Paginated, SharedProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, reactive } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ journals: Paginated<JournalRow>; filters: { q: string; source: string | null } }>();
const isManager = computed(() => usePage<SharedProps>().props.auth.user!.role === 'manager');
const f = reactive({ ...props.filters });
const apply = () => router.get(route('journals.index'), { q: f.q || undefined, source: f.source || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Jurnal" />
    <PageHeader title="Jurnal" subtitle="Jurnal tidak bisa diubah atau dihapus. Kesalahan dikoreksi dengan jurnal pembalik.">
        <Link v-if="isManager" :href="route('journals.create')" class="btn-primary"><Plus class="h-4 w-4" /> Jurnal umum</Link>
    </PageHeader>
    <Card flush>
        <form class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3" @submit.prevent="apply">
            <SearchInput v-model="f.q" placeholder="Nomor atau keterangan" label="Cari jurnal" />
            <select v-model="f.source" class="input w-auto" aria-label="Filter asal" @change="apply">
                <option :value="null">Semua asal</option>
                <option value="invoice">Faktur</option>
                <option value="payment">Pembayaran</option>
                <option value="expense">Pengeluaran</option>
                <option value="manual">Jurnal umum</option>
            </select>
        </form>
        <JournalTable v-if="journals.data.length" :journals="journals.data" />
        <EmptyState v-else title="Tidak ada jurnal" />
        <Pagination :links="journals.links" :from="journals.from" :to="journals.to" :total="journals.total" />
    </Card>
</template>
