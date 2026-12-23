# Product Requirements Document (PRD)

## 1. Latar belakang

PT Solusi Digital Nusantara (fiktif) adalah perusahaan perangkat lunak dengan belasan pelanggan tetap. Tim keuangannya terdiri dari dua staf dan dua manajer. Faktur dibuat di Word, pembukuan di Excel. Masalah yang muncul:

| Masalah                                              | Dampak                                                        |
| ---------------------------------------------------- | ------------------------------------------------------------- |
| Tidak ada daftar jatuh tempo                         | Penagihan terlambat, arus kas terganggu                       |
| Piutang di Excel dicatat terpisah dari daftar faktur | Kedua angka sering tidak cocok saat akhir bulan               |
| Pengeluaran dibayar dulu, dilaporkan belakangan      | Manajer tidak bisa mencegah pengeluaran di luar anggaran      |
| Baris Excel bulan lalu masih bisa diubah             | Laporan yang sudah dikirim ke direksi berubah tanpa diketahui |

## 2. Tujuan dan ukuran keberhasilan

| Tujuan                           | Ukuran                                                           |
| -------------------------------- | ---------------------------------------------------------------- |
| Pembukuan selalu seimbang        | `ledger:check` tidak menemukan masalah setiap malam              |
| Piutang selalu cocok             | Saldo akun Piutang = total sisa faktur, tanpa penyesuaian manual |
| Pengeluaran terkendali           | 100% pengeluaran punya penyetuju yang berbeda dari pengaju       |
| Laporan bulan lalu tidak berubah | Tidak ada jurnal baru bertanggal di bulan yang sudah ditutup     |

## 3. Persona

| Persona                    | Kebutuhan                                                                                  |
| -------------------------- | ------------------------------------------------------------------------------------------ |
| **Sari, Staf Keuangan**    | Membuat faktur cepat, mencatat transfer masuk, tahu siapa yang harus ditagih hari ini      |
| **Rina, Manajer Keuangan** | Menyetujui pengeluaran, menutup buku, menyerahkan laba rugi dan neraca yang bisa dipercaya |

## 4. Kebutuhan fungsional

| Kode  | Kebutuhan                                                                                                 | Peran         |
| ----- | --------------------------------------------------------------------------------------------------------- | ------------- |
| FR-01 | Mengelola pelanggan beserta termin pembayaran (hari)                                                      | Staf, Manajer |
| FR-02 | Membuat, mengubah, menghapus, dan menduplikat draf faktur dengan baris, akun pendapatan, dan PPN opsional | Staf, Manajer |
| FR-03 | Menerbitkan faktur: memberi nomor, mengunci isi, menjurnal otomatis                                       | Staf, Manajer |
| FR-04 | Mencatat pembayaran untuk satu atau beberapa faktur, dengan pembagian otomatis                            | Staf, Manajer |
| FR-05 | Membatalkan faktur dan pembayaran dengan alasan (jurnal pembalik)                                         | Manajer       |
| FR-06 | Mengajukan pengeluaran                                                                                    | Staf, Manajer |
| FR-07 | Menyetujui atau menolak pengeluaran orang lain                                                            | Manajer       |
| FR-08 | Memposting jurnal umum dan membaliknya                                                                    | Manajer       |
| FR-09 | Melihat jurnal, buku besar per akun, laba rugi, neraca, neraca saldo, umur piutang; ekspor CSV            | Staf, Manajer |
| FR-10 | Mengelola bagan akun                                                                                      | Manajer       |
| FR-11 | Menutup dan membuka kembali buku bulanan                                                                  | Manajer       |
| FR-12 | Menerima notifikasi persetujuan dan ringkasan faktur jatuh tempo                                          | Staf, Manajer |
| FR-13 | Mengelola pengguna                                                                                        | Manajer       |

## 5. Aturan bisnis

| Kode  | Aturan                                                                                                                       |
| ----- | ---------------------------------------------------------------------------------------------------------------------------- |
| BR-01 | Setiap jurnal minimal dua baris dan total debit = total kredit. Satu baris hanya berisi debit atau kredit                    |
| BR-02 | Jurnal tidak pernah diubah atau dihapus. Koreksi dibuat sebagai jurnal pembalik bertanggal hari ini, paling banyak satu kali |
| BR-03 | Akun Piutang hanya diisi oleh faktur dan pembayaran, tidak bisa lewat jurnal umum                                            |
| BR-04 | Nomor faktur diberikan saat terbit, berurutan per bulan tanggal faktur (`INV-202612-0001`)                                   |
| BR-05 | PPN = pembulatan (subtotal × tarif). Tarif disalin ke faktur saat draf dibuat                                                |
| BR-06 | Pembayaran tidak boleh melebihi sisa tagihan dan tidak boleh lebih awal dari tanggal faktur                                  |
| BR-07 | Faktur yang sudah menerima pembayaran hanya bisa dibatalkan setelah pembayarannya dibatalkan                                 |
| BR-08 | Pengaju pengeluaran tidak boleh menyetujui atau menolak pengajuannya sendiri. Penolakan wajib beralasan                      |
| BR-09 | Buku ditutup berurutan, hanya untuk bulan yang sudah lewat, tanpa draf faktur dan pengajuan yang menggantung di bulan itu    |
| BR-10 | Hanya bulan tertutup terakhir yang bisa dibuka kembali                                                                       |
| BR-11 | Tanggal dokumen tidak boleh di masa depan                                                                                    |

## 6. Kebutuhan non-fungsional

| Aspek         | Target                                                                                        |
| ------------- | --------------------------------------------------------------------------------------------- |
| Ketepatan     | Semua nilai uang bilangan bulat rupiah, tanpa float                                           |
| Konkurensi    | Dua pengguna yang memproses dokumen yang sama tidak menghasilkan jurnal atau nomor dobel      |
| Keamanan      | Hak akses diperiksa di server, CSRF aktif, ekspor CSV aman dari formula injection             |
| Aksesibilitas | Semua input berlabel, bisa dipakai dengan keyboard, tidak ada pergeseran horizontal di 390 px |
| Bahasa        | Antarmuka dan pesan validasi Bahasa Indonesia, zona waktu Asia/Jakarta                        |

## 7. Kriteria penerimaan utama

1. Faktur Rp 10.000.000 + PPN 11% yang diterbitkan menambah Piutang 11.100.000, Pendapatan 10.000.000, dan Utang PPN 1.100.000.
2. Pembayaran 5.000.000 lalu 6.100.000 mengubah status menjadi _Dibayar Sebagian_ lalu _Lunas_, dan saldo Piutang kembali nol.
3. Manajer yang mengajukan pengeluaran tidak melihat tombol Setujui di pengajuannya, dan permintaan langsung ke server ditolak.
4. Setelah November ditutup, jurnal bertanggal 30 November ditolak, dan pembatalan faktur November dijurnal di bulan berjalan.
5. Neraca selalu menampilkan aset = liabilitas + ekuitas.

## 8. Di luar lingkup versi 1.0

Utang usaha per pemasok, rekonsiliasi rekening koran, e-Faktur Pajak, multi mata uang, uang muka / kelebihan bayar pelanggan, dan anggaran per akun. Aplikasi ini proyek portofolio, bukan pengganti nasihat akuntan atau aturan pajak yang berlaku.
