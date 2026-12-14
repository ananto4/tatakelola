<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Izin Keluar — <?= esc((string) $institutionName) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
</head>
<body class="auth-page">

<main class="auth-card" style="max-width: 560px;">
    <div style="margin-bottom: 1.25rem;">
        <div class="brand" style="justify-content:center;">
            <?php $logoUrl = institution_logo_url(); ?>
            <?php if ($logoUrl !== ''): ?>
                <img src="<?= esc($logoUrl) ?>" alt="" style="width:38px; height:38px; object-fit:contain;" aria-hidden="true">
            <?php else: ?>
                <span class="brand-mark"><?= esc(app_short_name()) ?></span>
            <?php endif; ?>
            <span><?= esc((string) $institutionName) ?></span>
        </div>
        <h1 style="margin: 1rem 0 0; color: var(--text-muted); font-size: 1rem; font-weight: 600; text-align:center;">Verifikasi Surat Izin Keluar Kantor</h1>
    </div>

    <?php if ($result === 'VALID' && ! empty($permit)): ?>
        <?php
        $window = substr((string) ($permit['exit_time'] ?? ''), 0, 5);
        if (($permit['type'] ?? '') === 'sementara') {
            $window .= ' s/d ' . substr((string) ($permit['expected_return_time'] ?? ''), 0, 5);
        } else {
            $window .= ' (pulang)';
        }
        $isCancelled = (($permit['status'] ?? '') === 'cancelled' || ($permit['status'] ?? '') === 'rejected');
        ?>
        <div class="alert <?= $isCancelled ? 'alert-danger' : 'alert-success' ?>" role="status" style="text-align:center;">
            <strong><?= $isCancelled ? 'IZIN DITEMUKAN — STATUS TERAKHIR: ' . esc((string) $statusLabel) . ' (TIDAK BERLAKU)' : 'IZIN DITEMUKAN — STATUS: ' . esc((string) $statusLabel) ?></strong>
        </div>
        <p style="font-size:.82rem; color: var(--text-muted); text-align:center; margin:0 0 0.5rem;">
            Isi di bawah ini adalah data terkini dari sistem resmi <?= esc(app_name()) ?>.
            <?php if ($isCancelled): ?>Izin ini sudah dibatalkan/ditolak sesudah dicetak dan tidak dapat dipakai lagi.<?php endif; ?>
        </p>
        <dl style="display:grid; grid-template-columns: 150px 1fr; gap: .45rem .9rem; margin: 1rem 0; font-size: .94rem;">
            <dt style="color: var(--text-muted);">Pegawai</dt>
            <dd style="margin:0;"><?= esc((string) ($permit['snapshot_employee_name'] ?? '-')) ?><?= ! empty($permit['snapshot_position_name']) ? ' &bull; ' . esc((string) $permit['snapshot_position_name']) : '' ?></dd>

            <dt style="color: var(--text-muted);">Tanggal</dt>
            <dd style="margin:0;"><?= esc((string) $formatDate((string) ($permit['exit_date'] ?? ''))) ?></dd>

            <dt style="color: var(--text-muted);">Jam</dt>
            <dd style="margin:0;"><?= esc($window) ?> WITA</dd>

            <dt style="color: var(--text-muted);">Jenis / Keperluan</dt>
            <dd style="margin:0;"><?= esc((string) $typeLabel) ?> &bull; <?= esc((string) $categoryLabel) ?></dd>

            <dt style="color: var(--text-muted);">Tujuan</dt>
            <dd style="margin:0;"><?= esc((string) ($permit['destination'] ?: '-')) ?></dd>

            <dt style="color: var(--text-muted);">Atasan Langsung</dt>
            <dd style="margin:0;"><?= esc((string) ($permit['snapshot_supervisor_name'] ?? '-')) ?></dd>

            <dt style="color: var(--text-muted);">Status Terkini</dt>
            <dd style="margin:0; font-weight:600;"><?= esc((string) $statusLabel) ?></dd>
        </dl>
        <p style="font-size:.82rem; color: var(--text-muted);">
            Halaman publik ini tidak menampilkan NIP maupun alasan lengkap. Setiap akses verifikasi tercatat di sistem.
        </p>

    <?php else: ?>
        <div class="alert alert-danger" role="status" style="text-align:center;">
            <strong>KODE TIDAK DITEMUKAN</strong>
        </div>
        <p style="font-size:.94rem;">
            Kode verifikasi yang Anda pindai tidak terdaftar di sistem kami. Pastikan Anda memindai QR
            dari Surat Izin Keluar Kantor asli, atau hubungi <?= esc((string) $institutionName) ?>.
        </p>
    <?php endif; ?>
</main>

</body>
</html>
