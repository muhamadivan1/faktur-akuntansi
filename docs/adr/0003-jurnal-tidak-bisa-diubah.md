# ADR-0003: Jurnal tidak bisa diubah, saldo tidak disimpan

- Status: Diterima
- Tanggal: 2026-12-23

## Konteks

Ada dua cara umum menyimpan pembukuan: (1) menyimpan saldo per akun lalu memperbaruinya setiap transaksi, atau (2) hanya menyimpan mutasi dan menghitung saldo saat dibutuhkan. Cara pertama cepat dibaca tetapi saldo bisa menyimpang dari mutasinya. Selain itu, mengizinkan jurnal diedit menghilangkan jejak siapa mengubah apa.

## Keputusan

- `journal_entries` dan `journal_lines` hanya bisa ditambah. Model melempar `LogicException` saat ada update atau delete.
- Koreksi dibuat sebagai **jurnal pembalik** yang menunjuk jurnal asal (`reversal_of_id` UNIQUE).
- Tidak ada tabel saldo. Semua laporan menjumlahkan `journal_lines` dengan `SUM ... GROUP BY account_id`.
- `invoices.paid_amount` adalah satu-satunya angka turunan yang disimpan (untuk filter daftar), dan dicek `ledger:check`.

## Alternatif yang ditolak

- **Saldo per akun per bulan:** lebih cepat untuk jutaan baris, tetapi belum perlu untuk ribuan jurnal per tahun. Bisa ditambahkan nanti saat tutup buku, karena bulan tertutup tidak berubah lagi.
- **Event sourcing penuh:** terlalu rumit untuk kebutuhan ini.

## Konsekuensi

- (+) Laporan tidak mungkin berbeda dari jurnalnya, dan riwayat koreksi lengkap.
- (−) Laporan sejak awal membaca semua baris. Indeks tanggal dan akun cukup untuk skala UMKM.
