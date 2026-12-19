<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$status     = (string) $sop['status'];
$labels     = $statusLabels;
$isDraft    = $status === 'draft';
$isIssued   = $status === 'issued';
$chainNo    = (string) ($chainNumber ?? '');
$canManage  = (bool) $manage;
$badge      = match ($status) {
    'issued'     => 'badge-success',
    'draft'      => 'badge-warning',
    'superseded' => 'badge-primary',
    default      => 'badge-primary',
};
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;"><?= esc((string) $sop['title']) ?></h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Versi <?= (int) $sop['version'] ?>
                &bull; Nomor rantai:
                <strong><?= $chainNo !== '' ? esc($chainNo) : 'belum terbit' ?></strong>
                &bull; <span class="badge <?= $badge ?>"><?= esc((string) ($labels[$status] ?? $status)) ?></span>
            </p>
        </div>
        <div class="flex wrap gap-1">
            <?php if (!$isDraft): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $sop['id'] . '/cover/pdf') ?>" target="_blank" rel="noopener">Cover PDF</a>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $sop['id'] . '/cover/word') ?>">Cover Word</a>
            <?php endif; ?>
            <?php if ($canManage && $isDraft): ?>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $sop['id'] . '/edit') ?>">Edit Draft</a>
            <?php endif; ?>
            <?php if ($canManage && $isIssued): ?>
                <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/revisi') ?>" method="post" style="display: inline;" onsubmit="return confirm('Buat draft revisi versi baru? Versi terbit tetap berlaku sampai revisi terbit.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary btn-sm" type="submit">Buat Versi Baru</button>
                </form>
            <?php endif; ?>
            <?php if ($canManage && in_array($status, ['issued', 'superseded'], true)): ?>
                <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/arsip') ?>" method="post" style="display: inline;" onsubmit="return confirm('Arsipkan SOP ini? Tidak akan terlihat oleh pemegang sop.view.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit">Arsipkan</button>
                </form>
            <?php endif; ?>
            <?php if ($canManage && $isDraft): ?>
                <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus draft SOP beserta lampirannya?');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                </form>
            <?php endif; ?>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop') ?>">&larr; Daftar SOP</a>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Identitas SOP</h3>
    <table class="data-table">
        <tbody>
            <tr><td style="width: 200px;"><strong>Kategori</strong></td><td><?= esc((string) ($sop['category_name'] ?? '—')) ?></td></tr>
            <tr><td><strong>Unit Kerja</strong></td><td><?= esc((string) ($sop['work_unit_name'] ?? '—')) ?></td></tr>
            <tr><td><strong>Versi</strong></td><td>v<?= (int) $sop['version'] ?></td></tr>
            <tr><td><strong>Tanggal Berlaku</strong></td><td><?= esc((string) ($sop['effective_date'] ?? '—')) ?></td></tr>
            <tr><td><strong>Tanggal Tinjau Ulang</strong></td><td><?= esc((string) ($sop['review_date'] ?? '—')) ?></td></tr>
            <tr><td><strong>Penandatangan</strong></td><td>
                <?= esc((string) ($sop['signatory_position'] ?? '') !== '' ? (string) $sop['signatory_position'] : '—') ?>
                <?= esc((string) ($sop['signatory_name'] ?? '') !== '' ? '<br>' . (string) $sop['signatory_name'] : '') ?>
                <?= esc((string) ($sop['signatory_nip'] ?? '') !== '' ? '<br>NIP. ' . (string) $sop['signatory_nip'] : '') ?>
            </td></tr>
            <?php if (trim((string) ($sop['purpose'] ?? '')) !== ''): ?>
                <tr><td><strong>Maksud &amp; Scope</strong></td><td><?= nl2br(esc((string) $sop['purpose'])) ?></td></tr>
            <?php endif; ?>
            <tr><td><strong>Terbit</strong></td><td>
                <?= !empty($sop['issued_at']) ? esc((string) $sop['issued_at']) . (trim((string) ($sop['issued_by_name'] ?? '')) !== '' ? ' oleh ' . (string) $sop['issued_by_name'] : '') : 'belum terbit' ?>
            </td></tr>
            <tr><td><strong>Diperbarui</strong></td><td><?= esc((string) ($sop['updated_at'] ?? '—')) ?></td></tr>
        </tbody>
    </table>

    <?php if ($chainNo !== '' || $isDraft): ?>
        <p style="margin: 0.75rem 0 0; font-size: 0.82rem; color: var(--text-muted);">
            Nomor milik rantai SOP: hanya root yang menerbitkan nomor; revisi mewarisi nomor rantai yang sama.
            Nomor terkunci setelah terbit — perubahan dilakukan lewat versi baru.
            <?php if ((string) ($sop['number_mode'] ?? '') === 'auto'): ?>
                Nomor otomatis: pola #<?= (int) $sop['pattern_id'] ?>, tahun <?= (int) $sop['number_year'] ?>, urutan <?= (int) $sop['sequence_no'] ?>.
            <?php endif; ?>
        </p>
    <?php endif; ?>
