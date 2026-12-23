<?php

/*
| Pengaturan khusus aplikasi Faktur Akuntansi.
*/

return [
    // Tarif PPN (persen). Disalin ke tiap faktur saat dibuat, jadi perubahan tarif tidak mengubah faktur lama
    'tax_rate' => (float) env('ACCOUNTING_TAX_RATE', 11),

    // Termin pembayaran default pelanggan baru (hari)
    'default_terms' => 30,

    // Batas jumlah baris dalam satu faktur / jurnal
    'max_lines' => 30,

    // Identitas perusahaan di dokumen cetak (fiktif)
    'company' => [
        'name' => 'PT Solusi Digital Nusantara',
        'address' => 'Jl. Soekarno-Hatta No. 590, Bandung',
        'contact' => '(022) 8765-4321 · keuangan@solusidigital.example',
        'bank' => 'Bank Contoh Nusantara 123-456-7890 a.n. PT Solusi Digital Nusantara',
    ],
];
