<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$fmt = static fn (?float $v): string => $v === null ? '-' : (abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.'));
$monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Rekap Potongan Bulanan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Periode <strong><?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?></strong> —
                net = total penghasilan − angsuran jatuh tempo (yang ditangguhkan tidak ikut, sudah digeser ke bulan lain).
            </p>
        </div>
        <form method="get" action="<?= site_url('panel/bendahara/rekap') ?>" class="flex gap-1" style="align-items: end;">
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

<section class="table-wrap" style="margin-bottom: 1.25rem;">
    <table class="data-table">
        <thead><tr><th>Pegawai</th><th style="text-align:right;">Penghasilan</th><th style="text-align:right;">Angsuran Jatuh Tempo</th><th style="text-align:right;">Net (Take Home)</th></tr></thead>
        <tbody>
        <?php if (($rows ?? []) === []): ?>
            <tr><td colspan="4" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Tidak ada penghasilan/angsuran pada periode ini.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
                <?php
                $e = $r['employee'];
                $name = trim(implode(' ', array_filter([(string) ($e['front_title'] ?? ''), (string) $e['full_name'], (string) ($e['back_title'] ?? '')])));
                ?>
                <tr>
                    <td><strong><?= esc($name) ?></strong><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $e['nip']) ?></div></td>
                    <td style="text-align:right;">Rp <?= esc($fmt($r['income'])) ?></td>
                    <td style="text-align:right;">
                        <?php if ((int) $r['due_count'] > 0): ?>
                            Rp <?= esc($fmt($r['due'])) ?>
                            <div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $r['due_count']) ?> angsuran</div>
                        <?php else: ?>
                            <span style="color:var(--text-muted);">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;"><strong>Rp <?= esc($fmt($r['net'])) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td><strong>TOTAL</strong></td>
                <td style="text-align:right;"><strong>Rp <?= esc($fmt($totalIncome)) ?></strong></td>
                <td style="text-align:right;"><strong>Rp <?= esc($fmt($totalDue)) ?></strong></td>
                <td style="text-align:right;"><strong>Rp <?= esc($fmt($totalIncome - $totalDue)) ?></strong></td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?php if (! empty($rows)): ?>
<section class="card">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Tandai Semua Angsuran Jatuh Tempo Terpotong</h2>
    <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
        Menandai seluruh angsuran berstatus <em>jatuh tempo</em> pada periode ini sebagai <em>terpotong</em> (pemotongan bulan <?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?>). Angsuran yang ditangguhkan tidak terpengaruh.
    </p>
    <form method="post" action="<?= site_url('panel/bendahara/rekap/potong-semua') ?>" onsubmit="return confirm('Tandai semua angsuran jatuh tempo <?= esc($monthNames[$month] ?? '') ?> <?= esc((string) $year) ?> sebagai terpotong?');">
        <?= csrf_field() ?>
        <input type="hidden" name="period_year" value="<?= esc((string) $year) ?>">
        <input type="hidden" name="period_month" value="<?= esc((string) $month) ?>">
        <button class="btn btn-primary" type="submit">Tandai Semua Terpotong</button>
    </form>
</section>
<?php endif; ?>

<?= $this->endSection() ?>
