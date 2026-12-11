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
            <h2 style="margin: 0; font-size: 1.2rem;">
                Permohonan <?= $adj['type'] === 'cancel' ? 'Pembatalan' : 'Pemendekan' ?> — <code><?= esc((string) $adj['request_number']) ?></code>
            </h2>
            <p style="margin: 0.25rem 0 0; font-size: 0.88rem; color: var(--text-muted);">
                Status: <span class="badge badge-primary"><?= esc((string) $adj['status']) ?></span>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/penyesuaian-cuti') ?>">&larr; Kembali</a>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
        <div>
            <div class="stat-label">Pegawai</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;"><?= esc((string) $adj['employee_display_name']) ?></p>
            <p style="margin: 0; font-size: 0.85rem; color: var(--text-muted);">NIP <?= esc((string) ($adj['nip'] ?? '-')) ?></p>
        </div>
        <div>
            <div class="stat-label">Cuti Semula</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;">
                <?= esc((string) $adj['leave_type_name']) ?><br>
                <?= esc((string) $adj['start_date']) ?> s/d <?= esc((string) $adj['original_end_date']) ?> (<?= esc((string) $adj['original_days']) ?> hari)
            </p>
        </div>
        <div>
            <div class="stat-label">Yang Dimohonkan</div>
            <p style="margin: 0.25rem 0 0; font-weight: 600;">
                <?php if ($adj['type'] === 'cancel'): ?>
                    Batal seluruhnya (tidak dijalankan)
                <?php else: ?>
                    Dipersingkat; hari terakhir dijalankan <?= esc((string) $adj['actual_end_date']) ?><br>
                    Terpakai: <?= esc((string) $adj['used_days']) ?> hari
                <?php endif; ?>
            </p>
            <p style="margin: 0.15rem 0 0;">Dikembalikan: <strong><?= esc((string) $adj['refund_days']) ?> hari</strong> (jika cuti memotong saldo tahunan)</p>
        </div>
        <div>
            <div class="stat-label">Potongan Saldo Saat Ini (N-2 / N-1 / N)</div>
            <p style="margin: 0.25rem 0 0;">
                <?= esc((string) $adj['deducted_two_years_ago']) ?> / <?= esc((string) $adj['deducted_previous_year']) ?> / <?= esc((string) $adj['deducted_current_year']) ?>
                <span style="color: var(--text-muted); font-size: 0.85rem;">(tahun <?= esc((string) $adj['leave_year']) ?>)</span>
            </p>
            <?php if ($adj['status'] === 'approved'): ?>
                <p style="margin: 0.15rem 0 0; font-size: 0.85rem;">
                    Dikembalikan: <?= esc((string) $adj['refunded_two_years_ago']) ?> / <?= esc((string) $adj['refunded_previous_year']) ?> / <?= esc((string) $adj['refunded_current_year']) ?>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
        <div class="stat-label">Alasan Pegawai</div>
        <p style="margin: 0.35rem 0 0;"><?= esc((string) $adj['reason']) ?></p>
    </div>

    <?php if ($adj['status'] !== 'pending'): ?>
        <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);">
            <div class="stat-label">Keputusan</div>
            <p style="margin: 0.35rem 0 0;">
                Oleh <strong><?= esc((string) ($adj['decider_name'] ?? '-')) ?></strong> pada <?= esc((string) ($adj['decided_at'] ?? '-')) ?><br>
                Catatan: <?= esc((string) ($adj['decision_notes'] ?: '-')) ?>
            </p>
        </div>
    <?php endif; ?>
</section>

<?php if ($adj['status'] === 'pending'): ?>
    <section class="card">
        <h3 style="margin: 0 0 0.85rem; font-size: 1.05rem;">Keputusan Verifikator SDM</h3>

        <?php if (! empty($isSelf)): ?>
            <div class="alert alert-danger" role="alert">Ini permohonan Anda sendiri. Keputusan harus diambil oleh verifikator lain atau admin.</div>
        <?php else: ?>
            <p style="margin: 0 0 0.75rem; font-size: 0.88rem; color: var(--text-secondary);">
                Pastikan kehadiran aktual pegawai sudah dicek (absensi / konfirmasi atasan) sebelum menyetujui.
            </p>
            <form method="post" action="<?= site_url('panel/penyesuaian-cuti/' . (int) $adj['id'] . '/keputusan') ?>">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label class="form-label" for="decision">Keputusan *</label>
                    <select class="form-control" id="decision" name="decision" required>
                        <option value="">-- Pilih --</option>
                        <option value="approved">Setujui &amp; kembalikan saldo</option>
                        <option value="rejected">Tolak</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="notes">Catatan (wajib jika menolak)</label>
                    <textarea class="form-control" id="notes" name="notes" rows="3"></textarea>
                </div>
                <button class="btn btn-primary" type="submit">Simpan Keputusan</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?= $this->endSection() ?>