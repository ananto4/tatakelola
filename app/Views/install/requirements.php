<?= $this->extend('layouts/install') ?>

<?= $this->section('content') ?>
<?php $step = 'required'; ?>

<div class="install-card">
    <h2 style="margin-top:0;">Pemeriksaan sistem</h2>
    <p style="color:var(--text-muted); margin-top:.3rem;">
        Wizard memeriksa kesiapan server sebelum formulir dibuka. Semua baris harus berstatus
        <strong>Terpenuhi</strong>.
    </p>

    <table class="req-table">
        <thead>
            <tr><th style="width:38%;">Pemeriksaan</th><th style="width:18%;">Status</th><th>Detail</th></tr>
        </thead>
        <tbody>
        <?php foreach ($checks as $c): ?>
            <tr>
                <td>
                    <?= esc((string) $c['label']) ?>
                    <?php if (($c['hint'] ?? '') !== ''): ?>
                        <div class="req-hint"><?= esc((string) $c['hint']) ?></div>
                    <?php endif; ?>
                </td>
                <td><span class="req-badge <?= $c['ok'] ? 'ok' : 'bad' ?>"><?= $c['ok'] ? 'Terpenuhi' : 'Belum' ?></span></td>
                <td><?= esc((string) $c['detail']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="install-actions">
        <?php if ($allOk): ?>
            <a class="btn btn-primary" href="<?= site_url('install/form') ?>">Lanjut ke Formulir</a>
        <?php else: ?>
            <button class="btn btn-primary" type="button" disabled>Lanjut ke Formulir</button>
            <span style="align-self:center; color:#b3261e; font-size:.88rem;">Perbaiki item berstatus Belum di atas, lalu muat ulang halaman ini.</span>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?= site_url('install') ?>">Muat Ulang Pemeriksaan</a>
    </div>
</div>

<?= $this->endSection() ?>
