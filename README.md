# Tata Kelola

Aplikasi internal satu satuan kerja untuk manajemen kepegawaian, pengajuan & persetujuan cuti, absensi, penerbitan Surat Izin Cuti resmi, serta modul pendukung operasional (BMN, Persediaan, Izin Keluar Kantor, Surat Tugas & SPPD, Penomoran, Surat Keluar, Dokumen & SK, Rapat, Pengingat notifikasi terjadwal, dan Manajemen SOP). Dibangun dengan **CodeIgniter 4** dan **PHP 8.2+**, dirancang ringan dan dapat berjalan di VPS/shared hosting dengan document root di `public/`.

## Gambaran Aplikasi

### Fitur Utama

- **Autentikasi & Keamanan Akun**: login sesi dengan username atau NIP, *password hashing* (`password_verify`), penguncian akun setelah 5 kali gagal login selama 15 menit, dan kewajiban ganti kata sandi pada akun hasil instalasi/seed.
- **Kontrol Akses Berbasis Peran & Izin (RBAC)**: peran `admin`, `hr_verifier` (SDM/Kepegawaian), `approver` (pejabat berwenang), dan `employee`, dengan katalog permission berbasis aksi (`modul.aksi`) di `app/Config/Permissions.php`. Role `admin` memiliki semua permission.
- **Manajemen Pegawai & Struktur Organisasi**: pengelolaan pegawai, jabatan, dan unit kerja hierarkis, jabatan pelaksana/fungsional, serta penautan pegawai dengan akun pengguna.
- **Master Jenis Cuti**: konfigurasi kode jenis cuti (`CT`, `CB`, `CS`, `CM`, `CAP`, `CLTN`, `CHJ`), sasaran pegawai (`PNS`, `PPPK`, `BOTH`), syarat masa kerja minimal, batas durasi, kewajiban lampiran, dan aturan pemotongan saldo tahunan.
- **Saldo Cuti Tahunan & Alokasi FIFO**: kuota tahun berjalan (`N`, default 12 hari) dengan sisa penangguhan `N-1` dan `N-2` yang dipotong berurutan FIFO (`N-2` → `N-1` → `N`), batas pemakaian tahunan maksimal 24 hari, dukungan penangguhan yang diperpanjang, inisialisasi massal tahunan, dan pengembalian saldo otomatis bila pengajuan ditolak/dibatalkan.
- **Kalkulator Hari Kerja Efektif**: menghitung jumlah hari kerja dengan mengecualikan akhir pekan (Sabtu/Minggu) dan daftar hari libur pada tabel `holidays`.
- **Pengajuan & Persetujuan Cuti Berjenjang**: snapshot jabatan, unit kerja, atasan langsung, dan Pejabat Berwenang (PyB) saat pengajuan; unggahan lampiran; alur persetujuan bertahap (atasan langsung → HR/SDM → approver final) dengan status `pending_supervisor` → `pending_hr` → `pending_approver` → `approved` / `rejected` / `revision_needed` / `postponed`, serta riwayat keputusan lengkap. Penyesuaian cuti yang disetujui memperbarui saldo dan mencabut Surat Izin Cuti terkait bila cuti dibatalkan.
- **Formulir Word (.docx)**: unduh *Formulir Permintaan dan Pemberian Cuti* format BKN dari detail pengajuan. Kertas formulir mengikuti pengaturan `leave.formPaper` (`A4`/`F4`).
- **Surat Izin Cuti & PDF Resmi**: setelah disetujui final, petugas berizin (`leave.permit.issue`) menerbitkan surat dengan **penomoran manual yang terkunci** (nomor unik, tidak dapat diubah/di-edit). PDF digenerate di server (Dompdf) mengikuti struktur formulir Word seksi I–VIII, dengan pilihan kertas **Folio (F4, default)** atau **A4** per surat — keduanya pas 1 halaman — disimpan privat beserta SHA-256 dan dapat diunduh/dicetak dari panel. Setiap surat memiliki QR verifikasi publik di `/verify-leave/{token}` (tanpa NIP); semua upaya verifikasi tercatat di log.
- **Modul Absensi**: satu modul dengan pola Jadwal → Sesi untuk 4 jenis kegiatan — *rapat* (tanggal ditentukan, buka manual oleh Penanggung Jawab/PJ), *masuk–keluar*, *apel pagi*, dan *apel sore* (mingguan, hari ditentukan). Metode per jadwal dapat berupa geolokasi saja (radius custom 10–5.000 m, default 100 m, **auto-open** mengikuti jendela waktu), QR saja (**tanpa GPS/radius**, cukup pindai token QR — statis atau rotating tiap 60 detik), atau keduanya (buka manual PJ + GPS + QR). Peserta default semua pegawai aktif, dikecualikan yang cuti/dinas disetujui; keterlambatan/pulang awal ditandai otomatis; koreksi manual PJ wajib alasan dan tercatat di audit log; rekap dapat diekspor ke CSV.
- **BMN (Barang Milik Negara)**: pengelolaan ruangan dan aset, transaksi pemakaian/perawatan, SK pengguna, dan Berita Acara Serah Terima (BAST) — tanpa approval (`bmn.manage`). Cetakan Word **SK Pengguna / BAST Penyerahan / BAST Pengembalian** dapat memakai **template `.docx` custom per satker** (variabel `{{...}}`; kelola di `panel/bmn/templates` — tautan "Template Cetak" di halaman BMN): unggah versi baru langsung aktif, versi lama tersimpan immutable (dapat diaktifkan kembali/dinonaktifkan → layout bawaan). Tanpa template aktif — atau bila render gagal — cetakan otomatis memakai **layout bawaan aplikasi**, jadi tidak pernah buntu.
- **Persediaan**: barang habis pakai berbasis batch (FEFO/FIFO) — gudang, jenis barang, penerimaan, bon permintaan pegawai, verifikasi & reservasi batch, bukti pengeluaran/tanda terima, kartu stok, stock opname, dan penghapusan; tanpa approval berjenjang (`stock.manage` untuk pengelola, `stock.request` untuk pemohon). Cetakan utama: **Bon Permintaan** dan **Tanda Terima** (PDF A4 + Word). Seluruh mutasi stok transaksional (`StockService`) dan tercatat append-only pada kartu stok.
- **Surat Tugas & SPPD**: penyusunan Surat Tugas dan SPPD untuk pencetakan Word — tanpa approval (`travel.manage`). Cetakan Word **Surat Tugas / SPPD** dapat memakai **template `.docx` custom per satker** (variabel {{...}}; kelola di panel/surat-tugas-sppd/templates — tautan "Template Cetak" di daftar & detail ST): unggah versi baru langsung aktif, versi lama tersimpan immutable (dapat diaktifkan kembali/dinonaktifkan → layout bawaan). Daftar peserta ST dirender otomatis sebagai baris tabel berulang dari {{peserta.no}} sampai {{peserta.unit}}. Tanpa template aktif — atau bila render gagal — cetakan otomatis memakai **layout bawaan aplikasi**, jadi tidak pernah buntu; berkas gabungan banyak SPPD selalu memakai layout bawaan.
- **Izin Keluar Kantor** (versi rencana): pegawai keluar kantor sementara di jam kerja lalu kembali hari yang sama, atau pulang lebih awal — cukup persetujuan atasan langsung, tanpa memotong saldo cuti dan **tanpa nomor surat**. Snapshot pegawai & atasan (termasuk Plt/Plh); pemohon tidak boleh memutus izinnya sendiri; jendela waktu tidak boleh tumpang-tindih antar izin approved; ditolak bila sedang cuti disetujui pada tanggal izin. Pilihan pegawai untuk membuat izin atas nama orang lain hanya tampil bagi pemegang `hr.admin.manage`. Permission `exitpermit.request`, `exitpermit.approve`, `exitpermit.report`, `hr.admin.manage`. Cetakan: **Surat Izin Keluar PDF A4 (dengan QR verifikasi publik) + Word** setelah disetujui; layar Pantau dan Rekap CSV/PDF. Banner status izin tampil di Dashboard & Absensi Saya; izin pulang awal yang disetujui membuat check-out tidak ditandai pulang awal. Pencatatan jam keluar/kembali nyata (`actual_*`) dan status “Lewat Waktu Kembali” sengaja belum ada pada versi ini.
- **Penomoran Dokumen**: pola penomoran fleksibel (segmen urut/tahun/bulan/teks/kode satker), nilai segmen, counter terkunci per tahun, dan log penerbitan nomor (`number.manage`) — dipakai ulang oleh Surat Keluar, Dokumen & SK, dan Rapat.
- **Surat Keluar**: draft surat keluar, penerbitan nomor otomatis dari pola, dan cetak Word — tanpa approval (`outgoing.manage`).
- **Dokumen & SK generik**: jenis dokumen/template, draft, nomor manual/otomatis, masa berlaku untuk SK tahunan, daftar anggota (mis. tim SK), dan cetak Word — tanpa approval (`documents.manage`). Template DOCX custom per jenis dokumen dapat diunggah (versi immutable, validasi ZIP/makro/XXE, variabel `{{...}}` dari `word/document.xml`), disimpan privat di `writable/uploads/document-templates/`, dan dikunci versinya saat dokumen diterbitkan; bila tidak ada template custom, dipakai layout standar.
- **Rapat**: pengelolaan rapat tanpa approval (`meeting.manage` untuk pengelola, `meeting.view` untuk peserta) — undangan (nomor manual/otomatis dari pola penomoran), agenda & peserta (snapshot pegawai/pihak luar), jadwal & sesi absensi khusus per rapat (`kind=rapat`, `once`, peserta dari undangan; PJ membuka sesi dari layar Absensi yang ada, kehadiran pegawai dari `attendance_records`, pihak luar dicatat manual PJ), notulen (nomor manual/otomatis independen dari undangan), tindak lanjut dengan PIC dan tenggat, serta lampiran materi privat di `writable/uploads/meetings/{id}/`. Output: undangan & notulen PDF/Word, daftar hadir PDF landscape/Word/CSV, CSV tindak lanjut lintas rapat, dan notifikasi inbox/FCM kepada peserta & PIC. Ringkasan rapat mendatang dan tindak lanjut mendesak tampil di Dashboard.
- **Notifikasi Inbox & Push (FCM)**: notifikasi internal per pengguna (undangan rapat, notulen, tindak lanjut PIC, capaian SAKIP, dsb.) dengan pelacakan pengiriman push.
- **Pengingat (Notifikasi Custom Terjadwal)**: pengingat notifikasi terjadwal tanpa approval (`reminder.manage`) — jadwal dengan sasaran (semua pegawai ber-akun aktif / pegawai terpilih), jendela aktif, dan pola pengulangan (sekali jalan, harian, mingguan per hari, bulanan per tanggal, atau tanggal spesifik); beberapa **pesan child** per jadwal dengan jam kirim `HH:MM` sendiri dan target klik (modul panel dari allowlist atau tautan tervalidasi ketat); pengiriman inbox + push FCM ke penerima (pembuat jadwal otomatis dikecualikan), **idempoten per slot** berkat log kirim unik `(jadwal, pesan, slot)` sehingga cron tumpang tindih aman; deteksi cron via **heartbeat** (`command_heartbeats`) dengan widget status di panel. Pengiriman dijalankan cron eksternal `php spark reminder:dispatch --cron` — lihat *Tutorial Penggunaan* bagian *Pengingat*.
- **Manajemen SOP (Standar Prosedur Operasional)**: dokumen prosedur tanpa approval — pengelola (`sop.manage`) mengelola penuh, pegawai (`sop.view`) melihat SOP terbit + riwayat versi dan mengunduh berkas prosedur. **Nomor milik rantai SOP**: hanya root yang menerbitkan nomor (manual/otomatis dari pola penomoran, **terkunci** setelah terbit), revisi = versi baru yang mewarisi nomor rantai; kategori generik master satker, unit pengampu, maksud/scope, penandatangan manual, lampiran berkas prosedur privat (PDF/Word/Excel/gambar/teks, maks 10 MB), cover **PDF/Word 1 halaman F4/A4** dengan kop, riwayat versi, dan pengarsipan.
- **Daftar Tugas (ToDo)**: tugas **personal + delegasi multi-pegawai** untuk semua role (`todo.manage`) — judul, catatan, tenggat tanggal/jam, prioritas (rendah/sedang/tinggi), dan penugasan ke **satu atau lebih pegawai aktif** (child table `todo_assignees`); toggle selesai langsung dari index, filter *Jatuh tempo*, dan scope terisol per pengguna (404 untuk tugas orang lain). Tugas belum selesai bertenggat otomatis tampil di **Kalender Kerja** Dashboard (event hijau) untuk setiap pegawai yang ditugaskan. Lihat *Tutorial Penggunaan* bagian *Daftar Tugas*.
- **Register & Tracking Laporan**: laporan wajib satker tanpa approval (`report.manage`) — judul, kategori teks bebas, periodisitas (insidental/harian/mingguan/bulanan/triwulaan/semesteran/tahunan), tenggat periode berjalan, penanggung jawab opsional; pelacakan status *Belum Disusun → Disusun → Diserahkan* dengan opsi **majukan tenggat ke periode berikutnya** saat penyerahan (status otomatis kembali Belum Disusun — siklus baru); berkas pendukung privat per register (`writable/uploads/reports/{id}/`, PDF/Word/Excel/gambar/teks, maks 10 MB). Laporan belum diserahkan bertenggat ≤7 hari/lampau masuk feed *Perlu Tindakan Saya* Dashboard. Lihat *Tutorial Penggunaan* bagian *Register & Tracking Laporan*.
- **Renja / RKA (Perencanaan)**: matriks rencana kerja & anggaran tahunan per satker tanpa approval (`renja.manage`) — satu matriks per tahun anggaran (unik), baris kegiatan dengan indikator/target/volume/pagu/realisasi/sumber dana, capaian otomatis per baris & total; ekspor **Excel** (PhpSpreadsheet) dan cetak **Word** (template DOCX custom `renja_rka` via `RenjaTemplateService`, fallback layout bawaan berkop satker). Lihat *Tutorial Penggunaan* bagian *Renja / RKA (Rencana Kerja & Rencana Anggaran)*.
- **Daftar Aplikasi & Infrastruktur TI**: inventaris perangkat lunak/aplikasi dan perangkat TI non-BMN (server, jaringan, UPS, dll.) — **baca untuk semua pegawai** (`tik.view`), **kelola khusus pengelola** (`tik.manage`); jenis dropdown kurasi, vendor, PIC pegawai, status aktif/nonaktif, **lisensi + masa berlaku s.d.** dengan badge ≤30 hari/lampau, jumlah pengguna, spesifikasi bebas; feed *Perlu Tindakan Saya* Dashboard menghitung lisensi/kontrak dekat kedaluwarsa; ekspor **Excel**. Aset fisik TIK tetap tercatat di modul BMN. Lihat *Tutorial Penggunaan* bagian *Daftar Aplikasi & Infrastruktur TI*.
- **Helpdesk / Insiden TI**: tiket aduan & permintaan TIK dari pegawai (`helpdesk.request`) — nomor `HK-{tahun}-{urut}` internal terkunci, kategori dropdown kurasi, prioritas rendah/sedang/tinggi, status *Terbuka → Diproses → Selesai → Ditutup* (+ *Dibatalkan* oleh pemohon selama terbuka); pemohon hanya melihat tiketnya sendiri, **Pengelola TI** (`helpdesk.manage`) mengelola seluruh antrean: status, penugasan PIC, catatan resolusi, dan **thread diskusi** dua arah; notifikasi inbox+push saat tiket baru (ke pengelola), ditugaskan (ke PIC), dan selesai/ditutup (ke pemohon); feed antrean di Dashboard; scope terisol (404 tiket orang lain); **laporan bulanan/triwulanan/tahunan** khusus Pengelola — ringkasan periode, rekap per kategori/prioritas/status/PIC/pemohon, tren, dan ekspor Excel. Lihat *Tutorial Penggunaan* bagian *Helpdesk / Insiden TI*.
- **Kinerja SAKIP (pengumpulan capaian bulanan)**: Sasaran Strategis → IKU (PIC & verifikator per IKU) → Perjanjian Kinerja tahunan dengan target tahunan + target bulanan opsional; pengelola membuka **periode pengumpulan bulanan**, PIC mengisi realisasi per bulan + bukti privat (`writable/uploads/sakip/`, maks. 10 MB), verifikator per IKU memverifikasi/mengoreksi (pemohon tidak boleh memverifikasi miliknya sendiri). Rekap bulanan/triwulanan/tahunan otomatis mengikuti metode agregasi IKU (`sum`/`average`/`latest`/`ratio`, hanya realisasi terverifikasi) — bahan LKjIP; predikat resmi SAKIP tetap ranah evaluator. Revisi PK dalam tahun yang sama (duplikasi + aktivasi menutup revisi lama), agregasi rasio berbobot (Σ komponen/Σ nilai), cetak daftar IKU+target Word/PDF dengan template per satker, dan integrasi dashboard ("Perlu Tindakan Saya" + event tenggat periode di kalender) serta notifikasi PIC saat periode dibuka. Permission `sakip.manage` (pengelola/HR), `sakip.report` (PIC), `sakip.verify` (verifikator per IKU); badge antrean verifikasi di sidebar.
- **Potongan Bendahara (penghasilan & cicilan pegawai)**: bendahara (`bendahara.manage`) mengelola **katalog sumber penghasilan custom** (Gaji, Uang Makan, Tunjangan Kinerja, + tambahan bebas — tanpa seeder) dan **isian penghasilan per pegawai per bulan** (matriks + tombol *salin bulan lalu*); mencatat **pinjaman/kredit** (koperasi/bank/lainnya — nama kreditur bebas) bernomor `CK-{tahun}-{urut}` terkunci dengan **jumlah cicilan custom** (jadwal angsuran otomatis terbit); angsuran bisa **terpotong gaji**, **ditangguhkan dengan alasan** (jatuh tempo digeser, notifikasi ke pegawai), atau pinjamannya **dilunasi sisa lebih awal**; **rekap bulanan** (penghasilan − angsuran jatuh tempo = take home pay; yang ditangguh dikecualikan) + tandai semua terpotong massal. Pegawai (`bendahara.view`) melihat penghasilan & cicilan miliknya (*Potongan Saya*) + widget *Cicilan & Potongan Saya* di dashboard; bendahara mendapat item *Perlu Tindakan Saya* "angsuran jatuh tempo bulan ini belum terpotong". Notifikasi inbox+push saat pinjaman dicatat/ditangguh/dilunasi. Tanpa approval berjenjang. Lihat *Tutorial Penggunaan* bagian *Potongan Bendahara*.
- **Integrasi WhatsApp (bot + API)**: bot WhatsApp satker (`whatsapp-client-2`) sebagai **pipa tipis** ke API aplikasi (`POST /api/v1/wa/message`) — pegawai teridentifikasi dari **nomor WA terdaftar** (kolom di Data Pegawai); cek **sisa cuti tahunan, tiket helpdesk, izin keluar (SILK), & profil** via kata kunci; **buat tiket helpdesk** dan **ajukan pengajuan cuti via chat** (state machine percakapan 30 menit; validasi & notifikasi setara panel — kuota tahunan FIFO, nomor `HK-`/`CT-`); **jawaban otomatis kustom ala FAQ** dikelola admin di panel (`wa_auto_replies`, migrasi 000092; exact-match ternormalisasi, hanya dicocokkan setelah sesi aktif/pemicu transaksi/intent-menu bawaan gagal — aturan tidak pernah menyela alur berjalan; counter pemakaian per aturan; sesi kedaluwarsa mengabari pegawai sekali lewat balasan berikutnya); **push keluar** WA saat status tiket berubah & keputusan cuti (log `wa_push_log`; Notifier inbox/FCM tetap kanal primer). Lihat *Tutorial Penggunaan* bagian *Integrasi WhatsApp*.
- **Monitor Backup (laporan cron eksternal)**: hasil cron sinkronisasi data dari server lain (mis. `sync-sipp.sh` di VPS) diterima lewat API Bearer-token `api/v1/backup/report` (idempoten per `run_key`; job auto-register dari report pertama) — dasbor kartu job dengan badge OK/GAGAL/SKIP/ERROR/STALE, notifikasi gagal/skip-berurutan/**backup bisu** (watchdog menumpang cron `reminder:dispatch`, tanpa entri crontab baru) ke pemegang `backup.manage` + admin, laporan **bulanan/triwulanan/tahunan** HTML siap-cetak & PDF, serta retensi run otomatis (default 400 hari, env `backup.retentionDays`). Permission `backup.view` (read-only) & `backup.manage` (kelola job). Lihat *Tutorial Penggunaan* bagian *Monitor Backup*.
- **Pengaturan Satker (admin saja)**: identitas aplikasi/satuan kerja, alamat, kota, PPK, **logo**, **kop dokumen hybrid**, dan **URL API data pegawai** untuk import pegawai (tombol *Import dari API* di Data Pegawai aktif hanya bila URL terisi; NIP yang sudah ada dilewati/tidak diduplikasi) di menu *Pengaturan Satker* (permission `institution.manage`). Logo disimpan privat di `writable/uploads/branding/`; kop PDF default **Teks+Logo** dari field terstruktur, atau **Gambar Kop Penuh** (PNG/JPG/WebP/SVG maks. 5 MB di `writable/uploads/letterheads/`) bila satker memilihnya — berlaku pada PDF Izin Keluar, Bon Persediaan, Kartu BMN, dan Rapat (Word tetap kop teks).
- **Delegasi Plt/Plh**: pendelegasian wewenang pejabat berwenang selama berhalangan (menu Kepegawaian, permission `delegation.manage`), dipakai otomatis saat persetujuan dan dashboard.
- **Zona Waktu & Jam Server**: seluruh aplikasi memakai satu zona waktu satker (`Asia/Makassar`/WITA, diatur di `app/Config/App.php`). Jam yang tampil di dashboard/absensi adalah jam server yang dihitung maju di browser — bukan jam HP pengguna — agar konsisten dengan validasi server dan tidak dapat dimanipulasi.
- **Audit Log**: aktivitas penting (login, persetujuan, penerbitan/pencabutan surat, koreksi absensi, perubahan pengaturan) tercatat dan dapat ditelusuri.
- **Pembaruan Aplikasi Terverifikasi**: menu Updater khusus super admin; paket update wajib lolos verifikasi tanda tangan kriptografi RSA + SHA-256 dan hanya menyentuh allowlist direktori aplikasi/asset.

### Arsitektur Singkat

```text
app/
  Controllers/              Controller panel & publik (langsung, tanpa lapisan admin generik)
  Models/                   Model CI4 per tabel
  Libraries/                Service: LeaveCalculator, LeavePermitService/Pdf,
                            LeaveFormDocx, AttendanceService, InstallerService, dsb.
  Views/panel/              View panel (extend layouts/panel)
  Database/Migrations/      Migrasi skema (90 migrasi s.d. zona waktu satker)
  Database/Seeds/           Seeder data awal & opsional
  Config/Permissions.php    Katalog RBAC
public/                     Satu-satunya document root web server
writable/                   Runtime privat: cache, log, session, uploads, installed.lock
deploy/                     Skrip rilis & cek tanda tangan (rilis.php, cek-tanda-tangan.php)
spark                       CLI CodeIgniter (migrate, routes, permissions:sync, dsb.)
```

Grup route `panel` dilindungi filter `auth` + `permission:` dan CSRF global. URL tanpa login selalu diarahkan ke halaman login (302), bukan error.

## Prasyarat

| Komponen | Kebutuhan |
|---|---|
| PHP | ≥ 8.2 (disarankan 8.3) |
| Extension PHP | `mysqli`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `dom`, `curl`, `json`, `tokenizer`, `openssl`, `fileinfo` |
| Database | MariaDB 10.11+ atau MySQL (driver `MySQLi`), database kosong + user berhak `CREATE/ALTER/INDEX` |
| Composer | Composer 2 (untuk `composer install` bila folder `vendor/` belum tersedia) |
| Web server | Nginx/Apache dengan document root diarahkan ke `public/` — **jangan** expose root proyek |
| Jaringan | HTTPS wajib untuk absensi (geolokasi & kamera QR tidak bekerja di HTTP biasa) |

## Tutorial Instalasi

Instalasi pertama cukup dilakukan lewat **wizard instalasi** di browser — tidak perlu menyalin `.env` secara manual. Cara CLI manual tersedia sebagai alternatif.

> **Shared hosting cPanel?** Ikuti tutorial khusus **[INSTALASI-CPANEL.md](INSTALASI-CPANEL.md)** (ZIP via File Manager, MySQL Database Wizard, MultiPHP, document root ke `public/`, verifikasi & update tanpa SSH).

### 1. Ambil kode sumber

```bash
git clone https://github.com/ananto4/tatakelola.git tela-kelola
cd tela-kelola
```

### 2. Pasang dependensi PHP

```bash
composer install --no-dev --optimize-autoloader
```

Lewati langkah ini bila folder `vendor/` sudah tersedia (mis. pada paket rilis).

### 3. Siapkan database

Buat database kosong dan user khusus aplikasi, misalnya:

```sql
CREATE DATABASE tela_kelola CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tela_kelola'@'localhost' IDENTIFIED BY 'password-kuat';
GRANT ALL PRIVILEGES ON tela_kelola.* TO 'tela_kelola'@'localhost';
FLUSH PRIVILEGES;
```

Nama database/user bebas — nilai ini akan diisi pada form wizard (atau `.env` pada cara manual).

### 4. Siapkan folder runtime

`writable/` harus dapat ditulis oleh user web server (mis. `www-data`):

```bash
mkdir -p writable/cache writable/logs writable/session \
         writable/uploads/permits writable/uploads/branding writable/uploads/employees \
         writable/uploads/leave-attachments writable/uploads/documents \
         writable/uploads/document-templates writable/uploads/meetings
chown -R www-data:www-data writable
chmod -R 755 writable
```

Di dalam container Docker, jalankan `chown`/`chmod` dari dalam container sebagai root terhadap path aplikasi.

### 5. Jalankan wizard instalasi (disarankan)

Buka aplikasi di browser. Pada deploy bersih tanpa `.env`, aplikasi otomatis membuka wizard:

```text
http://server/install        (atau https://domain/install)
```

Alurnya:

1. **Cek persyaratan** — PHP ≥ 8.2, extension wajib, `vendor/autoload.php` ada, dan folder `writable/` dapat ditulis. Semua item harus berstatus OK sebelum lanjut.
2. **Form database** — host, port, nama database, username, password, prefix (boleh kosong). Gunakan tombol *Tes Koneksi* untuk memastikan database dapat dijangkau sebelum menyimpan.
3. **Form admin** — nama, username, email, NIP (opsional), kata sandi + konfirmasi. Akun ini dibuat dari form (tidak ada akun bawaan) dan **wajib mengganti kata sandi** saat login pertama.
4. **Form pengaturan satker** — nama aplikasi/satuan kerja, kota, alamat, dan kertas formulir Word (`A4`/`F4`).
5. **Sekali klik** — aplikasi menulis `.env` secara atomik (mode `0600`, kunci enkripsi dibuat acak), lalu menjalankan seluruh migrasi dan seed dasar (`InstallSeeder`: jenis cuti bawaan, akun administrator dari form, baris pengaturan pertama; plus struktur organisasi generik bila checkbox-nya dicentang) dalam satu proses. Bila gagal di tengah, halaman penyelesaian menampilkan tombol coba lagi — tidak perlu mengulang dari awal.

Setelah selesai, wizard **tertutup permanen**: penanda `writable/installed.lock` terbentuk dan `/install` diarahkan ke `/login`. Pada deploy lama yang sudah terpasang, lock dibuat otomatis saat pertama kali terdeteksi.

Yang **tidak** dibuat wizard: kredensial bawaan pengembangan, data pegawai contoh, dan struktur organisasi satker tertentu (lihat bagian *Seeder*).

### 6. Instalasi manual via CLI (alternatif)

Bila wizard tidak dipakai:

```bash
cp env .env
```

Lalu isi `.env` minimal:

```dotenv
CI_ENVIRONMENT = production
app.baseURL = 'https://domain-satker/'
app.forceGlobalSecureRequests = true

database.default.hostname = localhost
database.default.port = 3306
database.default.database = tela_kelola
database.default.username = tela_kelola
database.default.password = password-kuat
database.default.DBDriver = MySQLi
database.default.DBPrefix =

encryption.key = hex32:isi-dengan-kunci-acak-64-karakter-hex
```

Jaga `.env` tetap `chmod 600`. Isi `encryption.key` dengan kunci acak yang kuat (wizard instalasi membuatnya otomatis).

Selanjutnya:

```bash
php spark migrate --all
php spark permissions:sync
```

`permissions:sync` menyelaraskan katalog di `app/Config/Permissions.php` ke tabel role/permission. Buat akun admin pertama lewat menu Users (setelah login akun yang berhak) atau seeder pengembangan di bawah — untuk production, jangan memakai akun seed bawaan.

> Catatan: `app.baseURL` harus persis sama dengan URL akses aplikasi (termasuk skema dan port bila bukan standar), diawali `http://`/`https://` dan diakhiri `/`. Ketidaksesuaian `baseURL` membuat redirect login tampak “gagal diam-diam”.

### 7. Seeder

Ada dua jalur seed: **wizard instalasi** (disarankan untuk production) dan **CLI manual** (untuk pengembangan/demo atau instalasi manual). Akun login production hanya dibuat lewat wizard instalasi.

#### 7.1 Seed yang dijalankan wizard instalasi

Wizard menjalankan `InstallSeeder` dari payload form:

- unit sistem `SATKER_UTAMA` dan jabatan `ADMIN_SYS` bila belum ada;
- 7 jenis cuti bawaan melalui `LeaveTypeSeeder`;
- pegawai administrator + akun admin dari form wizard (wajib ganti kata sandi saat login pertama; tidak ada kredensial bawaan);
- baris pengaturan satker pertama dari form.

Bila checkbox **“Seed struktur organisasi bawaan”** dicentang pada wizard, `InstallerService` juga menjalankan `OrganisasiSeeder` (9 unit + 14 jabatan generik). Bila tidak dicentang, struktur organisasi dibuat menyusul lewat menu Unit & Jabatan atau CLI di bawah.

#### 7.2 Seeder CLI opsional

Jalankan hanya yang relevan. Semua seeder di bawah **idempoten untuk data yang sudah ada**: baris dengan kode/NIP yang sama dilewati dan tidak ditimpa, kecuali `LeaveTypeSeeder` yang memperbarui definisi jenis cuti berdasarkan `code`.

| Seeder | Isi | Kapan dipakai / catatan |
|---|---|---|
| `DatabaseSeeder` | Memanggil berurutan `LeaveTypeSeeder`, `OrganisasiSeeder` (tanpa membuat akun login) | Jalan pintas pengembangan/instalasi manual. Akun admin production tetap berasal dari wizard/`InstallSeeder` |
| `LeaveTypeSeeder` | 7 jenis cuti bawaan: `CT`, `CB`, `CS`, `CM`, `CAP`, `CLTN`, `CHJ` | Sudah dijalankan wizard melalui `InstallSeeder`; jalankan manual hanya bila database dibuat di luar wizard |
| `OrganisasiSeeder` | 9 unit generik (`SATKER`, Kepaniteraan, Kesekretariatan, 3 Subbagian, dst.) + 14 jabatan (Ketua s.d. Kepala Subbagian) | Struktur tipikal pengadilan tingkat pertama, bukan data satker tertentu. Nama akar bawaan `Satuan Kerja` — ubah sesuai identitas satker. Eselon Panitera/Sekretaris/Panitera Muda/Kasubbag sengaja kosong dan perlu disesuaikan dari SK struktur resmi |

```bash
# Contoh urutan CLI untuk instalasi manual/demo lokal (setelah migrate + permissions:sync):
php spark db:seed DatabaseSeeder    # jenis cuti + organisasi (tidak membuat akun login)

# Atau jalankan satu per satu sesuai kebutuhan:
php spark db:seed OrganisasiSeeder
php spark db:seed LeaveTypeSeeder
```


### 8. Verifikasi instalasi

```bash
php spark migrate:status
php spark routes | grep panel
php deploy/cek-tanda-tangan.php
```

Di browser: buka `/login` (harus 200) dan `/panel` tanpa login (harus 302 ke login). Login dengan akun admin, pastikan sidebar tampil dan Anda diarahkan mengganti kata sandi bila diminta.

### 9. Hardening production

- Gunakan `CI_ENVIRONMENT = production` — jangan tinggalkan `development` (Debugbar aktif) di server produksi.
- Pakai HTTPS (`app.baseURL` HTTPS) — wajib agar absensi geolokasi/kamera QR berfungsi.
- `.env` mode `600`; file PHP `644`, direktori `755`; `writable/` milik user web server.
- Document root web server wajib `public/` (`app/`, `writable/`, `.env`, `.git` tidak boleh terakses langsung dari web).
- Cadangkan database dan folder `writable/uploads/` secara berkala.
- Sebelum rilis baru: pastikan `git status` bersih, lalu `php deploy/rilis.php "<catatan rilis>"` untuk membuat commit bertanda tangan, dan `php deploy/cek-tanda-tangan.php` untuk verifikasi integritas.

## Tutorial Penggunaan

### Login

Buka `/login`, masuk dengan **username atau NIP** + kata sandi. Setelah 5 kali gagal, akun terkunci 15 menit. Akun hasil instalasi/seed diminta mengganti kata sandi pada login pertama.

### Dashboard

Menampilkan ringkasan pengajuan, persetujuan yang menunggu tindakan Anda, sisa cuti, **jam berjalan sesuai jam server (WITA)**, dan (bila Anda pengelola/peserta rapat) **ringkasan Rapat**: rapat mendatang serta tindak lanjut mendesak/lewat tenggat termasuk tugas PIC Anda. Jam ini sama dengan yang dipakai validasi absensi — mengubah jam HP tidak berpengaruh. **Kalender Kerja**: grid bulan interaktif tanpa library eksternal — hari libur (merah), rapat (biru; hanya rapat yang Anda ikuti/pimpin/notulen bila bukan pengelola), dan daftar tugas (hijau; tugas Anda + yang ditugaskan ke Anda, belum selesai, bertenggat); klik tanggal menampilkan panel detail event, navigasi prev/next/Bulan Ini, responsif di layar sempit. Data dari endpoint JSON `panel/dashboard/kalender/events` (rentang maks 92 hari, scope per permission, sumber event terbuka — lihat modul Daftar Tugas). Khusus pemegang permission `system.update`, Dashboard juga menampilkan **banner pembaruan** bila ada rilis baru: sumbernya cache `writable/cache/update_check.json` (dibaca tanpa jaringan); cache disegarkan otomatis saat dibuka admin bila sudah basi (TTL `updateCheckTtlSeconds`, default 1 jam, timeout jaringan pendek, gagal cek tidak menggagalkan Dashboard), saat halaman Pembaruan Sistem dibuka, atau lewat cron `php spark update:check` (mis. tiap jam). Pengguna non-`system.update` tidak memicu cek jaringan dan tidak melihat banner.

### Master Data (menu Kepegawaian/Organisasi)

Diisi oleh admin/SDM sebelum pengajuan pertama:

1. **Unit Kerja** — susun hirarki organisasi (`parent_work_unit_id`).
2. **Jabatan** — jabatan struktural/fungsional per unit atau umum.
3. **Pegawai** — NIP, nama + gelar, jabatan, unit, golongan (`rank_grade`), tanggal pengangkatan (dipakai menghitung masa kerja), jenis kepegawaian (PNS/PPPK), telepon, dan alamat. Tanpa akun login pun pegawai tetap dapat diajukan atasannya, tetapi pegawai yang dapat login mandiri perlu ditautkan ke akun `users` terlebih dahulu (menu Users → tautkan pegawai).
4. **Jenis Cuti** — kode, sasaran (PNS/PPPK/keduanya), syarat masa kerja, batas durasi, lampiran wajib, dan perilaku pemotongan saldo.
5. **Hari Libur** (`holidays`) — tanggal libur nasional/cuti bersama agar perhitungan hari kerja akurat.

### Pengajuan Cuti

1. Pegawai membuka menu Cuti → *Ajukan Cuti*, memilih jenis cuti, tanggal mulai–selesai, alasan, alamat selama cuti, nomor telepon, dan mengunggah lampiran bila jenis cuti mewajibkannya.
2. Sistem menyimpan **snapshot** jabatan/unit/atasan langsung/PyB saat pengajuan (perubahan master di kemudian hari tidak mengubah pengajuan lama), menghitung hari kerja efektif (akhir pekan & hari libur dikecualikan), dan memvalidasi sisa saldo.
3. Formulir Word dapat diunduh dari detail pengajuan untuk ditandatangani basah bila diperlukan.

### Persetujuan Berjenjang

Pengajuan bergerak `pending_supervisor` → `pending_hr` → `pending_approver` → `approved` (atau `rejected`/`revision_needed`/`postponed` di tahap mana pun):

- **Atasan Langsung** menyetujui/menolak/memberi catatan.
- **SDM/HR Verifier** memverifikasi kelengkapan, memotong saldo tahunan secara FIFO saat disetujui, dan menangani penangguhan (sisa `N-1`/`N-2` dengan batas sesuai aturan).
- **Pejabat Berwenang** memberi keputusan final. Bila pejabat berhalangan, delegasi Plt/Plh yang aktif akan bertindak mewakili.

Di menu *Persetujuan* pemegang izin dapat mengambil tindakan; di menu *Penyesuaian Cuti* SDM dapat membatalkan/mengubah cuti yang sudah disetujui — saldo dipulihkan otomatis dan Surat Izin Cuti terkait dicabut.

### Saldo Cuti

Menu *Saldo Cuti* menampilkan kuota dan sisa per pegawai per tahun (tahun berjalan, `N-1`, `N-2`). Inisialisasi massal tahunan membuat saldo tahun baru untuk semua pegawai aktif. Penyesuaian manual oleh SDM tercatat di audit log.

### Formulir Word & Surat Izin Cuti

1. Setelah status `approved`, detail pengajuan menyediakan **Surat Izin Cuti** (bukan terbit otomatis saat approval).
2. Petugas berizin `leave.permit.issue` membuka *Terbitkan Surat Izin*, mengisi **nomor surat manual**, tanggal terbit, penandatangan (PPK aktif/pejabat berwenang), dan **kertas PDF (Folio F4 default atau A4)**. Nomor harus unik se-aplikasi dan **terkunci** setelah terbit — tidak ada fitur edit nomor.
3. Tombol *Unduh PDF Surat Izin* menghasilkan PDF 1 halaman (F4 atau A4 sesuai pilihan) dengan QR verifikasi tertanam; halaman panel juga dapat dicetak (Ctrl+P) dengan ukuran kertas yang sama. Pastikan dialog print browser/printer memilih kertas yang sama dengan pilihan surat.
4. Siapa pun dapat memverifikasi keaslian di `/verify-leave/{token}` pada QR — halaman publik menampilkan status VALID/DICABUT beserta nomor surat, tanpa membuka NIP, dan setiap akses tercatat.

### Analisis Jabatan (Anjab)

Menu *Anjab & ABK* di sidebar membuka **Analisis Jabatan** (route `panel/anjab`), permission `analisis.jabatan`. Pemegang permission saat ini: role **Verifikator SDM**, **Pejabat Berwenang**, dan **Administrator**; role `admin` selalu berhak. Satu jabatan hanya boleh memiliki satu anjab yang sedang diproses; anjab **Disahkan** tidak dapat diubah — revisi dilakukan dengan **Buat Versi Baru** (salinan draft).

1. **Buat draft** — tombol *+ Buat Draft Anjab* di `panel/anjab` hanya menawarkan jabatan aktif yang belum pernah dibuatkan anjab. Draft langsung terbuka ke form isian.
2. **Isi formulir** — uraian tugas + tahapan (volume output tahunan, waktu penyelesaian per tugas dalam menit), komponen per tipe (*Bahan Kerja, Perangkat Kerja, Tanggung Jawab, Wewenang, Risiko Bahaya*), korelasi jabatan, lingkungan kerja, syarat jabatan per kategori (*Pendidikan Formal … Fungsi Pekerjaan*), serta ikhtisar dan identitas jabatan (atasan langsung, pemangku jabatan aktif).
3. **Alur status** — `draft` → **Diajukan** → **Terverifikasi** → **Disahkan**; tindakan per status tampil di detail sesuai hak role: **Verifikator SDM** memverifikasi, **Pejabat Berwenang** mengesahkan, keduanya dapat mengembalikan ke Draft (catatan wajib). Anjab Disahkan terkunci.
4. **Versi baru** — setelah Disahkan dan belum ada versi kerja, tombol *Buat Versi Baru* membuat draft salinan dengan nomor versi berikutnya; anjab lama tetap utuh. Cetakan memakai nama `Anjab-<jabatan>-v<N>.docx|.pdf`.
5. **Cetakan** — detail menyediakan **Cetak Word** (DOCX OOXML, A4 potret) dan **Cetak PDF** (Dompdf, fallback halaman cetak); baris list juga menyediakan tombol sama. Anjab partial/draft mencetak **Belum diisi** pada cabang kosong, id tak ada → 404. Tiap export tercatat audit (`job_analysis.export.word/.pdf`).
6. **Ekspor & impor antar-satker** — detail/list menyediakan **Ekspor Excel** dan **Ekspor paket JSON** (clone lossless); halaman list menerima **Impor Excel** dan **Impor Paket JSON**. Jabatan tujuan dicocokkan berdasarkan kode posisi; hasil impor selalu **Draft**. AuditLog mencatat create/export/import.
7. **API Agent** — internal `api/v1/agent` dengan Bearer token (`.env` `agent.api.token`, filter `agentauth`, CSRF di-except). Agent boleh membuat draft, mengisi, mengajukan (`submitted`), atau mengembalikan draft; **verifikasi/pengesahan tetap manusia** (agent → 403). Endpoint anjab: `GET/POST /api/v1/agent/anjab`, `GET /api/v1/agent/anjab/{id}`, `POST /api/v1/agent/anjab/{id}/update`, `POST /api/v1/agent/anjab/{id}/status`.

### Analisis Beban Kerja (ABK)

Menu *Anjab & ABK* membuka **Analisis Beban Kerja** (route `panel/abk`), permission `beban_kerja`, role **Verifikator SDM**, **Pejabat Berwenang**, **Administrator**; role `admin` selalu berhak. ABK dihitung per **unit kerja per tahun**, berbasis anjab **Disahkan**.

1. **Buat periode** — form `panel/abk`: unit kerja, tahun, menit efektif/tahun (bawaan `75000`) dan kelonggaran % (bawaan `0`). Status periode sama dengan Anjab: Draft → Diajukan → Terverifikasi → Disahkan; tindakan sesuai hak role.
2. **Tambah jabatan** — pada periode Draft, detail menyediakan *Tambah Jabatan (berbasis Anjab Disahkan)*: hanya jabatan unit tersebut yang anjab-nya **Disahkan** dan belum masuk periode. Tombol *+ Tambah & Hitung* langsung menghitung barisnya.
3. **Isi detail jabatan** — route `panel/abk/posisi/{id}` mengelola volume/norma waktu per tugas beserta sumber data (*Estimasi, Sampling, Catatan Harian, Data Historis*). Tombol *Hitung Ulang Semua Jabatan* (Draft) memproses ulang seluruh baris.
4. **Mesin hitung** — `waktu_tersedia = menit_efektif/tahun × (1 + kelonggaran/100)`; `kebutuhan = total beban menit ÷ waktu_tersedia` (desimal); `kebutuhan bulat = ceil(kebutuhan)`; `gap = kebutuhan bulat − pegawai eksisting` (+ kurang, − lebih); rekomendasi **Kurang / Cukup / Lebih**. Hasil tersimpan per jabatan di periode; list periode menampilkan total jabatan, kebutuhan bulat, eksisting, dan gap.
5. **Cetakan** — detail periode dan baris list menyediakan **Cetak Word / Cetak PDF** dokumen ABK periode; export tercatat audit (`workload_period.export.word/.pdf`) dengan nama berkas `ABK-<unit>-<tahun>.docx|.pdf`.
6. **API Agent** — endpoint ABK: `GET/POST /api/v1/agent/abk/periode`, `GET /api/v1/agent/abk/periode/{id}`, `POST /api/v1/agent/abk/periode/{id}/posisi`, `POST /api/v1/agent/abk/periode/{id}/hitung`, `POST /api/v1/agent/abk/periode/{id}/status`, `GET /api/v1/agent/abk/posisi/{id}`. Agent hanya draft/submitted; verifikasi/pengesahan manusia.

### Absensi

1. **Admin/SDM** membuat *Jadwal* (jenis kegiatan, hari/tanggal, jam buka–tutup, metode GPS/QR/keduanya, radius, QR statis/rotating, Penanggung Jawab), lalu membuka *Sesi* pada hari pelaksanaan. Sesi GPS-saja terbuka otomatis pada jendelanya; sesi QR/keduanya dibuka manual oleh PJ.
2. **Peserta** membuka *Absensi Saya* → *Check-in*: pada metode GPS, izinkan lokasi dan pastikan berada dalam radius; pada metode QR, pindai QR sesi (kamera browser, tanpa GPS); pada keduanya, lakukan keduanya. Check-in di luar jendela waktu, di luar radius, atau dua kali ditolak sistem. Keterlambatan dan pulang awal ditandai otomatis — kecuali pulang awal dengan izin keluar *Pulang Lebih Awal* yang disetujui (tidak ditandai pelanggaran). Banner status cuti & izin keluar hari ini tampil di atas daftar sesi.
3. **PJ** dapat membuka sesi QR, memantau peserta yang belum hadir, dan mengoreksi kehadiran secara manual dengan alasan wajib (tercatat di audit).
4. **Rekap** tersedia per sesi/jadwal dengan export CSV.

> Absensi GPS dan pemindaian QR kamera mensyaratkan **HTTPS** (atau `localhost` untuk uji lokal). Radius dan durasi token QR diatur per jadwal.

### Rapat

Tanpa approval — pengelola (`meeting.manage`) mengelola penuh; peserta (`meeting.view`) hanya melihat rapat yang mengundangnya.

1. **Buat draft rapat**: judul, tanggal/jam, tempat, pimpinan rapat, notulis, penandatangan undangan, peserta (pegawai atau pihak luar nama bebas), serta agenda bahasan dengan penyaji. Identitas pimpinan/notulis/penandatangan/PIC/penyaji disimpan sebagai **snapshot** — perubahan master tidak mengubah rapat lama.
2. **Terbitkan undangan**: nomor **manual** atau **otomatis** dari pola penomoran (terkunci setelah terbit, unik di database). Saat undangan terbit, sistem membuat **jadwal absensi khusus** (`kind=rapat`, sekali jalan) dengan peserta = pegawai undangan; sesi dibuat lazy oleh `AttendanceService` pada tanggal rapat dan dibuka PJ dari layar Absensi yang ada.
3. **Pelaksanaan**: pegawai check-in lewat Absensi seperti biasa (GPS/QR/keduanya sesuai jadwal); PJ dapat membuka sesi QR dan mencatat **kehadiran manual pihak luar** (hadir/terlambat/tidak hadir) dengan catatan. Tandai rapat **selesai** bila agenda tuntas.
4. **Notulen**: susun notulen per agenda (pembahasan, keputusan, tindak lanjut, PIC pegawai, tenggat), lalu terbitkan dengan nomor **manual/otomatis independen** dari undangan (terkunci). Isi notulen yang terbit terkunci; status tindak lanjut tetap dapat diperbarui PIC hingga selesai.
5. **Tindak lanjut & lampiran**: PIC memperbarui status tindak lanjut dengan catatan penyelesaian; peserta & PIC menerima notifikasi inbox/FCM saat undangan terbit, notulen terbit, dan tindak lanjut ditugaskan. Lampiran materi rapat disimpan privat (`writable/uploads/meetings/{id}/`, maks. 10 MB) dan hanya dapat diunduh lewat panel berpermission.
6. **Output**: undangan & notulen PDF A4/Word, daftar hadir PDF landscape/Word/CSV, serta CSV tindak lanjut lintas rapat (`panel/rapat/tindak-lanjut.csv`). Pembatalan rapat tidak menghapus nomor yang sudah terbit dan menonaktifkan jadwal absensinya.

### Pengingat (Notifikasi Custom Terjadwal)

Pengingat notifikasi terjadwal untuk pengingat rutin (mis. pengisian SAKIP, apel, laporan mingguan) — **tanpa approval**. Pengelola (`reminder.manage`, role `hr_verifier`; role `admin` selalu berhak) mengelola penuh di menu sidebar *Pengingat* (`panel/pengingat`). Pengiriman **tidak** dilakukan saat halaman dibuka, melainkan oleh **cron eksternal** yang memanggil command scheduler tiap menit.

1. **Buat jadwal**: nama (≤255 karakter), **sasaran** — *semua pegawai* (semua pegawai aktif ber-`system_role=employee` yang punya akun login aktif) atau *pegawai terpilih* (pilih dari daftar pegawai aktif ber-akun); **jendela aktif** tanggal mulai–selesai opsional; **pola pengulangan**: `sekali jalan` (hanya pada tanggal mulai yang wajib hari ini), `harian`, `mingguan` (pilih hari Senin–Minggu), `bulanan` (pilih tanggal 1–31), atau `tanggal spesifik` (daftar tanggal `Y-m-d`). Jadwal dapat dinonaktifkan/diaktifkan tanpa dihapus (toggle).
2. **Kelola pesan child** dari halaman detail jadwal: tiap jadwal dapat punya beberapa pesan berurutan. Per pesan: **judul** (≤150 karakter; dipangkas ke 120 saat push FCM), **isi** (opsional ≤500; dipangkas ke 300 saat push), **target klik** — *modul panel* dari **allowlist** (Analisis Jabatan, Analisis Beban Kerja, Notifikasi, Pengajuan Cuti, Izin Keluar Kantor, SAKIP, Absensi Saya, Buku Tamu, Data Pegawai, Persediaan, Surat Keluar, Surat Tugas & SPPD, Rapat, Dokumen & SK, Profil Saya) atau *tautan* dengan validasi ketat (internal harus diawali `/`, eksternal hanya `https://` tanpa kredensial; skema `javascript:`/`data:`/`vbscript:`, protocol-relative `//`, traversal path, null byte, dan backslash ditolak). **Jam kirim** `HH:MM` (1–24 jam, deduplikasi) — satu jadwal bisa punya beberapa jam. **Override** pola hari/tanggal per pesan opsional. Judul/isi yang memuat NIP otomatis disamarkan menjadi `[NIP]`. Menghapus jadwal ikut menghapus pesan & log kirimnya (CASCADE).
3. **Pengiriman (cron)**: `reminder:dispatch` mencari slot due hari ini dalam **toleransi grace 10 menit** (slot yang telat ≤10 menit tetap diproses sekali; yang lebih lama tidak di-replay). Setiap slot **idempoten** — log kirim unik `(schedule_id, message_id, due_key)` membuat cron tumpang tindih/run ganda aman (duplikat dilewati). Setiap penerima mendapat notifikasi **inbox + push FCM** (tipe `reminder.custom`) melalui `Notifier::notifyUser()`; pembuat jadwal otomatis dikecualikan dari penerima. Status per slot (`sent`/`partial`/`failed`/`skipped`) dan jumlah penerima/terkirim tercatat di `reminder_send_logs` dan tampil di halaman detail.
4. **Deteksi cron (heartbeat)**: panggilan dengan flag `--cron` mencatat heartbeat ke `command_heartbeats`; run manual tanpa flag **tidak** dihitung (agar tidak False-positive). Halaman index & detail jadwal menampilkan **widget heartbeat** untuk `reminder:dispatch` dan `notifications:retry` (terakhir jalan, umur, interval diharapkan 60 detik, peringatan **STALE** bila umur > interval + 120 detik — artinya cron belum di-set/berjalan). Cek cepat via CLI: `php spark reminder:status` (atau `--all`).
5. **Set cron** (mis. cPanel Cron Jobs, tiap menit — interval diharapkan 60 detik):

   ```cron
   * * * * * php /path/ke/aplikasi/spark reminder:dispatch --cron
   ```

   Disarankan juga menjalankan retry push dengan heartbeat terpisah: `php spark notifications:retry --cron`.
6. **CLI & audit**: `php spark reminder:dispatch --dry-run` menghitung slot due + estimasi penerima tanpa mengirim/mencatat apa pun; `--limit=N` membatasi slot diproses. Semua tindakan pengelola (buat/ubah/aktif-nonaktif/hapus jadwal & pesan, dispatch) tercatat di **audit log** (`reminder.dispatch` per jadwal yang terkirim).

Permission: `reminder.manage` (hr_verifier). Role `admin` selalu berhak.

### SOP (Standar Prosedur Operasional)

Dokumen prosedur operasional tanpa approval — pengelola (`sop.manage`) mengelola penuh di menu sidebar *SOP* (`panel/sop`); pegawai (`sop.view`) melihat SOP terbit dan mengunduh berkas prosedur. **Nomor milik rantai SOP**: hanya root rantai yang menerbitkan nomor (manual/otomatis dari pola penomoran) lalu **terkunci**; revisi dibuat sebagai versi baru yang **mewarisi nomor rantai** yang sama.

1. **Kategori (master generik)**: kategori proses SOP (mis. Pemerintahan, Pelayanan, Teknis) dikelola pengelola di halaman index — kode unik + nama + aktif/nonaktif. Kategori bukan hardcode; satker mendefinisikan sendiri.
2. **Buat draft**: judul (≤255), kategori, unit kerja pengampu, maksud/scope (≤5000), tanggal berlaku, **tanggal tinjau ulang**, dan **penandatangan manual** (jabatan/nama/NIP). Draft dapat diedit dan **dihapus** (satu-satunya status yang boleh dihapus).
3. **Lampiran berkas prosedur**: unggah PDF/Word/Excel/gambar/teks (maks 10 MB) ke `writable/uploads/sops/{id}/` — privat, hanya dapat diakses melalui panel berizin; tersedia pada draft & SOP terbit, dapat dihapus pengelola.
4. **Terbitkan**: dari draft, terbitkan **nomor rantai** — manual (unik di database, ≤100 karakter) atau otomatis dari **pola penomoran** (segment `{token}` diisi saat terbit; pola dibuat di menu Penomoran). Setelah terbit: status `Terbit`, waktu & penerbit tercatat (`issued_at`), data inti & nomor **terkunci** (edit ditolak); audit `sop.issue`.
5. **Revisi (versi baru)**: SOP terbit → *Buat Versi Baru* → draft versi+1 (satu draft aktif per rantai); versi terbit lama **tetap berlaku** sampai versi baru diterbitkan, lalu menjadi `Digantikan`. Nomor rantai diwarisi (tidak diterbitkan ulang). Riwayat versi tampil di detail.
6. **Baca & unduh**: pemegang `sop.view` melihat status `Terbit` + `Digantikan` (`Arsip` tersembunyi; draft/arsip → 404). Setiap SOP terbit/digantikan punya **cover 1 halaman F4/A4** (kertas mengikuti pengaturan `leave.formPaper`, default A4) — **PDF** (Dompdf, fallback halaman cetak) + **Word** (kop teks): kop satker, identitas (nomor rantai, kategori, unit, versi, status, tanggal berlaku/tinjau), maksud/scope, dan blok tanda tangan penandatangan.
7. **Arsip**: SOP terbit/digantikan dapat **diarsipkan** (sembunyi dari pemegang `sop.view`); pengarsipan satu arah, data tetap utuh di database.
8. **Tinjau ulang**: tanggal tinjau adalah dasar pengingat tinjau berkala — integrasi otomatis dengan modul **Pengingat** merupakan tahap lanjutan; untuk sekarang buat jadwal pengingat manual bila diperlukan.

Permission: `sop.manage` (hr_verifier), `sop.view` (employee/hr_verifier/approver). Role `admin` selalu berhak.

### Daftar Tugas (ToDo)

Daftar tugas **personal + delegasi** — semua role punya `todo.manage`; pengguna hanya melihat/mengelola tugasnya sendiri (`created_by`) atau tugas yang **ditugaskan** ke employee_id-nya. Tanpa approval, tanpa nomor dokumen.

1. **Buat tugas** (menu *Tugas Saya* → *+ Tambah Tugas*): judul (wajib ≤255), catatan (opsional ≤5000), **tanggal + jam tenggat** (opsional), prioritas (rendah/sedang/tinggi), dan *ditugaskan ke* **satu atau lebih pegawai aktif** (select multi — tahan Ctrl/Cmd; kosong = tugas sendiri). Penugasan tersimpan di child table `todo_assignees` (unik per tugas+pegawai); edit = full-replace daftar penugasan dengan pre-select daftar saat ini.
2. **Index**: urut tenggat terdekat dulu; filter Semua/Belum selesai/**Jatuh tempo**/Selesai + prioritas + pencarian; badge merah *Lewat tenggat* untuk tugas belum selesai yang tanggalnya lampau.
3. **Aksi cepat**: toggle *✓ Selesai / ↺ Buka* langsung dari index (waktu selesai dicatat), edit, hapus. Semua aksi tercatat di audit log (`todo.create/update/complete/uncomplete/delete`).
4. **Integrasi Kalender Kerja**: tugas **belum selesai + bertenggat** otomatis tampil sebagai event hijau di kalender (milik sendiri maupun yang ditugaskan); tugas tanpa tenggat tidak tampil di kalender. Pembuat tugas yang mendelegasi tetap melihat tugasnya di feed kalender sendiri (melacak delegasi).
5. **Scope terisol**: pegawai lain tidak dapat membuka/mengubah tugas Anda (404); tugas yang ditugaskan ke Anda muncul di index & kalender Anda.

