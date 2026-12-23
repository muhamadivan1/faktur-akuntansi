# Keamanan dan Kontrol Internal

Dokumen ini mencatat kontrol yang **sudah diterapkan** dan **batasan yang diketahui**. Acuan: OWASP Top 10 (2021) dan kontrol internal yang lazim untuk pembukuan.

## 1. Kontrol keamanan aplikasi

| Risiko (OWASP)             | Kontrol                                                                                                                | Lokasi                                    |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- |
| A01 Broken Access Control  | Rute khusus manajer dikelompokkan dengan `role:manager`. Tombol di UI hanya muncul bila `can.*` dari server            | `routes/web.php`, `EnsureRole`            |
| A02 Cryptographic Failures | Password di-hash bcrypt, cookie dienkripsi                                                                             | Model `User`, middleware bawaan           |
| A03 Injection              | Eloquent dengan parameter binding. Ekspresi mentah tidak memakai input pengguna. Tanggal di URL divalidasi `DateRange` | Service, `Support/DateRange`              |
| A03                        | Vue meng-escape semua teks. CSV diberi pelindung formula injection                                                     | `ReportController::safeCell`              |
| A04 Insecure Design        | Total faktur dihitung server, akun yang boleh dipilih dibatasi jenisnya                                                | `InvoiceService`, Form Request            |
| A05 Misconfiguration       | `APP_DEBUG=false` di Docker, `.env` tidak di-commit                                                                    | `docker-compose.yml`, `.gitignore`        |
| A07 Auth Failures          | 5 percobaan gagal per email + IP, pesan umum, regenerasi sesi, akun nonaktif ditolak                                   | `Auth\LoginController`                    |
| A08 Integrity              | CSRF aktif. Jurnal tidak bisa diubah, dan diperiksa ulang tiap malam                                                   | Middleware bawaan, `ledger:check`         |
| A09 Logging                | Setiap dokumen dan jurnal menyimpan pembuat, waktu, dan alasan pembatalan                                              | Kolom `created_by`, `reviewed_by`, `*_at` |

## 2. Kontrol internal pembukuan

| Risiko bisnis                                   | Kontrol                                                                   |
| ----------------------------------------------- | ------------------------------------------------------------------------- |
| Pengaju menyetujui pengeluarannya sendiri       | Ditolak di `ExpenseService`, berlaku juga untuk manajer (pemisahan tugas) |
| Laporan yang sudah dikirim berubah              | Bulan tertutup menolak jurnal. Koreksi masuk ke bulan berjalan            |
| Kesalahan dihapus tanpa jejak                   | Tidak ada hapus atau ubah jurnal, hanya jurnal pembalik beralasan         |
| Nomor faktur bolong atau dobel                  | Nomor diberikan saat terbit, kolom UNIQUE, faktur batal tetap tercatat    |
| Saldo piutang "disesuaikan" agar terlihat cocok | Akun Piutang tidak bisa diisi lewat jurnal umum                           |
| Faktur dibayar dua kali                         | Baris faktur dikunci dan sisa tagihan dihitung ulang di dalam transaksi   |
| Data diubah langsung di database                | `ledger:check` membandingkan jurnal, alokasi, dan faktur setiap malam     |

## 3. Rahasia dan konfigurasi

- `.env` tidak di-commit, hanya `.env.example`.
- `APP_KEY` dibuat per lingkungan (`php artisan key:generate`).
- Password akun contoh `Password123` hanya untuk seeder. Jangan menjalankan seeder di produksi.

## 4. Batasan yang diketahui

| Batasan                                                             | Rencana                                                      |
| ------------------------------------------------------------------- | ------------------------------------------------------------ |
| Belum ada 2FA                                                       | Laravel Fortify bila dibutuhkan                              |
| Belum ada Content-Security-Policy                                   | CSP dengan nonce Vite                                        |
| Persetujuan satu tingkat, belum ada batas nominal ke direktur       | Tambah aturan nominal                                        |
| Perubahan data pelanggan dan akun belum masuk log audit tersendiri  | Tabel `audit_logs`                                           |
| Riwayat buka-tutup buku hanya menyimpan penutupan terakhir          | Tabel riwayat periode                                        |
| Jurnal immutable dijaga di aplikasi, belum lewat hak akses database | Cabut izin UPDATE/DELETE tabel jurnal dari pengguna aplikasi |
| HTTPS tidak diatur di dalam kontainer                               | Reverse proxy dengan TLS dan `SESSION_SECURE_COOKIE=true`    |

## 5. Melaporkan celah

Laporkan lewat GitHub Issues berlabel `security` tanpa detail eksploit di judul, atau hubungi pemilik repositori secara pribadi.
