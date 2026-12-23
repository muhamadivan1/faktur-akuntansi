# Panduan Pengguna

## 1. Masuk

Buka aplikasi, isi email dan password. Di data contoh, klik tombol akun demo untuk mengisi otomatis. Tampilan menu menyesuaikan peran.

## 2. Staf Keuangan

### Membuat faktur

1. Klik **Faktur Baru**. Pilih pelanggan; jatuh tempo terisi dari termin pelanggan.
2. Isi baris: uraian, akun pendapatan, jumlah, harga. Centang **PPN** bila kena pajak.
3. **Simpan draf** bila masih akan diubah, atau **Simpan & terbitkan**. Setelah terbit, isi terkunci.
4. Klik **Cetak**, lalu pilih "Simpan sebagai PDF" di dialog cetak browser.

Untuk tagihan rutin, buka faktur bulan lalu lalu klik **Duplikat**.

### Mencatat pembayaran

1. Dari faktur klik **Catat pembayaran**, atau buka menu **Pembayaran**.
2. Isi **Jumlah transfer** untuk dibagi otomatis mulai dari faktur yang paling dulu jatuh tempo, atau isi sendiri per faktur.
3. Simpan. Bila transfer lebih besar dari semua tagihan, kelebihannya ditampilkan dan tidak dicatat.

### Mengajukan pengeluaran

Menu **Pengeluaran → Ajukan pengeluaran**. Status _Menunggu Persetujuan_ sampai manajer memutuskan. Anda menerima notifikasi hasilnya.

## 3. Manajer Keuangan

| Tugas                   | Caranya                                                                                          |
| ----------------------- | ------------------------------------------------------------------------------------------------ |
| Menyetujui pengeluaran  | Di **Dashboard**, klik Setujui atau Tolak. Pengajuan Anda sendiri harus diputuskan manajer lain  |
| Membatalkan faktur      | Buka faktur, **Batalkan**, isi alasan. Bila sudah dibayar, batalkan pembayarannya dulu           |
| Jurnal umum             | **Jurnal → Jurnal umum**. Tombol posting aktif setelah debit sama dengan kredit                  |
| Memperbaiki jurnal umum | Buka jurnal, **Balik jurnal**, lalu buat jurnal yang benar                                       |
| Tutup buku              | **Tutup Buku**. Bereskan peringatan kuning dulu, lalu tutup bulan paling lama yang masih terbuka |
| Menambah akun           | **Akun & Buku Besar → Akun baru**. Kode 4 angka, jenis menentukan letaknya di laporan            |
| Menambah pengguna       | **Pengguna → Tambah Pengguna**                                                                   |

## 4. Membaca laporan

| Laporan      | Menjawab pertanyaan                                        |
| ------------ | ---------------------------------------------------------- |
| Laba rugi    | Berapa untung atau rugi pada rentang tanggal ini?          |
| Neraca       | Apa saja yang dimiliki dan diutang perusahaan per tanggal? |
| Neraca saldo | Apakah total debit sama dengan total kredit?               |
| Umur piutang | Siapa yang paling lama belum membayar?                     |

Angka dalam kurung, misalnya `(10.000.000)`, berarti negatif. **Jurnal CSV** mengunduh semua baris jurnal pada rentang tanggal untuk auditor atau Excel.

## 5. Pertanyaan umum

| Pertanyaan                                      | Jawaban                                                                                     |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------- |
| Kenapa faktur tidak bisa diubah?                | Sudah terbit dan dijurnal. Minta manajer membatalkan, lalu **Duplikat** dan perbaiki        |
| Muncul "Buku bulan … sudah ditutup"             | Pakai tanggal di bulan berjalan, atau minta manajer membuka kembali bulan tertutup terakhir |
| Kenapa akun Piutang tidak bisa dijurnal manual? | Saldonya harus selalu sama dengan sisa faktur                                               |