Permission: `todo.manage` (semua role: employee/hr_verifier/approver/admin). Otorisasi per-baris (pemilik/assignee) dicek di controller.

### Register & Tracking Laporan (Pelaporan)

Register laporan wajib satker dengan pelacakan status penyusunan — dikelola pemegang `report.manage` (hr_verifier; admin otomatis), tanpa approval, tanpa nomor dokumen. Tiap baris = satu laporan berkala dengan tenggat periode berjalan; saat sebuah periode diserahkan, tenggat dapat dimajukan otomatis ke siklus berikutnya.

1. **Tambah register** (menu *Pelaporan → Register Laporan* → *+ Tambah Register*): judul (wajib ≤255), kategori/jenis teks bebas (mis. LKjIP), periodisitas (insidental/harian/mingguan/bulanan/triwulaan/semesteran/tahunan), **tenggat periode berikutnya** (opsional — kosong = tanpa tenggat tetap), penanggung jawab opsional (pegawai aktif), dan catatan.
2. **Index**: urut tenggat terdekat dulu (lampau paling atas); filter Status/Periodisitas/Tenggat (*≤7 hari*, *Terlambat*) + pencarian judul/kategori; chip ringkas Total/Terlambat/≤7 hari; badge merah *Terlambat*, kuning *Hari ini* / *≤7 hari*.
3. **Perbarui status** (halaman detail): radio *Belum Disusun / Disusun / Diserahkan* (transisi bebas — alat tracking, bukan alur persetujuan) plus kotak centang **"majukan tenggat ke periode berikutnya"** saat menandai Diserahkan: tenggat maju sesuai periodisitas (+1 hari/+1 minggu/+1 bulan/+3 bulan/+6 bulan/+1 tahun) dan status **kembali ke Belum Disusun** — siklus pelacakan baru mulai otomatis. Periodisitas insidental tidak dimajukan (hanya diberitahukan). Waktu penyerahan tercatat di `last_delivered_at`.
4. **Berkas pendukung**: unggah draf laporan/bukti serah terima privat (PDF/Word/Excel/gambar/teks, maks 10 MB, `writable/uploads/reports/{id}/`); unduh & hapus per berkas; whole register dihapus → baris berkas ikut terhapus (FK CASCADE) dan file di disk di-unlink.
5. **Integrasi Dashboard**: laporan belum diserahkan bertenggat ≤7 hari atau lampau muncul di feed *Perlu Tindakan Saya* ("Laporan wajib dekat tenggat / jatuh tempo"). Semua aksi tercatat di audit log (`report.create/update/status/delete`, `report.file.*`).

