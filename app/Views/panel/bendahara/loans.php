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
$monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Cicilan &amp; Pinjaman Pegawai</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Kredit koperasi/bank/lainnya dengan jadwal angsuran custom; nomor pinjaman terkunci setelah dibuat.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bendahara/cicilan/buat') ?>">+ Catat Pinjaman</a>
    </div>
    <form method="get" action="<?= site_url('panel/bendahara/cicilan') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Cari</label>
            <input class="form-control" name="q" value="<?= esc((string) $q, 'attr') ?>" placeholder="Nomor / kreditur / nama / NIP">
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Status</label>
            <select class="form-control" name="status">
                <option value="">Semua</option>
                <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="lunas" <?= $status === 'lunas' ? 'selected' : '' ?>>Lunas</option>
            </select>
        </div>
        <button class="btn btn-outline" type="submit">Filter</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Nomor &amp; Kreditur</th><th>Pegawai</th><th>Pokok</th><th>Progres Angsuran</th><th>Mulai</th><th>Status</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($loans ?? []) === []): ?>
            <tr><td colspan="7" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada pinjaman<?= $q !== '' || $status !== '' ? ' yang cocok filter' : '' ?>.</td></tr>
        <?php else: ?>
            <?php foreach ($loans as $l): ?>
                <?php
                $lid = (int) $l['id'];
                $empName = trim(implode(' ', array_filter([(string) ($l['front_title'] ?? ''), (string) ($l['full_name'] ?? ''), (string) ($l['back_title'] ?? '')])));
                $prog = $progress[$lid] ?? ['paid' => 0, 'paid_amount' => 0.0];
                $paidCnt = (int) $prog['paid'];
                $totalCount = (int) $l['installment_count'];
                $remaining = (float) $l['principal'] - (float) $prog['paid_amount'];
                ?>
                <tr>
                    <td>
                        <strong><?= esc((string) $l['loan_number']) ?></strong>
                        <div style="font-size:0.8rem;color:var(--text-muted);"><?= esc(\App\Models\BendaharaLoanModel::CREDITOR_LABELS[$l['creditor_type']] ?? '') ?> · <?= esc((string) $l['creditor_name']) ?></div>
                    </td>
                    <td><?= esc($empName) ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $l['nip']) ?></div></td>
                    <td>Rp <?= esc($fmt((float) $l['principal'])) ?><div style="font-size:0.8rem;color:var(--text-muted);"><?= esc((string) $totalCount) ?>×</td>
                    <td>
                        <strong><?= esc((string) $paidCnt) ?> / <?= esc((string) $totalCount) ?></strong> angsuran terbayar
                        <div style="font-size:0.8rem;color:var(--text-muted);">sisa Rp <?= esc($fmt($remaining > 0 ? $remaining : 0.0)) ?></div>
                    </td>
                    <td><?= esc($monthNames[(int) $l['start_month']] ?? '') ?> <?= esc((string) $l['start_year']) ?></td>
                    <td>
                        <?php if ((string) $l['status'] === 'aktif'): ?>
                            <span class="badge badge-warning">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-success">Lunas</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/cicilan/' . $lid) ?>">Detail</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>