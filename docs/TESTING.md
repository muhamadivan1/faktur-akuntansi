# Strategi dan Hasil Testing

## 1. Piramida tes

| Lapisan            | Alat                            | Jumlah | Database                          | Yang diuji                                                                               |
| ------------------ | ------------------------------- | ------ | --------------------------------- | ---------------------------------------------------------------------------------------- |
| Unit (PHP)         | Pest 4                          | 11     | Tidak ada                         | Saldo normal akun, total & pembulatan PPN, status faktur, batas umur piutang             |
| Feature (PHP)      | Pest 4 + `RefreshDatabase`      | 75     | MySQL `akuntansi_test`            | Buku besar, faktur, pembayaran, pengeluaran, tutup buku, laporan, hak akses, autentikasi |
| Unit/komponen (JS) | Vitest + Vue Test Utils + jsdom | 27     | Tidak ada                         | Rumus total, pembagian pembayaran, komponen, aturan mode demo                            |
| End-to-end         | Playwright (Chromium)           | 5      | MySQL `akuntansi` (di-seed ulang) | Alur nyata di browser terhadap `php artisan serve`                                       |

Total **118 tes otomatis** (jumlah Pest termasuk baris dataset), ditambah Laravel Pint, ESLint, Prettier, dan `vue-tsc`.

### Buku besar diperiksa setelah setiap tes

`tests/Pest.php` memasang `afterEach` yang menjalankan `LedgerAudit` setelah **setiap** tes feature. Jadi tes apa pun yang tanpa sengaja membuat jurnal pincang, atau membuat piutang tidak cocok dengan faktur, langsung gagal walaupun tes itu sendiri menguji hal lain.

### Mengapa MySQL, bukan SQLite

Aplikasi bergantung pada CHECK constraint, `lockForUpdate`/`sharedLock`, dan `DATE_FORMAT`. SQLite tidak punya kunci baris, jadi tes lokal dan CI memakai MySQL 8.

## 2. Daftar skenario

### LedgerTest

- jurnal umum seimbang diposting dengan nomor `JRN-202612-0001`; yang selisih Rp 1 ditolak dan tidak menyimpan apa pun
- baris berisi debit dan kredit sekaligus ditolak oleh service **dan** oleh database
- akun Piutang tidak bisa diisi lewat jurnal umum
- jurnal tidak bisa diubah atau dihapus
- jurnal pembalik mengembalikan saldo ke nol, hanya bisa satu kali, dan pembalik tidak bisa dibalik
- jurnal otomatis harus dibatalkan lewat dokumennya
- nomor jurnal mengikuti bulan tanggal jurnal

### InvoiceTest

- draf tanpa nomor dan jurnal; total dari browser diabaikan
- terbit: jurnal ke Piutang, dua akun pendapatan, dan Utang PPN dengan angka yang tepat; faktur tanpa PPN tidak menyentuh Utang PPN
- faktur terbit tidak bisa diubah, dihapus, atau diterbitkan dua kali
- draf yang dihapus tidak membuat nomor bolong
- pembatalan oleh manajer; ditolak bila sudah ada pembayaran
- perubahan tarif PPN tidak mengubah draf lama
- duplikat, validasi form, dan filter jatuh tempo (jatuh tempo hari ini belum dianggap terlambat)

### PaymentTest

- dibayar sebagian lalu lunas; satu transfer untuk beberapa faktur
- kelebihan bayar Rp 1 ditolak; faktur pelanggan lain, draf, dan jumlah kosong ditolak
- tanggal sebelum faktur dan akun yang bukan kas/bank ditolak
- pembatalan mengembalikan sisa tagihan dan kas, dan hanya bisa satu kali

### ExpenseTest

- pengajuan belum dijurnal dan manajer diberi tahu
- persetujuan menjurnal beban dan kas; tidak bisa disetujui dua kali
- manajer tidak bisa menyetujui pengajuannya sendiri, manajer lain bisa
- penolakan wajib beralasan

### PeriodTest

- bulan tertutup menolak jurnal dan pengeluaran; "simpan & terbitkan" di bulan tertutup tidak meninggalkan draf
- pembatalan faktur bulan tertutup dijurnal di bulan berjalan dan laporan lama tetap sama
- harus berurutan; bulan berjalan tidak bisa ditutup; draf dan pengajuan menghalangi
- hanya bulan tertutup terakhir yang bisa dibuka

### ReportTest, AccessAndAdminTest, AuthTest

- laba rugi per rentang, neraca seimbang dengan laba ditahan lintas tahun, neraca saldo, buku besar dengan saldo berjalan
- umur piutang sama dengan saldo akun Piutang
- tanggal tidak valid di URL diabaikan; CSV aman dari formula injection
- matriks hak akses staf (10 kasus), tamu diarahkan ke login
- akun sistem dan akun yang sudah dipakai dilindungi
- `invoices:remind-overdue` dan `ledger:check` (termasuk mendeteksi data yang dirusak langsung di database)
- login, akun nonaktif, kunci setelah 5 kali gagal, ganti password

### Vitest

- `invoice.test.ts`: angka yang **sama** dengan `AccountingRulesTest.php`, pembagian transfer, keseimbangan jurnal
- `components.test.ts`: `MoneyInput`, `InvoiceLinesEditor`, `StatusBadge`
- `demo-domain.test.ts`: aturan mode demo memakai data seeder, dan data tetap seimbang setelah digeser 0, 1, 5, dan 40 minggu

### Playwright

1. **invoice-flow:** pelanggan baru → faktur Rp 5.550.000 → dibayar 2.000.000 → dilunasi → manajer membatalkan pembayaran → sisa kembali Rp 3.550.000 → neraca tetap seimbang
2. **pengeluaran:** pengaju tidak melihat tombol Setujui, manajer lain bisa menyetujui
3. **jurnal umum:** tombol posting nonaktif selama selisih, lalu dibalik
4. **tutup buku:** transaksi bulan tertutup ditolak, lalu buku dibuka kembali
5. **hak akses:** staf tidak melihat menu manajer dan mendapat 403

## 3. Hasil terakhir

| Perintah                 | Hasil                      |
| ------------------------ | -------------------------- |
| `vendor/bin/pest`        | 86 passed (446 assertions) |
| `npm test`               | 27 passed                  |
| `npx playwright test`    | 5 passed                   |
| `vendor/bin/pint --test` | lulus                      |
| `npm run lint`           | 0 masalah                  |
| `npm run format:check`   | lulus                      |
| `npm run typecheck`      | lulus                      |

Pemeriksaan tambahan yang dilakukan saat pengembangan:

- Seeder dijalankan dengan "hari ini" yang berbeda-beda (awal tahun, akhir bulan, akhir pekan). `LedgerAudit` bersih dan neraca seimbang di semuanya.
- Semua props halaman mode demo dibandingkan dengan jawaban Laravel yang asli untuk data yang sama. Semua angka laporan identik.

## 4. Cara menjalankan

```bash
# sekali saja: database tes
mysql -uroot -e "CREATE DATABASE akuntansi_test; GRANT ALL ON akuntansi_test.* TO 'akuntansi'@'localhost';"

vendor/bin/pest                        # PHP
npm test                               # Vitest
npm run build && npx playwright test   # E2E (database akuntansi di-seed ulang otomatis)
# tanpa unduhan browser Playwright:
PW_CHROMIUM_PATH=/usr/bin/google-chrome npx playwright test
```

Di CI, semua langkah di atas berjalan setiap push dan pull request (`.github/workflows/ci.yml`).
