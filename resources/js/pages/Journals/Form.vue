<script setup lang="ts">
import Card from '@/components/Card.vue';
import FormField from '@/components/FormField.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatNumber, formatRupiah } from '@/lib/format';
import { journalTotals } from '@/lib/invoice';
import type { AccountOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Plus, Scale, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ accounts: AccountOption[]; today: string; max_lines: number }>();
interface Line {
    account_id: number | null;
    debit: number | null;
    credit: number | null;
}
const blank = (): Line => ({ account_id: null, debit: null, credit: null });
const form = useForm({ date: props.today, description: '', lines: [blank(), blank()] });
const errors = computed(() => form.errors as Record<string, string | undefined>);
const totals = computed(() => journalTotals(form.lines));

/** Satu baris hanya boleh debit ATAU kredit: mengisi satu sisi mengosongkan sisi lainnya. */
function setSide(line: Line, side: 'debit' | 'credit', value: number | null) {
    line[side] = value;
    if (value) line[side === 'debit' ? 'credit' : 'debit'] = null;
}
const submit = () => form.post(route('journals.store'));
</script>

<template>
    <Head title="Jurnal umum" />
    <PageHeader title="Jurnal umum" subtitle="Untuk saldo awal, penyusutan, pindah dana, atau koreksi. Faktur dan pembayaran sudah dijurnal otomatis." />
    <form @submit.prevent="submit">
        <Card>
            <div class="grid gap-4 sm:grid-cols-[12rem_1fr]">
                <FormField label="Tanggal" for="j-date" :error="form.errors.date"
                    ><input id="j-date" v-model="form.date" type="date" :max="today" class="input"
                /></FormField>
                <FormField label="Keterangan" for="j-desc" :error="form.errors.description">
                    <input id="j-desc" v-model="form.description" class="input" placeholder="Contoh: Penyusutan peralatan Desember" />
                </FormField>
            </div>
        </Card>
        <Card class="mt-4" flush>
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="min-w-64">Akun</th>
                            <th class="w-48 min-w-36 text-right">Debit</th>
                            <th class="w-48 min-w-36 text-right">Kredit</th>
                            <th class="w-10"><span class="sr-only">Hapus</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(l, i) in form.lines" :key="i">
                            <td>
                                <select v-model="l.account_id" class="input" :aria-label="`Akun baris ${i + 1}`">
                                    <option :value="null" disabled>Pilih akun</option>
                                    <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} · {{ a.name }}</option>
                                </select>
                                <p v-if="errors[`lines.${i}.account_id`]" class="mt-1 text-xs text-red-600">{{ errors[`lines.${i}.account_id`] }}</p>
                            </td>
                            <td><MoneyInput :model-value="l.debit" :label="`Debit baris ${i + 1}`" @update:model-value="(v) => setSide(l, 'debit', v)" /></td>
                            <td>
                                <MoneyInput :model-value="l.credit" :label="`Kredit baris ${i + 1}`" @update:model-value="(v) => setSide(l, 'credit', v)" />
                            </td>
                            <td class="pt-4!">
                                <button
                                    type="button"
                                    class="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-30"
                                    :aria-label="`Hapus baris ${i + 1}`"
                                    :disabled="form.lines.length <= 2"
                                    @click="form.lines.splice(i, 1)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-slate-200 font-semibold">
                            <td>
                                <button type="button" class="btn-secondary" :disabled="form.lines.length >= max_lines" @click="form.lines.push(blank())">
                                    <Plus class="h-4 w-4" /> Tambah baris
                                </button>
                            </td>
                            <td class="pt-5! text-right tabular-nums">{{ formatNumber(totals.debit) }}</td>
                            <td class="pt-5! text-right tabular-nums">{{ formatNumber(totals.credit) }}</td>
                            <td />
                        </tr>
                    </tfoot>
                </table>
            </div>
        </Card>
        <p v-if="errors.lines" class="mt-3 text-sm text-red-600" role="alert">{{ errors.lines }}</p>
        <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
            <p class="mr-auto flex items-center gap-2 text-sm" :class="totals.balanced ? 'text-emerald-700' : 'text-amber-700'" data-testid="balance-state">
                <component :is="totals.balanced ? CheckCircle2 : Scale" class="h-4 w-4" />
                {{ totals.balanced ? 'Seimbang' : totals.difference ? `Selisih ${formatRupiah(Math.abs(totals.difference))}` : 'Isi debit dan kredit' }}
            </p>
            <Link :href="route('journals.index')" class="btn-secondary">Batal</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing || !totals.balanced">Posting jurnal</button>
        </div>
    </form>
</template>
