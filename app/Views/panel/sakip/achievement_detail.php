<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$monthNames = \App\Libraries\SakipService::MONTH_NAMES;
$a = $achievement;
$t = $target;
$statusMap = [
    'draft'      => ['badge-warning', 'Draft'],
    'submitted'  => ['badge-primary', 'Menunggu Verifikasi'],
    'verified'   => ['badge-success', 'Terverifikasi'],
    'correction' => ['badge-danger', 'Perlu Koreksi'],
    'cancelled'  => ['badge-danger', 'Dibatalkan'],
];
$st = (string) ($a['status'] ?? 'draft');
[$badgeCls, $badgeLbl] = $statusMap[$st] ?? ['badge-warning', $st];
$editable = in_array($st, ['draft', 'correction'], true);
$isRatio  = (string) ($t['aggregation_snapshot'] ?? '') === 'ratio';
$pct = null;
if ($isRatio) {
    // Rasio bulanan: pembilang / penyebut × 100 (bukan % terhadap target).
    if (($a['component_value'] ?? null) !== null && ($a['realization_value'] ?? null) !== null && (float) $a['realization_value'] > 0) {
        $pct = (float) $a['component_value'] / (float) $a['realization_value'] * 100;
    }
} elseif (($a['target_month_snapshot'] ?? null) !== null && ($a['realization_value'] ?? null) !== null) {
    $pct = $svc->percentage((float) $a['realization_value'], (float) $a['target_month_snapshot']);
}
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">
                <?= esc((string) $t['code_snapshot']) ?> — <?= esc((string) $t['name_snapshot']) ?>
            </h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc($monthNames[(int) $a['period_month']] ?? '') ?> <?= esc((string) $a['period_year']) ?>
                &bull; <span class="badge <?= esc($badgeCls) ?>"><?= esc($badgeLbl) ?></span>
                &bull; PIC: <?= esc((string) ($t['pic_name_snapshot'] ?? '-')) ?> &bull; Verifikator: <?= esc((string) ($t['verifier_name_snapshot'] ?? '-')) ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <?php if ($fromApprovals ?? false): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/verifikasi') ?>">Kembali ke Antrean</a>
            <?php else: ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/capaian-saya?year=' . (int) $a['period_year'] . '&month=' . (int) $a['period_month']) ?>">Capaian Saya</a>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Ringkasan SAKIP</a>
        </div>
    </div>

    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0.75rem 1.5rem;margin:1rem 0 0;font-size:0.92rem;">
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;"><?= $isRatio ? 'Ambang Tahunan' : 'Target Bulan Ini' ?></dt><dd style="margin:0.15rem 0 0;"><strong><?= $isRatio ? esc(number_format((float) ($t['target_year'] ?? 0), 1, ',', '.')) . '%' : esc($svc->fmt(isset($a['target_month_snapshot']) ? (float) $a['target_month_snapshot'] : null)) ?></strong><?= $isRatio ? '' : ' ' . esc((string) $t['unit_snapshot']) ?></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Realisasi</dt><dd style="margin:0.15rem 0 0;"><?php if ($isRatio): ?><strong><?= esc($svc->fmt(isset($a['component_value']) ? (float) $a['component_value'] : null)) ?> / <?= esc($svc->fmt(isset($a['realization_value']) ? (float) $a['realization_value'] : null)) ?></strong><div style="font-size:0.82rem;color:var(--text-muted);">pembilang / penyebut<?= $pct !== null ? ' = ' . esc(number_format($pct, 1, ',', '.')) . '%' : '' ?></div><?php else: ?><strong><?= esc($svc->fmt(isset($a['realization_value']) ? (float) $a['realization_value'] : null)) ?></strong> <?= esc((string) $t['unit_snapshot']) ?><?php if ($pct !== null): ?> (<?= esc(number_format($pct, 1, ',', '.')) ?>%)<?php endif; ?><?php endif; ?></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Diisi oleh</dt><dd style="margin:0.15rem 0 0;"><?= esc((string) ($a['submitted_by_name'] ?? '-')) ?><?php if (! empty($a['submitted_at'])): ?><div style="font-size:0.82rem;color:var(--text-muted);"><?= esc((string) $a['submitted_at']) ?></div><?php endif; ?></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Diverifikasi oleh</dt><dd style="margin:0.15rem 0 0;"><?= esc((string) ($a['verified_by_name'] ?? '-')) ?><?php if (! empty($a['verified_at'])): ?><div style="font-size:0.82rem;color:var(--text-muted);"><?= esc((string) $a['verified_at']) ?></div><?php endif; ?></dd></div>
    </dl>

    <?php if (! empty($a['realization_note'])): ?>
        <p style="margin: 0.75rem 0 0; font-size: 0.92rem;"><strong>Catatan realisasi/kendala:</strong> <?= nl2br(esc((string) $a['realization_note'])) ?></p>
    <?php endif; ?>
    <?php if (! empty($a['evidence_link'])): ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.92rem;"><strong>Tautan bukti eksternal:</strong> <a href="<?= esc((string) $a['evidence_link'], 'attr') ?>" target="_blank" rel="noopener"><?= esc((string) $a['evidence_link']) ?></a></p>
    <?php endif; ?>
    <?php if ($st === 'correction'): ?>
        <div class="alert alert-danger" role="alert" style="margin-top: 0.75rem;">
            <strong>Perlu koreksi dari verifikator:</strong> <?= nl2br(esc((string) ($a['verification_note'] ?? '-'))) ?>
        </div>
    <?php elseif (! empty($a['verification_note'])): ?>
        <p style="margin: 0.35rem 0 0; font-size: 0.92rem;"><strong>Catatan verifikasi:</strong> <?= nl2br(esc((string) $a['verification_note'])) ?></p>
    <?php endif; ?>
