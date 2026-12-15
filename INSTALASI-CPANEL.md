# Tutorial Instalasi Tata Kelola di Shared Hosting cPanel

Panduan memasang aplikasi **Tata Kelola** (CodeIgniter 4 / PHP 8.2+) pada shared hosting cPanel — tanpa shell/SSH, cukup File Manager, MySQL Database Wizard, MultiPHP INI Editor, dan wizard instalasi bawaan aplikasi.

> Versi singkat ada di `README.md` bagian *Tutorial Instalasi*. Dokumen ini khusus jalur cPanel.

## Hal yang Perlu Disiapkan di Provider

Sebelum mulai, pastikan paket hosting memenuhi (tanyakan ke provider bila ragu):

| Kebutuhan | Nilai |
|---|---|
| PHP | **8.2 atau lebih baru** (8.3 disarankan) — per-domain via *Select PHP Version* / *MultiPHP Manager* |
| Extension aktif | `mysqli`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `dom`, `curl`, `openssl` |
| Database | MySQL/MariaDB + phpMyAdmin (untuk cadangan/cek) |
| Modifikasi URL | `mod_rewrite` aktif (standar cPanel/Apache) |
| Kemampuan tulis | Folder proyek & `writable/` dapat ditulis user PHP hostingmu |
| HTTPS | Sertifikat SSL aktif (AutoSSL/Lets Encrypt) — **wajib** untuk absensi GPS & kamera QR |

Tanpa SSH, dependensi sudah termasuk: **`vendor/` (41 MB) ter-commit di repo**, jadi tidak perlu menjalankan Composer di hosting. Cukup unggah seluruh folder proyek.

## Langkah 1 — Atur PHP di cPanel

1. Buka **Select PHP Version** (atau **MultiPHP Manager**) → pilih domain/subdomain tujuan → set **PHP 8.2+** sebagai default domain tersebut.
2. Centang extension: `mysqli`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `dom`, `curl`, `openssl`, `fileinfo`, `tokenizer`, `json`.
3. Di **MultiPHP INI Editor** → domain yang sama → pastikan (atau tambahkan):
   ```ini
   upload_max_filesize = 10M
   post_max_size = 12M
   max_execution_time = 120
   memory_limit = 256M
   ```
   Empat nilai ini dipakai untuk unggah lampiran cuti, logo (maks. 2 MB resmi tapi butuh ruang), dan proses instalasi sekali klik.

## Langkah 2 — Buat Database di cPanel

1. Buka **MySQL Database Wizard**.
2. Buat database (mis. `namamu_telakelola`), buat user khusus, beri **ALL PRIVILEGES** pada database tersebut.
3. Catat tiga nilai ini — akan diisi ke wizard aplikasi:
   - Nama database persis seperti di wizard (biasanya berprefix, mis. `userku_telakelola`).
   - Username persis (mis. `userku_tela`).
   - Password database.
4. Host database pada shared hosting hampir selalu **`localhost`** (port `3306`). Isi `localhost` di form wizard, bukan domain publik.

## Langkah 3 — Unggah Aplikasi

Dua cara — pilih salah satu:

**A. ZIP via File Manager (paling mudah)**

1. Buat ZIP berisi **isi** folder proyek: `app/`, `public/`, `writable/`, `vendor/`, `spark`, `composer.json`, `env`, `version.json`, `integrity.json`, `version.sig`, `.htaccess` (root, untuk Pola B), `README.md` ini — **tanpa** `.env`, tanpa `writable/installed.lock`, tanpa `writable/install.token` (file-file itu hasil instalasi di server, jangan ikut terunggah dari server lain).
2. cPanel → **File Manager** → folder tujuan:
   - Subdomain (disarankan): buat subdomain `tela.domainmu.com` → *Document Root* = `~/tela-kelola/public` (pola A Langkah 4).
   - Domain utama / add-on domain yang document root-nya folder proyek: unggah ke `~/tela-kelola/` lalu arahkan document root ke folder itu sendiri (pola B Langkah 4, memakai `.htaccess` root yang sudah ada di repo).
3. Unggah ZIP → *Extract* → pastikan struktur hasilnya:
   ```text
   tela-kelola/
     app/  public/  vendor/  writable/  spark  env  ...
   ```
   Isi `public/` harus berisi `index.php`, `.htaccess`, `assets/`, `favicon.ico`, `robots.txt`.

**B. Git Version Control (bila provider menyediakan)**

