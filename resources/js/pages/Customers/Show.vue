<script setup lang="ts">
import Card from '@/components/Card.vue';
import EmptyState from '@/components/EmptyState.vue';
import InvoiceTable from '@/components/InvoiceTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaymentTable from '@/components/PaymentTable.vue';
import StatCard from '@/components/StatCard.vue';
import { formatRupiah } from '@/lib/format';
import type { InvoiceRow, PaymentRow } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Wallet } from 'lucide-vue-next';
import { route } from 'ziggy-js';

defineProps<{
    customer: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        address: string | null;
        tax_number: string | null;
        payment_terms: number;
        is_active: boolean;
    };
    invoices: InvoiceRow[];
    payments: PaymentRow[];
    outstanding: number;
    overdue: number;
}>();
</script>

<template>
    <Head :title="customer.name" />
    <PageHeader :title="customer.name" :subtitle="[customer.address, customer.email, customer.phone].filter(Boolean).join(' · ')">
        <Link v-if="outstanding" :href="route('payments.create', { customer: customer.id })" class="btn-secondary"
            ><Wallet class="h-4 w-4" /> Catat pembayaran</Link
        >
        <Link v-if="customer.is_active" :href="route('invoices.create', { customer: customer.id })" class="btn-primary"
            ><Plus class="h-4 w-4" /> Faktur baru</Link
        >
    </PageHeader>

    <div class="grid gap-4 sm:grid-cols-3">
        <StatCard label="Belum dibayar" :value="formatRupiah(outstanding)" />
        <StatCard label="Lewat jatuh tempo" :value="formatRupiah(overdue)" :tone="overdue ? 'danger' : 'default'" />
        <StatCard label="Termin" :value="`${customer.payment_terms} hari`" :hint="customer.tax_number ? `NPWP ${customer.tax_number}` : undefined" />
    </div>

    <Card class="mt-6" title="Faktur" flush>
        <InvoiceTable v-if="invoices.length" :invoices="invoices" hide-customer />
        <EmptyState v-else title="Belum ada faktur" />
    </Card>
    <Card class="mt-6" title="Pembayaran" flush>
        <PaymentTable v-if="payments.length" :payments="payments" hide-customer />
        <EmptyState v-else title="Belum ada pembayaran" />
    </Card>
</template>
