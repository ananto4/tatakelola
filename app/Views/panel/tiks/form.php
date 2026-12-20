<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<section class="card">
    <h2 style="margin: 0 0 1rem; font-size: 1.15rem;">
        <?= $mode === 'create' ? 'Tambah Item Aplikasi / Infrastruktur TI' : 'Edit Item TI' ?>
    </h2>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $mode === 'create' ? site_url('panel/tik/simpan') : site_url('panel/tik/' . (int) $item['id'] . '/update') ?>">
        <?= csrf_field() ?>

        <div class="grid grid-2" style="gap: 1rem;">
            <div>
                <label class="form-label" for="f-nama">Nama Item <span style="color: var(--danger);">*</span></label>
                <input class="form-control" id="f-nama" type="text" name="name" required maxlength="150"
                       value="<?= $mode === 'edit' ? esc((string) $item['name']) : '' ?>" placeholder="mis. Simpeg, Router Inti, UPS Rak 2">
            </div>
            <div>
                <label class="form-label" for="f-kind">Jenis <span style="color: var(--danger);">*</span></label>
                <select class="form-control" id="f-kind" name="kind" required>
                    <?php foreach ($kinds as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= $mode === 'edit' && (string) $item['kind'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-vendor">Vendor / Pengembang</label>
                <input class="form-control" id="f-vendor" type="text" name="vendor" maxlength="150"
                       value="<?= $mode === 'edit' ? esc((string) ($item['vendor'] ?? '')) : '' ?>" placeholder="opsional">
            </div>
            <div>
                <label class="form-label" for="f-pic">PIC Pengelolaan</label>
                <select class="form-control" id="f-pic" name="assigned_employee_id">
                    <option value="">— tanpa PIC —</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= $mode === 'edit' && (int) ($item['assigned_employee_id'] ?? 0) === (int) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $emp['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-status">Status</label>
                <select class="form-control" id="f-status" name="status">
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= $mode === 'edit' ? ((string) $item['status'] === $key ? 'selected' : '') : ($key === 'aktif' ? 'selected' : '') ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-lisensi">Jenis Lisensi</label>
                <select class="form-control" id="f-lisensi" name="license_type">
                    <option value="">— tidak berlaku / tidak diketahui —</option>
                    <?php foreach ($licenseTypes as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= $mode === 'edit' && (string) ($item['license_type'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-valid">Masa Berlaku s.d.</label>
                <input class="form-control" id="f-valid" type="date" name="valid_until"
                       value="<?= $mode === 'edit' ? esc((string) ($item['valid_until'] ?? '')) : '' ?>">
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Kosong = tanpa batas. Badge kuning ≤<?= \App\Models\TikItemModel::EXPIRY_WARN_DAYS ?> hari, merah bila lampau.
                </div>
            </div>
            <div>
                <label class="form-label" for="f-users">Jumlah Pengguna / Lisensi</label>
                <input class="form-control" id="f-users" type="number" name="user_count" min="0" step="1"
                       value="<?= $mode === 'edit' && $item['user_count'] !== null ? (int) $item['user_count'] : '' ?>">
            </div>
        </div>

        <div style="margin-top: 1rem;">
            <label class="form-label" for="f-speks">Spesifikasi (versi, JIP, RAM, OS, dsb.)</label>
            <textarea class="form-control" id="f-speks" name="specifications" rows="3" maxlength="2000"><?= $mode === 'edit' ? esc((string) ($item['specifications'] ?? '')) : '' ?></textarea>
        </div>
        <div style="margin-top: 1rem;">
            <label class="form-label" for="f-catatan">Catatan</label>
            <textarea class="form-control" id="f-catatan" name="notes" rows="3" maxlength="20000"><?= $mode === 'edit' ? esc((string) ($item['notes'] ?? '')) : '' ?></textarea>
        </div>

        <div style="display: flex; gap: 0.5rem; margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit"><?= $mode === 'create' ? 'Simpan Item' : 'Perbarui Item' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/tik') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>