Notifikasi H-N sebelum tenggat dapat dikombinasikan dengan modul *Pengingat* (buat jadwal sasaran pengelola laporan dengan pesan tenggat).

Permission: `report.manage` (hr_verifier). Pegawai biasa tidak memiliki akses menu ini (redirect ke Dashboard).

### Renja / RKA (Rencana Kerja & Rencana Anggaran)

Matriks perencanaan tahunan satker — dikelola pemegang `renja.manage` (hr_verifier; admin otomatis), tanpa approval dan tanpa nomor dokumen. Satu matriks = satu tahun anggaran (unik, divalidasi saat simpan); di dalamnya baris-baris kegiatan dengan pagu & realisasi sehingga capaian per kegiatan dan total matriks terhitung otomatis. Jembatan natural ke modul *Kinerja SAKIP* (realisasi renja = bahan capaian).

1. **Buat matriks** (menu *Perencanaan → Renja/RKA* → *+ Tambah Matriks*): tahun anggaran 2000–2100 wajib & unik per satker, unit kerja opsional, penanggung jawab opsional (pegawai aktif), catatan. Status awal *Draf*; tombol tandai status mengubah bebas *Draf ↔ Disetujui* (tanggal terbit tercatat otomatis saat pertama kali disetujui).
2. **Kelola kegiatan** (halaman detail matriks): nama (wajib ≤255), indikator, target, satuan+volume, **pagu** & **realisasi** rupiah, sumber dana. Capaian per baris = realisasi/pagu (strip bila pagu kosong/nol); kartu ringkasan di atas tabel menampilkan jumlah kegiatan, total pagu, total realisasi, dan **capaian total**. Urut baris mengikuti urutan penambahan (kolom `sequence`). Menghapus matriks menghapus seluruh kegiatannya (FK CASCADE).
3. **Ekspor Excel**: tombol *Ekspor Excel* mengunduh `.xlsx` (PhpSpreadsheet) berisi kop judul matriks, tabel kegiatan lengkap, dan baris total — siap dilampirkan ke dokumen perencanaan.
4. **Cetak Word**: tombol *Cetak Word* menghasilkan `.docx`. Bila satker mengunggah **template DOCX custom** (menu *Template Renja*, jenis `renja_rka`, pola versi immutable sama seperti template BMN/ST&SPPD), placeholder `{tahun_anggaran}`, `{unit_kerja}`, `{penanggung_jawab}`, `{total_pagu}`, `{total_realisasi}`, `{persentase_capaian}`, `{nama_satker}` dsb. diganti nilai nyata dan baris `{{kegiatan.*}}` (no/nama/indikator/target/satuan/volume/pagu_indikatif/realisasi/sumber_dana) diperluas per kegiatan; tanpa template (atau berkas rusak) berlaku **layout bawaan** berkop satker + tabel yang selalu aman.
5. **Audit**: seluruh aksi tercatat (`renja.create/update/delete/status`, `renja.activity.*`) di log audit.

