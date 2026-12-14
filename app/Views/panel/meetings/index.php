<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Rapat</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Undangan, absensi per rapat, notulen, dan tindak lanjut dalam satu alur. Tanpa approval — pengelola rapat menerbitkan undangan dan notulen langsung.
            </p>
            <p style="margin: 0.35rem 0 0; font-size: 0.86rem;">
                <span class="badge badge-warning"><?= (int) ($openFollowups ?? 0) ?> tindak lanjut belum selesai</span>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/tindak-lanjut.csv') ?>">Unduh Tindak Lanjut (CSV)</a>
            <?php if (! empty($canManage)): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/rapat/tambah') ?>">+ Tambah Rapat</a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/rapat') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="q">Cari Judul / Nomor Undangan / Tempat</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: evaluasi, rapat koordinasi">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua status</option>
                <?php foreach (($statusLabels ?? []) as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 130px;">
            <label class="form-label" for="tahun">Tahun</label>
            <input class="form-control" id="tahun" name="tahun" type="number" min="2000" max="2100" value="<?= esc($filters['tahun'] ?? '', 'attr') ?>" placeholder="2026">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/rapat') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Rapat</th>
                <th>Nomor Undangan</th>
                <th>Waktu &amp; Tempat</th>
                <th>Peserta</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (($meetings ?? []) === []): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada rapat.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($meetings as $m): ?>
                    <?php $st = (string) ($m['status'] ?? 'draft'); ?>
                    <tr>
                        <td>
                            <div><strong><?= esc((string) ($m['title'] ?? '-')) ?></strong></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.2rem;">
                                Pimpinan: <?= esc(trim((string) ($m['chair_name'] ?? '')) !== '' ? (string) $m['chair_name'] : '-') ?>
                                &bull; Notulen: <?= ! empty($m['minutes_issued']) ? 'sudah terbit' : 'belum terbit' ?>
                            </div>
                        </td>
                        <td>
                            <code><?= esc(trim((string) ($m['invitation_number_text'] ?? '')) !== '' ? (string) $m['invitation_number_text'] : 'Belum bernomor') ?></code>
                            <div style="font-size: 0.82rem; color: var(--text-muted);">
                                <?= ($m['invitation_number_mode'] ?? 'manual') === 'auto' ? 'Otomatis' : 'Manual' ?>
                            </div>
                        </td>
                        <td>
                            <div><?= esc((string) ($m['meeting_date'] ?? '')) ?> &bull; <?= esc(substr((string) ($m['start_time'] ?? ''), 0, 5)) ?> WITA</div>
                            <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) ($m['place_name'] ?? '-')) ?></div>
                        </td>
                        <td>
                            <div><?= (int) ($m['participant_count'] ?? 0) ?> peserta</div>
                            <?php if ((int) ($m['open_followups'] ?? 0) > 0): ?>
                                <div style="font-size: 0.82rem; color: var(--text-muted);"><?= (int) $m['open_followups'] ?> tindak lanjut aktif</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($st === 'completed'): ?>
                                <span class="badge badge-success">Selesai</span>
                            <?php elseif ($st === 'invitation_issued'): ?>
                                <span class="badge badge-primary">Undangan Terbit</span>
                            <?php elseif ($st === 'cancelled'): ?>
                                <span class="badge badge-danger">Dibatalkan</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Draft</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/rapat/' . (int) $m['id']) ?>">Detail</a>
                            <?php if (! empty($canManage) && $st === 'draft'): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/rapat/' . (int) $m['id'] . '/edit') ?>">Edit</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
