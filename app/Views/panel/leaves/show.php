<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert">
        <?= esc((string) session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.2rem;">
                Pengajuan <code><?= esc((string) $request['request_number']) ?></code>
            </h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.88rem; color: var(--text-muted);">
                Status saat ini: <span class="badge badge-primary"><?= ($request['status'] ?? '') === 'pending_hr' ? 'Persetujuan Atasan' : (($request['status'] ?? '') === 'pending_approver' ? 'Persetujuan Pimpinan' : esc((string) $request['status'])) ?></span>
            </p>
            <?php if (($request['status'] ?? '') === 'pending_hr'): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.85rem; color: var(--text-muted);"><?= esc((string) ($request['snapshot_supervisor_name'] ?? '-')) ?></p>
            <?php elseif (($request['status'] ?? '') === 'pending_approver'): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.85rem; color: var(--text-muted);"><?= esc((string) ($request['snapshot_approver_name'] ?? '-')) ?></p>
            <?php endif; ?>
        </div>

        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti') ?>">&larr; Kembali</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id'] . '/word') ?>">Unduh Formulir (Word)</a>
            <?php if (($request['status'] ?? '') === 'approved'): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id'] . '/surat') ?>">Surat Izin Cuti</a>
            <?php endif; ?>
            <?php if (! empty($canCancel)): ?>
                <form method="post" action="<?= site_url('panel/cuti/' . (int) $request['id'] . '/batal') ?>" onsubmit="return confirm('Batalkan pengajuan cuti ini?');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Batalkan Pengajuan</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
        <div>
            <div class="stat-label">Jenis Cuti</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;"><?= esc((string) ($request['leave_type_name'] ?? '-')) ?></p>
        </div>
        <div>
            <div class="stat-label">Periode &amp; Durasi</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;">
                <?= esc((string) $request['start_date']) ?> s/d <?= esc((string) $request['end_date']) ?> (<?= esc((string) $request['working_days_count']) ?> hari kerja)
            </p>
        </div>
        <div>
            <div class="stat-label">Jabatan &amp; Unit (Snapshot)</div>
            <p style="margin: 0.25rem 0 0;"><?= esc((string) ($request['snapshot_position_name'] ?? '-')) ?> &bull; <?= esc((string) ($request['snapshot_work_unit_name'] ?? '-')) ?></p>
        </div>
        <div>
            <div class="stat-label">Atasan Langsung &amp; Pejabat Berwenang</div>
            <p style="margin: 0.25rem 0 0;">
                Atasan: <strong><?= esc((string) ($request['snapshot_supervisor_name'] ?? '-')) ?></strong><br>
                PyB: <strong><?= esc((string) ($request['snapshot_approver_name'] ?? '-')) ?></strong>
            </p>
        </div>
    </div>

    <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
        <div class="stat-label">Alasan &amp; Alamat Cuti</div>
        <p style="margin: 0.35rem 0 0.5rem;"><?= esc((string) $request['reason']) ?></p>
        <p style="margin: 0; font-size: 0.9rem; color: var(--text-secondary);">
            Alamat: <?= esc((string) $request['leave_address']) ?> &bull; Telp: <?= esc((string) ($request['phone_number'] ?: '-')) ?>
        </p>
    </div>

    <?php if ($attachments !== []): ?>
        <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
            <div class="stat-label">Lampiran</div>
            <ul style="margin: 0.4rem 0 0; padding-left: 1.2rem;">
                <?php foreach ($attachments as $att): ?>
                    <li><?= esc((string) $att['document_label']) ?> (<?= number_format(((int) $att['file_size_bytes']) / 1024, 1) ?> KB)</li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>

<?php if (! empty($canAdjust)): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.4rem; font-size: 1.05rem;">Batalkan / Persingkat Cuti</h3>
        <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
            Gunakan bila cuti tidak jadi dijalankan atau hanya dijalankan sebagian. Permohonan diputuskan oleh verifikator SDM;
            saldo cuti tahunan dikembalikan sesuai hari yang tidak diambil. Pelaporan paling lambat 3 hari kerja setelah cuti berakhir.
        </p>
        <form method="post" action="<?= site_url('panel/cuti/' . (int) $request['id'] . '/penyesuaian') ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label class="form-label" for="adj_type">Jenis Permohonan *</label>
                <select class="form-control" id="adj_type" name="type" required onchange="document.getElementById('adj_date_wrap').style.display = this.value === 'shorten' ? 'block' : 'none';">
                    <option value="cancel">Batalkan seluruhnya (cuti tidak dijalankan)</option>
                    <option value="shorten">Persingkat (sebagian hari saja yang dijalankan)</option>
                </select>
            </div>
            <div class="form-group" id="adj_date_wrap" style="display: none;">
                <label class="form-label" for="actual_end_date">Hari terakhir cuti yang benar-benar dijalankan *</label>
                <input class="form-control" id="actual_end_date" name="actual_end_date" type="date" min="<?= esc((string) $request['start_date'], 'attr') ?>" max="<?= esc(min(date('Y-m-d'), date('Y-m-d', strtotime((string) $request['end_date'] . ' -1 day'))), 'attr') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="adj_reason">Alasan * (10–500 karakter)</label>
                <textarea class="form-control" id="adj_reason" name="reason" rows="3" required minlength="10" maxlength="500"></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Kirim Permohonan</button>
        </form>
    </section>
<?php endif; ?>

<?php if (! empty($adjustments)): ?>
    <section class="card">
        <h3 style="margin: 0 0 0.85rem; font-size: 1.05rem;">Riwayat Pembatalan / Pemendekan</h3>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Diajukan</th><th>Jenis</th><th>Hari Dikembalikan</th><th>Status</th><th>Catatan SDM</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($adjustments as $adj): ?>
                        <tr>
                            <td><?= esc((string) $adj['created_at']) ?></td>
                            <td><?= $adj['type'] === 'cancel' ? 'Batal seluruhnya' : 'Dipersingkat s/d ' . esc((string) $adj['actual_end_date']) ?></td>
                            <td><?= esc((string) $adj['refund_days']) ?> hari</td>
                            <td><span class="badge badge-primary"><?= esc((string) $adj['status']) ?></span></td>
                            <td><?= esc((string) ($adj['decision_notes'] ?: '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?= $this->endSection() ?>