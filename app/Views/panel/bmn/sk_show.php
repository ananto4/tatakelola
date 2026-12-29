<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php $errors = session('errors') ?? []; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.1rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">SK Pengguna BMN <?= esc((string) $sk['sk_number']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Tanggal SK <?= esc((string) ($sk['sk_date'] ?? '-')) ?> &bull; <?= count($assignments) ?> aset dalam SK ini.
                Nomor SK terkunci; BAST penyerahan dan pengembalian dicatat per aset.
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/sk') ?>">Daftar SK</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/bmn/sk/' . (int) $sk['id'] . '/word') ?>">Unduh SK Word</a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.75rem 1.5rem; font-size: 0.9rem;">
        <div><span style="color: var(--text-muted);">Nama Pengguna:</span><br><strong><?= esc((string) $sk['user_full_name']) ?></strong></div>
        <div><span style="color: var(--text-muted);">NIP:</span><br><?= esc((string) ($sk['user_nip'] ?? '') ?: '-') ?></div>
        <div><span style="color: var(--text-muted);">Jabatan:</span><br><?= esc((string) ($sk['user_position_name'] ?? '') ?: '-') ?></div>
        <div><span style="color: var(--text-muted);">Unit Kerja:</span><br><?= esc((string) ($sk['user_work_unit_name'] ?? '') ?: '-') ?></div>
        <div>
            <span style="color: var(--text-muted);">Penandatangan SK:</span><br>
            <?= esc((string) ($sk['sk_signatory_name'] ?? '') ?: '-') ?>
            <?php if (! empty($sk['sk_signatory_position_name'])): ?>
                <span style="color: var(--text-muted);">— <?= esc((string) $sk['sk_signatory_position_name']) ?></span>
            <?php endif; ?>
            <?php if (! empty($sk['sk_signatory_nip'])): ?>
                <br><span style="font-size: 0.82rem; color: var(--text-muted);">NIP <?= esc((string) $sk['sk_signatory_nip']) ?></span>
            <?php endif; ?>
        </div>
        <?php if (! empty($sk['notes'])): ?>
            <div><span style="color: var(--text-muted);">Catatan:</span><br><?= nl2br(esc((string) $sk['notes'])) ?></div>
        <?php endif; ?>
    </div>
</section>

<section class="card" id="aset" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Daftar Aset &amp; BAST</h3>

    <?php if ($assignments === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada aset pada SK ini.</p>
    <?php else: ?>
        <?php foreach ($assignments as $asg): ?>
            <div style="border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem; margin-bottom: 1rem;">
                <div class="flex-between wrap gap-2">
                    <div>
                        <strong><?= esc((string) ($asg['asset_code_snapshot'] ?? '')) ?></strong> — <?= esc((string) ($asg['asset_name_snapshot'] ?? '')) ?>
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.2rem;">
                            <?php if (! empty($asg['asset_detail_snapshot'])): ?>Detail: <?= esc((string) $asg['asset_detail_snapshot']) ?> &bull; <?php endif; ?>
                            Ruangan: <?= esc((string) ($asg['room_name_snapshot'] ?? '') ?: '-') ?>
                            &bull; Status: <strong><?= ($asg['status'] ?? '') === 'returned' ? 'Sudah Dikembalikan' : 'Aktif' ?></strong>
                        </div>
                    </div>
                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/' . (int) $asg['asset_id']) ?>">Lihat Aset</a>
                </div>

                <?php if (($asg['asset_category'] ?? '') !== 'other'): ?>
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; margin-top: 1rem;">
                        <div>
                            <h4 style="margin: 0 0 0.5rem; font-size: 0.93rem;">BAST Penyerahan</h4>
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
                            <h4 style="margin: 0 0 0.5rem; font-size: 0.93rem;">BAST Pengembalian</h4>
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
                <?php else: ?>
                    <p style="margin: 0.75rem 0 0; font-size: 0.85rem; color: var(--text-muted);">BAST hanya untuk kategori laptop dan kendaraan.</p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
