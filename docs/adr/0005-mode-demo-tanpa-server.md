# ADR-0005: Mode demo tanpa server untuk portofolio

- Status: Diterima
- Tanggal: 2026-12-23

## Konteks

Perekrut ingin mencoba aplikasi tanpa memasang PHP dan MySQL. GitHub Pages dan artefak Claude hanya menyajikan file statis.

## Keputusan

Mode demo memakai **halaman Vue yang sama**, tetapi request Inertia dijawab di browser:

- `resources/js/demo/domain.ts`: salinan aturan service (jurnal, faktur, pembayaran, pengeluaran, tutup buku, laporan).
- `resources/js/demo/server.ts`: meniru tiap controller dan menghasilkan props dengan bentuk yang sama.
- `resources/js/demo/snapshot.json`: hasil seeder dari `php artisan demo:export`. Saat dibuka, tanggal digeser per minggu, nomor dokumen diurutkan ulang menurut bulannya, dan status tutup buku dihitung ulang.
- Perubahan disimpan di `localStorage` masing-masing pengunjung.

## Konsekuensi

- (+) Demo bisa dicoba dalam satu klik dengan alur yang nyata.
- (+) Aturan versi TypeScript dites di `__tests__/demo-domain.test.ts`, termasuk pemeriksaan bahwa neraca tetap seimbang setelah data digeser sampai 40 minggu.
- (−) Aturan ada di dua bahasa. Sumber kebenaran tetap Laravel; demo hanya untuk peragaan.
