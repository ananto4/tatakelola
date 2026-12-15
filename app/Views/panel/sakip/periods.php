<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $monthNames = \App\Libraries\SakipService::MONTH_NAMES; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Periode Pengumpulan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                PIC hanya dapat mengisi/ mengajukan pada periode yang dibuka dan belum melewati deadline.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sakip') ?>">Kembali ke SAKIP</a>
    </div>

    <form method="post" action="<?= site_url('panel/sakip/periode/simpan') ?>" class="flex wrap gap-2" style="margin-top: 1rem; align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 0 1 130px;">
            <label class="form-label" for="period_year" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <input class="form-control" id="period_year" name="period_year" type="number" min="2024" max="2100" required value="<?= esc((string) old('period_year', (string) date('Y')), 'attr') ?>">
        </div>
        <div style="flex: 0 1 180px;">
            <label class="form-label" for="period_month" style="display:block;margin-bottom:.3rem;">Bulan</label>
            <select class="form-control" id="period_month" name="period_month" required>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= (int) old('period_month', (string) date('n')) === $m ? 'selected' : '' ?>><?= esc($monthNames[$m]) ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="opens_on" style="display:block;margin-bottom:.3rem;">Dibuka Tanggal</label>
            <input class="form-control" id="opens_on" name="opens_on" type="date" value="<?= esc((string) old('opens_on', ''), 'attr') ?>">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="deadline" style="display:block;margin-bottom:.3rem;">Deadline</label>
            <input class="form-control" id="deadline" name="deadline" type="date" value="<?= esc((string) old('deadline', ''), 'attr') ?>">
        </div>
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="notes" style="display:block;margin-bottom:.3rem;">Catatan</label>
            <input class="form-control" id="notes" name="notes" value="<?= esc((string) old('notes', ''), 'attr') ?>">
        </div>
        <button class="btn btn-primary" type="submit">+ Buka Periode</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Periode</th><th>Dibuka</th><th>Deadline</th><th>Status</th><th>Catatan</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php if (($periods ?? []) === []): ?>
            <tr><td colspan="6" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada periode pengumpulan.</td></tr>
        <?php else: ?>
            <?php foreach ($periods as $p): ?>
                <tr>
                    <td><strong><?= esc($monthNames[(int) $p['period_month']] ?? '-') ?> <?= esc((string) $p['period_year']) ?></strong></td>
                    <td><?= esc((string) ($p['opens_on'] ?? '-')) ?></td>
                    <td><?= esc((string) ($p['deadline'] ?? '-')) ?></td>
                    <td><span class="badge <?= ($p['status'] ?? '') === 'open' ? 'badge-success' : 'badge-danger' ?>"><?= ($p['status'] ?? '') === 'open' ? 'Dibuka' : 'Ditutup' ?></span></td>
                    <td><?= esc((string) ($p['notes'] ?? '')) ?></td>
                    <td style="text-align:right; white-space:nowrap;">
                        <form method="post" action="<?= site_url('panel/sakip/periode/' . (int) $p['id'] . '/toggle') ?>" style="display:inline;">
                            <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit"><?= ($p['status'] ?? '') === 'open' ? 'Tutup' : 'Buka' ?></button>
                        </form>
                        <form method="post" action="<?= site_url('panel/sakip/periode/' . (int) $p['id'] . '/hapus') ?>" style="display:inline;" onsubmit="return confirm('Hapus periode ini? (Hanya bila belum ada laporan.)');">
                            <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
