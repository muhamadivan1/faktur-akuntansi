<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PaymentTable from '@/components/PaymentTable.vue';
import SearchInput from '@/components/SearchInput.vue';
import type { Paginated, PaymentRow } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ payments: Paginated<PaymentRow>; filters: { q: string } }>();
const q = ref(props.filters.q);
const apply = () => router.get(route('payments.index'), { q: q.value || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Pembayaran" />
    <PageHeader title="Pembayaran masuk" subtitle="Satu transfer boleh melunasi beberapa faktur pelanggan yang sama.">
        <Link :href="route('payments.create')" class="btn-primary"><Plus class="h-4 w-4" /> Catat pembayaran</Link>
    </PageHeader>
    <Card flush>
        <form class="border-b border-slate-100 p-3" @submit.prevent="apply">
            <SearchInput v-model="q" placeholder="Nomor, referensi, pelanggan" label="Cari pembayaran" />
        </form>
        <PaymentTable v-if="payments.data.length" :payments="payments.data" />
        <EmptyState v-else title="Belum ada pembayaran" />
        <Pagination :links="payments.links" :from="payments.from" :to="payments.to" :total="payments.total" />
    </Card>
</template>