Permission: `renja.manage` (hr_verifier). Menu tampil untuk pengelola saja.

### Daftar Aplikasi & Infrastruktur TI

Inventaris perangkat lunak/aplikasi dan perangkat TI **non-BMN** (server, perangkat jaringan, UPS, printer pendukung, dll.) — melengkapi modul BMN yang tetap menjadi rumah aset fisik TIK. **Semua pegawai dapat melihat** daftar ini (`tik.view`); hanya pengelola (`tik.manage`, hr_verifier) yang menambah/mengubah/menghapus. Tanpa approval, tanpa nomor dokumen.

1. **Tambah item** (menu *TIK → Aplikasi & Infrastruktur TI* → *+ Tambah Item*): nama wajib ≤150; jenis dropdown kurasi (Aplikasi/Perangkat Lunak, Server, Perangkat Jaringan, Perangkat Pendukung, Lainnya); vendor/pengembang opsional; PIC pengelolaan opsional (pegawai aktif); status *Aktif/Nonaktif*; **jenis lisensi** (Berbayar/Open Source/Gratis/Lainnya); **masa berlaku s.d.** (tanggal — kosong = tanpa batas); jumlah pengguna/lisensi; spesifikasi bebas (versi, JIP, RAM, OS — maks ±2.000 karakter); catatan (maks ±20.000).
2. **Badge jatuh tempo**: item aktif dengan masa berlaku ≤30 hari mendapat badge kuning *≤30 hari*, yang sudah lewat badge merah *Lampau* — sama seperti pola tenggat register laporan. Chip ringkas di atas tabel menghitung Total/Aktif/≤30 hari/Lampau dari seluruh data.
3. **Filter & cari**: filter Jenis/Status/Masa berlaku (*≤30 hari*, *Lampau*) + pencarian nama/vendor; urutan jenis lalu nama.
4. **Ekspor Excel**: tombol *Ekspor Excel* (semua pemegang akses baca) mengunduh `.xlsx` lengkap dengan kop judul, PIC, lisensi, masa berlaku, dan spesifikasi.
5. **Integrasi Dashboard**: item aktif berlisensi/kontrak dekat kedaluwarsa atau lampau muncul di feed *Perlu Tindakan Saya* ("Lisensi/kontrak TI dekat kedaluwarsa / lampau") untuk semua pemegang `tik.view`. Semua aksi tercatat di audit log (`tik.create/update/delete/export.excel`).

