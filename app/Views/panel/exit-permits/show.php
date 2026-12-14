<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$statusMap = [
    'draft'              => ['badge-warning', 'Draft'],
    'pending_supervisor' => ['badge-primary', 'Menunggu Atasan'],
    'approved'           => ['badge-success', 'Disetujui'],
    'rejected'           => ['badge-danger', 'Ditolak'],
    'cancelled'          => ['badge-danger', 'Dibatalkan'],
];
$typeLabels = ['sementara' => 'Keluar Sementara', 'pulang_awal' => 'Pulang Lebih Awal'];
$catLabels  = ['pribadi' => 'Pribadi', 'dinas_lokal' => 'Dinas Lokal', 'lainnya' => 'Lainnya'];
$status = (string) ($permit['status'] ?? '');
[$badgeClass, $statusLabel] = $statusMap[$status] ?? ['badge-primary', $status];
$window = substr((string) ($permit['exit_time'] ?? ''), 0, 5);
if (($permit['type'] ?? '') === 'sementara') {
    $window .= ' s/d ' . substr((string) ($permit['expected_return_time'] ?? ''), 0, 5);
} else {
    $window .= ' (pulang)';
}
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.2rem;">
                Izin Keluar <code><?= esc((string) ($permit['permit_number'] ?: '—')) ?></code>
            </h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.88rem; color: var(--text-muted);">
                Status saat ini: <span class="badge <?= esc($badgeClass, 'attr') ?>"><?= esc($statusLabel) ?></span>
            </p>
        </div>

        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar') ?>">&larr; Kembali</a>
            <?php if ($status === 'approved'): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/surat/word') ?>">Unduh Word</a>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/surat/pdf') ?>">Surat Izin (PDF)</a>
            <?php endif; ?>
            <?php if (! empty($canEdit)): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/edit') ?>">Ubah Draft</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
        <div>
            <div class="stat-label">Pegawai</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;"><?= esc((string) ($permit['snapshot_employee_name'] ?? '-')) ?></p>
            <p style="margin: 0.15rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                <?= esc((string) ($permit['snapshot_position_name'] ?? '-')) ?> &bull; <?= esc((string) ($permit['snapshot_work_unit_name'] ?? '-')) ?>
                <?php if (! empty($permit['snapshot_employee_nip'])): ?> &bull; NIP. <?= esc((string) $permit['snapshot_employee_nip']) ?><?php endif; ?>
            </p>
        </div>
        <div>
            <div class="stat-label">Tanggal &amp; Jam</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;"><?= esc((string) ($permit['exit_date'] ?? '-')) ?> &bull; <?= esc($window) ?> WITA</p>
            <p style="margin: 0.15rem 0 0; font-size: 0.85rem; color: var(--text-muted);">
                <?= esc($typeLabels[$permit['type'] ?? ''] ?? (string) ($permit['type'] ?? '-')) ?> &bull; <?= esc($catLabels[$permit['category'] ?? ''] ?? (string) ($permit['category'] ?? '-')) ?>
            </p>
        </div>
        <div>
            <div class="stat-label">Atasan Langsung (Penentu)</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;"><?= esc((string) ($permit['snapshot_supervisor_name'] ?? '-')) ?></p>
            <?php if (! empty($permit['snapshot_supervisor_nip'])): ?>
                <p style="margin: 0.15rem 0 0; font-size: 0.85rem; color: var(--text-muted);">NIP. <?= esc((string) $permit['snapshot_supervisor_nip']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
        <div class="stat-label">Tujuan &amp; Alasan</div>
        <p style="margin: 0.35rem 0 0.5rem;"><?= esc((string) ($permit['destination'] ?: '-')) ?></p>
        <p style="margin: 0; font-size: 0.9rem; color: var(--text-secondary);"><?= esc((string) ($permit['reason'] ?? '-')) ?></p>
        <?php if (! empty($permit['decision_note'])): ?>
            <p style="margin: 0.5rem 0 0; font-size: 0.9rem;">Catatan penentu: <strong><?= esc((string) $permit['decision_note']) ?></strong></p>
        <?php endif; ?>
        <?php if (! empty($permit['cancel_reason'])): ?>
            <p style="margin: 0.5rem 0 0; font-size: 0.9rem; color: var(--danger);">Alasan batal: <?= esc((string) $permit['cancel_reason']) ?></p>
        <?php endif; ?>
    </div>
</section>

<?php if ($status === 'draft'): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.4rem; font-size: 1.05rem;">Ajukan untuk Persetujuan</h3>
        <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
            Pilih nomor manual atau otomatis dari pola penomoran. Nomor terkunci setelah diajukan dan diteruskan ke atasan langsung.
        </p>
        <form method="post" action="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/ajukan') ?>">
            <?= csrf_field() ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="number_mode">Mode Nomor *</label>
                    <select class="form-control" id="number_mode" name="number_mode" onchange="document.getElementById('manual_wrap').style.display = this.value === 'manual' ? 'block' : 'none'; document.getElementById('auto_wrap').style.display = this.value === 'auto' ? 'block' : 'none';">
                        <option value="manual">Manual</option>
                        <option value="auto">Otomatis (Pola Penomoran)</option>
                    </select>
                </div>
                <div class="form-group" id="manual_wrap">
                    <label class="form-label" for="number_text">Nomor Izin Manual *</label>
                    <input class="form-control" id="number_text" name="number_text" type="text" maxlength="100" placeholder="mis. IK/2026/001">
                </div>
                <div class="form-group" id="auto_wrap" style="display: none;">
                    <label class="form-label" for="number_pattern_id">Pola Penomoran *</label>
                    <select class="form-control" id="number_pattern_id" name="number_pattern_id">
                        <option value="">-- Pilih Pola --</option>
                        <?php foreach (($patterns ?? []) as $pat): ?>
                            <option value="<?= (int) $pat['id'] ?>"><?= esc((string) ($pat['name'] ?? $pat['code'] ?? ('Pola #' . $pat['id']))) ?> — <?= esc((string) ($pat['template'] ?? '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p style="margin: 0.3rem 0 0; font-size: 0.8rem; color: var(--text-muted);">Segmen pola (bila ada) diisi dengan nama field <code>seg_&lt;token&gt;</code> pada form lanjutan / pengujian.</p>
                </div>
            </div>
            <div class="flex gap-1">
                <button class="btn btn-primary" type="submit" onclick="return confirm('Ajukan izin ini ke atasan langsung? Nomor akan terkunci.');">Ajukan Sekarang</button>
                <a class="btn btn-outline" href="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/edit') ?>">Ubah Terlebih Dahulu</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if (! empty($canDecide)): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.4rem; font-size: 1.05rem;">Keputusan Atasan Langsung</h3>
        <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
            Setujui atau tolak izin ini. Penolakan wajib disertai catatan/alasan.
        </p>
        <form method="post" action="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/putusan') ?>">
            <?= csrf_field() ?>
            <div class="form-group">
                <label class="form-label" for="decision_note">Catatan / Alasan (wajib bila menolak)</label>
                <textarea class="form-control" id="decision_note" name="decision_note" rows="2" maxlength="500"></textarea>
            </div>
            <div class="flex gap-1">
                <button class="btn btn-primary" type="submit" name="decision" value="approved">Setujui</button>
                <button class="btn btn-outline" type="submit" name="decision" value="rejected" style="color: var(--danger); border-color: #fecaca;">Tolak</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if (! empty($canCancel)): ?>
    <section class="card">
        <h3 style="margin: 0 0 0.4rem; font-size: 1.05rem; color: var(--danger);">Batalkan Izin</h3>
        <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
            Pembatalan hanya dapat dilakukan sebelum jadwal keluar (untuk izin yang sudah disetujui).
        </p>
        <form method="post" action="<?= site_url('panel/izin-keluar/' . (int) $permit['id'] . '/batal') ?>" onsubmit="return confirm('Batalkan izin keluar ini?');">
            <?= csrf_field() ?>
            <div class="form-group">
                <label class="form-label" for="cancel_reason">Alasan Pembatalan</label>
                <input class="form-control" id="cancel_reason" name="cancel_reason" type="text" maxlength="500" placeholder="mis. Keperluan berubah">
            </div>
            <button class="btn btn-outline" type="submit" style="color: var(--danger); border-color: #fecaca;">Batalkan Izin</button>
        </form>
    </section>
<?php endif; ?>

<?= $this->endSection() ?>
