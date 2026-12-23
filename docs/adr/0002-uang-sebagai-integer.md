# ADR-0002: Nilai uang disimpan sebagai rupiah utuh (BIGINT)

- Status: Diterima
- Tanggal: 2026-12-23

## Konteks

Dalam double-entry, selisih Rp 1 saja membuat jurnal ditolak. Angka yang tampil di form (JavaScript), yang disimpan server (PHP), dan yang dijumlahkan laporan (MySQL) harus sama persis. Float rawan selisih pembulatan.

## Keputusan

- Semua kolom uang bertipe **BIGINT UNSIGNED** dalam rupiah utuh.
- Pembulatan hanya terjadi **satu kali per faktur**, yaitu saat menghitung PPN dari subtotal (setengah dibulatkan ke atas).
- Rumus ada di `InvoiceService::totals()` dan disalin ke `resources/js/lib/invoice.ts` untuk pratinjau. Keduanya dites dengan angka yang sama.

## Konsekuensi

- (+) Penjumlahan di SQL, PHP, dan JavaScript selalu tepat.
- (−) Mata uang dengan sen perlu satuan terkecil dan kolom mata uang tambahan.
