# Changelog

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan [Semantic Versioning](https://semver.org/lang/id/).

## [1.0.0] - 2026-12-23

### Ditambahkan

- Pelanggan dengan termin pembayaran
- Faktur: draf, terbit bernomor, PPN opsional, duplikat, batal, cetak A4
- Pembayaran yang bisa dibagi ke beberapa faktur, dengan pembagian otomatis dan pembatalan
- Pengeluaran dengan persetujuan manajer dan pemisahan tugas
- Buku besar double-entry: jurnal otomatis, jurnal umum, jurnal pembalik, bagan akun
- Tutup buku bulanan berurutan dengan daftar periksa
- Laporan laba rugi, neraca, neraca saldo, umur piutang, buku besar per akun, ekspor CSV
- Command terjadwal `ledger:check` dan `invoices:remind-overdue`
- Seeder yang memutar ulang ±6 bulan pembukuan
- Mode demo tanpa server untuk artefak dan GitHub Pages
- Tes Pest, Vitest, Playwright; CI GitHub Actions; Docker
