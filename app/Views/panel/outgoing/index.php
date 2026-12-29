<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$patternTabs  = $patternTabs ?? [];
$pola         = (string) ($pola ?? '');
$totalLetters = (int) ($totalLetters ?? 0);
$tabUrl = static function (string $polaId) use ($filters): string {
    $params = [];
    foreach (['q', 'status', 'tahun'] as $key) {
        if (($filters[$key] ?? '') !== '') {
            $params[$key] = $filters[$key];
        }
    }
    if ($polaId !== '') {
        $params['pola'] = $polaId;
    }
    return site_url('panel/surat-keluar') . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Surat Keluar</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Nomor surat diterbitkan otomatis dari pola penomoran saat data disimpan. Tanpa approval — petugas langsung mencatat dan mencetak Word.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/surat-keluar/tambah') . ($pola !== '' ? '?pola=' . rawurlencode($pola) : '') ?>">+ Tambah Surat Keluar</a>
        </div>
    </div>

    <div class="flex gap-1 wrap" style="margin-bottom: 1rem;">
        <a class="btn btn-sm <?= $pola === '' ? 'btn-primary' : 'btn-outline' ?>" href="<?= $tabUrl('') ?>">
            Semua (<?= $totalLetters ?>)
        </a>
        <?php foreach ($patternTabs as $pid => $tab): ?>
            <a class="btn btn-sm <?= $pola === (string) $pid ? 'btn-primary' : 'btn-outline' ?>"
               href="<?= $tabUrl((string) $pid) ?>"
               title="<?= esc((string) ($tab['template'] ?? ''), 'attr') ?>">
                <?= esc((string) ($tab['name'] ?? 'Tanpa nama')) ?><?php if ((int) ($tab['is_active'] ?? 1) !== 1): ?> (nonaktif)<?php endif; ?> (<?= (int) ($tab['letter_count'] ?? 0) ?>)
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?= site_url('panel/surat-keluar') ?>" class="flex wrap gap-2" style="align-items: end;">
        <?php if ($pola !== ''): ?>
            <input type="hidden" name="pola" value="<?= esc($pola, 'attr') ?>">
        <?php endif; ?>
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Nomor / Perihal / Tujuan / Klasifikasi</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: 001, undangan, HK.1.1">
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua status</option>
                <option value="draft" <?= ($filters['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft (belum bernomor)</option>
                <option value="issued" <?= ($filters['status'] ?? '') === 'issued' ? 'selected' : '' ?>>Sudah Terbit</option>
            </select>
        </div>
        <div style="flex: 0 1 130px;">
            <label class="form-label" for="tahun">Tahun Surat</label>
            <input class="form-control" id="tahun" name="tahun" type="number" min="2000" max="2100" value="<?= esc($filters['tahun'] ?? '', 'attr') ?>" placeholder="2026">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/surat-keluar') . ($pola !== '' ? '?pola=' . rawurlencode($pola) : '') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Nomor / Perihal</th>
                <th>Tujuan</th>
                <th>Tanggal</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($letters ?? []) === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        <?= $pola !== '' ? 'Belum ada nomor terbit dari pola penomoran ini.' : 'Belum ada surat keluar.' ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($letters as $letter): ?>
                    <tr>
                        <td>
                            <div><code><?= esc(trim((string) ($letter['number_text'] ?? '')) !== '' ? (string) $letter['number_text'] : 'Belum bernomor') ?></code></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                <?= esc(trim((string) ($letter['subject'] ?? '')) !== '' ? mb_strimwidth((string) $letter['subject'], 0, 90, '…') : '-') ?>
                            </div>
                            <?php if (! empty($letter['pattern_name'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);">
                                    Pola: <?= esc((string) $letter['pattern_name']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><?= esc((string) ($letter['destination_text'] ?? '-')) ?></div>
                            <?php if (! empty($letter['classification_code'])): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);">Klasifikasi: <?= esc((string) $letter['classification_code']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= esc((string) ($letter['letter_date'] ?? '')) ?></td>
                        <td>
                            <?php if (($letter['status'] ?? '') === 'issued'): ?>
                                <span class="badge badge-success">Sudah Terbit</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Draft</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/surat-keluar/' . (int) $letter['id']) ?>">Detail</a>
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/word') ?>">Word</a>
                            <?php if (($letter['status'] ?? '') !== 'issued'): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/edit') ?>">Edit</a>
                                <form action="<?= site_url('panel/surat-keluar/' . (int) $letter['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus draft surat keluar ini?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
