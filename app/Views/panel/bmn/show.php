<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $errors = session()->getFlashdata('errors') ?? []; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $asset['name']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <code><?= esc((string) $asset['asset_code']) ?></code> &bull; <?= esc((string) ($asset['category_label'] ?? '')) ?>
                <?php if (! empty($asset['detail_line'])): ?> &bull; <?= esc((string) $asset['detail_line']) ?><?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/templates') ?>">Template Cetak</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/kartu') ?>">Kartu Perawatan</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/kartu/pdf') ?>">Unduh PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/edit') ?>">Edit</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn') ?>">&larr; Daftar</a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
        <div>
            <?php if (! empty($asset['photo_path'])): ?>
                <img src="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/foto') ?>" alt="Foto BMN" style="width: 100%; max-width: 280px; height: auto; border-radius: 8px; border: 1px solid #e5e7eb;">
            <?php else: ?>
                <div style="border: 1px dashed #cbd5e1; border-radius: 8px; padding: 2rem 1rem; text-align: center; color: var(--text-muted); font-size: 0.86rem;">Belum ada foto</div>
            <?php endif; ?>
        </div>
        <dl style="display:grid; grid-template-columns: 150px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
            <dt style="color: var(--text-muted);">Kode BMN</dt><dd style="margin:0;"><code><?= esc((string) $asset['asset_code']) ?></code></dd>
            <dt style="color: var(--text-muted);">Kategori</dt><dd style="margin:0;"><?= esc((string) ($asset['category_label'] ?? '')) ?></dd>
            <dt style="color: var(--text-muted);">Merek / Tipe</dt><dd style="margin:0;"><?= esc(trim((string) ($asset['brand'] ?? '') . ' ' . (string) ($asset['model_type'] ?? '')) ?: '-') ?></dd>
            <dt style="color: var(--text-muted);">Serial / Nopol</dt><dd style="margin:0;"><?= esc((string) ($asset['detail_line'] ?? '') ?: '-') ?></dd>
            <?php if (! empty($asset['engine_number'])): ?><dt style="color: var(--text-muted);">Nomor Mesin</dt><dd style="margin:0;"><?= esc((string) $asset['engine_number']) ?></dd><?php endif; ?>
            <?php if (! empty($asset['chassis_number'])): ?><dt style="color: var(--text-muted);">Nomor Rangka</dt><dd style="margin:0;"><?= esc((string) $asset['chassis_number']) ?></dd><?php endif; ?>
            <dt style="color: var(--text-muted);">Tahun Perolehan</dt><dd style="margin:0;"><?= esc((string) ($asset['year_acquired'] ?? '') ?: '-') ?></dd>
            <dt style="color: var(--text-muted);">Kondisi</dt><dd style="margin:0;"><?= esc((string) ($asset['condition_label'] ?? '')) ?></dd>
            <dt style="color: var(--text-muted);">Ruangan</dt><dd style="margin:0;"><?= esc((string) ($asset['room_name'] ?? '-') ?: '-') ?></dd>
            <dt style="color: var(--text-muted);">PIC Ruangan</dt><dd style="margin:0;"><?= esc((string) ($asset['pic_display_name'] ?? '') ?: '-') ?></dd>
            <dt style="color: var(--text-muted);">Pengguna Aktif</dt>
            <dd style="margin:0;">
                <?php if (! empty($activeAssignment)): ?>
                    <?= esc((string) $activeAssignment['user_full_name']) ?>
                    <span style="color: var(--text-muted); font-size:.85rem;">(SK <?= esc((string) ($activeAssignment['sk_number'] ?? '-')) ?>)</span>
                <?php else: ?>—<?php endif; ?>
            </dd>
        </dl>
    </div>
    <?php if (! empty($asset['notes'])): ?>
        <p style="margin: 1rem 0 0; font-size: .9rem;"><strong>Keterangan:</strong> <?= nl2br(esc((string) $asset['notes'])) ?></p>
    <?php endif; ?>
</section>