</section>

<?php if (! empty($canReport) && $editable): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Ubah Realisasi</h2>
    <form method="post" action="<?= site_url('panel/sakip/capaian-saya/simpan') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="target_id" value="<?= (int) $t['id'] ?>">
        <input type="hidden" name="period_year" value="<?= (int) $a['period_year'] ?>">
        <input type="hidden" name="period_month" value="<?= (int) $a['period_month'] ?>">
        <div class="flex wrap gap-2" style="align-items: end;">
            <div style="flex: 0 1 200px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;"><?= $isRatio ? 'Penyebut (nilai utama)' : 'Nilai Realisasi' ?> (<?= esc((string) $t['unit_snapshot']) ?>)</label>
                <input class="form-control" name="realization_value" value="<?= esc((string) ($a['realization_value'] ?? ''), 'attr') ?>" required>
            </div>
            <?php if ($isRatio): ?>
            <div style="flex: 0 1 200px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Pembilang (komponen)</label>
                <input class="form-control" name="component_value" value="<?= esc((string) ($a['component_value'] ?? ''), 'attr') ?>" required>
            </div>
            <?php endif; ?>
            <div style="flex: 1 1 320px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Penjelasan / Kendala</label>
                <input class="form-control" name="realization_note" value="<?= esc((string) ($a['realization_note'] ?? ''), 'attr') ?>" placeholder="Wajib terutama bila di bawah target">
            </div>
            <div style="flex: 1 1 260px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Tautan Bukti Eksternal (opsional)</label>
                <input class="form-control" name="evidence_link" value="<?= esc((string) ($a['evidence_link'] ?? ''), 'attr') ?>" placeholder="https://drive… / SIPP…">
            </div>
            <button class="btn btn-primary" type="submit">Simpan Draft</button>
        </div>
    </form>

    <div class="flex gap-1 wrap" style="margin-top: 1rem;">
        <form method="post" action="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/ajukan') ?>" onsubmit="return confirm('Ajukan laporan ini ke verifikator? Setelah diajukan, laporan terkunci sampai diputus verifikator.');">
            <?= csrf_field() ?><button class="btn btn-primary" type="submit">Ajukan ke Verifikator</button>
        </form>
        <form method="post" action="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/batal') ?>" onsubmit="return confirm('Batalkan laporan ini?');">
            <?= csrf_field() ?>
            <input class="form-control" name="cancel_reason" placeholder="Alasan batal (opsional)" style="width:220px;display:inline-block;">
            <button class="btn btn-outline" type="submit">Batalkan Laporan</button>
        </form>
    </div>
    <?php if (! ($periodOpen ?? false)): ?>
        <p style="margin: 0.6rem 0 0; font-size: 0.86rem; color: #b45309;">Periode bulan ini tidak sedang dibuka — pengajuan akan ditolak sampai pengelola membuka periode.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card" id="bukti" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Bukti Pendukung</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">Berkas privat (maks. 10 MB). Hanya dapat ditambah/dihapus saat laporan berstatus Draft / Perlu Koreksi.</p>

    <?php if (($evidence ?? []) === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada bukti terunggah.</p>
    <?php else: ?>
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ($evidence as $ev): ?>
                <li style="margin-bottom: 0.45rem; font-size: 0.92rem;">
                    <a href="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/bukti/' . (int) $ev['id']) ?>"><?= esc((string) ($ev['file_name_asli'] ?? 'bukti')) ?></a>
                    <span style="color:var(--text-muted);font-size:0.8rem;"><?= esc(number_format((int) ($ev['file_size_bytes'] ?? 0) / 1024, 1, ',', '.')) ?> KB<?php if (! empty($ev['label'])): ?> &bull; <?= esc((string) $ev['label']) ?><?php endif; ?></span>
                    <?php if (! empty($canReport) && $editable): ?>
                        <form method="post" action="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/bukti/' . (int) $ev['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus berkas bukti ini?');">
                            <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (! empty($canReport) && $editable): ?>
        <form method="post" enctype="multipart/form-data" action="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/bukti/simpan') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
            <?= csrf_field() ?>
            <div style="flex: 0 1 320px;">
                <label class="form-label" for="evidence" style="display:block;margin-bottom:.3rem;">Pilih Berkas Bukti</label>
                <input class="form-control" id="evidence" name="evidence" type="file" required>
            </div>
            <div style="flex: 1 1 260px;">
                <label class="form-label" for="label" style="display:block;margin-bottom:.3rem;">Keterangan (opsional)</label>
                <input class="form-control" id="label" name="label" value="<?= esc((string) old('label', ''), 'attr') ?>">
            </div>
            <button class="btn btn-primary" type="submit">Unggah Bukti</button>
        </form>
    <?php endif; ?>
</section>

<?php if (! empty($canVerify)): ?>
<section class="card" style="border:1px solid #059669; background:#f0fdf4;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Keputusan Verifikasi</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.9rem; color: var(--text-muted);">Terverifikasi = realisasi masuk rekap. Perlu Koreksi = laporan kembali ke PIC dengan catatan (wajib diisi).</p>
    <form method="post" action="<?= site_url('panel/sakip/capaian/' . (int) $a['id'] . '/verifikasi') ?>">
        <?= csrf_field() ?>
        <?php if ($fromApprovals ?? false): ?><input type="hidden" name="from_approvals" value="1"><?php endif; ?>
        <div style="margin-bottom: 0.75rem;">
            <label class="form-label" for="verification_note" style="display:block;margin-bottom:.3rem;">Catatan Verifikasi</label>
            <textarea class="form-control" id="verification_note" name="verification_note" rows="3" placeholder="Wajib bila memilih Perlu Koreksi"><?= esc((string) old('verification_note', '')) ?></textarea>
        </div>
        <div class="flex gap-1 wrap">
            <button class="btn btn-primary" type="submit" name="decision" value="verified">Terverifikasi</button>
            <button class="btn btn-outline" type="submit" name="decision" value="correction">Perlu Koreksi</button>
        </div>
    </form>
</section>
<?php endif; ?>

<?= $this->endSection() ?>
