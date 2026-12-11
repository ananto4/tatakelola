<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi Surat Izin Cuti — <?= esc((string) $institutionName) ?></title>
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
        <h1 style="margin: 1rem 0 0; color: var(--text-muted); font-size: 1rem; font-weight: 600; text-align:center;">Verifikasi Keaslian Surat Izin Cuti</h1>
    </div>

    <?php if ($result === 'VALID' && ! empty($permit) && ! empty($request)): ?>
        <div class="alert alert-success" role="status" style="text-align:center;">
            <strong>SURAT VALID &amp; MASIH BERLAKU</strong>
        </div>
        <dl style="display:grid; grid-template-columns: 150px 1fr; gap: .45rem .9rem; margin: 1.25rem 0; font-size: .94rem;">
            <dt style="color: var(--text-muted);">Nomor Surat</dt>
            <dd style="margin:0; font-weight:600;"><?= esc((string) $permit['permit_number']) ?></dd>

            <dt style="color: var(--text-muted);">Pegawai</dt>
            <dd style="margin:0;"><?= esc((string) ($displayName ?? '-')) ?></dd>

            <dt style="color: var(--text-muted);">Jenis Cuti</dt>
            <dd style="margin:0;"><?= esc((string) ($request['leave_type_name'] ?? '-')) ?></dd>

            <dt style="color: var(--text-muted);">Periode Cuti</dt>
            <dd style="margin:0;">
                <?= esc($formatDate((string) $request['start_date'])) ?> s.d.
                <?= esc($formatDate((string) $request['end_date'])) ?>
                (<?= esc((string) $request['working_days_count']) ?> hari kerja)
            </dd>

            <dt style="color: var(--text-muted);">Tanggal Terbit</dt>
            <dd style="margin:0;"><?= esc($formatDate((string) $permit['issued_date'])) ?></dd>

            <dt style="color: var(--text-muted);">Penandatangan</dt>
            <dd style="margin:0;">
                <?= esc((string) ($signatoryName ?? '-')) ?>
                <?php if (! empty($permit['signatory_position_snapshot'])): ?>
                    <br><span style="color: var(--text-muted); font-size:.88rem;"><?= esc((string) $permit['signatory_position_snapshot']) ?></span>
                <?php endif; ?>
            </dd>

            <dt style="color: var(--text-muted);">Nomor Pengajuan</dt>
            <dd style="margin:0;"><?= esc((string) $request['request_number']) ?></dd>
        </dl>
        <p style="font-size: .82rem; color: var(--text-muted); text-align:center; margin:0;">
            Data di atas ditampilkan dari sistem resmi <?= esc(app_name()) ?>.
        </p>

    <?php elseif ($result === 'REVOKED' && ! empty($permit)): ?>
        <div class="alert alert-danger" role="status" style="text-align:center;">
            <strong>SURAT SUDAH DICABUT</strong>
        </div>
        <p style="font-size:.94rem;">
            Nomor surat <strong><?= esc((string) $permit['permit_number']) ?></strong> telah dicabut dan tidak lagi berlaku.
        </p>
        <?php if (! empty($permit['revoked_at'])): ?>
            <p style="font-size:.9rem; color: var(--text-muted);">
                Dicabut pada: <?= esc($formatDate(substr((string) $permit['revoked_at'], 0, 10))) ?>
            </p>
        <?php endif; ?>

    <?php else: ?>
        <div class="alert alert-danger" role="status" style="text-align:center;">
            <strong>KODE TIDAK DITEMUKAN</strong>
        </div>
        <p style="font-size:.94rem;">
            Kode verifikasi yang Anda pindai tidak terdaftar di sistem kami. Pastikan Anda memindai QR
            dari surat izin asli, atau hubungi <?= esc((string) $institutionName) ?>.
        </p>
    <?php endif; ?>
</main>

</body>
</html>
