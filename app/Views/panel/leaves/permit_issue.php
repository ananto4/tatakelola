<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert">
        <?= esc((string) session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('errors')): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin:0; padding-left:1.2rem;">
            <?php foreach ((array) session()->getFlashdata('errors') as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
        <div>
            <h2 style="margin:0; font-size:1.2rem;">Terbitkan Surat Izin Cuti</h2>
            <p style="margin:.35rem 0 0; font-size:.88rem; color:var(--text-muted);">
                Pengajuan <code><?= esc((string) $request['request_number']) ?></code> —
                <?= esc((string) ($request['leave_type_name'] ?? '-')) ?> —
                <?= esc($formatDate((string) $request['start_date'])) ?> s.d.
                <?= esc($formatDate((string) $request['end_date'])) ?>
                (<?= esc((string) $request['working_days_count']) ?> hari kerja).
                Isi nomor surat secara manual; setelah diterbitkan nomor <strong>terkunci</strong> dan tidak dapat diubah.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id']) ?>">&larr; Kembali</a>
    </div>

    <form method="post" action="<?= site_url('panel/cuti/' . (int) $request['id'] . '/surat/terbitkan') ?>">
        <?= csrf_field() ?>

        <div class="form-group">
            <label class="form-label" for="permit_number">Nomor Surat <span aria-hidden="true">*</span></label>
            <input class="form-control" type="text" id="permit_number" name="permit_number"
                   value="<?= esc((string) old('permit_number'), 'attr') ?>"
                   maxlength="150" required autocomplete="off"
                   placeholder="mis. 470/001/PA.SKG/2026">
            <div style="font-size:.82rem; color:var(--text-muted); margin-top:.3rem;">
                Nomor harus unik di seluruh surat izin dan tidak dapat diubah setelah terbit.
            </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:1rem;">
            <div class="form-group">
                <label class="form-label" for="issued_date">Tanggal Terbit <span aria-hidden="true">*</span></label>
                <input class="form-control" type="date" id="issued_date" name="issued_date"
                       value="<?= esc((string) (old('issued_date') ?: $today), 'attr') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="signatory_employee_id">Penandatangan <span aria-hidden="true">*</span></label>
                <select class="form-control" id="signatory_employee_id" name="signatory_employee_id" required>
                    <?php foreach ($candidates as $cand): ?>
                        <option value="<?= (int) $cand['id'] ?>"
                            <?= (int) old('signatory_employee_id', $defaultSignatory ?? 0) === (int) $cand['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $cand['name']) ?> — <?= esc((string) $cand['position_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="pdf_paper">Kertas PDF <span aria-hidden="true">*</span></label>
                <select class="form-control" id="pdf_paper" name="pdf_paper" required>
                    <option value="F4" <?= old('pdf_paper', 'F4') === 'F4' ? 'selected' : '' ?>>Folio (F4) — default, pas 1 halaman</option>
                    <option value="A4" <?= old('pdf_paper') === 'A4' ? 'selected' : '' ?>>A4 — font lebih kecil, pas 1 halaman</option>
                </select>
                <div style="font-size:.82rem; color:var(--text-muted); margin-top:.3rem;">
                    Pilihan kertas tersimpan per surat dan dipakai untuk PDF unduhan serta halaman cetak. Tidak dapat diubah setelah terbit.
                </div>
            </div>
        </div>

        <div style="display:flex; gap:.5rem; flex-wrap:wrap; margin-top:1rem;">
            <button class="btn btn-primary" type="submit">Terbitkan Surat Izin</button>
            <a class="btn btn-outline" href="<?= site_url('panel/cuti/' . (int) $request['id']) ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>
