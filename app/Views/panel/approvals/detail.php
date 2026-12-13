<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $errors = session()->getFlashdata('errors') ?? []; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php
$displayYear = ! empty($request['leave_year'])
    ? (int) $request['leave_year']
    : (int) substr((string) ($request['start_date'] ?? date('Y-m-d')), 0, 4);
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.2rem;">
                Pengajuan <code><?= esc((string) $request['request_number']) ?></code>
            </h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.88rem; color: var(--text-muted);">
                Pemohon: <strong><?= esc((string) $request['employee_display_name']) ?></strong> (NIP: <?= esc((string) ($request['nip'] ?? '-')) ?>)
                &bull; Status: <span class="badge badge-primary"><?= ($request['status'] ?? '') === 'pending_hr' ? 'Persetujuan Atasan' : (($request['status'] ?? '') === 'pending_approver' ? 'Persetujuan Pimpinan' : esc((string) $request['status'])) ?></span>
                <?php if ((string) ($request['status'] ?? '') === 'approved' && empty($request['permit_id'])): ?>
                    <span class="badge badge-danger">Belum Terbit</span>
                <?php endif; ?>
            </p>
            <?php if (($request['status'] ?? '') === 'pending_hr'): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.85rem; color: var(--text-muted);"><?= esc((string) ($request['snapshot_supervisor_name'] ?? '-')) ?></p>
            <?php elseif (($request['status'] ?? '') === 'pending_approver'): ?>
                <p style="margin: 0.35rem 0 0; font-size: 0.85rem; color: var(--text-muted);"><?= esc((string) ($request['snapshot_approver_name'] ?? '-')) ?></p>
            <?php endif; ?>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persetujuan') ?>">&larr; Kembali ke Antrean</a>
            <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id'] . '/word') ?>">Unduh Formulir (Word)</a>
            <?php if (! empty($canIssuePermit)): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id'] . '/surat') ?>">Terbitkan</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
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
            <div class="stat-label">Saldo Tahunan (<?= esc((string) $displayYear) ?>)</div>
            <p style="margin: 0.25rem 0 0;">
                Sisa saat ini: <strong><?= esc((string) ($balanceSummary['total_rem'] ?? 0)) ?> hari</strong>
            </p>
        </div>
        <div>
            <div class="stat-label">Pejabat Snapshot</div>
            <p style="margin: 0.25rem 0 0; font-size: 0.88rem;">
                Atasan: <strong><?= esc((string) ($request['snapshot_supervisor_name'] ?? '-')) ?></strong><br>
                PyB: <strong><?= esc((string) ($request['snapshot_approver_name'] ?? '-')) ?></strong>
            </p>
        </div>
    </div>

    <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
        <div class="stat-label">Alasan &amp; Alamat Selama Cuti</div>
        <p style="margin: 0.35rem 0 0.4rem;"><?= esc((string) $request['reason']) ?></p>
        <p style="margin: 0; font-size: 0.88rem; color: var(--text-secondary);">
            Alamat: <?= esc((string) $request['leave_address']) ?> &bull; Telp: <?= esc((string) ($request['phone_number'] ?: '-')) ?>
        </p>
    </div>
</section>

<?php if (! empty($canAct)): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.85rem; font-size: 1.05rem;">Form Keputusan Persetujuan</h3>
        <form method="post" action="<?= site_url('panel/persetujuan/' . (int) $request['id'] . '/keputusan') ?>">
            <?= csrf_field() ?>

            <?php if (! empty($canEditOfficials)): ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 1rem; padding: 1rem; background: var(--bg-subtle); border: 1px solid var(--border); border-radius: 8px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="supervisor_emp_id">Atasan Langsung</label>
                        <select class="form-control" id="supervisor_emp_id" name="supervisor_emp_id">
                            <option value="">-- Tetap: <?= esc((string) ($request['snapshot_supervisor_name'] ?? '-')) ?> --</option>
                            <?php foreach (($pejabatList ?? []) as $pj): ?>
                                <option value="<?= (int) $pj['id'] ?>" <?= (string) old('supervisor_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                                    <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Pilih hanya bila atasan perlu diganti.</div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" for="approver_emp_id">Pejabat Berwenang / PyB</label>
                        <select class="form-control" id="approver_emp_id" name="approver_emp_id">
                            <option value="">-- Tetap: <?= esc((string) ($request['snapshot_approver_name'] ?? '-')) ?> --</option>
                            <?php foreach (($pejabatList ?? []) as $pj): ?>
                                <option value="<?= (int) $pj['id'] ?>" <?= (string) old('approver_emp_id') === (string) $pj['id'] ? 'selected' : '' ?>>
                                    <?= esc((string) $pj['display_name']) ?> — <?= esc((string) ($pj['position_name'] ?? '-')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">Pilih hanya bila PyB perlu diganti.</div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label class="form-label" for="decision">Keputusan *</label>
                <select class="form-control" id="decision" name="decision" required>
                    <option value="">-- Pilih Keputusan --</option>
                    <option value="approved">Setujui / Lanjutkan Tahap</option>
                    <option value="revision_needed">Minta Revisi</option>
                    <option value="postponed">Tangguhkan</option>
                    <option value="rejected">Tolak Pengajuan</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Catatan / Pertimbangan (Wajib jika Tolak / Revisi / Tangguhkan)</label>
                <textarea class="form-control" id="notes" name="notes" rows="3"><?= esc((string) old('notes')) ?></textarea>
            </div>

            <button class="btn btn-primary" type="submit">Simpan Keputusan</button>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <h3 style="margin: 0 0 0.85rem; font-size: 1.05rem;">Riwayat Proses Persetujuan</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Tahap</th>
                    <th>Pejabat / Petugas</th>
                    <th>Keputusan</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($approvals === []): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 1.25rem; color: var(--text-muted);">
                            Belum ada riwayat keputusan pada pengajuan ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($approvals as $ap): ?>
                        <tr>
                            <td><?= esc((string) ($ap['acted_at'] ?? '-')) ?></td>
                            <td><code><?= esc((string) $ap['stage']) ?></code></td>
                            <td><?= esc((string) ($ap['actor_name'] ?? 'Sistem/Admin')) ?></td>
                            <td><span class="badge badge-primary"><?= esc((string) $ap['decision']) ?></span></td>
                            <td><?= esc((string) ($ap['notes'] ?: '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?= $this->endSection() ?>