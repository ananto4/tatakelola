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
                Status saat ini: <span class="badge badge-primary"><?= esc((string) $request['status']) ?></span>
            </p>
        </div>

        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti') ?>">&larr; Kembali</a>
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
                    <li><?= esc((string) $att['original_name']) ?> (<?= number_format(((int) $att['file_size']) / 1024, 1) ?> KB)</li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>