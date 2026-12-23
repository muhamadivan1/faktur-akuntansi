<?php

namespace App\Enums;

/**
 * Peran pengguna. Inti kontrol internalnya: yang MENCATAT transaksi (staf)
 * berbeda dengan yang MENYETUJUI, MEMBATALKAN, dan MENUTUP BUKU (manajer).
 */
enum Role: string
{
    case Manager = 'manager'; // menyetujui pengeluaran, membatalkan dokumen, jurnal umum, tutup buku, akun, pengguna
    case Finance = 'finance'; // membuat faktur, mencatat pembayaran, mengajukan pengeluaran

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Manajer Keuangan',
            self::Finance => 'Staf Keuangan',
        };
    }
}