</section>

<?php if ($canManage && $isDraft): ?>
    <section class="card" style="margin-bottom: 1.25rem;" id="terbit">
        <h3 style="margin: 0 0 0.5rem; font-size: 1rem;">Terbitkan SOP</h3>
        <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">
            Pilih cara penomoran rantai. Nomor <strong>terkunci</strong> setelah terbit.
        </p>
        <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/terbit') ?>" method="post" id="issueForm">
            <?= csrf_field() ?>
            <div class="flex wrap gap-2" style="margin-bottom: 0.75rem;">
                <div style="flex: 1 1 260px;">
                    <label class="form-label" for="number_mode_manual">
                        <input type="radio" id="number_mode_manual" name="number_mode" value="manual" checked> Nomor manual
                    </label>
                    <input class="form-control" name="manual_number" type="text" maxlength="100" id="manual_number"
                           placeholder="Contoh: 470/Kp.13/... atau bebas" style="margin-top: 0.35rem;">
                </div>
                <div style="flex: 1 1 260px;">
                    <label class="form-label" for="number_mode_auto">
                        <input type="radio" id="number_mode_auto" name="number_mode" value="auto"> Otomatis dari pola penomoran
                    </label>
                    <select class="form-control" id="patternSelect" name="number_pattern_id" style="margin-top: 0.35rem;" disabled>
                        <option value="">— pilih pola —</option>
                        <?php foreach ($patterns as $pat): ?>
                            <option value="<?= (int) $pat['id'] ?>" data-tokens="<?= esc(json_encode($pat['tokens'] ?? [], JSON_UNESCAPED_UNICODE), 'attr') ?>">
                                <?= esc((string) $pat['name']) ?> (<?= esc((string) $pat['code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div id="segWrap" class="flex wrap gap-2" style="margin-bottom: 0.75rem;"></div>
            <button class="btn btn-primary" type="submit" onclick="return confirm('Terbitkan SOP ini? Nomor rantai akan terkunci.');">Terbitkan &amp; Kunci Nomor</button>
        </form>
        <script>
            (function () {
                var manual = document.getElementById('number_mode_manual');
                var auto = document.getElementById('number_mode_auto');
                var manualNumber = document.getElementById('manual_number');
                var patternSelect = document.getElementById('patternSelect');
                var segWrap = document.getElementById('segWrap');

                function refresh() {
                    var isAuto = auto.checked;
                    manualNumber.disabled = isAuto;
                    patternSelect.disabled = !isAuto;
                    renderSegs();
                }

                function renderSegs() {
                    segWrap.innerHTML = '';
                    if (!auto.checked) return;
                    var opt = patternSelect.options[patternSelect.selectedIndex];
                    if (!opt) return;
                    var tokens = [];
                    try { tokens = JSON.parse(opt.getAttribute('data-tokens') || '[]'); } catch (e) { tokens = []; }
                    tokens.forEach(function (token) {
                        var div = document.createElement('div');
                        div.style.flex = '1 1 180px';
                        var label = document.createElement('label');
                        label.className = 'form-label';
                        label.textContent = 'Segmen {' + token + '}';
                        var input = document.createElement('input');
                        input.className = 'form-control';
                        input.type = 'text';
                        input.name = 'seg_' + token;
                        div.appendChild(label);
                        div.appendChild(input);
                        segWrap.appendChild(div);
                    });
                }

                manual.addEventListener('change', refresh);
                auto.addEventListener('change', refresh);
                patternSelect.addEventListener('change', renderSegs);
                refresh();
            })();
        </script>
    </section>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;" id="lampiran">
    <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Berkas Prosedur (Lampiran)</h3>
    <?php if ($attachments === []): ?>
        <p style="margin: 0 0 0.75rem; font-size: 0.86rem; color: var(--text-muted);">Belum ada berkas prosedur.</p>
    <?php else: ?>
        <table class="data-table" style="margin-bottom: 0.75rem;">
            <thead>
                <tr>
                    <th>Label</th>
                    <th>Berkas</th>
                    <th>Ukuran</th>
                    <th>Diunggah</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attachments as $att): ?>
                    <tr>
                        <td><?= esc((string) $att['label']) ?></td>
                        <td style="font-size: 0.85rem;"><?= esc((string) $att['file_name_asli']) ?><br><span style="color: var(--text-muted);"><?= esc((string) $att['mime_type']) ?></span></td>
                        <td><?= number_format(((int) $att['file_size_bytes']) / 1024, 1) ?> KB</td>
                        <td style="font-size: 0.85rem;">
                            <?= esc((string) $att['created_at']) ?>
                            <?php if (trim((string) ($att['uploaded_by_name'] ?? '')) !== ''): ?><br><span style="color: var(--text-muted);"><?= esc((string) $att['uploaded_by_name']) ?></span><?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $sop['id'] . '/lampiran/' . (int) $att['id'] . '/unduh') ?>">Unduh</a>
                            <?php if ($canManage && in_array($status, ['draft', 'issued'], true)): ?>
                                <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/lampiran/' . (int) $att['id'] . '/hapus') ?>" method="post" style="display: inline;" onsubmit="return confirm('Hapus lampiran ini?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($canManage && in_array($status, ['draft', 'issued'], true)): ?>
        <form action="<?= site_url('panel/sop/' . (int) $sop['id'] . '/lampiran/simpan') ?>" method="post" enctype="multipart/form-data" class="flex wrap gap-2" style="align-items: end;">
            <?= csrf_field() ?>
            <div style="flex: 1 1 260px;">
                <label class="form-label" for="attachment">Berkas (PDF/Word/Excel/gambar/teks, maks 10 MB)</label>
                <input class="form-control" id="attachment" name="attachment" type="file" required>
            </div>
            <div style="flex: 1 1 220px;">
                <label class="form-label" for="attach_label">Label (opsional)</label>
                <input class="form-control" id="attach_label" name="label" type="text" maxlength="150" placeholder="Contoh: Alur prosedur, formulir...">
            </div>
            <button class="btn btn-primary" type="submit">+ Unggah</button>
        </form>
    <?php endif; ?>
</section>

<?php if (count($chain) > 1): ?>
    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.75rem; font-size: 1rem;">Riwayat Versi (Rantai SOP)</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Versi</th>
                    <th>Status</th>
                    <th>Tanggal Berlaku</th>
                    <th>Terbit</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($chain as $ver): ?>
                    <?php
                    $verStatus = (string) $ver['status'];
                    $verBadge = match ($verStatus) {
                        'issued'     => 'badge-success',
                        'draft'      => 'badge-warning',
                        'superseded' => 'badge-primary',
                        default      => 'badge-primary',
                    };
                    $isCurrent = (int) $ver['id'] === (int) $sop['id'];
                    $linkable = $canManage || in_array($verStatus, ['issued', 'superseded'], true);
                    ?>
                    <tr<?= $isCurrent ? ' style="background: var(--primary-soft, #eef2ff);"' : '' ?>>
                        <td>v<?= (int) $ver['version'] ?><?= $isCurrent ? ' <strong>(halaman ini)</strong>' : '' ?></td>
                        <td><span class="badge <?= $verBadge ?>"><?= esc((string) ($labels[$verStatus] ?? $verStatus)) ?></span></td>
                        <td><?= esc((string) ($ver['effective_date'] ?? '—')) ?></td>
                        <td style="font-size: 0.85rem;"><?= esc((string) ($ver['issued_at'] ?? '—')) ?></td>
                        <td style="text-align: right;">
                            <?php if ($linkable && !$isCurrent): ?>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/sop/' . (int) $ver['id']) ?>">Detail</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>

<?= $this->endSection() ?>