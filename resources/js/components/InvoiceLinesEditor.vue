<script setup lang="ts">
import MoneyInput from '@/components/MoneyInput.vue';
import { formatPercent, formatRupiah } from '@/lib/format';
import { invoiceTotals } from '@/lib/invoice';
import type { AccountOption, InvoiceLine } from '@/types';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/** Tabel baris faktur + pratinjau total. Angka final dihitung ulang server. */
const props = defineProps<{ accounts: AccountOption[]; taxRate: number; maxLines: number; errors: Record<string, string | undefined> }>();
const lines = defineModel<InvoiceLine[]>({ required: true });
const withTax = defineModel<boolean>('withTax', { required: true });

const totals = computed(() => invoiceTotals(lines.value, withTax.value ? props.taxRate : 0));
const add = () => lines.value.push({ account_id: lines.value.at(-1)?.account_id ?? null, description: '', quantity: 1, unit_price: null });
</script>

<template>
    <div>
        <div class="overflow-x-auto">
            <table class="table-base">
                <thead>
                    <tr>
                        <th class="min-w-64">Uraian</th>
                        <th class="min-w-48">Akun pendapatan</th>
                        <th class="w-24 text-right">Jumlah</th>
                        <th class="w-44 min-w-36 text-right">Harga satuan</th>
                        <th class="w-40 text-right">Total</th>
                        <th class="w-10"><span class="sr-only">Hapus</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, i) in lines" :key="i">
                        <td>
                            <input
                                v-model="line.description"
                                class="input"
                                :aria-label="`Uraian baris ${i + 1}`"
                                placeholder="Contoh: Lisensi bulan Desember"
                            />
                            <p v-if="errors[`items.${i}.description`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.description`] }}</p>
                        </td>
                        <td>
                            <select v-model="line.account_id" class="input" :aria-label="`Akun baris ${i + 1}`">
                                <option :value="null" disabled>Pilih akun</option>
                                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                            <p v-if="errors[`items.${i}.account_id`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.account_id`] }}</p>
                        </td>
                        <td>
                            <input v-model.number="line.quantity" type="number" min="1" class="input text-right" :aria-label="`Jumlah baris ${i + 1}`" />
                            <p v-if="errors[`items.${i}.quantity`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.quantity`] }}</p>
                        </td>
                        <td>
                            <MoneyInput v-model="line.unit_price" :label="`Harga baris ${i + 1}`" />
                            <p v-if="errors[`items.${i}.unit_price`]" class="mt-1 text-xs text-red-600">{{ errors[`items.${i}.unit_price`] }}</p>
                        </td>
                        <td class="pt-5! text-right font-medium whitespace-nowrap tabular-nums">
                            {{ formatRupiah((line.quantity || 0) * (line.unit_price || 0)) }}
                        </td>
                        <td class="pt-4!">
                            <button
                                type="button"
                                class="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-30"
                                :aria-label="`Hapus baris ${i + 1}`"
                                :disabled="lines.length === 1"
                                @click="lines.splice(i, 1)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="errors.items" class="mt-2 text-sm text-red-600">{{ errors.items }}</p>

        <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <button type="button" class="btn-secondary self-start" :disabled="lines.length >= maxLines" @click="add">
                <Plus class="h-4 w-4" /> Tambah baris
            </button>
            <dl class="w-full max-w-xs space-y-1.5 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Subtotal</dt>
                    <dd class="tabular-nums">{{ formatRupiah(totals.subtotal) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt>
                        <label class="flex items-center gap-2 text-slate-500">
                            <input v-model="withTax" type="checkbox" class="rounded border-slate-300 accent-brand-600" /> PPN {{ formatPercent(taxRate) }}
                        </label>
                    </dt>
                    <dd class="tabular-nums">{{ formatRupiah(totals.tax_amount) }}</dd>
                </div>
                <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-semibold">
                    <dt>Total</dt>
                    <dd class="tabular-nums" data-testid="grand-total">{{ formatRupiah(totals.total) }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