Catatan desain: jenis & lisensi adalah dropdown kurasi aplikasi (bukan master terpisah) mengikuti pola teks-bebas kategori laporan — ubah konstanta `TikItemModel::KINDS`/`LICENSE_TYPES` bila satker butuh variasi baru. Aset TIK yang purchase-order-nya tercatat sebagai BMN **tidak** diduplikasi di sini.

Permission: `tik.manage` (hr_verifier) + `tik.view` (employee/hr_verifier/approver).

### Helpdesk / Insiden TI

Tiket aduan & permintaan penanganan TIK dari pegawai — pelengkap modul Daftar Aplikasi/Infrastruktur TI (modul itu mencatat *apa* yang ada; helpdesk mencatat *masalah & penanganannya*). Tanpa approval berjenjang; alur status adalah alat tracking, bukan persetujuan.

1. **Buat tiket** (menu *TIK → Helpdesk / Insiden TI* → *+ Buat Tiket*): judul wajib ≤255; kategori dropdown kurasi (Perangkat Lunak/Aplikasi, Perangkat Keras, Jaringan & Konektivitas, Akses & Hak Pakai, Data & Laporan, Lainnya); prioritas Rendah/Sedang/Tinggi (default Sedang — Tinggi = mengganggu layanan banyak pegawai); deskripsi kejadian opsional (≤±5.000 karakter). Nomor tiket **`HK-{tahun}-{urut4}`** dibuat otomatis per tahun anggaran kalender, unik dan **terkunci** setelah dibuat.
2. **Scope pemohon**: pegawai hanya melihat tiketnya sendiri (index terfilter `created_by`; tiket milik orang lain → 404). Pemohon dapat **berdiskusi** di thread tiket dan **membatalkan** tiketnya selama status masih *Terbuka* (pembatalan permanen; status menjadi *Dibatalkan*).
3. **Penanganan Pengelola TI** (`helpdesk.manage`, hr_verifier): index menampilkan **seluruh antrean** dengan kolom Pemohon + chip jumlah per status; urut otomatis *belum-tuntas dulu* (Terbuka→Diproses→…) lalu prioritas tinggi dulu, lalu tiket tertua. Di halaman tiket: set status (*Terbuka/Diproses/Selesai/Ditutup* — status *Dibatalkan* hanya oleh pemohon), tunjuk **PIC penanganan** (pegawai aktif; opsi kosong = belum ditugaskan), dan isi **catatan resolusi**. Filter Status/Prioritas/Kategori + pencarian nomor/judul tersedia untuk kedua scope.
4. **Thread diskusi**: pesan dua arah pemohon ↔ Pengelola tersimpan permanen per tiket (`helpdesk_updates`, FK CASCADE ikut hilang bila tiket dihapus); penulis dicatat dengan snapshot nama.
5. **Notifikasi** (inbox + push FCM via `Notifier`): tiket baru → semua pemegang `helpdesk.manage`; status berubah → PIC yang ditugaskan (bila punya akun); *Selesai/Ditutup* → pemohon. Notifikasi gagal tidak menggagalkan aksi.
6. **Integrasi Dashboard**: jumlah tiket *Terbuka/Diproses* muncul di feed *Perlu Tindakan Saya* ("Helpdesk TI menunggu penanganan") khusus Pengelola. Audit log mencatat `helpdesk.create/handle/cancel`.
7. **Laporan (bulanan/triwulanan/tahunan)** (menu *TIK → Laporan Helpdesk*, khusus Pengelola): pilih jenis periode + tahun (+ bulan/triwulan). Kartu ringkasan: **tiket masuk** (dibuat pada periode), **selesai pada periode** (waktu selesai `resolved_at` jatuh pada periode — termasuk tiket dari periode sebelumnya), **backlog saat ini** (terbuka+diproses), **dibatalkan**, dan **rata-rata waktu penyelesaian** (format Indonesia, mis. "2 hari 1 jam"). Tabel rekap **kohort tiket yang dibuat pada periode**: per kategori, per prioritas, per status akhir, per PIC (tanpa PIC = *Belum ditugaskan*), dan **10 pemohon terbanyak**; plus **tren** masuk-vs-selesai (12 bulan / 3 bulan triwulan / 5 tahun untuk laporan tahunan). Tombol **Unduh Excel** menghasilkan `.xlsx` 7 sheet (Ringkasan, Tren, Per Kategori, Per Prioritas, Per PIC, Per Status, Pemohon Teratas) dengan kop satker + periode + waktu cetak. Waktu selesai dicatat otomatis saat transisi status ke *Selesai/Ditutup* (kolom `resolved_at`, migrasi 000089; tiket lama di-backfill dari `updated_at`) dan dikosongkan otomatis bila tiket dibuka lagi; edit PIC/resolusi tidak menggeser waktu selesai. Audit log: `helpdesk.report.export`.

