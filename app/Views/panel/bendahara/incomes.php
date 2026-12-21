<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$fmt = static fn (?float $v): string => $v === null ? '-' : number_format($v, 0, ',', '.');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Isian Penghasilan Bulanan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Periode <strong><?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?></strong> —
                isi nominal per pegawai per tipe; sel kosong dilewati (baris lama tidak dihapus).
            </p>
        </div>
        <form method="get" action="<?= site_url('panel/bendahara/penghasilan') ?>" class="flex gap-1" style="align-items: end;">
            <div>
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Tahun</label>
                <input class="form-control" style="width:100px;" name="year" type="number" min="2000" max="2100" value="<?= esc((string) $year, 'attr') ?>">
            </div>
            <div>
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Bulan</label>
                <select class="form-control" style="width:130px;" name="month">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= esc($monthNames[$m]) ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <button class="btn btn-outline" type="submit">Tampilkan</button>
        </form>
    </div>
</section>

<?php if (($types ?? []) === []): ?>
    <section class="card">
        <p style="margin:0;color:var(--text-muted);">Belum ada tipe penghasilan aktif. <a href="<?= site_url('panel/bendahara/tipe-penghasilan') ?>">Buat tipe penghasilan</a> dulu (mis. Gaji, Uang Makan, Tunjangan Kinerja).</p>
    </section>
<?php else: ?>

<section class="table-wrap" style="margin-bottom: 1.25rem;">
    <form method="post" action="<?= site_url('panel/bendahara/penghasilan/simpan') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="period_year" value="<?= esc((string) $year) ?>">
        <input type="hidden" name="period_month" value="<?= esc((string) $month) ?>">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Pegawai</th>
                    <?php foreach ($types as $t): ?>
                        <th><?= esc((string) $t['name']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (($employees ?? []) === []): ?>
                <tr><td colspan="<?= 1 + count($types) ?>" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada pegawai aktif.</td></tr>
            <?php else: ?>
                <?php foreach ($employees as $e): ?>
                    <?php $eid = (int) $e['id']; $name = trim(implode(' ', array_filter([(string) ($e['front_title'] ?? ''), (string) $e['full_name'], (string) ($e['back_title'] ?? '')]))); ?>
                    <tr>
                        <td><strong><?= esc($name) ?></strong><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $e['nip']) ?></div></td>
                        <?php foreach ($types as $t): ?>
                            <?php $tid = (int) $t['id']; $val = $existing[$eid][$tid] ?? null; ?>
                            <td>
                                <input class="form-control" style="width:140px;" name="incomes[<?= $eid ?>][<?= $tid ?>]"
                                       value="<?= $val === null ? '' : esc(rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.'), 'attr') ?>"
                                       inputmode="decimal" placeholder="0">
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        <?php if (! empty($employees)): ?>
            <div class="flex gap-1 wrap" style="margin-top: 0.9rem;">
                <button class="btn btn-primary" type="submit">Simpan Penghasilan <?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?></button>
            </div>
        <?php endif; ?>
    </form>
</section>

<?php if (! empty($employees)): ?>
<section class="card">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Salin Bulan Sebelumnya</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Menyalin seluruh isian bulan sebelumnya ke periode di atas (menimpa baris yang sama). Berguna untuk gaji/tunjangan tetap.
    </p>
    <form method="post" action="<?= site_url('panel/bendahara/penghasilan/salin') ?>" onsubmit="return confirm('Salin isian bulan sebelumnya ke <?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?>?');">
        <?= csrf_field() ?>
        <input type="hidden" name="period_year" value="<?= esc((string) $year) ?>">
        <input type="hidden" name="period_month" value="<?= esc((string) $month) ?>">
        <button class="btn btn-outline" type="submit">Salin dari bulan sebelumnya</button>
    </form>
</section>
<?php endif; ?>

<?php endif; ?>

<?= $this->endSection() ?>