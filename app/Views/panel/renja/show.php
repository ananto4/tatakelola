<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Matriks Renja / RKA Tahun <?= (int) $matrix['fiscal_year'] ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?php if ($matrix['number_text'] !== null && $matrix['number_text'] !== ''): ?>
                    Nomor: <strong><?= esc((string) $matrix['number_text']) ?></strong>
                    <?php if (! empty($matrix['issued_date'])): ?> &bull; <?= esc(date('d/m/Y', strtotime((string) $matrix['issued_date'])) ?: '-') ?><?php endif; ?>
                <?php else: ?>
                    Nomor penetapan belum diisi.
                <?php endif; ?>
                &bull; Unit: <?= $matrix['unit_kerja'] !== null && $matrix['unit_kerja'] !== '' ? esc((string) $matrix['unit_kerja']) : '—' ?>
                &bull; PJ: <?= $matrix['assigned_name'] !== null ? esc((string) $matrix['assigned_name']) : '—' ?>
            </p>
        </div>
        <div class="flex gap-1" style="flex-wrap: wrap;">
            <span class="badge badge-<?= $matrix['status'] === \App\Models\RenjaMatrixModel::STATUS_APPROVED ? 'success' : 'warning' ?>" style="align-self: center;">
                <?= esc($statusLabels[(string) $matrix['status']] ?? (string) $matrix['status']) ?>
            </span>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/ekspor/excel') ?>">Ekspor Excel</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/cetak/word') ?>">Cetak Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/edit') ?>">Edit</a>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1.02rem;">Ringkasan Anggaran</h3>
    <div class="grid grid-4" style="gap: 0.75rem; text-align: center;">
        <div style="padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Jumlah Kegiatan</div>
            <div style="font-size: 1.3rem; font-weight: 700;"><?= (int) $totals['count'] ?></div>
        </div>
        <div style="padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Total Pagu Indikatif</div>
            <div style="font-size: 1.1rem; font-weight: 700;"><?= \App\Libraries\TravelDocumentDocx::formatMoney($totals['estimated']) ?></div>
        </div>
        <div style="padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Total Realisasi</div>
            <div style="font-size: 1.1rem; font-weight: 700;"><?= \App\Libraries\TravelDocumentDocx::formatMoney($totals['realized']) ?></div>
        </div>
        <div style="padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Capaian</div>
            <div style="font-size: 1.3rem; font-weight: 700;"><?= number_format((float) $totals['percent'], 1, ',', '.') ?>%</div>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 0.75rem;">
        <h3 style="margin: 0; font-size: 1.02rem;">Daftar Kegiatan</h3>
    </div>

    <?php if ($activities === []): ?>
        <p style="color: var(--text-muted); margin: 0 0 1rem;">Belum ada kegiatan. Tambahkan melalui form di bawah.</p>
    <?php else: ?>
        <div class="table-wrap" style="margin-bottom: 1rem;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kegiatan</th>
                        <th>Indikator</th>
                        <th>Target</th>
                        <th>Satuan</th>
                        <th>Volume</th>
                        <th>Pagu Indikatif</th>
                        <th>Realisasi</th>
                        <th>Sumber Dana</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activities as $i => $act): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= esc((string) $act['name']) ?></strong></td>
                            <td><?= $act['indicator'] !== null ? esc((string) $act['indicator']) : '—' ?></td>
                            <td><?= $act['target'] !== null ? esc((string) $act['target']) : '—' ?></td>
                            <td><?= $act['unit_name'] !== null ? esc((string) $act['unit_name']) : '—' ?></td>
                            <td><?= $act['volume'] !== null ? rtrim(rtrim(number_format((float) $act['volume'], 2, '.', ''), '0'), '.') : '—' ?></td>
                            <td><?= \App\Libraries\TravelDocumentDocx::formatMoney($act['budget_estimated'] ?? null) ?></td>
                            <td><?= \App\Libraries\TravelDocumentDocx::formatMoney($act['budget_realized'] ?? null) ?></td>
                            <td><?= $act['funding_source'] !== null ? esc((string) $act['funding_source']) : '—' ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <form method="post" action="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/kegiatan/' . (int) $act['id'] . '/hapus') ?>"
                                      onsubmit="return confirm('Hapus kegiatan \"<?= esc((string) $act['name'], 'js') ?>\"?');" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <details <?= $activities === [] ? 'open' : '' ?>>
        <summary style="cursor: pointer; font-weight: 600; color: var(--primary);">+ Tambah Kegiatan Baru</summary>
        <form method="post" action="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/kegiatan/simpan') ?>" style="margin-top: 0.75rem;">
            <?= csrf_field() ?>
            <div class="grid grid-2" style="gap: 0.75rem;">
                <div style="grid-column: 1 / -1;">
                    <label class="form-label" for="a-name">Nama Kegiatan <span style="color: var(--danger);">*</span></label>
                    <input class="form-control" id="a-name" type="text" name="name" required maxlength="255">
                </div>
                <div>
                    <label class="form-label" for="a-ind">Indikator Kinerja</label>
                    <input class="form-control" id="a-ind" type="text" name="indicator" maxlength="255" placeholder="mis. Jumlah dokumen hasil">
                </div>
                <div>
                    <label class="form-label" for="a-tgt">Target / Output</label>
                    <input class="form-control" id="a-tgt" type="text" name="target" maxlength="255" placeholder="mis. 12 laporan per tahun">
                </div>
                <div>
                    <label class="form-label" for="a-sat">Satuan</label>
                    <input class="form-control" id="a-sat" type="text" name="unit_name" maxlength="50" placeholder="dok / keg / orang">
                </div>
                <div>
                    <label class="form-label" for="a-vol">Volume</label>
                    <input class="form-control" id="a-vol" type="number" step="0.01" min="0" name="volume">
                </div>
                <div>
                    <label class="form-label" for="a-pagu">Pagu Indikatif (Rp)</label>
                    <input class="form-control" id="a-pagu" type="number" step="0.01" min="0" name="budget_estimated" placeholder="0">
                </div>
                <div>
                    <label class="form-label" for="a-real">Realisasi (Rp)</label>
                    <input class="form-control" id="a-real" type="number" step="0.01" min="0" name="budget_realized" placeholder="0">
                </div>
                <div style="grid-column: 1 / -1;">
                    <label class="form-label" for="a-src">Sumber Dana</label>
                    <input class="form-control" id="a-src" type="text" name="funding_source" maxlength="100" placeholder="APBD / APBN / DAK">
                </div>
            </div>
            <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.75rem;">Tambah Kegiatan</button>
        </form>
    </details>