Catatan desain: kategori & prioritas adalah dropdown kurasi aplikasi (konstanta `HelpdeskTicketModel::KATEGORI`/`PRIORITIES`) — sesuaikan bila satker butuh variasi. Belum ada lampiran berkas (screenshots) pada MVP ini; tambah tabel child pola `report_files` bila dibutuhkan.

Permission: `helpdesk.request` (employee/hr_verifier/approver) + `helpdesk.manage` (hr_verifier).

### Persediaan (Bon Permintaan & Tanda Terima)

Tanpa approval berjenjang — pengelola (`stock.manage`) mengelola gudang, barang, penerimaan, verifikasi, reservasi, dan pengeluaran; pegawai (`stock.request`) membuat dan mengajukan bon miliknya sendiri.

1. **Siapkan master**: buat **Gudang** (kode unik, PIC) dan **Jenis Barang** (kode unik, kategori, satuan, stok minimum untuk peringatan menipis).
2. **Terima barang**: catat tanda terima (nomor manual/otomatis, pemasok, referensi pengadaan). Sistem membuat **batch** per barang (kode batch/kedaluwarsa opsional, harga satuan) dan movement penerimaan pada kartu stok.
3. **Buat bon permintaan**: pegawai memilih gudang, tanggal dibutuhkan, keperluan, serta item + jumlah diminta. Bon tersimpan sebagai **Draft** (dapat diubah). Peminta/penerima disimpan sebagai snapshot.
4. **Ajukan bon**: nomor bon diterbitkan **manual/otomatis** dari pola Penomoran dan terkunci; pengelola menerima notifikasi.
5. **Verifikasi & siapkan**: pengelola menetapkan jumlah disetujui per baris (sebagian/total), lalu menekan **Siapkan Barang** — sistem mereservasi batch dengan urutan **FEFO** (kedaluwarsa terdekat; batch kedaluwarsa dilewati) lalu **FIFO**. Stok tereservasi tidak dapat dipakai permintaan lain; kekurangan menjadi backorder.
6. **Keluarkan & tanda terima**: pengelola memposting bukti pengeluaran (nomor manual/otomatis independen dari nomor bon) per alokasi batch. Stok berkurang saat posting, status bon menjadi *Diserahkan Sebagian/Selesai*, dan peminta dinotifikasi.
7. **Pengembalian**: barang yang belum terpakai dikembalikan ke batch asal melalui tombol *Catat Pengembalian* pada detail bon (qty tidak boleh melebihi yang sudah dikeluarkan).
8. **Stock opname & penghapusan**: opname membuat snapshot batch per gudang; posting menerapkan selisih sebagai penyesuaian kartu stok. Barang rusak/kedaluwarsa/usang dikeluarkan lewat menu Penghapusan (tidak melebihi stok tersedia di luar reservasi).
9. **Cetakan**: dari detail bon tersedia **Bon Permintaan PDF/Word** dan (setelah ada pengeluaran) **Tanda Terima PDF/Word** — kop menampilkan identitas satker, tabel item (diminta/disetujui/dikeluarkan), serta kolom tanda tangan peminta, pengurus, dan penerima. Tersedia pula kartu stok per barang (layar + CSV) dan rekap persediaan CSV.
10. **Contoh data (ringkas, opsional)**: di dashboard Persediaan, pengelola (`stock.manage`) dapat menekan **Buat Contoh Data** untuk membuat 1 gudang (`GUD-CONTOH`), 20 jenis barang perkantoran bertanda `CONTOH-…`, dan 2 penerimaan contoh (diposting lewat `StockService`, sehingga batch + kartu stoknya terbentuk seperti transaksi asli); kondisi stok contoh sengaja beragam (tersedia, menipis, habis, dan satu batch akan kedaluwarsa ≤30 hari). Pembuatan idempoten (klik ulang tidak dobel) dan tanpa bon contoh — alurnya bisa langsung dicoba pegawai lewat katalog/keranjang. **Hapus Contoh Data** menghapus seluruh contoh dalam satu transaksi dan **ditolak** bila contoh sudah dipakai transaksi asli (bon/alokasi/tanda terima/opname/disposal/penerimaan asli), sehingga data asli tidak pernah ikut terhapus.

### Izin Keluar Kantor (versi rencana)

Keluar kantor sementara di jam kerja lalu kembali di hari yang sama, atau pulang lebih awal. Berbeda dari Cuti (tidak memotong saldo, satu tahap atasan) dan dari Surat Tugas & SPPD (keperluan lokal/pribadi singkat, tanpa menginap). Pencatatan jam keluar/kembali nyata dan status “Lewat Waktu Kembali” **belum ada** pada versi ini — izin berlaku pada jendela jam rencana yang disetujui.

1. **Buat draft**: pegawai memilih jenis (*Keluar Sementara* / *Pulang Lebih Awal*), keperluan (Pribadi / Dinas Lokal / Lainnya), tanggal, jam keluar, jam kembali rencana (wajib untuk sementara), tujuan, alasan, dan atasan langsung (kosongkan = otomatis dari struktur, termasuk Plt/Plh). Identitas pegawai & atasan disimpan sebagai **snapshot**.
2. **Ajukan**: izin diajukan ke atasan langsung **tanpa nomor**; status menjadi *Menunggu Atasan*. Pengajuan ditolak bila pegawai sedang cuti disetujui pada tanggal izin atau jendela waktu tumpang-tindih dengan izin approved lain. Atasan menerima notifikasi inbox/FCM.
3. **Putusan atasan**: atasan langsung (snapshot/Plt-Plh) atau pemegang `exitpermit.approve` menyetujui/menolak dengan catatan (wajib bila menolak). Pemohon tidak boleh memutus izinnya sendiri. Keputusan terkunci — putusan ulang ditolak.
4. **Batalkan**: pemilik dapat membatalkan draft/pending kapan saja, dan izin approved hanya sebelum jadwal keluar.
5. **Cetakan**: setelah disetujui, detail menyediakan **Surat Izin Keluar PDF A4 + Word** (kop satker, jendela waktu, tanda tangan pegawai & atasan) untuk satpam/PJ. PDF memuat **QR verifikasi publik** (token UUID permanen, dibuat saat disetujui/pertama dicetak) yang membuka `/verify-exitpermit/{token}` tanpa login — menampilkan status terkini (termasuk “Dibatalkan/Ditolak” bila izin berubah sesudah dicetak) tanpa NIP/alasan lengkap; setiap scan tercatat di `exitpermit_verify_logs`. Word tetap tanpa QR.
6. **Pantau & rekap**: pemegang `exitpermit.report` membuka *Pantau Izin Keluar* (yang disetujui & menunggu pada tanggal terpilih, dengan indikator jendela rencana) dan mengunduh rekap CSV/PDF per bulan.
7. **Integrasi Absensi**: banner izin tampil di Dashboard & Absensi Saya. Izin keluar tidak mengeluarkan pegawai dari peserta sesi; izin *Pulang Lebih Awal* yang disetujui membuat check-out tidak ditandai `early_checkout`.

Permission: `exitpermit.request` (employee/hr_verifier/approver), `exitpermit.approve` (hr_verifier/approver), `exitpermit.report` (hr_verifier), `hr.admin.manage` (khusus membuat izin atas nama pegawai lain; tidak diberikan otomatis ke role mana pun). Role `admin` selalu berhak.

### Kinerja SAKIP (Pengumpulan Capaian Bulanan)

Pengumpulan capaian per **IKU** untuk bahan LKjIP — bukan SKP individu dan bukan penilaian/predikat resmi (tetap di ranah evaluator KemenPANRB).

