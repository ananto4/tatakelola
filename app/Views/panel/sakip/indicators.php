<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$aggLabels = $aggregations ?? [];
$empOptions = static function ($selected) use ($employees): string {
    $html = '<option value="">— Belum ditetapkan —</option>';
    foreach ($employees as $e) {
        $sel = ((int) ($selected ?? 0) === (int) $e['id']) ? ' selected' : '';
        $html .= '<option value="' . (int) $e['id'] . '"' . $sel . '>' . esc((string) ($e['display_name'] ?? '')) . ' (' . esc((string) ($e['position_name'] ?? '')) . ')</option>';
    }
    return $html;
};
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Indikator Kinerja (IKU)</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Master IKU: PIC mengisi realisasi bulanan, verifikator per IKU memeriksa. Perubahan master tidak mengubah snapshot pada Perjanjian Kinerja yang sudah ada.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Kembali ke SAKIP</a>
    </div>

    <form method="post" action="<?= site_url('panel/sakip/iku/simpan') ?>" style="margin-top: 1rem;">
        <?= csrf_field() ?>
        <div class="flex wrap gap-2" style="align-items: end;">
            <div style="flex: 0 1 140px;">
                <label class="form-label" for="code" style="display:block;margin-bottom:.3rem;">Kode IKU</label>
                <input class="form-control" id="code" name="code" required maxlength="30" value="<?= esc((string) old('code', ''), 'attr') ?>" placeholder="IKU.01">
            </div>
            <div style="flex: 1 1 280px;">
                <label class="form-label" for="name" style="display:block;margin-bottom:.3rem;">Nama Indikator</label>
                <input class="form-control" id="name" name="name" required maxlength="255" value="<?= esc((string) old('name', ''), 'attr') ?>">
            </div>
            <div style="flex: 0 1 200px;">
                <label class="form-label" for="goal_id" style="display:block;margin-bottom:.3rem;">Sasaran Strategis</label>
                <select class="form-control" id="goal_id" name="goal_id">
                    <option value="">— Berdiri sendiri —</option>
                    <?php foreach ($goals as $g): ?>
                        <option value="<?= (int) $g['id'] ?>" <?= (string) old('goal_id', '') === (string) $g['id'] ? 'selected' : '' ?>><?= esc((string) $g['code']) ?> — <?= esc((string) $g['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 0 1 150px;">
                <label class="form-label" for="unit" style="display:block;margin-bottom:.3rem;">Satuan</label>
                <input class="form-control" id="unit" name="unit" required maxlength="50" value="<?= esc((string) old('unit', ''), 'attr') ?>" placeholder="berkas / persen">
            </div>
            <div style="flex: 0 1 200px;">
                <label class="form-label" for="aggregation_method" style="display:block;margin-bottom:.3rem;">Metode Agregasi</label>
                <select class="form-control" id="aggregation_method" name="aggregation_method">
                    <?php foreach ($aggLabels as $k => $label): ?>
                        <option value="<?= esc($k, 'attr') ?>" <?= (string) old('aggregation_method', 'sum') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex wrap gap-2" style="margin-top: 0.75rem; align-items: end;">
            <div style="flex: 0 1 260px;">
                <label class="form-label" for="pic_employee_id" style="display:block;margin-bottom:.3rem;">PIC (pengisi realisasi)</label>
                <select class="form-control" id="pic_employee_id" name="pic_employee_id"><?= $empOptions(old('pic_employee_id')) ?></select>
            </div>
            <div style="flex: 0 1 260px;">
                <label class="form-label" for="verifier_employee_id" style="display:block;margin-bottom:.3rem;">Verifikator</label>
                <select class="form-control" id="verifier_employee_id" name="verifier_employee_id"><?= $empOptions(old('verifier_employee_id')) ?></select>
            </div>
            <div style="flex: 0 1 160px;">
                <label class="form-label" for="unit_cost" style="display:block;margin-bottom:.3rem;">Harga Satuan (opsional)</label>
                <input class="form-control" id="unit_cost" name="unit_cost" value="<?= esc((string) old('unit_cost', ''), 'attr') ?>">
            </div>
            <label style="display:flex;gap:0.4rem;align-items:center;font-size:0.9rem;padding-bottom:0.5rem;">
                <input type="checkbox" name="is_active" value="1" checked> Aktif
            </label>
            <button class="btn btn-primary" type="submit">+ Tambah IKU</button>
        </div>
        <div style="margin-top: 0.75rem;">
            <label class="form-label" for="calculation_method" style="display:block;margin-bottom:.3rem;">Definisi Operasional / Rumus (opsional)</label>
            <textarea class="form-control" id="calculation_method" name="calculation_method" rows="2"><?= esc((string) old('calculation_method', '')) ?></textarea>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Kode / Sasaran</th><th>Indikator</th><th>Satuan &amp; Metode</th><th>PIC / Verifikator</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($indicators ?? []) === []): ?>
            <tr><td colspan="6" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada indikator kinerja.</td></tr>
        <?php else: ?>
            <?php foreach ($indicators as $i): ?>
                <tr>
                    <td><strong><?= esc((string) $i['code']) ?></strong><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) ($i['goal_code'] ?? '')) ?> <?= esc((string) ($i['goal_title'] ?? '')) ?></div></td>
                    <td><?= esc((string) $i['name']) ?></td>
                    <td><?= esc((string) $i['unit']) ?> &bull; <?= esc((string) ($aggLabels[$i['aggregation_method']] ?? $i['aggregation_method'])) ?></td>
                    <td>PIC: <?= esc((string) ($i['pic_name'] ?? '-')) ?><br>Verif.: <?= esc((string) ($i['verifier_name'] ?? '-')) ?></td>
                    <td><?= (int) $i['is_active'] ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-danger">Nonaktif</span>' ?></td>
                    <td style="text-align:right; white-space:nowrap;">
                        <details style="display:inline-block;">
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;">Ubah</summary>
                            <form method="post" action="<?= site_url('panel/sakip/iku/' . (int) $i['id'] . '/update') ?>" style="text-align:left; margin-top:0.5rem; min-width:320px;">
                                <?= csrf_field() ?>
                                <div style="display:grid;gap:0.5rem;">
                                    <input class="form-control" name="code" required maxlength="30" value="<?= esc((string) $i['code'], 'attr') ?>">
                                    <input class="form-control" name="name" required maxlength="255" value="<?= esc((string) $i['name'], 'attr') ?>">
                                    <select class="form-control" name="goal_id">
                                        <option value="">— Berdiri sendiri —</option>
                                        <?php foreach ($goals as $g): ?>
                                            <option value="<?= (int) $g['id'] ?>" <?= (int) ($i['goal_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= esc((string) $g['code']) ?> — <?= esc((string) $g['title']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input class="form-control" name="unit" required maxlength="50" value="<?= esc((string) $i['unit'], 'attr') ?>">
                                    <select class="form-control" name="aggregation_method">
                                        <?php foreach ($aggLabels as $k => $label): ?>
                                            <option value="<?= esc($k, 'attr') ?>" <?= ($i['aggregation_method'] ?? '') === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select class="form-control" name="pic_employee_id"><?= $empOptions($i['pic_employee_id'] ?? null) ?></select>
                                    <select class="form-control" name="verifier_employee_id"><?= $empOptions($i['verifier_employee_id'] ?? null) ?></select>
                                    <label style="display:flex;gap:0.4rem;align-items:center;font-size:0.9rem;"><input type="checkbox" name="is_active" value="1" <?= (int) $i['is_active'] ? 'checked' : '' ?>> Aktif</label>
                                    <button class="btn btn-primary btn-sm" type="submit">Simpan Perubahan</button>
                                </div>
                            </form>
                        </details>
                        <form method="post" action="<?= site_url('panel/sakip/iku/' . (int) $i['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus IKU ini? Snapshot pada Perjanjian Kinerja lama tetap utuh.');">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