</section>

<section class="card">
    <h3 style="margin: 0 0 0.75rem; font-size: 1.02rem;">Status &amp; Tindakan</h3>
    <div class="flex gap-1 wrap">
        <?php if ($matrix['status'] === \App\Models\RenjaMatrixModel::STATUS_DRAFT): ?>
            <form method="post" action="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/status') ?>" style="display: inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="approved">
                <button class="btn btn-primary btn-sm" type="submit">Tandai Disetujui</button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/status') ?>" style="display: inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="draft">
                <button class="btn btn-outline btn-sm" type="submit">Kembalikan ke Draf</button>
            </form>
        <?php endif; ?>

        <form method="post" action="<?= site_url('panel/renja/' . (int) $matrix['id'] . '/hapus') ?>"
              onsubmit="return confirm('Hapus matriks Renja tahun <?= (int) $matrix['fiscal_year'] ?> beserta semua kegiatannya? Tindakan ini permanen.');" style="display: inline;">
            <?= csrf_field() ?>
            <button class="btn btn-danger btn-sm" type="submit">Hapus Matriks</button>
        </form>
    </div>
    <?php if (! empty($matrix['notes'])): ?>
        <p style="margin: 1rem 0 0; font-size: 0.86rem; color: var(--text-muted);"><strong>Catatan:</strong> <?= nl2br(esc((string) $matrix['notes'])) ?></p>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
