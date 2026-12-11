<?php
$local ??= ['name' => '1.0.0', 'build' => 1, 'version' => ''];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc(app_name()) ?> — Sistem Kepegawaian, Struktur Organisasi &amp; Cuti ASN</title>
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
            <a href="#alur">Alur Cuti &amp; Delegasi</a>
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
                <span class="badge badge-primary">Sistem <?= esc(app_name()) ?> Kepegawaian ASN</span>
                <h1 class="hero-title">Administrasi Cuti, Struktur Jabatan &amp; Surat Izin Terverifikasi</h1>
                <p class="hero-desc">
                    Platform internal untuk pengelolaan struktur organisasi, pelimpahan wewenang Plt/Plh,
                    perhitungan saldo cuti bertingkat (N, N-1, N-2), hingga penerbitan Surat Izin Cuti bertanda tangan QR Code.
                </p>
                <div class="flex gap-2 wrap">
                    <a class="btn btn-primary" href="<?= site_url('login') ?>">Masuk ke Portal Pegawai &rarr;</a>
                    <a class="btn btn-outline" href="#verifikasi">Cek Keaslian Surat Cuti</a>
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
                        <div class="stat-label">Verifikasi Paket</div>
                        <p class="stat-value">RSA + SHA-256</p>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Audit Dokumen</div>
                        <p class="stat-value">QR Token UUID</p>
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
                <h2>Enam Modul <?= esc(app_name()) ?> Kepegawaian</h2>
                <p>Dirancang mengikuti ketentuan regulasi kepegawaian ASN dengan jejak persetujuan dan snapshot pejabat yang konsisten.</p>
            </div>

            <div class="features-grid">
                <article class="card feature-card">
                    <div class="feature-icon">01</div>
                    <h3>Struktur &amp; Peta Jabatan</h3>
                    <p>Hierarki unit kerja dan jabatan siap integrasi bagan organisasi serta pemetaan atasan struktural langsung.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">02</div>
                    <h3>Pelimpahan Plt / Plh</h3>
                    <p>Penetapan Pejabat Pembina Kepegawaian (PPK) serta delegasi sementara Plt/Plh berbasis SK dan rentang tanggal.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">03</div>
                    <h3>Saldo Cuti N, N-1 &amp; N-2</h3>
                    <p>Perhitungan kuota tahunan otomatis dengan urutan pemotongan FIFO, penangguhan dinas, dan plafon maksimal tahunan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">04</div>
                    <h3>Persetujuan Berjenjang</h3>
                    <p>Alur verifikasi atasan langsung, verifikator SDM, hingga Pejabat Berwenang (PyB) dengan snapshot histori jabatan.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">05</div>
                    <h3>Surat Izin Cuti QR Code</h3>
                    <p>Penerbitan PDF resmi dengan token verifikasi publik UUID v4 dan sidik jari integritas dokumen SHA-256.</p>
                </article>

                <article class="card feature-card">
                    <div class="feature-icon">06</div>
                    <h3>Self-Update Terverifikasi</h3>
                    <p>Pembaruan aplikasi dan migrasi database otomatis berbasis manifes bertanda tangan kriptografis RSA.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="verifikasi" class="section" style="padding-top: 0;">
        <div class="container">
            <div class="verify-banner">
                <div style="max-width: 520px;">
                    <h2 style="margin: 0 0 0.35rem; font-size: 1.35rem;">Verifikasi Publik Surat Izin Cuti</h2>
                    <p style="margin: 0; opacity: 0.88; font-size: 0.94rem;">
                        Masukkan kode token yang tertera di bawah QR Code Surat Izin Cuti untuk memeriksa status keabsahan dokumen.
                    </p>
                </div>
                <form class="verify-form" action="<?= site_url('verify-leave') ?>" method="get">
                    <input type="text" name="token" placeholder="Contoh: 550e8400-e29b-41d4-a716..." required aria-label="Token Verifikasi Surat Cuti">
                    <button type="submit" class="btn" style="background: #fff; color: var(--primary);">Verifikasi</button>
                </form>
            </div>
        </div>
    </section>
</main>

<footer class="footer">
    <div class="container flex-between wrap gap-2">
        <span>&copy; <?= date('Y') ?> Aplikasi <?= esc(app_name()) ?> Kepegawaian.</span>
        <span>CodeIgniter 4 &bull; Build #<?= esc((string) ($local['build'] ?? 1)) ?></span>
    </div>
</footer>

</body>
</html>