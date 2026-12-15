<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($canManage): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.1rem;">Form Publik (QR)</h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= $publicActive
                    ? 'Form publik <strong>aktif</strong> — tamu dapat mengisi buku tamu dari QR code dalam radius GPS. Tautan: <code>' . esc((string) $publicUrl) . '</code>'
                    : 'Form publik <strong>tidak aktif</strong>. Aktifkan, lalu cetak QR dan tempel di meja resepsionis.' ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <?php if ($publicActive): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/buku-tamu/qr-pdf') ?>" target="_blank" rel="noopener">Cetak QR (PDF)</a>
                <form action="<?= site_url('panel/buku-tamu/nonaktifkan') ?>" method="post" style="display: inline;" onsubmit="return confirm('Nonaktifkan form publik? QR yang sudah tercetak langsung tidak berlaku.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger);">Nonaktifkan</button>
                </form>
            <?php else: ?>
                <form action="<?= site_url('panel/buku-tamu/aktifkan') ?>" method="post" style="display: inline;">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary btn-sm" type="submit">Aktifkan Form Publik</button>
                </form>
            <?php endif; ?>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/buku-tamu/tambah') ?>">+ Catat Manual</a>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Kunjungan Hari Ini</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= $canManage ? ((int) $pendingCount) . ' kunjungan menunggu diproses petugas. ' : '' ?>Baris teratas adalah yang terbaru.
            </p>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/buku-tamu') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q">Cari Nama / Instansi / Pegawai</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Ketik nama tamu atau instansi...">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusLabels as $code => $meta): ?>
                    <option value="<?= esc($code, 'attr') ?>" <?= ($filters['status'] ?? '') === $code ? 'selected' : '' ?>><?= esc($meta['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 160px;">
            <label class="form-label" for="tanggal">Tanggal</label>
            <input class="form-control" id="tanggal" name="tanggal" type="date" value="<?= esc($filters['tanggal'] ?? '', 'attr') ?>">
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/buku-tamu') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Waktu &amp; Tamu</th>
                <th>Instansi / Tujuan</th>
                <th>Pegawai Ditemui</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada kunjungan pada filter ini.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php $meta = $statusLabels[(string) $r['status']] ?? ['label' => (string) $r['status'], 'class' => 'badge-secondary']; ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $r['visitor_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($r['created_at'] ?? '-')) ?> &bull; <?= esc((string) ($r['visitor_type'] ?? '')) ?>
                                <?= (int) ($r['party_count'] ?? 1) > 1 ? ' &bull; ' . (int) $r['party_count'] . ' orang' : '' ?>
                                &bull; <?= ($r['source'] ?? '') === 'publik' ? 'Form QR' : 'Petugas' ?>
                                <?php if (($r['distance_m'] ?? null) !== null): ?> &bull; GPS ±<?= (int) $r['distance_m'] ?> m<?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div><?= esc((string) ($r['organization'] ?? '-')) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($r['purpose_name'] ?? '')) ?><?= (string) ($r['purpose_text'] ?? '') !== '' ? ' — ' . esc((string) $r['purpose_text']) : '' ?>
                            </div>
                        </td>
                        <td>
                            <?php if (! empty($r['employee_name'])): ?>
                                <div style="font-weight: 600;"><?= esc((string) $r['employee_name']) ?></div>
                                <div style="font-size: 0.82rem; color: var(--text-muted);"><?= esc((string) ($r['employee_position_name'] ?? '')) ?></div>
                            <?php else: ?>
                                <span style="color: var(--text-muted);">— tanpa pegawai —</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= esc($meta['class']) ?>"><?= esc($meta['label']) ?></span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if ($canManage): ?>
                                <?php if ((string) $r['status'] === 'menunggu'): ?>
                                    <a class="btn btn-primary btn-sm" href="<?= site_url('panel/buku-tamu/' . (int) $r['id'] . '/proses') ?>">Proses</a>
                                <?php endif; ?>
                                <?php if (! in_array((string) $r['status'], ['selesai', 'batal'], true) && empty($r['checked_in_at'])): ?>
                                    <form action="<?= site_url('panel/buku-tamu/' . (int) $r['id'] . '/masuk') ?>" method="post" style="display: inline;">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline btn-sm" type="submit">Tandai Masuk</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (! in_array((string) $r['status'], ['selesai', 'batal'], true)): ?>
                                    <form action="<?= site_url('panel/buku-tamu/' . (int) $r['id'] . '/keluar') ?>" method="post" style="display: inline;" onsubmit="return confirm('Tandai tamu pulang dan kunjungan selesai?');">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-outline btn-sm" type="submit">Tandai Pulang</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
