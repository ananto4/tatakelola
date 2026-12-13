<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$errors       = session()->getFlashdata('errors') ?? [];
$previewItems = $preview['items'] ?? null;   // null = belum ada pratinjau
$previewYear  = $preview['year'] ?? null;
$sourceYears  = $sourceYears ?? [];
$selectedYear = $previewYear ?? (int) ($selectedYear ?? date('Y'));
$errorsList   = is_array($errors) ? $errors : [$errors];
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($errorsList !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errorsList as $err): ?>
                <li><?= esc((string) $err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Impor Hari Libur</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Tarik daftar hari libur Indonesia dari API Tanggal Merah (tanggalmerah.upset.dev), periksa pratinjaunya, lalu simpan yang dipilih.
                Data API bersifat draft — verifikasi dengan SKB 3 Menteri sebelum digunakan. Tanggal yang sudah ada di sistem dilewati otomatis.
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/hari-libur') ?>">&larr; Kembali ke Daftar</a>
    </div>

    <form method="get" action="<?= site_url('panel/hari-libur/impor') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 0 1 220px;">
            <label class="form-label" for="tahun">Tahun</label>
            <?php if ($sourceYears !== []): ?>
                <select class="form-control" id="tahun" name="tahun">
                    <?php foreach ($sourceYears as $sourceYear): ?>
                        <option value="<?= (int) $sourceYear ?>" <?= (int) $sourceYear === $selectedYear ? 'selected' : '' ?>><?= (int) $sourceYear ?></option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <input class="form-control" id="tahun" name="tahun" type="number" min="2000" max="2100" value="<?= esc((string) $selectedYear, 'attr') ?>" required>
            <?php endif; ?>
        </div>
        <button class="btn btn-primary" type="submit">Muat Pratinjau</button>
    </form>
    <?php if ($sourceYears === []): ?>
        <p style="margin: 0.6rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
            Daftar tahun dari sumber tidak berhasil dimuat. Isi tahun secara manual, atau coba lagi beberapa saat.
        </p>
    <?php endif; ?>
</section>

<?php if ($previewItems !== null): ?>
    <section class="card">
        <h2 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Pratinjau <?= (int) $previewYear ?></h2>
        <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
            <?= count($previewItems) ?> data dari sumber. Baris bertanda <strong>Sudah Ada</strong> tidak akan disimpan ulang.
            Baris <strong>Cuti Bersama</strong> disimpan dengan <em>is_joint_leave = 1</em>; opsi potong saldo tidak dicentang otomatis.
        </p>

        <?php if ($previewItems === []): ?>
            <p style="margin: 0; color: var(--text-muted);">Tidak ada data untuk tahun ini dari sumber.</p>
        <?php else: ?>
            <form method="post" action="<?= site_url('panel/hari-libur/impor/simpan') ?>" id="importForm">
                <?= csrf_field() ?>
                <input type="hidden" name="tahun" value="<?= (int) $previewYear ?>">

                <div class="flex wrap gap-2" style="margin-bottom: 1rem;">
                    <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="pilihSemua" checked>
                        <span>Pilih semua yang belum ada</span>
                    </label>
                    <span id="importCounter" style="font-size: 0.86rem; color: var(--text-muted);"></span>
                </div>

                <section class="table-wrap" style="margin-bottom: 1rem;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width: 3rem;">Pilih</th>
                                <th>Tanggal</th>
                                <th>Keterangan</th>
                                <th>Jenis</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($previewItems as $idx => $item): ?>
                                <tr>
                                    <td>
                                        <?php if (! empty($item['exists'])): ?>
                                            <span style="color: var(--text-muted);">&mdash;</span>
                                        <?php else: ?>
                                            <input type="checkbox" class="import-pick" name="pilih[]" value="<?= (int) $idx ?>" checked aria-label="Pilih <?= esc((string) $item['holiday_date'], 'attr') ?>">
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-weight: 700;"><?= esc((string) ($item['date_display'] ?? $item['holiday_date'])) ?></div>
                                        <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                            <?= esc((string) ($item['day_name'] ?? $item['day'] ?? '-')) ?> &bull; <code><?= esc((string) $item['holiday_date']) ?></code>
                                        </div>
                                    </td>
                                    <td><?= esc((string) $item['description']) ?></td>
                                    <td>
                                        <?php if (($item['type'] ?? '') === 'leave'): ?>
                                            <span class="badge badge-warning">Cuti Bersama</span>
                                        <?php else: ?>
                                            <span class="badge badge-primary">Hari Libur</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (! empty($item['exists'])): ?>
                                            <span class="badge badge-danger">Sudah Ada</span>
                                        <?php else: ?>
                                            <span class="badge badge-success">Baru</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>

                <div class="flex gap-2">
                    <button class="btn btn-primary" type="submit" id="btnSimpanImpor">Simpan yang Dipilih</button>
                    <a class="btn btn-outline" href="<?= site_url('panel/hari-libur') ?>">Batal</a>
                </div>
            </form>

            <script>
            (function () {
                var master = document.getElementById('pilihSemua');
                var boxes = document.querySelectorAll('.import-pick');
                var counter = document.getElementById('importCounter');
                var btn = document.getElementById('btnSimpanImpor');
                if (!master || !counter) return;

                function refresh() {
                    var checked = 0;
                    boxes.forEach(function (box) { if (box.checked) checked++; });
                    counter.textContent = checked + ' dari ' + boxes.length + ' dipilih untuk disimpan.';
                    master.checked = boxes.length > 0 && checked === boxes.length;
                    master.indeterminate = checked > 0 && checked < boxes.length;
                    if (btn) btn.disabled = checked === 0;
                }

                master.addEventListener('change', function () {
                    boxes.forEach(function (box) { box.checked = master.checked; });
                    refresh();
                });
                boxes.forEach(function (box) { box.addEventListener('change', refresh); });
                refresh();

                var form = document.getElementById('importForm');
                if (form) {
                    form.addEventListener('submit', function (e) {
                        var checked = 0;
                        boxes.forEach(function (box) { if (box.checked) checked++; });
                        if (checked === 0) {
                            e.preventDefault();
                            return;
                        }
                        if (!confirm('Simpan ' + checked + ' hari libur yang dipilih? Tanggal yang sudah ada tetap dilewati.')) {
                            e.preventDefault();
                        }
                    });
                }
            })();
            </script>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?= $this->endSection() ?>
