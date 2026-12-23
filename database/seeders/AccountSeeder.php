<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

/** Bagan akun standar perusahaan jasa. Dipakai seeder demo DAN tes, karena jurnal otomatis membutuhkan akun sistem. */
class AccountSeeder extends Seeder
{
    public const ACCOUNTS = [
        // kode, nama, jenis, kas?, kunci sistem
        ['1110', 'Kas Kecil', 'asset', true, null],
        ['1120', 'Bank Operasional', 'asset', true, null],
        ['1130', 'Bank Payroll', 'asset', true, null],
        ['1210', 'Piutang Usaha', 'asset', false, 'receivable'],
        ['1310', 'Sewa Dibayar di Muka', 'asset', false, null],
        ['1510', 'Peralatan Kantor', 'asset', false, null],
        ['1590', 'Akumulasi Penyusutan Peralatan', 'asset', false, null],
        ['2110', 'Utang Usaha', 'liability', false, null],
        ['2210', 'Utang PPN', 'liability', false, 'tax_payable'],
        ['3110', 'Modal Disetor', 'equity', false, null],
        ['4110', 'Pendapatan Lisensi', 'revenue', false, null],
        ['4120', 'Pendapatan Jasa Implementasi', 'revenue', false, null],
        ['4130', 'Pendapatan Pemeliharaan', 'revenue', false, null],
        ['5110', 'Beban Gaji', 'expense', false, null],
        ['5120', 'Beban Sewa', 'expense', false, null],
        ['5130', 'Beban Listrik, Air & Internet', 'expense', false, null],
        ['5140', 'Beban Server & Langganan', 'expense', false, null],
        ['5150', 'Beban Pemasaran', 'expense', false, null],
        ['5160', 'Beban Perjalanan Dinas', 'expense', false, null],
        ['5170', 'Beban Perlengkapan Kantor', 'expense', false, null],
        ['5180', 'Beban Penyusutan', 'expense', false, null],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $type, $cash, $key]) {
            Account::create(['code' => $code, 'name' => $name, 'type' => $type, 'is_cash' => $cash, 'system_key' => $key]);
        }
    }
}
