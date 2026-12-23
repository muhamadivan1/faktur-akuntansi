# Panduan Wawancara

## Cerita 60 detik

> "Saya membuat aplikasi faktur dan akuntansi double-entry dengan Laravel, Vue, dan MySQL. Setiap faktur, pembayaran, dan pengeluaran otomatis menjadi jurnal lewat satu service yang menolak jurnal tidak seimbang dan bulan yang sudah ditutup. Jurnal tidak bisa diedit; koreksi dibuat sebagai jurnal pembalik, seperti praktik akuntansi. Saldo tidak disimpan, selalu dihitung dari jurnal, jadi laporan tidak mungkin berbeda dari datanya. Ada 118 tes otomatis, dan setelah setiap tes feature, keutuhan buku besar diperiksa lagi."

## Demo 3 menit

1. Masuk sebagai **staf**, terbitkan faktur, tunjukkan jurnal otomatis di bawahnya.
2. Catat pembayaran sebagian, tunjukkan sisa tagihan dan umur piutang.
3. Masuk sebagai **manajer**, setujui pengeluaran di dashboard. Tunjukkan bahwa pengajuan sendiri tidak punya tombol Setujui.
4. Buka **Neraca**: seimbang. Tutup buku bulan lalu, coba catat transaksi di bulan itu, dan tunjukkan penolakannya.

## Pertanyaan yang mungkin muncul

| Pertanyaan                                               | Poin jawaban                                                                                                                             |
| -------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| Apa itu double-entry?                                    | Setiap transaksi dicatat minimal di dua akun dengan debit = kredit. Contoh: faktur menambah piutang dan pendapatan                       |
| Bagaimana memastikan jurnal selalu seimbang?             | Tiga lapis: validasi di `LedgerService`, CHECK constraint per baris di MySQL, dan `ledger:check` tiap malam                              |
| Kenapa saldo tidak disimpan?                             | Menghindari dua sumber kebenaran. Untuk skala besar, saldo per bulan bisa disimpan saat tutup buku karena sudah tidak berubah (ADR-0003) |
| Dua orang melunasi faktur yang sama bersamaan?           | Faktur dikunci `FOR UPDATE` berurutan menurut id, lalu sisa tagihan dihitung ulang. Yang kedua ditolak. Urutan tetap mencegah deadlock   |
| Bagaimana bila tutup buku dan posting terjadi bersamaan? | Posting mengambil kunci bersama pada baris periode, tutup buku kunci eksklusif, jadi tutup buku menunggu posting selesai                 |
| Kenapa uang tidak memakai float atau decimal?            | Selisih Rp 1 membuat jurnal ditolak. BIGINT rupiah utuh sama persis di JS, PHP, dan SQL (ADR-0002)                                       |
| Bagaimana mengoreksi faktur di bulan yang sudah ditutup? | Jurnal pembalik bertanggal hari ini, laporan lama tidak berubah. Ada tesnya di `PeriodTest`                                              |
| Kenapa nomor diberikan saat terbit?                      | Draf bisa dihapus. Bila draf sudah bernomor, urutan faktur jadi bolong dan dipertanyakan auditor                                         |
| Bagaimana demo berjalan tanpa server?                    | Halaman Vue yang sama, request Inertia dijawab TypeScript di browser. Hasilnya saya bandingkan dengan jawaban Laravel                    |
| Apa yang akan ditambah berikutnya?                       | Rekonsiliasi rekening koran, utang per pemasok, log audit perubahan data master, 2FA                                                     |

## Kejujuran yang perlu disiapkan

- Docker image belum pernah dijalankan di lingkungan pembuat, hanya konfigurasinya yang divalidasi.
- Data dan perusahaan fiktif. Aplikasi belum ditinjau akuntan dan bukan alat pelaporan pajak resmi.
- Bila ditanya soal bantuan AI, jawab apa adanya. Lalu jelaskan keputusan desainnya, karena itu yang ingin dinilai pewawancara.

## Untuk CV

> **Faktur Akuntansi** (Laravel 13, Vue 3, TypeScript, MySQL). Aplikasi faktur dan pembukuan double-entry dengan jurnal immutable, persetujuan pengeluaran, tutup buku bulanan, dan laporan keuangan. 118 tes otomatis, CI GitHub Actions, demo online.
