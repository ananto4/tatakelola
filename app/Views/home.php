<?php
$local ??= ['name' => '1.0.0', 'build' => 1, 'version' => ''];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc(app_name()) ?> — Sistem Kepegawaian, Absensi, Dokumen &amp; Rapat Satker</title>
    <meta name="description" content="Platform internal satuan kerja untuk cuti berjenjang, absensi GPS/QR, Surat Tugas &amp; SPPD, BMN, Penomoran, Surat Keluar, Dokumen &amp; SK, Analisis Jabatan &amp; Beban Kerja, Pengingat FCM terjadwal, Manajemen SOP, serta Rapat — dengan verifikasi publik QR dan pembaruan terverifikasi.">
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
</head>
<body>

<header class="navbar">
    <div class="container navbar-inner">
        <a class="brand" href="<?= site_url('/') ?>">
            <?php $logoUrl = institution_logo_url(); ?>
            <?php if ($logoUrl !== ''): ?>
                <img src="<?= esc($logoUrl) ?>" alt="" style="width:38px; height:38px; object-fit:contain;" aria-hidden="true">
            <?php else: ?>
                <span class="brand-mark"><?= esc(app_short_name()) ?></span>
            <?php endif; ?>
            <span><?= esc(app_name()) ?></span>
        </a>

        <nav class="nav-links" aria-label="Navigasi Utama">
            <a href="#fitur">Modul Utama</a>
            <a href="#alur">Alur Rapat &amp; Cuti</a>
            <a href="#verifikasi">Verifikasi Dokumen</a>
            <a href="<?= site_url('updater') ?>">Pembaruan Sistem</a>
        </nav>

        <div class="flex gap-1">
            <?php if (session()->get('is_logged_in')): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel') ?>">Buka Panel</a>
            <?php else: ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('login') ?>">Masuk Pegawai</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <section class="hero">
        <div class="container hero-grid">
            <div>
                <span class="badge badge-primary">Sistem <?= esc(app_name()) ?> Satuan Kerja</span>
                <h1 class="hero-title">Cuti, Absensi, Dokumen &amp; Rapat dalam Satu Panel Satker</h1>
                <p class="hero-desc">
                    Platform internal untuk organisasi dan kepegawaian: cuti berjenjang dengan saldo FIFO (N, N-1, N-2),
                    absensi GPS/QR untuk masuk–keluar dan apel, Surat Tugas &amp; SPPD, BMN, penomoran dokumen,
                    Surat Keluar, Dokumen &amp; SK, Analisis Jabatan &amp; Beban Kerja, pengingat notifikasi terjadwal FCM,
                    hingga Rapat lengkap dengan undangan, daftar hadir, notulen, dan tindak lanjut PIC.
                </p>
                <div class="flex gap-2 wrap">
                    <a class="btn btn-primary" href="<?= site_url('login') ?>">Masuk ke Portal Pegawai &rarr;</a>
                    <a class="btn btn-outline" href="#fitur">Lihat Modul</a>
                    <a class="btn btn-outline" href="#verifikasi">Cek Keaslian Dokumen</a>
                </div>
            </div>

            <aside class="hero-panel" aria-label="Status Sistem dan Rilis">
                <div class="flex-between">
                    <strong>Status Sistem &amp; Rilis</strong>
                    <span class="badge badge-success">Aktif</span>
                </div>
                <div class="stat-grid">
                    <div class="stat-box">
                        <div class="stat-label">Versi Aplikasi</div>
                        <p class="stat-value">v<?= esc($local['name'] ?? '1.0.0') ?></p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Build Aktif</div>
                        <p class="stat-value">#<?= esc((string) ($local['build'] ?? 1)) ?></p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Modul Operasional</div>
                        <p class="stat-value">Cuti &bull; Absensi &bull; Rapat</p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Dokumen &amp; Penomoran</div>
                        <p class="stat-value">Manual / Otomatis</p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Verifikasi Paket</div>
                        <p class="stat-value">RSA + SHA-256</p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Skema Database</div>
                        <p class="stat-value">51 Migrasi</p>
                    </div>
                </div>
                <div style="margin-top: 1rem;">
                    <a class="btn btn-outline btn-sm btn-block" href="<?= site_url('updater') ?>">Periksa Pembaruan dari GitHub</a>
                </div>
            </aside>
        </div>
    </section>

    <section id="fitur" class="section">
        <div class="container">
            <div class="section-head">
                <span class="badge badge-primary">Arsitektur Terintegrasi</span>
                <h2>Modul <?= esc(app_name()) ?> Satuan Kerja</h2>
                <p>Dari pengajuan cuti hingga tindak lanjut rapat — semua tercatat dengan snapshot pejabat, nomor terkunci, dan jejak audit yang konsisten. Modul operasional pendukung berjalan tanpa approval terpisah.</p>
            </div>

            <div class="features-grid">
                <article class="card feature-card">
                    <div class="feature-icon">01</div>
                    <h3>Organisasi &amp; Kepegawaian</h3>
                    <p>Unit kerja hierarkis, jabatan struktural/fungsional, pegawai (PNS/PPPK), dan peta atasan langsung untuk alur persetujuan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">02</div>
                    <h3>Cuti Berjenjang &amp; Saldo FIFO</h3>
                    <p>Persetujuan atasan → SDM → PyB dengan saldo tahunan N, N-1, N-2 terpotong berurutan FIFO, penangguhan, dan delegasi Plt/Plh.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">03</div>
                    <h3>Surat Izin Cuti Terverifikasi</h3>
                    <p>PDF resmi F4/A4 pas satu halaman dengan QR verifikasi publik, SHA-256, dan nomor manual yang terkunci setelah terbit.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">04</div>
                    <h3>Absensi GPS &amp; QR</h3>
                    <p>Jadwal→Sesi untuk masuk–keluar dan apel pagi/sore: geolokasi beradius, QR statis/rotating, atau keduanya; PJ membuka sesi dan mengoreksi manual dengan alasan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">05</div>
                    <h3>Rapat: Undangan–Notulen–Tindak Lanjut</h3>
                    <p>Tanpa approval: undangan bernomor manual/otomatis, sesi absensi khusus per rapat, notulen bernomor independen, daftar hadir, lampiran materi, dan PIC tindak lanjut.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">06</div>
                    <h3>Penomoran Dokumen</h3>
                    <p>Pola fleksibel (urut, tahun, bulan, teks, kode satker), segmen, counter terkunci per tahun, dan log penerbitan — fondasi nomor Surat Keluar, Dokumen &amp; SK, dan Rapat.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">07</div>
                    <h3>Surat Keluar</h3>
                    <p>Draft surat keluar dengan penerbitan nomor otomatis dari pola penomoran dan cetak Word untuk penandatanganan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">08</div>
                    <h3>Dokumen &amp; SK Generik</h3>
                    <p>Jenis dokumen fleksibel: template, draft, nomor manual/otomatis, masa berlaku SK tahunan, daftar anggota tim, dan Word. Template DOCX custom berversi dapat diunggah per jenis dokumen.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">09</div>
                    <h3>Surat Tugas &amp; SPPD</h3>
                    <p>Penyusunan Surat Tugas dan SPPD untuk pencetakan Word — tanpa approval terpisah, terpisah dari alur cuti.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">10</div>
                    <h3>BMN</h3>
                    <p>Ruangan dan aset, transaksi pemakaian/perawatan, SK pengguna, BAST serah terima, serta kartu aset dengan verifikasi publik.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">11</div>
                    <h3>Persediaan &amp; Bon ATK</h3>
                    <p>Gudang, jenis barang, dan batch FEFO/FIFO; pegawai mengajukan bon permintaan, pengurus memverifikasi dan mereservasi, lalu menyerahkan dengan bukti pengeluaran. Cetakan Bon Permintaan &amp; Tanda Terima (PDF/Word), kartu stok, stock opname, dan penghapusan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">12</div>
                    <h3>Notifikasi &amp; Dashboard</h3>
                    <p>Inbox internal dan push FCM (undangan, notulen, tindak lanjut PIC, bon persediaan), plus Dashboard: jam server WITA, antrean persetujuan, sisa cuti, rapat mendatang, dan tugas PIC yang mendesak.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">13</div>
                    <h3>Izin Keluar Kantor</h3>
                    <p>Keluar sementara atau pulang lebih awal dalam satu hari kerja: persetujuan atasan langsung, tanpa nomor surat, Surat Izin Keluar PDF (dengan QR verifikasi)/Word, pantau &amp; rekap — tanpa memotong cuti.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">15</div>
                    <h3>Kinerja SAKIP Bulanan</h3>
                    <p>Sasaran Strategis → IKU → Perjanjian Kinerja dengan target tahunan/bulanan; PIC mengisi realisasi per bulan dengan bukti, verifikator per IKU memeriksa, lalu rekap triwulanan/tahunan otomatis untuk bahan LKjIP.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">16</div>
                    <h3>Buku Tamu Digital</h3>
                    <p>Form publik dari QR di lobby: aktif hanya saat petugas mengaktifkan, posisi divalidasi GPS dalam radius kantor, tanpa pilihan pegawai. Petugas memilih pegawai yang ditemui (atau tanpa pegawai, tetap dicatat), pegawai menerima notifikasi FCM dan mengonfirmasi pertemuan, petugas menandai masuk/pulang.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">17</div>
                    <h3>Analisis Jabatan (Anjab)</h3>
                    <p>Draft → diajukan → terverifikasi → disahkan dengan catatan per status; uraian tugas, tahapan, komponen jabatan, dan syarat jabatan. Ekspor/impor Excel &amp; paket JSON antar-satker, cetakan Word/PDF, dan basis perhitungan ABK.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">18</div>
                    <h3>Analisis Beban Kerja (ABK)</h3>
                    <p>Beban kerja per unit kerja per tahun berbasis Anjab Disahkan: menit efektif vs total beban tugas → kebutuhan pegawai dan gap terhadap eksisting (rekomendasi kurang/cukup/lebih); detail per posisi, hitung ulang, cetakan Word/PDF.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">19</div>
                    <h3>Pengingat Notifikasi Terjadwal (FCM)</h3>
                    <p>Pengingat custom tanpa approval: jadwal dengan sasaran, jendela aktif, dan pola pengulangan (harian/mingguan/bulanan/tanggal spesifik); pesan child dengan jam kirim HH:MM dan target klik (allowlist modul panel atau tautan tervalidasi). Dikirim cron tiap menit — idempoten per slot dan terdeteksi lewat heartbeat.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">20</div>
                    <h3>Manajemen SOP</h3>
                    <p>Standar Prosedur Operasional tanpa approval: nomor rantai terkunci setelah terbit (manual/otomatis dari pola penomoran), revisi sebagai versi baru dengan nomor yang diwarisi, kategori generik, lampiran berkas prosedur privat, dan cover PDF/Word 1 halaman F4/A4. Pegawai melihat SOP terbit via sop.view.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">14</div>
                    <h3>Pembaruan Terverifikasi &amp; RBAC</h3>
                    <p>Updater khusus super admin dengan paket bertanda tangan RSA + SHA-256 (allowlist direktori), audit log, dan permission berbasis peran (<code>modul.aksi</code>).</p>
                </article>
            </div>
        </div>
    </section>

    <section id="alur" class="section" style="padding-top: 0;">
        <div class="container">
            <div class="section-head">
                <span class="badge badge-primary">Alur Kerja</span>
                <h2>Dari Pengajuan Cuti Hingga Tindak Lanjut Rapat</h2>
                <p>Dua alur utama yang paling sering dipakai — keduanya memakai snapshot pejabat dan nomor yang terkunci setelah terbit.</p>
            </div>

            <div class="features-grid">
                <article class="card feature-card">
                    <div class="feature-icon">A</div>
                    <h3>Cuti Berjenjang</h3>
                    <p>Pegawai mengajukan cuti → atasan langsung → verifikator SDM (potong saldo FIFO) → PyB/Plt-Plh memberi keputusan final → petugas menerbitkan Surat Izin Cuti PDF ber-QR.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">R</div>
                    <h3>Rapat Tanpa Approval</h3>
                    <p>Draft rapat + peserta/agenda → terbitkan undangan (manual/otomatis) → jadwal absensi khusus rapat → PJ membuka sesi, pegawai check-in, tamu dicatat manual → notulen terbit → PIC menyelesaikan tindak lanjut.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">D</div>
                    <h3>Dokumen &amp; Output</h3>
                    <p>Nomor keluar dari Penomoran (manual/otomatis) lalu dicetak sebagai Word/PDF: undangan &amp; notulen rapat, daftar hadir (PDF/Word/CSV), Surat Keluar, Dokumen &amp; SK (termasuk template DOCX custom), Surat Tugas/SPPD, dan CSV tindak lanjut lintas rapat.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="verifikasi" class="section" style="padding-top: 0;">
        <div class="container">
            <div class="verify-banner">
                <div style="max-width: 520px;">
                    <h2 style="margin: 0 0 0.35rem; font-size: 1.35rem;">Verifikasi Publik Dokumen</h2>
                    <p style="margin: 0; opacity: 0.88; font-size: 0.94rem;">
                        Masukkan kode token UUID pada QR Code dokumen untuk memeriksa status keabsahannya. Dua jenis dokumen dapat diverifikasi langsung dari halaman ini:
                    </p>
                    <ul style="margin: 0.6rem 0 0; padding-left: 1.1rem; opacity: 0.92; font-size: 0.9rem;">
                        <li><strong>Surat Izin Cuti</strong> — token pada QR surat cuti (status VALID/DICABUT, tanpa menampilkan NIP).</li>
                        <li><strong>BMN</strong> — token kartu aset/ruangan BMN.</li>
                    </ul>
                </div>
                <div style="display: grid; gap: 0.75rem; width: min(100%, 460px);">
                    <form class="verify-form" action="<?= site_url('verify-leave') ?>" method="get">
                        <input type="text" name="token" placeholder="Token Surat Izin Cuti: 550e8400-e29b-41d4-a716..." required aria-label="Token Verifikasi Surat Cuti">
                        <button type="submit" class="btn" style="background: #fff; color: var(--primary);">Verifikasi Cuti</button>
                    </form>
                    <form class="verify-form" action="<?= site_url('verify-bmn') ?>" method="get">
                        <input type="text" name="token" placeholder="Token BMN: 550e8400-e29b-41d4-a716..." required aria-label="Token Verifikasi BMN">
                        <button type="submit" class="btn" style="background: #fff; color: var(--primary);">Verifikasi BMN</button>
                    </form>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="container flex-between wrap gap-2">
        <span>&copy; <?= date('Y') ?> Aplikasi <?= esc(app_name()) ?> — Sistem Internal Satuan Kerja.</span>
        <span>CodeIgniter 4 &bull; Build #<?= esc((string) ($local['build'] ?? 1)) ?></span>
    </div>
</footer>

</body>
</html>