cPanel → **Git Version Control** → *Create* → clone `https://github.com/ananto4/tatakelola.git` ke `~/tela-kelola`. Setelah clone, folder `vendor/` sudah ikut (ter-commit di repo). Setiap update cukup *Pull or Deploy* dari halaman yang sama.

> **Jangan** unggah/lupa menyertakan: `.env` lama dari server lain, `writable/installed.lock`, `writable/install.token`, dan file PDF hasil generate (`writable/uploads/permits/*.pdf`). `.env` dan lock akan dibuat wizard di server ini. Sertakan `.htaccess` di `public/` — tanpa file itu URL bersih (`/panel`, `/login`) tidak bekerja.

> **Dua pola document root didukung — pilih satu, jangan dicampur:**
>
> - **Pola A (direkomendasikan):** Document Root → `~/tela-kelola/public`. Aplikasi tinggal di satu level atasnya (`~/tela-kelola/`), di luar web root.
> - **Pola B:** Document Root → `~/tela-kelola/` (folder proyek itu sendiri, domain utama/`public_html`). Aplikasi bekerja karena `.htaccess` **root** meneruskan semua request ke `public/` dan memblokir `.env`, `app/`, `writable/`, `vendor/`. Pola B menaruh folder privat di dalam web root secara fisik — masih berisiko bila blokir terlewat, jadi A tetap pilihan utama bila panel domain Anda mengizinkannya.

## Langkah 4 — Arahkan Document Root Domain

Uji URL adalah `https://domainmu.com/` dan `https://domainmu.com/login` — keduanya harus `200`. Beda pola A/B adalah **path direktori fisik** Document Root, bukan tampilannya:

**Pola A — Document Root ke `public/` (direkomendasikan).**

- cPanel → *Domains* → subdomain/domain → *Document Root* = `/home/userku/tela-kelola/public`.
- `app/`, `writable/`, `.env`, `vendor/` berada satu level di atas web root dan tidak dapat diakses browser sama sekali.
- `.htaccess` root proyek tidak terpakai pada pola ini (tidak berbahaya dibiarkan).

**Pola B — Document Root ke folder proyek (domain utama / `public_html`).**

- cPanel → *Domains* → *Document Root* = `/home/userku/tela-kelola` (folder isi proyek), atau untuk domain utama isinya dipindah ke `public_html/` **dengan struktur proyek yang sama** (termasuk `.htaccess` root).
- `.htaccess` **root** (sudah ada di repo) meneruskan semua request ke `public/index.php/…` dan memblokir `.env`, `app/`, `system/`, `tests/`, `writable/`, `vendor/`, `deploy/`, `composer.*`, `spark`. Tanpa file root ini pola B **tidak** bekerja — jangan dihapus.
- Deteksi `baseURL` pra-instalasi menganggap docroot `public/` dan docroot root sebagai lokasi aplikasi yang sama (`/`), jadi hasil wizard tidak terkunci ke path `/public/`.

Verifikasi wajib untuk kedua pola: buka `https://domainmu.com/` → aplikasi/wizard, dan `https://domainmu.com/.env`, `https://domainmu.com/app/`, `https://domainmu.com/writable/logs/`, `https://domainmu.com/vendor/` harus **403/404**, bukan berisi teks.

File `public/.htaccess` sudah berisi aturan rewrite CI4 standar (tanpa `index.php` pada URL bila `mod_rewrite` aktif). Jangan dihapus.

## Langkah 5 — Atur Izin Folder

Di **File Manager**, pilih `tela-kelola/writable` → *Change Permissions* → `775` (atau `777` hanya bila provider memintanya — `775` cukup karena user PHP hosting adalah pemilik akun). Terapkan rekursif ke subfoldernya:

```text
writable/cache writable/logs writable/session
writable/uploads writable/uploads/permits writable/uploads/branding writable/uploads/leaves
```

Folder utama proyek (`tela-kelola/`) juga perlu bisa ditulis (wizard menulis `.env` di root proyek) → `775`.

