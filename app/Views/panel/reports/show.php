<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $rid = (int) $register['id']; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 0.75rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $register['title']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= ($register['category'] ?? null) ? esc((string) $register['category']) . ' · ' : '' ?>
                Periodisitas <?= esc((string) ($periodicityLabels[$register['periodicity']] ?? $register['periodicity'])) ?>
            </p>
        </div>
        <div class="flex gap-1" style="white-space: nowrap;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/laporan/' . $rid . '/edit') ?>">Edit</a>
            <form action="<?= site_url('panel/laporan/' . $rid . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus register laporan beserta seluruh berkasnya?');">
                <?= csrf_field() ?>
                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
            </form>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/laporan') ?>">Kembali</a>
        </div>
    </div>

    <?php if ($isLate): ?>
        <div class="alert alert-danger" role="alert" style="margin-bottom: 0.75rem;">
            <strong>Jatuh tempo terlewat:</strong> tenggat periode ini adalah
            <?= esc(date('d M Y', strtotime((string) $register['due_date']))) ?> dan laporan belum diserahkan.
        </div>
    <?php endif; ?>

    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.9rem; font-size: 0.88rem;">
        <div>
            <div style="color: var(--text-muted); font-size: 0.78rem;">TENGGAAT PERIODE BERIKUTNYA</div>
            <div><strong><?= $register['due_date'] ? esc(date('d M Y', strtotime((string) $register['due_date']))) : '—' ?></strong></div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.78rem;">PENANGGUNG JAWAB</div>
            <div><?= esc((string) ($register['assigned_name'] ?? '—')) ?></div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.78rem;">TERAKHIR DISERAHKAN</div>
            <div><?= $register['last_delivered_at'] ? esc(date('d M Y H:i', strtotime((string) $register['last_delivered_at']))) : '—' ?></div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.78rem;">DIPERBARUI TERAKHIR</div>
            <div><?= $register['updated_at'] ? esc(date('d M Y H:i', strtotime((string) $register['updated_at']))) : '—' ?></div>
        </div>
    </div>

    <?php if (($register['notes'] ?? null) !== null && trim((string) $register['notes']) !== ''): ?>
        <div style="margin-top: 0.9rem;">
            <div style="color: var(--text-muted); font-size: 0.78rem;">CATATAN</div>
            <div style="white-space: pre-wrap; font-size: 0.88rem;"><?= esc((string) $register['notes']) ?></div>
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Perbarui Status Pelacakan</h3>
    <form method="post" action="<?= site_url('panel/laporan/' . $rid . '/status') ?>">
        <?= csrf_field() ?>
        <div class="flex wrap gap-2" style="margin-bottom: 0.6rem;">
            <?php foreach ($statusLabels as $sKey => $sLabel): ?>
                <label class="flex gap-1" style="align-items: center; font-size: 0.88rem; cursor: pointer;">
                    <input type="radio" name="status" value="<?= esc($sKey, 'attr') ?>" <?= (string) $register['status'] === $sKey ? 'checked' : '' ?>>
                    <span class="badge <?= $sKey === 'diserahkan' ? 'badge-success' : ($sKey === 'disusun' ? 'badge-primary' : 'badge-warning') ?>"><?= esc($sLabel) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php if ($canAdvance): ?>
            <label class="flex gap-1" style="align-items: center; font-size: 0.85rem; margin-bottom: 0.75rem; cursor: pointer;">
                <input type="checkbox" name="advance_period" value="1">
                Setelah diserahkan, majukan tenggat ke periode berikutnya (status kembali Belum Disusun — siklus baru).
            </label>
        <?php else: ?>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                Periodisitas insidental tidak memiliki periode berulang — tenggat tidak dimajukan otomatis.
            </div>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm" type="submit">Perbarui Status</button>
    </form>
</section>

<section class="card" id="berkas">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Berkas Pendukung</h3>

    <?php if ($files === []): ?>
        <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 1rem;">
            Belum ada berkas — unggah draf laporan atau bukti serah terima di bawah.
        </p>
    <?php else: ?>
        <div class="table-wrap" style="margin-bottom: 1rem;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Label</th>
                        <th>Ukuran</th>
                        <th>Diunggah Oleh</th>
                        <th>Tanggal</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $fmtSize = static function (int $bytes): string {
                        return $bytes >= 1048576
                            ? number_format($bytes / 1048576, 1) . ' MB'
                            : number_format($bytes / 1024, 0) . ' KB';
                    }; ?>
                    <?php foreach ($files as $f): ?>
                        <tr>
                            <td style="font-size: 0.88rem;"><?= esc((string) $f['label']) ?></td>
                            <td style="font-size: 0.84rem;"><?= esc($fmtSize((int) $f['file_size_bytes'])) ?></td>
                            <td style="font-size: 0.84rem;"><?= esc((string) ($f['uploaded_by_name'] ?? '—')) ?></td>
                            <td style="font-size: 0.84rem; white-space: nowrap;"><?= $f['created_at'] ? esc(date('d M Y H:i', strtotime((string) $f['created_at']))) : '—' ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/laporan/' . $rid . '/berkas/' . (int) $f['id'] . '/unduh') ?>">Unduh</a>
                                <form action="<?= site_url('panel/laporan/' . $rid . '/berkas/' . (int) $f['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus berkas ini?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('panel/laporan/' . $rid . '/berkas/simpan') ?>" enctype="multipart/form-data" class="flex wrap gap-2" style="align-items: end;">
        <?= csrf_field() ?>
        <div style="flex: 1 1 260px;">
            <label class="form-label" for="berkas">Berkas (PDF/Word/Excel/gambar/teks, maks 10 MB)</label>
            <input class="form-control" id="berkas" name="berkas" type="file" required
                   accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.txt,application/pdf">
        </div>
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="label">Label (opsional)</label>
            <input class="form-control" id="label" name="label" type="text" maxlength="150" placeholder="Contoh: Draf laporan periode ini">
        </div>
        <button class="btn btn-primary" type="submit">+ Unggah Berkas</button>
    </form>
</section>

<?= $this->endSection() ?>
