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
            <?php foreach ((array) $errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Surat Tugas <?= esc((string) ($order['st_number'] ?? '') ?: '(belum bernomor)') ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc((string) ($order['origin_text'] ?? '-')) ?> → <?= esc((string) ($order['destination_text'] ?? '-')) ?>
                &bull; <?= esc((string) ($order['departure_date'] ?? '')) ?> s.d. <?= esc((string) ($order['return_date'] ?? '')) ?>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/word') ?>">Unduh ST Word</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/sppd-semua/word') ?>">Unduh Semua SPPD</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/edit') ?>">Edit</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/templates') ?>">Template Cetak</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd') ?>">&larr; Daftar</a>
        </div>
    </div>

    <dl style="display:grid; grid-template-columns: 180px 1fr; gap: .4rem .8rem; margin: 0; font-size: .92rem;">
        <dt style="color: var(--text-muted);">Nomor ST</dt><dd style="margin:0;"><code><?= esc((string) ($order['st_number'] ?? '') ?: 'Belum diisi (terkunci sesudah diisi)') ?></code> &bull; <?= esc((string) ($order['st_date'] ?? '') ?: '-') ?></dd>
        <dt style="color: var(--text-muted);">Maksud Tugas</dt><dd style="margin:0;"><?= nl2br(esc((string) ($order['purpose'] ?? ''))) ?></dd>
        <?php if (! empty($order['legal_basis'])): ?>
            <dt style="color: var(--text-muted);">Dasar</dt><dd style="margin:0;"><?= nl2br(esc((string) $order['legal_basis'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($order['event_date']) || ! empty($order['event_time']) || ! empty($order['event_place']) || ! empty($order['event_name'])): ?>
            <dt style="color: var(--text-muted);">Acara</dt><dd style="margin:0;"><?= esc(implode(' — ', array_filter([(string) ($order['event_name'] ?? ''), (string) ($order['event_date'] ?? ''), (string) ($order['event_time'] ?? ''), (string) ($order['event_place'] ?? '')]))) ?></dd>
        <?php endif; ?>
        <dt style="color: var(--text-muted);">Alat Angkut</dt><dd style="margin:0;"><?= esc((string) ($order['transport_text'] ?? '') ?: '-') ?></dd>
        <?php if (! empty($order['vehicle_detail_snapshot'])): ?>
            <dt style="color: var(--text-muted);">Kendaraan Dinas</dt><dd style="margin:0;"><?= esc((string) $order['vehicle_detail_snapshot']) ?></dd>
        <?php endif; ?>
        <dt style="color: var(--text-muted);">Penandatangan ST</dt>
        <dd style="margin:0;">
            <?php if (! empty($order['st_signature_name'])): ?>
                <?= esc((string) $order['st_signature_name']) ?><?php if (! empty($order['st_signature_position'])): ?> — <?= esc((string) $order['st_signature_position']) ?><?php endif; ?><?php if (! empty($order['st_signature_nip'])): ?> <span style="color: var(--text-muted);">(NIP <?= esc((string) $order['st_signature_nip']) ?>)</span><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
        </dd>
        <?php if (! empty($order['budget_text'])): ?>
            <dt style="color: var(--text-muted);">Pembiayaan</dt><dd style="margin:0;"><?= esc((string) $order['budget_text']) ?></dd>
        <?php endif; ?>
        <?php if (! empty($order['carbon_copy'])): ?>
            <dt style="color: var(--text-muted);">Tembusan</dt><dd style="margin:0;"><?= nl2br(esc((string) $order['carbon_copy'])) ?></dd>
        <?php endif; ?>
        <?php if (! empty($order['notes'])): ?>
            <dt style="color: var(--text-muted);">Catatan</dt><dd style="margin:0;"><?= nl2br(esc((string) $order['notes'])) ?></dd>
        <?php endif; ?>
    </dl>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Peserta &amp; SPPD</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Tanpa approval. Nomor SPPD diinput petugas dan terkunci sesudah disimpan. Komponen biaya diisi manual; aplikasi tidak menghitung hak.
    </p>

    <?php if ($participants === []): ?>
        <p style="margin: 0; color: var(--text-muted);">Belum ada peserta.</p>
    <?php else: ?>
        <?php foreach ($participants as $idx => $p): ?>
            <?php $sppd = $sppds[(int) $p['id']] ?? null; ?>
            <div id="sppd-<?= (int) $p['id'] ?>" style="border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem; margin-bottom: 1rem;">
                <div class="flex-between wrap gap-2">
                    <div>
                        <strong><?= (int) ($idx + 1) ?>. <?= esc((string) ($p['employee_full_name'] ?? '')) ?></strong>
                        <?php if (! empty($p['employee_nip'])): ?> <span style="color: var(--text-muted);">(NIP <?= esc((string) $p['employee_nip']) ?>)</span><?php endif; ?>
                        <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.2rem;">
                            <?= esc((string) ($p['employee_position_name'] ?? '-')) ?><?php if (! empty($p['employee_work_unit_name'])): ?> &bull; <?= esc((string) $p['employee_work_unit_name']) ?><?php endif; ?><?php if (! empty($p['employee_rank_grade'])): ?> &bull; <?= esc((string) $p['employee_rank_grade']) ?><?php endif; ?>
                        </div>
                        <?php if ($sppd): ?>
                            <div style="font-size: 0.85rem; margin-top: 0.2rem;">
                                SPPD <strong><?= esc((string) ($sppd['sppd_number'] ?? '') ?: '(belum bernomor)') ?></strong> &bull; <?= esc((string) ($sppd['sppd_date'] ?? '') ?: '-') ?>
                                &bull; Total biaya: <strong>Rp <?= number_format((float) ($sppd['cost_total'] ?? 0), 0, ',', '.') ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($sppd): ?>
                        <div class="flex gap-1">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/sppd/' . (int) $sppd['id'] . '/word') ?>">Unduh SPPD Word</a>
                            <form action="<?= site_url('panel/surat-tugas-sppd/' . (int) $order['id'] . '/sppd/' . (int) $sppd['id'] . '/hapus') ?>" method="post" style="display:inline;" onsubmit="return confirm('Hapus SPPD peserta ini?');">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus SPPD</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="post" action="<?= site_url($sppd ? 'panel/surat-tugas-sppd/' . (int) $order['id'] . '/sppd/' . (int) $sppd['id'] . '/update' : 'panel/surat-tugas-sppd/' . (int) $order['id'] . '/sppd/' . (int) $p['id'] . '/simpan') ?>" style="margin-top: 1rem;">
                    <?= csrf_field() ?>
                    <?php $lockedSppd = $sppd && trim((string) ($sppd['sppd_number'] ?? '')) !== ''; ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                        <div class="form-group">
                            <label class="form-label">Nomor SPPD</label>
                            <input class="form-control" name="sppd_number" type="text" maxlength="100" value="<?= esc((string) (old('sppd_number') ?? ($sppd['sppd_number'] ?? '')), 'attr') ?>" placeholder="Manual, terkunci sesudah disimpan" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="sppd_number" value="<?= esc((string) $sppd['sppd_number'], 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Tanggal SPPD</label>
                            <input class="form-control" name="sppd_date" type="date" value="<?= esc((string) (old('sppd_date') ?? ($sppd['sppd_date'] ?? date('Y-m-d'))), 'attr') ?>" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="sppd_date" value="<?= esc((string) ($sppd['sppd_date'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Penandatangan SPPD</label>
                            <select class="form-control" name="sppd_signature_employee_id" <?= $lockedSppd ? 'disabled' : '' ?>>
                                <option value="">— Pilih penandatangan —</option>
                                <?php foreach ($employees ?? [] as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= (string) ($sppd['sppd_signature_employee_id'] ?? '') === (string) $emp['id'] ? 'selected' : '' ?>>
                                        <?= esc(trim((string) ($emp['full_name'] ?? ''))) ?><?php if (! empty($emp['position_name'])): ?> — <?= esc((string) $emp['position_name']) ?><?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($lockedSppd): ?><input type="hidden" name="sppd_signature_employee_id" value="<?= esc((string) ($sppd['sppd_signature_employee_id'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Tingkat Biaya Perjalanan Dinas</label>
                            <input class="form-control" name="allowance_level" type="text" maxlength="100" value="<?= esc((string) (old('allowance_level') ?? ($sppd['allowance_level'] ?? '')), 'attr') ?>" placeholder="Misal: Golongan I / sesuai SBU" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="allowance_level" value="<?= esc((string) ($sppd['allowance_level'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-top: 0.5rem;">
                        <div class="form-group">
                            <label class="form-label">Uang Harian (Rp)</label>
                            <input class="form-control" name="cost_daily" type="number" min="0" step="1" value="<?= esc((string) (old('cost_daily') ?? ($sppd['cost_daily'] ?? '')), 'attr') ?>" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="cost_daily" value="<?= esc((string) ($sppd['cost_daily'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Penginapan (Rp)</label>
                            <input class="form-control" name="cost_lodging" type="number" min="0" step="1" value="<?= esc((string) (old('cost_lodging') ?? ($sppd['cost_lodging'] ?? '')), 'attr') ?>" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="cost_lodging" value="<?= esc((string) ($sppd['cost_lodging'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Transportasi (Rp)</label>
                            <input class="form-control" name="cost_transport" type="number" min="0" step="1" value="<?= esc((string) (old('cost_transport') ?? ($sppd['cost_transport'] ?? '')), 'attr') ?>" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="cost_transport" value="<?= esc((string) ($sppd['cost_transport'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Lain-lain (Rp)</label>
                            <input class="form-control" name="cost_other" type="number" min="0" step="1" value="<?= esc((string) (old('cost_other') ?? ($sppd['cost_other'] ?? '')), 'attr') ?>" <?= $lockedSppd ? 'disabled' : '' ?>>
                            <?php if ($lockedSppd): ?><input type="hidden" name="cost_other" value="<?= esc((string) ($sppd['cost_other'] ?? ''), 'attr') ?>"><?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pengikut yang Diperkenankan Membawa</label>
                        <textarea class="form-control" name="companion_text" rows="2" maxlength="5000" placeholder="Opsional" <?= $lockedSppd ? 'disabled' : '' ?>><?= esc((string) (old('companion_text') ?? ($sppd['companion_text'] ?? ''))) ?></textarea>
                        <?php if ($lockedSppd): ?><input type="hidden" name="companion_text" value="<?= esc((string) ($sppd['companion_text'] ?? ''), 'attr') ?>"><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Keterangan Biaya</label>
                        <textarea class="form-control" name="cost_notes" rows="2" maxlength="5000" <?= $lockedSppd ? 'disabled' : '' ?>><?= esc((string) (old('cost_notes') ?? ($sppd['cost_notes'] ?? ''))) ?></textarea>
                        <?php if ($lockedSppd): ?><input type="hidden" name="cost_notes" value="<?= esc((string) ($sppd['cost_notes'] ?? ''), 'attr') ?>"><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Catatan SPPD</label>
                        <textarea class="form-control" name="notes" rows="2" maxlength="5000" <?= $lockedSppd ? 'disabled' : '' ?>><?= esc((string) (old('notes') ?? ($sppd['notes'] ?? ''))) ?></textarea>
                        <?php if ($lockedSppd): ?><input type="hidden" name="notes" value="<?= esc((string) ($sppd['notes'] ?? ''), 'attr') ?>"><?php endif; ?>
                    </div>

                    <?php if (! $lockedSppd): ?>
                        <button class="btn btn-primary btn-sm" type="submit"><?= $sppd ? 'Perbarui SPPD' : 'Buat SPPD' ?></button>
                    <?php else: ?>
                        <span style="font-size: 0.86rem; color: var(--text-muted);">Nomor SPPD terkunci — tidak dapat diubah dari form ini.</span>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
