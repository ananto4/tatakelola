<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$isDraft = (($agreement['status'] ?? '') === 'draft');
$empOptions = static function ($selected) use ($employees): string {
    $html = '<option value="">— Belum ditetapkan —</option>';
    foreach ($employees as $e) {
        $sel = ((int) ($selected ?? 0) === (int) $e['id']) ? ' selected' : '';
        $html .= '<option value="' . (int) $e['id'] . '"' . $sel . '>' . esc((string) ($e['display_name'] ?? '')) . ' (' . esc((string) ($e['position_name'] ?? '')) . ')</option>';
    }
    return $html;
};
$monthShort = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) ($agreement['title'] ?? '')) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Tahun <?= esc((string) ($agreement['year'] ?? '')) ?><?php if ((int) ($agreement['revision'] ?? 1) > 1): ?> &bull; <span class="badge badge-info">Revisi <?= (int) $agreement['revision'] ?></span><?php endif; ?> &bull; Status:
                <span class="badge <?= $isDraft ? 'badge-warning' : 'badge-success' ?>"><?= esc((string) ($agreement['status'] ?? '')) ?></span>
                <?php if (! $isDraft): ?> &bull; Target terkunci — hanya pengisian bulanan &amp; verifikasi yang berjalan.<?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/perjanjian-kerja') ?>">Semua PK</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/cetak/word') ?>">Cetak Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/cetak/pdf') ?>">Cetak PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip/templates') ?>">Template</a>
            <?php if (! $isDraft): ?>
                <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/revisi') ?>" onsubmit="return confirm('Buat draft revisi baru dari PK ini? Seluruh target akan ter-copy; revisi ini tidak disentuh sampai revisi baru diaktifkan.');">
                    <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Buat Revisi</button>
                </form>
            <?php endif; ?>
            <?php if ($isDraft): ?>
                <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/aktifkan') ?>" onsubmit="return confirm('Aktifkan Perjanjian Kinerja ini? Target tidak dapat diubah lagi.');">
                    <?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit">Aktifkan PK</button>
                </form>
            <?php endif; ?>
            <?php if (($agreement['status'] ?? '') === 'active'): ?>
                <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/tutup') ?>" onsubmit="return confirm('Tutup Perjanjian Kinerja ini?');">
                    <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Tutup PK</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($isDraft): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Tambah IKU ke Perjanjian Kinerja</h2>
    <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/target/simpan') ?>">
        <?= csrf_field() ?>
        <div class="flex wrap gap-2" style="align-items: end;">
            <div style="flex: 1 1 300px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">IKU Aktif</label>
                <select class="form-control" name="indicator_id" required>
                    <option value="">— Pilih IKU —</option>
                    <?php foreach ($available as $ind): ?>
                        <option value="<?= (int) $ind['id'] ?>"><?= esc((string) $ind['code']) ?> — <?= esc((string) $ind['name']) ?> (<?= esc((string) $ind['unit']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 0 1 170px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Target Tahunan</label>
                <input class="form-control" name="target_year" required value="<?= esc((string) old('target_year', ''), 'attr') ?>" placeholder="mis. 1200">
            </div>
            <div style="flex: 0 1 240px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">PIC (kosong = dari IKU)</label>
                <select class="form-control" name="pic_employee_id"><?= $empOptions(null) ?></select>
            </div>
            <div style="flex: 0 1 240px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Verifikator (kosong = dari IKU)</label>
                <select class="form-control" name="verifier_employee_id"><?= $empOptions(null) ?></select>
            </div>
            <button class="btn btn-primary" type="submit">+ Tambah IKU</button>
        </div>
        <p style="margin: 0.75rem 0 0; font-size: 0.84rem; color: var(--text-muted);">
            Target bulanan opsional — kosong berarti target tahunan ÷ 12.
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <label style="display:inline-block;margin:0.15rem 0.35rem 0 0;"><?= esc($monthShort[$m]) ?> <input name="month_<?= $m ?>" style="width:74px;" class="form-control" value="<?= esc((string) old('month_' . $m, ''), 'attr') ?>"></label>
            <?php endfor; ?>
        </p>
    </form>
</section>
<?php endif; ?>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Sasaran / IKU</th><th>Target Tahunan</th><th>Target Bulanan</th><th>PIC / Verifikator</th>
                <?php if ($isDraft): ?><th style="text-align:right;">Aksi</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (($targets ?? []) === []): ?>
            <tr><td colspan="<?= $isDraft ? 5 : 4 ?>" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada IKU pada Perjanjian Kinerja ini.</td></tr>
        <?php else: ?>
            <?php foreach ($targets as $t): ?>
                <?php $mt = $monthly[(int) $t['id']] ?? []; ?>
                <tr>
                    <td>
                        <div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) ($t['goal_code_snapshot'] ?? '')) ?> <?= esc((string) ($t['goal_title_snapshot'] ?? '')) ?></div>
                        <strong><?= esc((string) $t['code_snapshot']) ?></strong> — <?= esc((string) $t['name_snapshot']) ?>
                        <div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $t['unit_snapshot']) ?> &bull; <?= esc((string) ($aggregations[$t['aggregation_snapshot']] ?? $t['aggregation_snapshot'])) ?></div>
                    </td>
                    <td><strong><?= esc($svc->fmt((float) $t['target_year'])) ?></strong> <?= esc((string) $t['unit_snapshot']) ?></td>
                    <td style="font-size:0.82rem;">
                        <?php if ($mt === []): ?>÷ 12 (<?= esc($svc->fmt((float) $t['target_year'] / 12)) ?>/bln)
                        <?php else: ?><?php foreach ($monthShort as $mi => $mn): ?><?= esc($mn) ?>: <?= esc($svc->fmt((float) ($mt[$mi] ?? $t['target_year'] / 12))) ?> <?php endforeach; ?><?php endif; ?>
                    </td>
                    <td>PIC: <?= esc((string) ($t['pic_name_snapshot'] ?? '-')) ?><br>Verif.: <?= esc((string) ($t['verifier_name_snapshot'] ?? '-')) ?></td>
                    <?php if ($isDraft): ?>
                    <td style="text-align:right; white-space:nowrap;">
                        <details style="display:inline-block;">
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;">Ubah Target</summary>
                            <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/target/' . (int) $t['id'] . '/update') ?>" style="text-align:left; margin-top:0.5rem; min-width:300px;">
                                <?= csrf_field() ?>
                                <div style="display:grid;gap:0.5rem;">
                                    <label style="font-size:0.85rem;">Target Tahunan <input class="form-control" name="target_year" required value="<?= esc((string) $t['target_year'], 'attr') ?>"></label>
                                    <label style="font-size:0.85rem;">PIC <select class="form-control" name="pic_employee_id"><?= $empOptions($t['pic_employee_id'] ?? null) ?></select></label>
                                    <label style="font-size:0.85rem;">Verifikator <select class="form-control" name="verifier_employee_id"><?= $empOptions($t['verifier_employee_id'] ?? null) ?></select></label>
                                    <div style="display:flex;flex-wrap:wrap;gap:0.35rem;">
                                        <?php for ($m = 1; $m <= 12; $m++): ?>
                                            <label style="font-size:0.78rem;"><?= esc($monthShort[$m]) ?> <input name="month_<?= $m ?>" style="width:70px;" class="form-control" value="<?= esc((string) ($mt[$m] ?? ''), 'attr') ?>"></label>
                                        <?php endfor; ?>
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">Simpan</button>
                                </div>
                            </form>
                        </details>
                        <form method="post" action="<?= site_url('panel/sakip/perjanjian-kerja/' . (int) $agreement['id'] . '/target/' . (int) $t['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus IKU ini dari Perjanjian Kinerja?');">
                            <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