<section class="card" id="perawatan" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Riwayat Perawatan</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">Catat setiap perawatan, perbaikan, atau pemeriksaan. Kartu perawatan memakai 10 catatan terakhir.</p>

    <form method="post" action="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/perawatan/simpan') ?>" style="margin-bottom: 1.25rem;">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="m_date">Tanggal *</label>
                <input class="form-control" id="m_date" name="maintained_date" type="date" value="<?= esc((string) (old('maintained_date') ?? date('Y-m-d')), 'attr') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="m_type">Jenis</label>
                <select class="form-control" id="m_type" name="type">
                    <option value="periodic" <?= old('type', 'periodic') === 'periodic' ? 'selected' : '' ?>>Perawatan Berkala</option>
                    <option value="repair" <?= old('type') === 'repair' ? 'selected' : '' ?>>Perbaikan</option>
                    <option value="inspection" <?= old('type') === 'inspection' ? 'selected' : '' ?>>Pemeriksaan</option>
                    <option value="cleaning" <?= old('type') === 'cleaning' ? 'selected' : '' ?>>Pembersihan</option>
                    <option value="other" <?= old('type') === 'other' ? 'selected' : '' ?>>Lainnya</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="m_tech">Pelaksana</label>
                <input class="form-control" id="m_tech" name="technician" type="text" value="<?= esc((string) old('technician', ''), 'attr') ?>" maxlength="150" placeholder="Nama teknisi/petugas">
            </div>
            <div class="form-group">
                <label class="form-label" for="m_cost">Biaya (Rp)</label>
                <input class="form-control" id="m_cost" name="cost" type="number" min="1" step="1" value="<?= esc((string) old('cost', ''), 'attr') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="m_next">Berikutnya</label>
                <input class="form-control" id="m_next" name="next_due_date" type="date" value="<?= esc((string) old('next_due_date', ''), 'attr') ?>">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label" for="m_desc">Keterangan Perawatan *</label>
            <textarea class="form-control" id="m_desc" name="description" rows="2" required><?= esc((string) old('description', '')) ?></textarea>
        </div>
        <div class="form-group">
            <label class="form-label" for="m_notes">Catatan Tambahan</label>
            <textarea class="form-control" id="m_notes" name="notes" rows="2"><?= esc((string) old('notes', '')) ?></textarea>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">+ Tambah Perawatan</button>
    </form>

    <?php if ($maintenances === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada catatan perawatan.</p>
    <?php else: ?>
        <section class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Tanggal</th><th>Jenis</th><th>Keterangan</th><th>Pelaksana</th><th>Biaya</th><th style="text-align:right;">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($maintenances as $m): ?>
                        <tr>
                            <td><?= esc((string) $m['maintained_date']) ?></td>
                            <td>
                                <?php
                                $typeLabels = ['periodic' => 'Perawatan Berkala', 'repair' => 'Perbaikan', 'inspection' => 'Pemeriksaan', 'cleaning' => 'Pembersihan', 'other' => 'Lainnya'];
                                echo esc($typeLabels[(string) ($m['type'] ?? '')] ?? (string) ($m['type'] ?? ''));
                                ?>
                            </td>
                            <td><?= nl2br(esc((string) $m['description'])) ?></td>
                            <td><?= esc((string) ($m['technician'] ?? '') ?: '-') ?></td>
                            <td><?= ! empty($m['cost']) ? 'Rp ' . number_format((float) $m['cost'], 0, ',', '.') : '-' ?></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <form action="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/perawatan/' . (int) $m['id'] . '/hapus') ?>" method="post" style="display:inline;" onsubmit="return confirm('Hapus catatan perawatan ini?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</section>

<section class="card" id="penugasan" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">SK Pengguna &amp; BAST</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Tanpa approval. Nomor SK/BAST diinput petugas dan terkunci sesudah disimpan. BAST hanya untuk laptop dan kendaraan.
        <?php if (empty($activeAssignment)): ?>Saat ini aset belum memiliki pengguna aktif.<?php endif; ?>
    </p>

    <?php if (empty($activeAssignment)): ?>
        <form method="post" action="<?= site_url('panel/bmn/' . (int) $asset['id'] . '/sk/simpan') ?>" style="margin-bottom: 1.5rem;">
            <?= csrf_field() ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="as_user">Pengguna BMN *</label>
                    <select class="form-control" id="as_user" name="user_employee_id" required>
                        <option value="">— Pilih pegawai —</option>
                        <?php foreach ($employees ?? [] as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= (string) old('user_employee_id', '') === (string) $emp['id'] ? 'selected' : '' ?>>
                                <?= esc(trim((string) ($emp['front_title'] ?? '') . ' ' . (string) ($emp['full_name'] ?? ''))) ?><?= ! empty($emp['back_title']) ? ', ' . esc((string) $emp['back_title']) : '' ?><?= ! empty($emp['nip']) ? ' (' . esc((string) $emp['nip']) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="as_sknum">Nomor SK *</label>
                    <input class="form-control" id="as_sknum" name="sk_number" type="text" value="<?= esc((string) old('sk_number', ''), 'attr') ?>" required maxlength="100" placeholder="Terunci sesudah disimpan">
                </div>
                <div class="form-group">
                    <label class="form-label" for="as_skdate">Tanggal SK *</label>
                    <input class="form-control" id="as_skdate" name="sk_date" type="date" value="<?= esc((string) old('sk_date', date('Y-m-d')), 'attr') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="as_sig">Penandatangan SK</label>
                    <select class="form-control" id="as_sig" name="***">
                        <option value="">Tetap: <?= esc((string) ($signatory['name'] ?? 'PPK dari Pengaturan') ?: 'PPK dari Pengaturan') ?><?= ! empty($signatory['position']) ? ' — ' . esc((string) $signatory['position']) : '' ?></option>
                        <?php foreach ($employees ?? [] as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= (string) old('sk_signatory_employee_id', '') === (string) $emp['id'] ? 'selected' : '' ?>>
                                <?= esc(trim((string) ($emp['front_title'] ?? '') . ' ' . (string) ($emp['full_name'] ?? ''))) ?><?= ! empty($emp['back_title']) ? ', ' . esc((string) $emp['back_title']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: var(--text-muted);">Kosong = PPK aktif dari Pengaturan Satker.</p>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="as_notes">Catatan SK</label>
                <textarea class="form-control" id="as_notes" name="notes" rows="2"><?= esc((string) old('notes', '')) ?></textarea>
            </div>
            <button class="btn btn-primary btn-sm" type="submit">Terbitkan SK Pengguna</button>
        </form>
    <?php endif; ?>

    <?php if ($assignments === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada riwayat penugasan.</p>
    <?php else: ?>
        <?php foreach ($assignments as $asg): ?>
            <div style="border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem; margin-bottom: 1rem;">
                <div class="flex-between wrap gap-2">
                    <div>
                        <strong><?= esc((string) $asg['user_full_name']) ?></strong>
                        <?php if (! empty($asg['user_nip'])): ?> <span style="color: var(--text-muted);">(NIP <?= esc((string) $asg['user_nip']) ?>)</span><?php endif; ?>
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.2rem;">
                            SK <?= esc((string) ($asg['sk_number'] ?? '-')) ?> tgl <?= esc((string) ($asg['sk_date'] ?? '-')) ?>
                            &bull; Status: <strong><?= ($asg['status'] ?? '') === 'returned' ? 'Sudah Dikembalikan' : 'Aktif' ?></strong>
                        </div>
                    </div>
                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/penugasan/' . (int) $asg['id'] . '/sk/word') ?>">Unduh SK Word</a>
                </div>

                <?php if (($asset['category'] ?? '') !== 'other'): ?>
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; margin-top: 1rem;">
                        <div>
                            <h3 style="margin: 0 0 0.5rem; font-size: 0.95rem;">BAST Penyerahan</h3>
                            <?php if (! empty($asg['handover_number'])): ?>
                                <p style="margin: 0 0 0.5rem; font-size: 0.9rem;">Nomor <?= esc((string) $asg['handover_number']) ?> &bull; <?= esc((string) ($asg['handover_date'] ?? '')) ?></p>
                                <p style="margin: 0 0 0.75rem; font-size: 0.88rem;"><?= nl2br(esc((string) ($asg['handover_condition'] ?? ''))) ?></p>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/penugasan/' . (int) $asg['id'] . '/bast-serah/word') ?>">Unduh BAST Word</a>
                            <?php elseif (($asg['status'] ?? '') === 'active'): ?>
                                <form method="post" action="<?= site_url('panel/bmn/penugasan/' . (int) $asg['id'] . '/bast-serah/simpan') ?>">
                                    <?= csrf_field() ?>
                                    <div class="form-group">
                                        <label class="form-label">Nomor BAST *</label>
                                        <input class="form-control" name="handover_number" type="text" required maxlength="100">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Tanggal Serah *</label>
                                        <input class="form-control" name="handover_date" type="date" value="<?= esc(date('Y-m-d'), 'attr') ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kondisi / Kelengkapan Saat Serah *</label>
                                        <textarea class="form-control" name="handover_condition" rows="3" required placeholder="Misal: Baik, charger & tas lengkap, layar tidak retak"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Catatan</label>
                                        <textarea class="form-control" name="handover_notes" rows="2"></textarea>
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">Catat Penyerahan</button>
                                </form>
                            <?php else: ?>
                                <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">Tidak dicatat.</p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <h3 style="margin: 0 0 0.5rem; font-size: 0.95rem;">BAST Pengembalian</h3>
                            <?php if (! empty($asg['return_number'])): ?>
                                <p style="margin: 0 0 0.5rem; font-size: 0.9rem;">Nomor <?= esc((string) $asg['return_number']) ?> &bull; <?= esc((string) ($asg['return_date'] ?? '')) ?></p>
                                <p style="margin: 0 0 0.75rem; font-size: 0.88rem;"><?= nl2br(esc((string) ($asg['return_condition'] ?? ''))) ?></p>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/penugasan/' . (int) $asg['id'] . '/bast-kembali/word') ?>">Unduh BAST Word</a>
                            <?php elseif (($asg['status'] ?? '') === 'active'): ?>
                                <form method="post" action="<?= site_url('panel/bmn/penugasan/' . (int) $asg['id'] . '/bast-kembali/simpan') ?>">
                                    <?= csrf_field() ?>
                                    <div class="form-group">
                                        <label class="form-label">Nomor BAST Kembali *</label>
                                        <input class="form-control" name="return_number" type="text" required maxlength="100">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Tanggal Kembali *</label>
                                        <input class="form-control" name="return_date" type="date" value="<?= esc(date('Y-m-d'), 'attr') ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Kondisi / Kelengkapan Saat Kembali *</label>
                                        <textarea class="form-control" name="return_condition" rows="3" required placeholder="Misal: Baik, charger & tas lengkap"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Catatan</label>
                                        <textarea class="form-control" name="return_notes" rows="2"></textarea>
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">Catat Pengembalian</button>
                                </form>
                            <?php else: ?>
                                <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">Sudah dikembalikan.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