> **Updater in-app butuh izin tulis ke `app/` juga.** Menu *Pembaruan Sistem* menulis berkas rilis ke `app/`, `public/assets/`, dan root proyek. Tidak cukup `writable/` saja: bila folder aplikasi hasil extract berizin `755` milik akun hosting sedangkan PHP berjalan sebagai user lain, update ke subfolder **baru** (mis. `app/Views/panel/guestbook/`) gagal dengan pesan “Folder tujuan tidak bisa ditulis user PHP hosting”. Perbaikannya:
>
> 1. Di File Manager, pilih folder proyek (`tela-kelola/`) → *Change Permissions* → `775`, lalu **Recurse into subdirectories only** untuk `app/` dan `public/assets/` (jangan rekursif penuh — `.env` tetap `600`).
> 2. Klik *Update* lagi. Updater kini memeriksa izin **sebelum** menulis berkas apa pun dan melaporkan folder persis yang bermasalah.

> Di sebagian provider, pemilik file PHP adalah user hosting sendiri, jadi `775` langsung lolos. Bila halaman persyaratan wizard menunjukkan folder `writable` “tidak bisa ditulis”, naikkan sementara ke `777`, selesaikan instalasi, lalu turunkan kembali ke `775` dan uji ulang halaman panel.

## Langkah 6 — Jalankan Wizard Instalasi

Buka melalui HTTPS:

```text
https://domainmu.com/install
```

> Sebelum `.env` terbit, aplikasi mendeteksi domain dari request kedatangan, jadi wizard selalu muncul di domain yang sedang Anda buka — tidak perlu menyalin `.env` bootstrap atau mengisi domain di kode. Setelah klik *Pasang Sekarang*, domain tersebut dikunci otomatis ke `.env` hasil wizard.

1. **Cek Persyaratan** — semua item hijau: versi PHP, extension, folder `writable` bisa ditulis, folder utama bisa ditulis (untuk `.env`), `vendor/autoload.php` ada. Bila ada yang merah, perbaiki di Langkah 1/5 lalu *Muat ulang*.
2. **Form Database** — isi host `localhost`, port `3306`, nama database & user dari Langkah 2, password, prefix **kosongkan**. Klik *Tes Koneksi* — harus muncul sukses sebelum lanjut. Centang *buat database* hanya bila provider mengizinkan user membuat database dari aplikasi (umumnya tidak — database sudah dibuat pada Langkah 2, jadi biarkan tidak dicentang).
3. **Form Admin** — nama operator, username, email, NIP (opsional), kata sandi yang **kuat** + konfirmasi. Akun ini dibuat dari form — tidak ada akun bawaan. Akan diminta mengganti kata sandi pada login pertama.
4. **Form Pengaturan** — nama aplikasi/satuan kerja, kota (dipakai pada Surat Izin Cuti), alamat, kertas formulir Word (`A4`/`F4`).
5. Klik **Pasang Sekarang** sekali → aplikasi menulis `.env` (mode `0600`, kunci enkripsi acak) lalu menjalankan seluruh migrasi skema dan seed dasar dalam satu proses.
6. Bila proses berhenti di tengah (timeout hosting pada paket kecil), halaman penyelesaian menampilkan tombol coba lagi — klik sampai muncul status selesai; **jangan** ke `/login` sebelum lock terbentuk.

Setelah selesai:

- `writable/installed.lock` terbentuk → `/install` diarahkan permanen ke `/login`.
- Login di `/login` dengan akun admin dari form → ganti kata sandi → sidebar panel tampil.
- Menu **Pengaturan Satker** (admin saja): lengkapi nama resmi, alamat, kota, PPK, dan unggah logo bila ada.

## Langkah 7 — Verifikasi & Pengaman

Di browser, cek berurutan:

| URL | Hasil yang benar |
|---|---|
| `https://domainmu.com/install` | diarahkan ke `/login` (sudah terpasang) |
| `https://domainmu.com/login` | 200, form login tampil |
| `https://domainmu.com/panel` (belum login) | 302 ke login |
| `https://domainmu.com/env` dan `/.env` | 403/404 — **bukan** isi file |
| `https://domainmu.com/writable/logs/` | 403/404 |

Pengaman tambahan di cPanel:

- Aktifkan **AutoSSL** untuk domain; bila `Force HTTPS Redirect` tersedia, aktifkan.
- Di *MultiPHP INI Editor* pastikan `expose_php` tidak kritis — biarkan standar provider.
- Cadangkan berkala: cPanel → *Backup* (database + folder `tela-kelola/`), terutama `writable/uploads/` (PDF surat izin & lampiran).
- Jangan aktifkan *development* di production: `CI_ENVIRONMENT` diatur wizard (`production`); jangan diubah lewat File Manager kecuali paham risikonya.

## Langkah 8 — Pengaturan di Dalam Aplikasi