1. **Sasaran Strategis & IKU** (`sakip.manage`): buat Sasaran Strategis (SS) dan Indikator Kinerja (IKU) dengan satuan, metode agregasi (`sum`/`average`/`latest`/`ratio`), PIC (pengisi) dan verifikator per IKU (disimpan sebagai snapshot pegawai). **Edit**: judul/deskripsi/urutan SS dan nama/satuan/metode/PIC/verifikator IKU dapat diubah — **kode terkunci** pada keduanya agar referensi IKU/PK tidak putus. **Guard hapus**: SS/IKU yang masih direferensikan IKU lain atau target PK aktif ditolak dihapus (bukan SET NULL diam-diam).
2. **Perjanjian Kinerja (PK) tahunan**: buat PK per tahun (draft), masukkan IKU + target tahunan (opsional target per bulan; kosong = tahunan ÷ 12), tetapkan PIC/verifikator (default dari IKU), lalu **aktifkan** — target & PIC/verifikator terkunci (snapshot PK tidak berubah bila master diubah). **Banyak revisi per tahun**: unique `(tahun, revisi)` memungkinkan beberapa PK dalam satu tahun; *Buat Revisi* menduplikasi PK aktif/tertutup menjadi draft baru (target + snapshot ter-copy, ID baru), dan mengaktifkan revisi baru **menutup revisi lama otomatis**. Capaian lama tetap tertaut ke target lama (histori utuh). Nomor revisi tampil sebagai badge di daftar & detail.
3. **Periode pengumpulan**: pengelola membuka periode per bulan (dengan tanggal buka/deadline opsional). PIC hanya dapat mengisi/mengajukan pada periode yang dibuka. Saat periode **dibuka** (baru atau dibuka kembali), **PIC target PK aktif dinotifikasi otomatis** (inbox) berisi tautan pengisian.
4. **Pengisian PIC** (`sakip.report`): di *Capaian Bulanan Saya* pilih bulan, isi realisasi tiap IKU miliknya (target bulan & bulan lalu terverifikasi ditampilkan sebagai referensi), simpan draft, unggah bukti privat (`writable/uploads/sakip/{id}/`, maks. 10 MB) dan/atau tautan eksternal, lalu ajukan. Satu IKU hanya satu laporan per bulan. Bila di bawah target, isi penjelasan/kendala. **IKU rasio** (metode `ratio`) punya dua input: **pembilang (komponen)** dan **penyebut (nilai utama)** — mengisi hanya salah satu ditolak dengan pesan flash (valid, bukan 500); tampilan menampilkan `pembilang / penyebut` + rasio bulanan.
5. **Verifikasi per IKU** (`sakip.verify`): verifikator snapshot pada IKU memeriksa di *Verifikasi SAKIP* (antrean `submitted`, badge jumlah di sidebar): **Terverifikasi** (masuk rekap) atau **Perlu Koreksi** (catatan wajib; laporan kembali draft ke PIC). Pemohon tidak boleh memverifikasi isian sendiri; pengelola (`sakip.manage`) dapat memverifikasi semua kecuali miliknya. Antrean menampilkan format rasio (`pembilang / penyebut`) untuk IKU rasio.
6. **Rekap**: ringkasan per SS/IKU dan rekap tahunan/triwulanan (layar + CSV). Hanya realisasi terverifikasi yang diagregasi sesuai metode IKU; % capaian = realisasi ÷ target periode × 100. **Metode rasio**: nilai periode = **Σ pembilang ÷ Σ penyebut × 100** (re-agregasi berbobot — bukan rata-rata persentase bulanan); target tahunan berperan sebagai **ambang pembanding** (tidak dibagi lagi). Kolom realisasi rekap/CSV menampilkan `Σ pembilang / Σ penyebut` (mis. `412 / 423` → 97,4%). Bulan tanpa laporan tampil **Belum lapor** (bukan angka 0).
7. **Cetak daftar IKU + target PK**: dari detail PK, cetak daftar IKU & target dalam **Word & PDF**. Opsional unggah **template DOCX per satker** di menu *Template SAKIP* (versi immutable, satu aktif per jenis `iku_pk`; baris berulang placeholder `{{iku.*}}`); tanpa template, **layout bawaan selalu aman** dipakai. PDF via Dompdf (landscape) + fallback halaman HTML. Penandatangan: atasan = PPK (Pengaturan Satker), pegawai = pengguna login.
8. **Integrasi dashboard & kalender**: *"Perlu Tindakan Saya"* Dashboard menampilkan (a) capaian SAKIP yang menunggu verifikasi Anda (scope verifikator/pengelola — isian sendiri tidak ikut terhitung) dan (b) IKU PK **aktif** yang Anda PIC-kan belum diajukan pada periode pengumpulan terbuka (EXISTS PK dikorelasikan dengan tahun periode). *Kalender Kerja* menampilkan **tenggat periode pengumpulan** sebagai event SAKIP (pengelola/verifikator melihat semua periode; PIC hanya yang menanggung IKU-nya). Pengisian/rekap memakai PK **aktif** tahun terkait (fallback revisi terbaru bila belum ada yang aktif).

Permission: `sakip.manage` (hr_verifier), `sakip.report` (employee/hr_verifier/approver), `sakip.verify` (hr_verifier/approver). Role `admin` selalu berhak.

### Potongan Bendahara (Penghasilan & Cicilan Pegawai)

Penghasilan & potongan/gajian pegawai beserta cicilan pinjaman — dikelola bendahara tanpa approval berjenjang.

1. **Tipe sumber penghasilan** (`bendahara.manage`): katalog custom di menu *Bendahara → Tipe Penghasilan* — buat sendiri (Gaji, Uang Makan, Tunjangan Kinerja, + tambahan bebas; nama unik, urutan, catatan). Tipe yang sudah dipakai isian penghasilan **tidak bisa dihapus** (guard) — nonaktifkan saja.
2. **Isian penghasilan bulanan**: *Bendahara → Isian Penghasilan* — pilih tahun/bulan, isi nominal per pegawai per tipe dalam satu matriks, simpan sekali (sel kosong dilewati, baris lama tidak dihapus; upsert per pegawai+tipe+periode). Tombol *Salin dari bulan sebelumnya* menyalin seluruh isian bulan lalu ke periode terpilih (menimpa baris sama) — praktis untuk gaji/tunjangan tetap.
3. **Pinjaman/kredit**: *Bendahara → Cicilan & Pinjaman → Catat Pinjaman* — pilih pegawai, jenis kreditur (koperasi/bank/lainnya) + nama bebas, keperluan, pokok, **jumlah cicilan (custom 1–600)**, bulan mulai. Nomor `CK-{tahun}-{urut}` otomatis & **terkunci**; angsuran per baris = pokok ÷ jumlah (sisa pembulatan di cicilan awal); jadwal N baris terbit otomatis (jatuh tempo = bulan mulai + i − 1). Pegawai dinotifikasi.
4. **Mekanika angsuran** (di detail pinjaman): **Tandai Terpotong** per baris (bulan pemotongan bisa dipilih); **Tangguh…** dengan **alasan wajib** — jatuh tempo digeser (default +1 bulan, bisa pilih bulan/tahun baru), pegawai dinotifikasi berisi alasan; **Batal Tangguh** mengembalikan ke jatuh tempo. Angsuran terpotong/dilunasi tidak bisa ditangguh.
5. **Pelunasan & penghapusan**: tombol *Lunasi Sisa* melunasi seluruh angsuran yang belum terbayar (sisa tampil di konfirmasi; pinjaman → *Lunas*; pegawai dinotifikasi). *Hapus* pinjaman hanya bila **belum ada** angsuran terpotong/dilunasi (guard — selain itu wajib lewat pelunasan).
6. **Rekap bulanan**: *Bendahara → Rekap Bulanan* — per pegawai: total penghasilan, angsuran jatuh tempo bulan itu (jumlah + nominal), **net (take home pay)** = penghasilan − angsuran jatuh tempo; angsuran yang **ditangguh dikecualikan** (sudah digeser ke bulan lain). Tombol *Tandai Semua Terpotong* menandai massal angsuran jatuh tempo periode terpilih.
7. **Sisi pegawai** (`bendahara.view`): *Bendahara → Potongan Saya* — riwayat penghasilan per periode (rincian + total), semua pinjaman dengan jadwal (progres, status, alasan tangguh), kartu ringkasan (pinjaman aktif, terpotong bulan ini, sisa). Widget *Cicilan & Potongan Saya* tampil di dashboard pegawai yang punya pinjaman aktif; bendahara mendapat item *Perlu Tindakan Saya* "Angsuran jatuh tempo bulan ini belum terpotong" (taut ke rekap).

Permission: `bendahara.manage` (hr_verifier), `bendahara.view` (employee/hr_verifier/approver). Role `admin` selalu berhak. Halaman pegawai hanya menampilkan datanya sendiri (ownership dicek di controller).

### Integrasi WhatsApp (Bot + API)

Pegawai berinteraksi dengan aplikasi lewat bot WhatsApp satker (container `whatsapp-client-2` — wa-notif/whatsapp-web.js). Bot adalah **pipa tipis**: setiap pesan chat = satu request ke API aplikasi `POST /api/v1/wa/message` `{phone, text}` → balasan `{recognized, reply}`. State percakapan disimpan di aplikasi (tabel `wa_conversations`, kedaluwarsa 30 menit); sesi yang melewati TTL dihapus malas saat lookup berikutnya dan pegawainya diberi tahu **sekali** lewat balasan selanjutnya (tidak ada sesi zombie tanpa kabar). Push keluar lewat `WaPushService` (endpoint `send1` bot). Urutan prioritas balasan pesan masuk: **sesi aktif > pemicu transaksi > intent sistem/angka menu bawaan (1-4) > jawaban otomatis kustom > menu fitur default**.

1. **Pendaftaran nomor** (`employee.manage`): Data Pegawai → edit → kolom **Nomor WhatsApp** (dinormalisasi otomatis ke `628xx` digits-only). Nomor yang belum terdaftar ditolak sopan; hanya obrolan personal yang dilayani bot (statusbroadcast/grup/newsletter diabaikan).
2. **Menu & cek data**: `cuti` (sisa cuti tahunan + hint pengajuan), `helpdesk` (tiket terbuka), `keluar` (riwayat SILK), `data` (profil) — atau angka menu 1–4.
3. **Buat tiket helpdesk via chat**: balas `buat tiket` → judul → kategori (1–6) → deskripsi (`lewati` boleh) → tiket `HK-{tahun}-{urut}` tercipta (validasi & audit `via whatsapp` setara panel; Pengelola TI dinotifikasi inbox). Memerlukan akun sistem aktif.
4. **Ajukan cuti via chat**: balas `ajukan cuti` → jenis cuti → rentang tanggal (`YYYY-MM-DD s.d. YYYY-MM-DD`) → alasan → alamat selama cuti → pengajuan `CT-{tahun}-{hex}` terkirim berstatus *menunggu persetujuan atasan*. Validasi setara panel: hari kerja efektif, batas durasi, larangan Sabtu/Minggu/libur untuk cuti tahunan, **potongan kuota tahunan FIFO**; jenis yang mewajibkan lampiran diarahkan ke panel. Atasan/SDM dinotifikasi inbox.
5. **Push keluar**: perubahan status tiket di panel → pemohon dinotifikasi via WA (bila nomornya terdaftar); keputusan pengajuan cuti di antrean persetujuan → pemohon via WA. Setiap upaya tercatat di `wa_push_log`; kegagalan push **tidak** menggagalkan aktivitas panel (Notifier inbox/FCM tetap kanal primer).
6. **Batal di tengah alur**: kirim `batal`/`menu` kapan saja untuk membersihkan percakapan.

Konfigurasi `.env` aplikasi: `wa.api.token` (Bearer bot→app; filter `waauth`, fail-closed 503/401) serta `wa.bot.url` + `wa.bot.token` (app→bot `send1`). `.env` sisi bot: `CI4_API_URL` + `WA_API_TOKEN` (nilai sama dengan `wa.api.token`). **Batas saat ini**: transaksi SILK & jenis cuti berlampiran belum tersedia via chat; riwayat percakapan belum punya layar admin.

#### Pengaturan WhatsApp (panel, admin saja — `wa.manage`)

Menu **WhatsApp → Pengaturan WhatsApp** (khusus admin; permission `wa.manage` tidak diberikan ke role non-admin) untuk mengelola integrasi tanpa menyentuh `.env` untuk hal-hal operasional. Konfigurasi disimpan di tabel singleton `wa_settings` (migrasi 000088):

- **Aktifkan modul WhatsApp** (`enabled`, master toggle): bila **nonaktif**, seluruh push keluar dilewati (`WaPushService` mengembalikan status *skipped*, tercatat di `wa_push_log`) **dan** endpoint chat `POST /api/v1/wa/message` menolak pesan dengan sopan ("Modul WhatsApp sedang nonaktif"). Default **nonaktif** — admin yang mengaktifkan.
- **URL API WhatsApp** (`api_url`): URL bot kustom (mis. `http://123.45.67.89:3003`). Bila kosong, fallback ke `.env` `wa.bot.url`. Divalidasi sebagai URL lengkap (http/https).
- **Provider** (`api_provider`): saat ini hanya `bot` (wa-client `send1`) yang diimplementasi; `fonnte`/`wablas`/`custom` dapat dipilih tapi push di-skip "belum didukung" (pintu provider masa depan).
- **Nomor uji kirim** (`test_number`) + tombol **Kirim Pesan Uji**: mengirim pesan tes via `WaPushService::sendToPhone` (nomor dinormalisasi) untuk memverifikasi koneksi tanpa menunggu kejadian nyata.
- **Kartu status token**: menampilkan apakah `wa.bot.token` (keluar) dan `wa.api.token` (masuk) terpasang di `.env` — **hanya status terpasang/belum**, panel tidak pernah mengisi/menampilkan nilai token. **Token Bearer selalu dari `.env`**, tidak disimpan di DB (kredensial aman dari dump/backup database).
- **Statistik push hari ini** + **Riwayat Push (50 terakhir)** dari `wa_push_log` (waktu, nomor, pesan, status terkirim/gagal, kode HTTP, keterangan).
- **Jawaban Otomatis Kustom** (`wa_auto_replies`, migrasi 000092): aturan kata kunci → balasan ala FAQ di seksi *Jawaban Otomatis Kustom* halaman ini. Pencocokan **exact-match** setelah normalisasi (huruf kecil + spasi tunggal; substring sengaja belum didukung di v1 demi keamanan kata bawaan). Aturan hanya dicocokkan bila tidak ada percakapan aktif, pemicu transaksi, maupun intent/angka menu bawaan yang cocok — **rule tidak pernah menyela alur tiket/cuti yang sedang berjalan**. Keyword yang bentrok dengan kata bawaan (batal/menu/bantuan/help/cancel, angka 1–4, intent cuti/helpdesk/keluar/data beserta sinonim, "buat tiket"/"ajukan cuti") ditolak saat simpan. Tiap aturan punya toggle aktif/nonaktif, **counter pemakaian (`hits`)**, mode edit (`?edit=id` mengisi ulang formulir), hapus permanen, dan tombol **Uji** yang mengirim pratinjau balasan ke nomor uji — *pesan WhatsApp sungguhan terkirim*. Seksi ini bagian dari halaman yang sama (gate `wa.manage`).

Prioritas konfigurasi: **DB (panel) > `.env`** untuk URL & toggle; token tetap `.env`. Integrasi lama (`.env` saja) tetap berjalan sampai panel diisi. Setelah menambah permission ini di production, jalankan `php spark permissions:sync` agar `wa.manage` terdaftar (otomatis diberikan ke role `admin`).

