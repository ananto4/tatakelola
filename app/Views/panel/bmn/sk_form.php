<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php $errors = session('errors') ?? []; ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if (($errors !== [])): ?>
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
            <h2 style="margin: 0; font-size: 1.15rem;">Terbitkan SK Pengguna BMN</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Satu SK dapat menetapkan banyak aset BMN sekaligus. Aset yang sudah punya pengguna aktif tidak tampil di daftar.
                Nomor SK terkunci setelah disimpan.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bmn/sk') ?>">Kembali ke Daftar SK</a>
    </div>

    <form method="post" action="<?= site_url('panel/bmn/sk/simpan') ?>">
        <?= csrf_field() ?>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="sk_user">Pengguna BMN *</label>
                <select class="form-control" id="sk_user" name="user_employee_id" required>
                    <option value="">— Pilih pegawai —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('user_employee_id', '') === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) ($emp['front_title'] ?? '') . ' ' . (string) ($emp['full_name'] ?? ''))) ?><?= ! empty($emp['back_title']) ? ', ' . esc((string) $emp['back_title']) : '' ?><?= ! empty($emp['nip']) ? ' (' . esc((string) $emp['nip']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="sk_number">Nomor SK *</label>
                <input class="form-control" id="sk_number" name="sk_number" type="text" value="<?= esc((string) old('sk_number', ''), 'attr') ?>" required maxlength="100" placeholder="Terunci sesudah disimpan">
            </div>
            <div class="form-group">
                <label class="form-label" for="sk_date">Tanggal SK *</label>
                <input class="form-control" id="sk_date" name="sk_date" type="date" value="<?= esc((string) old('sk_date', date('Y-m-d')), 'attr') ?>" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="sk_sig">Penandatangan SK</label>
                <select class="form-control" id="sk_sig" name="sk_signatory_id">
                    <option value="">Tetap: <?= esc((string) ($signatory['name'] ?? 'PPK dari Pengaturan') ?: 'PPK dari Pengaturan') ?><?= ! empty($signatory['position']) ? ' — ' . esc((string) $signatory['position']) : '' ?></option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>" <?= (string) old('sk_signatory_id', '') === (string) $emp['id'] ? 'selected' : '' ?>>
                            <?= esc(trim((string) ($emp['front_title'] ?? '') . ' ' . (string) ($emp['full_name'] ?? ''))) ?><?= ! empty($emp['back_title']) ? ', ' . esc((string) $emp['back_title']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: var(--text-muted);">Kosong = PPK aktif dari Pengaturan Satker.</p>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label" for="sk_notes">Catatan SK</label>
            <textarea class="form-control" id="sk_notes" name="notes" rows="2"><?= esc((string) old('notes', '')) ?></textarea>
        </div>

        <div class="form-group" style="margin-top: 1rem;">
            <div class="flex-between wrap gap-2" style="margin-bottom: 0.5rem;">
                <label class="form-label" style="margin: 0;">Daftar Aset BMN untuk SK ini *</label>
                <input class="form-control" id="sk_asset_search" type="search" placeholder="Cari kode / nama aset..." style="max-width: 260px;">
            </div>

            <?php if (($assets ?? []) === []): ?>
                <p style="margin: 0; color: var(--text-muted);">Tidak ada aset aktif yang tersedia (semua aset sudah memiliki pengguna aktif atau data aset kosong).</p>
            <?php else: ?>
                <div class="table-wrap" style="max-height: 420px; overflow: auto;">
                    <table class="data-table" id="sk_asset_table">
                        <thead>
                            <tr>
                                <th style="width: 36px;">Pilih</th>
                                <th>Kode BMN</th>
                                <th>Nama Barang</th>
                                <th>Kategori</th>
                                <th>Ruangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $oldAssets = array_map('intval', (array) old('asset_ids', []));
                            $prefill = (int) ($prefillAssetId ?? 0);
                            foreach ($assets as $asset):
                                $checked = in_array((int) $asset['id'], $oldAssets, true) || ($oldAssets === [] && $prefill === (int) $asset['id']);
                            ?>
                                <tr data-search="<?= esc(strtolower((string) $asset['asset_code'] . ' ' . (string) $asset['name'] . ' ' . (string) ($asset['room_name'] ?? '')), 'attr') ?>">
                                    <td>
                                        <input type="checkbox" name="asset_ids[]" value="<?= (int) $asset['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                    </td>
                                    <td><strong><?= esc((string) $asset['asset_code']) ?></strong></td>
                                    <td><?= esc((string) $asset['name']) ?></td>
                                    <td><?= esc(\App\Models\BmnAssetModel::categoryLabel((string) ($asset['category'] ?? ''))) ?></td>
                                    <td><?= esc((string) ($asset['room_name'] ?? '') ?: '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <button class="btn btn-primary btn-sm" type="submit">Terbitkan SK Pengguna</button>
    </form>
</section>

<script>
(function () {
    var input = document.getElementById('sk_asset_search');
    var table = document.getElementById('sk_asset_table');
    if (!input || !table) { return; }
    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            var hay = tr.getAttribute('data-search') || '';
            tr.style.display = (q === '' || hay.indexOf(q) !== -1) ? '' : 'none';
        });
    });
})();
</script>

<?= $this->endSection() ?>