1. **Pengaturan Satker** (admin): nama satker, kota, alamat, PPK, logo.
2. **Master data**: Unit Kerja → Jabatan → Pegawai → Jenis Cuti → Hari Libur (`holidays`).
3. **Pengguna**: buat akun untuk pegawai yang boleh login mandiri dan tautkan ke data pegawai; beri role sesuai (`hr_verifier`, `approver`, `employee`).
4. **Absensi**: buat Jadwal → Sesi; ingat **GPS/kamera QR hanya bekerja di HTTPS** (atau `localhost` untuk uji).

## Update Versi (nanti)

Karena folder `vendor/` ter-commit, update cukup mengganti file aplikasi — tanpa Composer di hosting:

1. Cadangkan database + `writable/` (terutama `uploads/`).
2. Unggah file baru menimpa yang lama **di folder proyek yang sama** (bukan `public/` saja). Pertahankan `.env` dan `writable/installed.lock` di server — jangan tertimpa.
3. Buka `/login` — bila rilis membawa migrasi baru, jalankan migrasi lewat SSH bila provider menyediakan, atau minta provider menjalankannya. Bila sama sekali tidak ada shell dan rilis membawa migrasi, gunakan menu **Updater** (khusus super admin) dengan paket update bertanda tangan.
4. Verifikasi integritas rilis: halaman panel tetap 200; bila ragu, minta provider menjalankan `php deploy/cek-tanda-tangan.php` di folder proyek.

## Troubleshooting cPanel

| Gejala | Penyebab & perbaikan |
|---|---|
| Halaman persyaratan: extension merah | Aktifkan extension itu di *Select PHP Version* domain yang sama, lalu muat ulang |
| Folder `writable` tidak bisa ditulis | *Change Permissions* → `775` rekursif; bila tetap merah, `777` sementara lalu turunkan lagi setelah instalasi |
| Folder utama tidak bisa ditulis (`.env`) | Folder proyek `tela-kelola/` → `775` |
| Tes koneksi gagal padahal database ada | Host harus `localhost` (bukan IP/domain publik), nama database/user **persis** termasuk prefix akun (mis. `userku_db`), password benar, user sudah diberi ALL pada database itu di wizard |
| URL `/panel` menjadi 404 / `index.php` selalu tampil | `.htaccess` di `public/` hilang atau document root salah (bukan ke `public/`) — periksa Langkah 3–4 |
| Isi `.env`/log bisa dibuka browser | Document root **bukan** `public/` — ubah ke Langkah 4; ini kritis keamanan |
| Instalasi berhenti/timeout di tengah migrasi | Paket hosting kecil (timeout rendah) — naikkan `max_execution_time`, lalu lanjutkan dari tombol coba lagi di halaman penyelesaian; jangan mulai dari nol |
| Lupa kata sandi admin | Reset lewat phpMyAdmin hanya sebagai jalan terakhir (hash `password_hash` PHP) — lebih aman minta provider reset; akun admin selalu bisa dibuat ulang dari menu Users oleh super admin lain |
| Absensi: kamera/lokasi tidak jalan | Akses masih HTTP — aktifkan AutoSSL + HTTPS penuh; GPS & `getUserMedia` diblokir browser di HTTP biasa |
| Perkakas 500 `Permission denied` pada view baru | File hasil unzip/ekstrak berizin salah — `775` folder & `644` file di folder terkait |
| Update gagal: `file_put_contents(.../app/Views/panel/<modul-baru>/...php): Failed to open stream: Permission denied` | Folder tujuan updater tidak bisa ditulis user PHP hosting (hasil extract `755`, folder modul baru belum ada/baru dibuat `755`). Di File Manager: folder proyek & `app/` → `775` (rekursi subfolder `app/` + `public/assets/` saja; `.env` tetap `600`), lalu klik *Update* lagi. Rilis v1.0.79+ sudah memeriksa izin sebelum menulis apa pun — pesannya menyebut folder persis yang harus diubah |

## Catatan untuk Shared Hosting

- Jalur ini untuk **satu satker** — cukup satu instalasi per domain/subdomain.
- Bila provider membatasi eksekusi Cron/CLI, fitur yang berjalan via web (cuti, absensi, surat izin, instalasi) tetap bekerja penuh karena tidak bergantung pada background job.
- phpMyAdmin di cPanel cukup untuk cadangan manual; jangan publikasikan port database ke luar hosting.