### Monitor Backup (Laporan Cron Sinkronisasi Eksternal)

Modul pemantauan hasil cron sinkronisasi data dari server lain (mis. `sync-sipp.sh` di VPS): report masuk lewat REST API Bearer-token (tanpa sesi browser), kegagalan maupun «backup bisu» (cron mati total) menghasilkan notifikasi, dan hasilnya dapat dicetak/di-PDF-kan sebagai laporan bulanan/triwulanan/tahunan. Migrasi 000091 membangun tabel `backup_jobs` / `backup_runs` / `backup_run_targets`; jalankan `php spark permissions:sync` agar `backup.view` + `backup.manage` (modul *Monitor Backup*, role default `hr_verifier`) terdaftar. Notifikasi menuju pemegang `backup.manage` + admin (inbox + push FCM), pola sama seperti Helpdesk. Menu: *TIK → Monitor Backup* (item terakhir grup TIK, sesudah *Laporan Helpdesk*; gate luar grup TIK ikut terbuka bagi pemegang `backup.view`/`backup.manage` walau tanpa permission TIK).

- **API**: `POST api/v1/backup/report` — header `Authorization: Bearer <token>` dengan nilai `.env` `backup.api.token` (filter `backupauth`: belum diset = **503 fail-closed**, salah = **401**; CSRF di-except seperti API wa/agent — bukan sesi browser). Payload: `job` (identifier job — job yang belum dikenal **terdaftar otomatis** dari report pertama, field `job`), `run_key` (UUID per eksekusi → API **idempoten/retry-safe**), `status` salah satu dari `ok|failed|skipped|error`, opsional `source_host`, `started_at`, `finished_at`, `exit_code`, `note`, serta `targets[]` (`source`, `dest`, `status ok|fail`, `exit_code`, `message`). Agregat `fail_count`/`target_total` dihitung ulang di server (klien mengaku OK padahal ada target gagal = dipaksa **GAGAL**); periode laporan & staleness memakai **waktu terima oleh server**, kebal jam/zona server pelapor. Retensi: `.env` `backup.retentionDays` (default 400 hari; nilai < 90 diabaikan demi keamanan riwayat tahunan) — run lama di-prune otomatis tiap report baru masuk (targets ikut CASCADE). Endpoint read-only `GET api/v1/backup/status` tersedia untuk monitoring eksternal.
- **Notifikasi**: run GAGAL/ERROR → notif berisi daftar target gagal (maks 5 + «N lagi»); **SKIP tunggal diam** (overlap lock wajar), **SKIP berurutan** baru dinotifikasi; job nonaktif tetap mencatat run namun diam total; maksimal satu upaya notifikasi per run (flag `notified` — replay report tidak dobel).
- **Watchdog «backup bisu»**: menumpang cron `reminder:dispatch --cron` yang sudah ada — **tanpa entri crontab baru**. Job aktif yang belum lapor melewati ambang `stale_hours` (default 26 jam, editabel per job di panel) dinotifikasi «Backup tidak lapor», cap **1× per 24 jam per job**; job pra-registrasi yang belum pernah lapor ikut dipantau sejak waktu registrasi. Mendukung `--dry-run` (hitung kandidat tanpa kirim).
- **Panel**: kartu job dengan badge status (OK/GAGAL/SKIP/ERROR/STALE/nonaktif) + umur relatif report terakhir + target gagal terakhir x/y; riwayat 50 run terbaru; petunjuk integrasi 4 langkah; tambah job & edit **label/ambang stale/aktif-nonaktif** (kelola khusus `backup.manage`; **`job_key` terkunci setelah dibuat** — kode master; tidak ada hapus job — riwayat governed prune retensi). Detail per-run menampilkan metadata + hasil per target + status notifikasi.
- **Laporan** (tombol *Laporan & Cetak/PDF*): pilih jenis *Bulanan/Triwulanan/Tahunan* + tahun/bulan/triwulan + cakupan job (semua/per job). Kartu ringkasan (total run, OK/GAGAL/ERROR/SKIP, tingkat keberhasilan = OK ÷ run non-SKIP, target sinkron & gagal), rekap per job, daftar run bermasalah (maks 100), **peringkat 15 target paling sering gagal**, dan tren 12 bulan dengan batang (merah bila ada run bermasalah). Tombol **Cetak** (CSS cetak menutupi sidebar/topbar/toolbar — hasil rapi via print browser) dan **Unduh PDF** (`DompdfRenderer` A4 landscape; fallback halaman HTML bila vendor dompdf tidak tersedia). Audit tercatat: `backup.job.create`, `backup.job.update`, `backup.report.pdf`.
- **Sisi server pelapor**: template `deploy/scripts/sync-sipp.sh` (struktur skrip asli dipertahankan: overlap flock → report `skipped` lalu exit 0; prasyarat SSH gagal → report `error`; loop rsync → append hasil per target; JSON dirakit bash murni + curl — **tanpa dependensi jq**) dan snippet generik `deploy/scripts/backup-report-snippet.sh` untuk jenis cron BARU di masa depan tanpa perubahan kode aplikasi. Isi `APP_URL` + `TOKEN` (= nilai `backup.api.token` — **jangan pernah di-commit**) + `JOB_KEY`, salin ke server pelapor, pasang cron (mis. `15 2 * * *`). Kegagalan terkirim report TIDAK mengubah exit code skrip — rsync tetap otoritatif; hanya WARN ke log lokal.

### Pengaturan Satker

Khusus admin (`institution.manage`) di menu *Pengaturan Satker*: nama aplikasi/satuan kerja, alamat, kota (dipakai pada Surat Izin Cuti; fallback ke konfigurasi server), PPK, dan logo (PNG/JPG/WebP/SVG, maks. 2 MB). **API Data Pegawai**: isi URL share/API satker (mis. `https://url.go.id/pegawai`); bila terisi tombol *Import dari API* pada Data Pegawai aktif, bila kosong nonaktif dan endpoint import menolak. Import mem-parse tabel HTML  (nama+gelar, NIP, jabatan, pangkat/golongan), memetakan jabatan berdasarkan nama persis ke `positions` (tidak ketemu = kosong, ditetapkan manual), mengisi TMT dari komponen NIP 18 digit, jenis PNS dan peran `employee` tanpa akun login otomatis (HR memeriksa ulang jabatan/TMT lewat Edit). **Anti-duplikat**: NIP dinormalisasi angka-only lalu dicek terhadap data existing (format titik vs angka dianggap sama); baris duplikat dilewati tanpa menimpa data lama, seluruh import dalam satu transaksi. **Kop Dokumen (PDF) bersifat hybrid**: mode *Teks + Logo* (default, dari field terstruktur — aman & dapat dicari) atau *Gambar Kop Penuh* (berkas maks. 5 MB di `writable/uploads/letterheads/`, lebar penuh, tinggi dibatasi; mode otomatis aktif sesudah unggah, fallback ke teks bila berkas hilang). Berlaku pada PDF Izin Keluar, Bon Persediaan, Kartu BMN, dan Rapat; dokumen Word tetap kop teks. Perubahan langsung tampil pada sidebar, halaman login, dan dokumen. Kredensial server (database, `baseURL`, environment, kunci enkripsi) **tidak** diubah dari menu ini — tetap di `.env`. **Unit Induk (migrasi 000052)**: field teks bebas opsional *Unit Induk Eselon n+1* (`parent_unit_n1_name`) dan *n+2* (`parent_unit_n2_name`) — unit di **atas** satker (mis. Pengadilan Tinggi Agama dan Mahkamah Agung), **bukan** relasi ke `work_units` (hierarki internal tetap memakai `parent_work_unit_id`). Bila terisi, kop teks PDF dan Word menampilkannya di atas nama satker dengan urutan n+2 → n+1 → satker; bila kosong, kop tidak berubah. Template DOCX custom juga menyediakan placeholder `{unit_n1_satker}`/`{unit_n2_satker}`. Field **Telepon Satker** dan **Email Satker** disembunyikan (input hidden) karena tidak dipakai dokumen/logika mana pun — nilai lama tetap tersimpan dan terkirim dari form agar tidak hilang. **Zona Waktu Aplikasi (migrasi 000090)**: menentukan zona waktu pencatatan & tampilan tanggal (audit log, capaian bulanan, pengingat, laporan) — dropdown kurasi *Default — Asia/Makassar (WITA)*, *Asia/Jakarta (WIB)*, *Asia/Jayapura (WIT)*; identifier IANA valid lain diterima. Nilai tersimpan di `institution_settings.timezone` + file cache `writable/cache/app_timezone.php` yang dibaca `Config\App` saat bootstrap — berlaku untuk panel **maupun cron/CLI** (prioritas: cache/panel > `.env` `app.appTimezone` > default kelas). **Perubahan tidak mengonversi data lama** — hanya memengaruhi pencatatan & tampilan baru, jadi disarankan disetel sebelum go-live; kosong = default Asia/Makassar. Cache self-heal: ditulis ulang otomatis saat halaman pengaturan dibuka (aman bila `writable/cache` dibersihkan).

### Delegasi, Audit, dan Updater

- **Delegasi Plt/Plh** (`delegation.manage`): tetapkan pejabat pengganti beserta periode; persetujuan PyB yang berhalangan otomatis diteruskan ke pemegang delegasi.
- **Audit**: telusuri jejak tindakan pengguna (termasuk verifikasi surat publik dan koreksi absensi).
- **Updater**: khusus super admin. Paket update bertanda tangan dapat diunggah dari menu ini; file di luar allowlist `app/` dan `public/assets/` tidak akan pernah diterapkan. Banner “Pembaruan tersedia” di Dashboard (khusus `system.update`) memakai cache `writable/cache/update_check.json` yang disegarkan oleh halaman ini, oleh Dashboard admin saat cache basi, atau cron `php spark update:check` (tiap jam disarankan) — Dashboard tidak pernah menunggu jaringan saat dibuka.

## Troubleshooting

| Gejala | Penyebab umum & perbaikan |
|---|---|
| HTTP 500 setelah menambah/mengubah file PHP/view | Permission file hasil salinan root/agent → di dalam container/container host jalankan `chown -R <user-web>:<group-web> <path>` lalu `chmod 644` file (direktori `755`), dan `php -l <file>` |
| `/install` langsung diarahkan ke `/login` | Aplikasi sudah terpasang (`writable/installed.lock` ada) — ini normal untuk deploy lama |
| Terjebak ke `/install/finish` setelah mengisi form | Migrasi/seed belum selesai — klik *Jalankan Migrasi & Seed* di halaman penyelesaian sampai lock terbentuk; jangan ke login dulu |
| Login seperti tidak terjadi apa-apa / redirect berputar | `app.baseURL` tidak sama dengan URL akses — samakan skema, host, port, dan akhiri dengan `/` |
| Tes koneksi database gagal | Host/port/user/password salah, atau database belum dibuat — uji dari host aplikasi (`mysqli` ke host DB), bukan dari host luar |
| Absensi menolak kamera/lokasi | Layanan diakses via HTTP — gunakan HTTPS (atau `localhost` saat uji lokal) dan izinkan permission browser |
| Surat Izin Cuti menjadi 2 halaman | Isi alasan/alamat sangat panjang meng-overflow halaman — persingkat teks pengajuan; layout standar sudah pas 1 halaman F4/A4 |
| Cetak panel terpotong | Pilih ukuran kertas yang sama dengan surat (Folio/F4 atau A4) pada dialog print, skala 100% |
| Menu tidak muncul untuk akun tertentu | Akun belum memiliki permission/role yang sesuai — periksa katalog `app/Config/Permissions.php` lalu `php spark permissions:sync`, dan pastikan role akun benar |
| Pengingat tidak terkirim / notifikasi tidak muncul | Cron belum di-set atau belum jalan dengan `--cron` — cek `php spark reminder:status` (heartbeat **STALE** = cron bermasalah); set cron `* * * * * php spark reminder:dispatch --cron`; pastikan jadwal aktif, pesan punya jam kirim `HH:MM` valid, tanggal cocok dengan pola pengulangan, dan ada penerima selain pembuat jadwal (pembuat otomatis dikecualikan) |
| Pegawai tidak melihat SOP | SOP berstatus **Arsip** tersembunyi dari pemegang `sop.view` (hanya `Terbit`/`Digantikan` yang tampil) — cek status di panel pengelola; nomor SOP terbit terkunci (perubahan lewat *Buat Versi Baru*) |

## Catatan Keamanan

- Jangan pernah memakai akun seed pengembangan di production; ganti semua kata sandi bawaan segera setelah instalasi.
- Pat privasi: halaman verifikasi publik sengaja tidak menampilkan NIP; foto pegawai sebaiknya disimpan di storage privat dan hanya disajikan lewat controller berizin.
- Backup berkala memakai menu **Backup Database** (permission `system.backup`): dump `.sql.gz` + manifest SHA-256 + arsip `writable/uploads/` ke `writable/backups/`; backup pra-update dibuat otomatis sebelum Pembaruan Sistem dan wajib berhasil, restore (ketik `RESTORE`) selalu membuat backup pengaman dulu; cron: `0 2 * * * php spark backup:create`. `.env` tidak ikut dicadangkan — amankan manual di luar aplikasi. Uji restore sebelum mengandalkan rilis baru.
- Production wajib: `CI_ENVIRONMENT=production`, HTTPS, `.env` `600`, dan tidak memublikasikan port database/phpMyAdmin ke internet.
