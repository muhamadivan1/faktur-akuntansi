# Panduan Upload ke GitHub

Panduan ini berisi **13 commit** dengan format [Conventional Commits](https://www.conventionalcommits.org/id/v1.0.0/), dikelompokkan per bagian: fondasi Laravel, skema & model, service, controller, data contoh, tes backend, frontend, mode demo, tes frontend, CI/Docker, lalu dokumentasi. Semuanya ada dalam **satu blok** yang bisa disalin sekaligus, dari `git init` sampai push dan tag rilis `v1.0.0`.

## 1. Persiapan (sekali saja)

1. Pastikan Git sudah terpasang: `git --version`.
2. Atur identitas Git bila belum pernah:

    ```bash
    git config --global user.name "Muhamad Ivan Fadilah"
    git config --global user.email "email-anda@contoh.com"
    ```

3. Buka [github.com/new](https://github.com/new) (akun `muhamadivan1`) dan isi formulirnya:

    **Repository name**

    ```text
    faktur-akuntansi
    ```

    **Description**

    ```text
    Aplikasi faktur dan akuntansi double-entry: faktur, pembayaran, persetujuan pengeluaran, jurnal otomatis, tutup buku, laba rugi, dan neraca. Dibuat dengan Laravel 13, Vue 3 (Inertia), TypeScript, dan MySQL.
    ```

    | Kolom lain     | Pilihan                                               |
    | -------------- | ----------------------------------------------------- |
    | Visibility     | **Public** (agar perekrut bisa melihat, Pages gratis) |
    | Add README     | **Off**, sudah ada di proyek                          |
    | Add .gitignore | **No .gitignore**, sudah ada di proyek                |
    | Add license    | **No license**, sudah ada di proyek (MIT)             |

    Klik **Create repository**. Repo harus tetap kosong sampai blok di langkah 2 dijalankan.

4. Ekstrak ZIP, lalu buka terminal **di dalam folder `faktur-akuntansi`**. Di Windows disarankan memakai **Git Bash** (klik kanan di folder → _Open Git Bash here_).
5. Pastikan **tidak ada** folder `.git` di dalamnya (ZIP ini memang tidak menyertakannya). `vendor/`, `node_modules/`, `.env`, dan hasil build sudah diabaikan oleh `.gitignore`.

## 2. Salin dan Jalankan Blok Ini

```bash
git init
git branch -M main

git add artisan bootstrap public composer.json composer.lock .editorconfig .gitattributes .gitignore .env.example storage database/.gitignore config/app.php config/auth.php config/cache.php config/database.php config/filesystems.php config/logging.php config/mail.php config/queue.php config/services.php config/session.php lang app/Http/Controllers/Controller.php
git commit -m "chore: initial laravel 13 setup"

git add config/accounting.php database/migrations app/Enums app/Models
git commit -m "feat(db): add accounting schema, enums and models"

git add app/Services app/Support app/Notifications
git commit -m "feat: add ledger, invoice, payment, expense and report services"

git add app/Http app/Providers routes app/Console/Commands/CheckLedger.php app/Console/Commands/RemindOverdueInvoices.php
git commit -m "feat: add controllers, requests, commands and routes"

git add database/factories database/seeders
git commit -m "feat(db): add factories and seeder that replays 6 months of bookkeeping"

git add phpunit.xml tests
git commit -m "test: add unit and feature tests on mysql"

git add package.json package-lock.json .npmrc tsconfig.json vite.config.ts vitest.config.ts eslint.config.js .prettierrc.json .prettierignore
git commit -m "chore(frontend): add tooling and dependencies"

git add resources/css resources/views resources/js/app.ts resources/js/ziggy.d.ts resources/js/types resources/js/lib resources/js/layouts resources/js/components
git commit -m "feat(ui): add layout, shared components and helpers"

git add resources/js/pages
git commit -m "feat(ui): add invoice, payment, expense, ledger and report pages"

git add resources/js/demo demo vite.demo.config.ts app/Console/Commands/ExportDemoSnapshot.php
git commit -m "feat(demo): add serverless demo mode for artifact and github pages"

git add resources/js/__tests__ e2e playwright.config.ts
git commit -m "test: add vitest and playwright suites"

git add .github Dockerfile docker-compose.yml docker .dockerignore
git commit -m "ci: add github actions, dependabot and docker setup"

git add README.md docs CHANGELOG.md CONTRIBUTING.md LICENSE PANDUAN_GITHUB.md
git commit -m "docs: add readme, prd, architecture, uml, bpmn and guides"

git remote add origin https://github.com/muhamadivan1/faktur-akuntansi.git
git push -u origin main
git tag -a v1.0.0 -m "Faktur Akuntansi v1.0.0"
git push origin v1.0.0
```

Saat `git push` pertama, GitHub akan meminta login. Gunakan login lewat browser yang muncul atau Personal Access Token sebagai password.

Cek hasilnya dengan `git log --oneline`: harus ada 13 baris, dan `git status` harus bersih.

## 3. Setelah Push

1. **Aktifkan demo online**: buka **Settings → Pages → Build and deployment → Source: GitHub Actions**. Lalu buka tab **Actions**, pilih workflow **Demo (GitHub Pages)**, klik **Run workflow**. Setelah selesai, demo tersedia di `https://muhamadivan1.github.io/faktur-akuntansi/`.
2. Tab **Actions** juga menjalankan workflow **CI** (Pint, ESLint, Prettier, vue-tsc, Pest di MySQL, Vitest, Playwright). Titik kuning berarti masih berjalan; tunggu sampai centang hijau.
3. Dependabot akan membuat PR pembaruan GitHub Actions sesekali. Bila CI-nya hijau, cukup klik **Merge pull request**.
4. Lengkapi bagian **About**: di halaman utama repo, klik ikon roda gigi di kanan atas, lalu isi:

    **Description**: sudah terisi dari langkah 1.3. Bila masih kosong, salin lagi teksnya dari sana.

    **Website**

    ```text
    https://muhamadivan1.github.io/faktur-akuntansi/
    ```

    **Topics** (tempel satu per satu, tekan spasi atau Enter setelah tiap kata)

    ```text
    laravel vue inertiajs typescript mysql tailwindcss accounting invoicing double-entry erp pest playwright
    ```

    Hilangkan centang **Packages** dan **Deployments** bila ingin tampilan lebih ringkas, lalu klik **Save changes**.

5. Buat **Release** dari tag `v1.0.0` dan salin isi `CHANGELOG.md` sebagai catatan rilis.
6. _Pin_ repository ini di profil GitHub agar mudah dilihat perekrut.

## 4. Ringkasan Commit

| No  | Pesan commit                                                              | Jumlah file |
| --- | ------------------------------------------------------------------------- | ----------- |
| 1   | `chore: initial laravel 13 setup`                                         | 40          |
| 2   | `feat(db): add accounting schema, enums and models`                       | 21          |
| 3   | `feat: add ledger, invoice, payment, expense and report services`         | 12          |
| 4   | `feat: add controllers, requests, commands and routes`                    | 27          |
| 5   | `feat(db): add factories and seeder that replays 6 months of bookkeeping` | 4           |
| 6   | `test: add unit and feature tests on mysql`                               | 12          |
| 7   | `chore(frontend): add tooling and dependencies`                           | 9           |
| 8   | `feat(ui): add layout, shared components and helpers`                     | 27          |
| 9   | `feat(ui): add invoice, payment, expense, ledger and report pages`        | 23          |
| 10  | `feat(demo): add serverless demo mode for artifact and github pages`      | 13          |
| 11  | `test: add vitest and playwright suites`                                  | 9           |
| 12  | `ci: add github actions, dependabot and docker setup`                     | 12          |
| 13  | `docs: add readme, prd, architecture, uml, bpmn and guides`               | 36          |

## 5. Bila Terjadi Masalah

| Pesan                                                             | Solusi                                                                                                                                                                                     |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Teks yang di-paste tercampur / `nothing added to commit` berulang | Terminal kewalahan menerima paste. Hapus riwayat dengan `rm -rf .git`, simpan blok di atas ke file `../commit-faktur.sh` (di luar folder proyek), lalu jalankan `bash ../commit-faktur.sh` |
| `remote origin already exists`                                    | `git remote set-url origin https://github.com/muhamadivan1/faktur-akuntansi.git`                                                                                                           |
| `failed to push some refs` (repo GitHub tidak kosong)             | Hapus repo lalu buat ulang tanpa README, atau `git pull --rebase origin main` lalu push lagi                                                                                               |
| `pathspec ... did not match any files`                            | Terminal tidak berada di folder root proyek. Jalankan `cd faktur-akuntansi` dulu                                                                                                           |
| `Author identity unknown`                                         | Jalankan langkah 1.2 lalu ulangi blok mulai dari baris `git add` yang gagal                                                                                                                |
| Halaman Pages 404                                                 | Pastikan langkah 3.1 sudah dilakukan dan workflow **Demo (GitHub Pages)** sudah hijau                                                                                                      |

## 6. Alur Kerja Selanjutnya (fitur baru)

```bash
git switch -c feat/rekonsiliasi-bank
# ... ubah kode, lalu jalankan pemeriksaan:
vendor/bin/pint && npm run format && npm run lint && npm run typecheck
vendor/bin/pest && npm test
git add .
git commit -m "feat(ledger): tambah rekonsiliasi rekening koran"
git push -u origin feat/rekonsiliasi-bank
```

Lalu buat Pull Request di GitHub, tunggu CI hijau, dan merge.
