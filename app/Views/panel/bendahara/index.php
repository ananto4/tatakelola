<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $fmt = static fn (?float $v): string => $v === null ? '-' : (abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.')); ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Ringkasan Bendahara</h2>
    <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Penghasilan &amp; cicilan/pinjaman pegawai — periode <?= esc((string) $month) ?>.<?= esc((string) $year) ?>.
        Tanpa approval berjenjang; bendahara berwenang penuh.
    </p>
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0.75rem 1.5rem;margin:1rem 0 0;font-size:0.92rem;">
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Pegawai Aktif</dt><dd style="margin:0.15rem 0 0;"><strong><?= esc((string) $activeEmployees) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Pinjaman Aktif</dt><dd style="margin:0.15rem 0 0;"><strong><?= esc((string) $activeLoans) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Penghasilan Bulan Ini</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($incomeThisMonth)) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Angsuran Jatuh Tempo Bulan Ini</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($dueThisMonth)) ?></strong><div style="font-size:0.82rem;color:var(--text-muted);"><?= esc((string) $undueCount) ?> angsuran belum terpotong</div></dd></div>
    </dl>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Kelola</h2>
    <div class="flex gap-1 wrap">
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/tipe-penghasilan') ?>">Tipe Penghasilan</a>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bendahara/penghasilan') ?>">Isian Penghasilan Bulanan</a>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/cicilan') ?>">Cicilan &amp; Pinjaman</a>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/cicilan/buat') ?>">+ Catat Pinjaman Baru</a>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/rekap') ?>">Rekap Bulanan</a>
    </div>
</section>

<?= $this->endSection() ?>