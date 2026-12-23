# ADR-0004: Tutup buku mengunci tanggal, tanpa jurnal penutup

- Status: Diterima
- Tanggal: 2026-12-23

## Konteks

Pada pembukuan manual, tutup buku memindahkan saldo pendapatan dan beban ke laba ditahan lewat jurnal penutup. Di aplikasi, jurnal penutup membuat laba rugi tahun lalu bernilai nol bila tidak dikecualikan, dan harus dibalik bila buku dibuka kembali.

## Keputusan

- Tutup buku bulanan hanya mengisi `fiscal_periods.closed_at`. `LedgerService` menolak jurnal bertanggal di bulan itu.
- Laba ditahan dan laba tahun berjalan **dihitung** di neraca dari akun pendapatan dan beban (batasnya 1 Januari).
- Bulan ditutup berurutan, dan hanya bulan tertutup terakhir yang bisa dibuka, sehingga tidak ada bulan terbuka di tengah.
- Penutupan ditolak selama masih ada draf faktur atau pengeluaran yang menunggu di bulan itu.

## Konsekuensi

- (+) Membuka kembali buku cukup satu klik, tanpa jurnal tambahan.
- (+) Laba rugi periode mana pun tetap bisa dihitung ulang kapan saja.
- (−) Tahun buku yang tidak mulai 1 Januari belum didukung.
