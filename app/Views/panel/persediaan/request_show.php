<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$qty = static fn ($v): string => \App\Libraries\StockService::qty($v);
$statusLabel = ($statusLabels ?? [])[$request['status']] ?? (string) ($request['status'] ?? '');
$canManage = ! empty($canManage);
$isDraft = ($request['status'] ?? '') === 'draft';
$isSubmitted = in_array($request['status'] ?? '', ['submitted', 'reserved', 'partially_issued'], true);
$activeAllocations = array_filter($allocations ?? [], static fn ($a) => in_array($a['status'] ?? '', ['reserved', 'partially_issued'], true));
?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Bon Permintaan Persediaan</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Nomor: <strong><?= esc((string) ($request['number_text'] ?? 'Belum diterbitkan')) ?></strong>
                &bull; Status: <span class="badge badge-primary"><?= esc((string) $statusLabel) ?></span>
            </p>
        </div>
        <div class="flex gap-1">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/bon/pdf') ?>">Bon PDF</a>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/bon/word') ?>">Bon Word</a>
            <?php if (($issues ?? []) !== []): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/tanda-terima/pdf') ?>">Tanda Terima PDF</a>
                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/tanda-terima/word') ?>">Tanda Terima Word</a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.5rem 1.5rem; margin-top: 1rem; font-size: 0.92rem;">
        <div><strong>Tanggal Permintaan:</strong> <?= esc((string) ($request['request_date'] ?? '-')) ?></div>
        <div><strong>Dibutuhkan:</strong> <?= esc((string) ($request['needed_date'] ?? '-')) ?></div>
        <div><strong>Peminta:</strong> <?= esc((string) ($request['requester_name'] ?? '-')) ?><?= ! empty($request['requester_position']) ? ' — ' . esc((string) $request['requester_position']) : '' ?></div>
        <div><strong>Penerima:</strong> <?= esc((string) ($request['receiver_name'] ?? $request['requester_name'] ?? '-')) ?></div>
        <div><strong>Gudang:</strong> <?= esc((string) ($request['location_name'] ?? '-')) ?></div>
        <div><strong>Diverifikasi oleh:</strong> <?= esc((string) ($request['verified_by_name'] ?? '-')) ?></div>
    </div>
    <?php if (! empty($request['purpose_text'])): ?><p style="margin-top: 0.75rem;"><strong>Keperluan:</strong> <?= esc((string) $request['purpose_text']) ?></p><?php endif; ?>
    <?php if (! empty($request['reject_reason'])): ?><div class="alert alert-danger" style="margin-top: 0.75rem;">Ditolak: <?= esc((string) $request['reject_reason']) ?></div><?php endif; ?>
    <?php if (! empty($request['cancel_reason'])): ?><div class="alert alert-warning" style="margin-top: 0.75rem;">Dibatalkan: <?= esc((string) $request['cancel_reason']) ?></div><?php endif; ?>

    <div class="table-wrap" style="margin-top: 1rem;">
        <table class="data-table">
            <thead><tr><th>No</th><th>Barang</th><th>Diminta</th><th>Disetujui</th><th>Dikeluarkan</th><th>Dikembalikan</th><th>Status Baris</th></tr></thead>
            <tbody>
                <?php if (($lines ?? []) === []): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">Belum ada item.</td></tr>
                <?php else: ?>
                    <?php foreach ($lines as $idx => $line): ?>
                        <tr>
                            <td><?= esc((string) ($idx + 1)) ?></td>
                            <td>
                                <strong><?= esc((string) ($line['item_name_snapshot'] ?? '')) ?></strong><br>
                                <span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($line['item_code_snapshot'] ?? '')) ?></span>
                                <?php if (($line['item_source'] ?? 'master') === 'new'): ?>
                                    <?php $ps = (string) ($line['proposal_status'] ?? 'pending'); ?>
                                    <?php $psLabel = ['pending' => 'Barang baru — menunggu keputusan', 'mapped' => 'Barang baru — dipetakan ke master', 'approved' => 'Barang baru — dibuat di master', 'rejected' => 'Barang baru — ditolak'][$ps] ?? $ps; ?>
                                    <br><span class="badge <?= $ps === 'rejected' ? 'badge-danger' : ($ps === 'pending' ? 'badge-warning' : 'badge-success') ?>"><?= esc($psLabel) ?></span>
                                    <?php if (! empty($line['proposal_note'])): ?><br><span style="color: var(--text-muted); font-size: 0.8rem;"><?= esc((string) $line['proposal_note']) ?></span><?php endif; ?>
                                <?php endif; ?>
                                <?php if (! empty($line['requested_name']) && ($line['item_source'] ?? 'master') === 'master'): ?><br><span style="color: var(--text-muted); font-size: 0.8rem;">Usulan awal: <?= esc((string) $line['requested_name']) ?></span><?php endif; ?>
                            </td>
                            <td><?= esc($qty($line['qty_requested'] ?? 0)) ?> <?= esc((string) ($line['unit_snapshot'] ?? '')) ?></td>
                            <td><?= esc($qty($line['qty_approved'] ?? 0)) ?></td>
                            <td><?= esc($qty($line['qty_issued'] ?? 0)) ?></td>
                            <td><?= esc($qty($line['qty_returned'] ?? 0)) ?></td>
                            <td><?= esc((string) ($line['status'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($isDraft): ?>
        <div class="flex gap-1" style="margin-top: 1rem;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/edit') ?>">Ubah Draft</a>
        </div>
    <?php endif; ?>
</section>

<?php if ($isDraft): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Ajukan Bon</h3>
    <p style="color: var(--text-muted); font-size: 0.9rem;">Nomor bon diterbitkan saat diajukan dan terkunci. Pengurus persediaan menerima notifikasi.</p>
    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/ajukan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="submit_number_mode">Nomor Bon</label>
                <select class="form-control" id="submit_number_mode" name="number_mode" onchange="document.getElementById('submit-manual').style.display=this.value==='auto'?'none':'block';document.getElementById('submit-auto').style.display=this.value==='auto'?'block':'none';">
                    <option value="manual">Manual</option>
                    <option value="auto">Otomatis (dari pola)</option>
                </select>
            </div>
            <div id="submit-manual">
                <label class="form-label" for="submit_number_text">Isi Nomor Manual</label>
                <input class="form-control" id="submit_number_text" name="number_text" type="text" placeholder="Contoh: BON/2026/001">
            </div>
            <div id="submit-auto" style="display: none;">
                <label class="form-label" for="submit_pattern_id">Pola Penomoran</label>
                <select class="form-control" id="submit_pattern_id" name="number_pattern_id">
                    <option value="">— Pilih pola —</option>
                    <?php foreach ($patterns ?? [] as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc((string) ($p['name'] ?? $p['code'] ?? ('Pola #' . $p['id']))) ?> — <?= esc((string) ($p['template'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <button class="btn btn-primary" type="submit" style="margin-top: 1rem;">Ajukan Bon</button>
    </form>
</section>
<?php endif; ?>

<?php
$pendingProposals = array_values(array_filter($lines ?? [], static fn ($l) => ($l['item_source'] ?? 'master') === 'new' && ($l['proposal_status'] ?? 'none') === 'pending'));
?>
<?php if ($canManage && $isSubmitted && $pendingProposals !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Keputusan Barang Belum Terdaftar</h3>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Barang berikut belum ada di daftar barang persediaan. Petakan ke barang master yang sudah ada (hindari duplikat), buat sebagai barang baru,
        atau tolak. Setelah dipetakan/dibuat, klik <em>Siapkan Barang</em>; bila stoknya belum ada, kekurangan masuk Usulan Pembelian.
    </p>
    <?php foreach ($pendingProposals as $line): ?>
        <div class="card" style="margin: 0 0 1rem; padding: 1rem;">
            <p style="margin: 0 0 0.75rem;">
                <strong><?= esc((string) ($line['item_name_snapshot'] ?? '')) ?></strong>
                — <?= esc($qty($line['qty_requested'] ?? 0)) ?> <?= esc((string) ($line['unit_snapshot'] ?? '')) ?>
                <?php if (! empty($line['requested_category'])): ?><span class="badge badge-primary"><?= esc((string) $line['requested_category']) ?></span><?php endif; ?>
            </p>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem;">
                <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/usulan/' . (int) $line['id']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="decision" value="map">
                    <label class="form-label" for="map-<?= (int) $line['id'] ?>">Petakan ke barang master</label>
                    <select class="form-control" id="map-<?= (int) $line['id'] ?>" name="map_item_id" required>
                        <option value="">— Pilih barang —</option>
                        <?php foreach ($items ?? [] as $it): ?>
                            <option value="<?= (int) $it['id'] ?>"><?= esc((string) $it['name']) ?> (<?= esc((string) $it['code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.5rem;">Petakan</button>
                </form>

                <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/usulan/' . (int) $line['id']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="decision" value="create">
                    <label class="form-label" for="new-name-<?= (int) $line['id'] ?>">Buat barang baru di master</label>
                    <input class="form-control" id="new-name-<?= (int) $line['id'] ?>" name="new_item_name" type="text" value="<?= esc((string) ($line['requested_name'] ?? $line['item_name_snapshot'] ?? ''), 'attr') ?>" required>
                    <div class="flex gap-1" style="margin-top: 0.5rem;">
                        <input class="form-control" name="new_item_code" type="text" placeholder="Kode (kosong = otomatis)" aria-label="Kode barang baru">
                        <input class="form-control" name="new_item_unit" type="text" value="<?= esc((string) ($line['requested_unit'] ?? $line['unit_snapshot'] ?? 'pcs'), 'attr') ?>" placeholder="Satuan" aria-label="Satuan barang baru">
                    </div>
                    <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.5rem;">Buat Barang Baru</button>
                </form>

                <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/usulan/' . (int) $line['id']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="decision" value="reject">
                    <label class="form-label" for="rej-<?= (int) $line['id'] ?>">Tolak usulan barang</label>
                    <input class="form-control" id="rej-<?= (int) $line['id'] ?>" name="note" type="text" placeholder="Alasan penolakan">
                    <button class="btn btn-outline btn-sm" type="submit" style="margin-top: 0.5rem; color: var(--danger); border-color: #fecaca;">Tolak Baris</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($canManage && $isSubmitted): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Verifikasi Pengurus</h3>
    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/verifikasi') ?>">
        <?= csrf_field() ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Barang</th><th>Diminta</th><th>Sudah Dikeluarkan</th><th>Jumlah Disetujui</th></tr></thead>
                <tbody>
                    <?php foreach ($lines as $line): ?>
                        <tr>
                            <td><?= esc((string) ($line['item_name_snapshot'] ?? '')) ?></td>
                            <td><?= esc($qty($line['qty_requested'] ?? 0)) ?></td>
                            <td><?= esc($qty($line['qty_issued'] ?? 0)) ?></td>
                            <td><input class="form-control" type="number" step="0.001" min="0" name="qty_approved[<?= (int) $line['id'] ?>]" value="<?= esc((string) ($line['qty_approved'] ?? 0), 'attr') ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.75rem;">Simpan Verifikasi</button>
    </form>

    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/siapkan') ?>" style="margin-top: 1rem;">
        <?= csrf_field() ?>
        <button class="btn btn-outline btn-sm" type="submit">Siapkan Barang (Reservasi FEFO/FIFO)</button>
    </form>

    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/tolak') ?>" style="margin-top: 1rem;">
        <?= csrf_field() ?>
        <div style="display: flex; gap: 0.5rem; align-items: end; flex-wrap: wrap;">
            <div style="flex: 1 1 320px;">
                <label class="form-label" for="reject_reason">Alasan Penolakan (wajib)</label>
                <input class="form-control" id="reject_reason" name="reject_reason" type="text" required>
            </div>
            <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Tolak Bon</button>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if (($allocations ?? []) !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Alokasi Batch (Reservasi)</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Barang</th><th>Batch</th><th>Kedaluwarsa</th><th>Direservasi</th><th>Dikeluarkan</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($allocations as $a): ?>
                    <tr>
                        <td><?= esc((string) ($a['item_name_snapshot'] ?? '')) ?></td>
                        <td><code><?= esc((string) ($a['batch_code'] ?? ('#' . $a['batch_id']))) ?></code></td>
                        <td><?= esc((string) ($a['expiry_date'] ?? '-')) ?></td>
                        <td><?= esc($qty($a['qty_reserved'] ?? 0)) ?></td>
                        <td><?= esc($qty($a['qty_issued'] ?? 0)) ?></td>
                        <td><?= esc((string) ($a['status'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if (($needs ?? []) !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Kekurangan Stok (Usulan Pembelian)</h3>
    <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0;">
        Barang yang belum tersedia saat bon disiapkan. Penerimaan barang dengan barang yang sama akan memenuhi usulan ini dan mereservasi bon otomatis.
    </p>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Barang</th><th>Kurang</th><th>Sudah Diterima</th><th>Status</th><th>Referensi Pengadaan</th></tr></thead>
            <tbody>
                <?php foreach ($needs as $n): ?>
                    <tr>
                        <td><?= esc((string) ($n['item_name'] ?? '')) ?> <span style="color: var(--text-muted); font-size: 0.85rem;"><?= esc((string) ($n['item_code'] ?? '')) ?></span></td>
                        <td><?= esc($qty($n['qty_needed'] ?? 0)) ?> <?= esc((string) ($n['unit'] ?? '')) ?></td>
                        <td><?= esc($qty($n['qty_received'] ?? 0)) ?></td>
                        <td><?= esc((string) (['open' => 'Belum Dibeli', 'in_purchase' => 'Dalam Pembelian', 'received' => 'Sudah Diterima', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan'][$n['status'] ?? ''] ?? ($n['status'] ?? ''))) ?></td>
                        <td><?= esc((string) ($n['purchase_ref'] ?? '-')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($canManage && $activeAllocations !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Keluarkan Barang &amp; Terbitkan Tanda Terima</h3>
    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/keluarkan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="issue_date">Tanggal Pengeluaran *</label>
                <input class="form-control" id="issue_date" name="issue_date" type="date" required value="<?= esc(date('Y-m-d'), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="received_by_employee_id">Penerima</label>
                <select class="form-control" id="received_by_employee_id" name="received_by_employee_id">
                    <option value="">— Peminta/penerima pada bon —</option>
                    <?php foreach ($employees ?? [] as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>"><?= esc((string) ($emp['display_name'] ?? $emp['full_name'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="received_by_name">Nama Penerima (bila manual)</label>
                <input class="form-control" id="received_by_name" name="received_by_name" type="text" value="<?= esc((string) ($request['receiver_name'] ?? ''), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="issue_number_mode">Nomor Bukti Pengeluaran</label>
                <select class="form-control" id="issue_number_mode" name="number_mode" onchange="document.getElementById('issue-manual').style.display=this.value==='auto'?'none':'block';document.getElementById('issue-auto').style.display=this.value==='auto'?'block':'none';">
                    <option value="manual">Manual</option>
                    <option value="auto">Otomatis (dari pola)</option>
                </select>
            </div>
            <div id="issue-manual">
                <label class="form-label" for="issue_number_text">Isi Nomor Manual</label>
                <input class="form-control" id="issue_number_text" name="number_text" type="text" placeholder="Contoh: OUT/2026/001">
            </div>
            <div id="issue-auto" style="display: none;">
                <label class="form-label" for="issue_pattern_id">Pola Penomoran</label>
                <select class="form-control" id="issue_pattern_id" name="number_pattern_id">
                    <option value="">— Pilih pola —</option>
                    <?php foreach ($patterns ?? [] as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc((string) ($p['name'] ?? $p['code'] ?? ('Pola #' . $p['id']))) ?> — <?= esc((string) ($p['template'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="grid-column: 1 / -1;">
                <label class="form-label" for="issue_notes">Keterangan Pengeluaran</label>
                <input class="form-control" id="issue_notes" name="notes" type="text">
            </div>
        </div>

        <div class="table-wrap" style="margin-top: 1rem;">
            <table class="data-table">
                <thead><tr><th>Barang / Batch</th><th>Direservasi</th><th>Jumlah Dikeluarkan</th></tr></thead>
                <tbody>
                    <?php foreach ($activeAllocations as $a): ?>
                        <tr>
                            <td><?= esc((string) ($a['item_name_snapshot'] ?? '')) ?><br><span style="color: var(--text-muted); font-size: 0.85rem;">Batch <code><?= esc((string) ($a['batch_code'] ?? ('#' . $a['batch_id']))) ?></code></span></td>
                            <td><?= esc($qty($a['qty_reserved'] ?? 0)) ?></td>
                            <td><input class="form-control" type="number" step="0.001" min="0" name="alloc_qty[<?= (int) $a['id'] ?>]" placeholder="0"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary" type="submit" style="margin-top: 1rem;">Posting Pengeluaran</button>
    </form>
</section>
<?php endif; ?>

<?php if (($issues ?? []) !== []): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Bukti Pengeluaran / Tanda Terima</h3>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Nomor Bukti</th><th>Tanggal</th><th>Dikeluarkan Oleh</th><th>Diterima Oleh</th></tr></thead>
            <tbody>
                <?php foreach ($issues as $issue): ?>
                    <tr>
                        <td><code><?= esc((string) ($issue['number_text'] ?? ('#' . $issue['id']))) ?></code></td>
                        <td><?= esc((string) ($issue['issue_date'] ?? '-')) ?></td>
                        <td><?= esc((string) ($issue['issued_by_name'] ?? '-')) ?></td>
                        <td><?= esc((string) ($issue['received_by_name'] ?? '-')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($canManage && (($issues ?? []) !== [])): ?>
<section class="card" style="margin-bottom: 1.25rem;">
    <h3 style="margin-top: 0;">Catat Pengembalian Barang</h3>
    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/kembalikan') ?>">
        <?= csrf_field() ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div>
                <label class="form-label" for="return_date">Tanggal Pengembalian</label>
                <input class="form-control" id="return_date" name="return_date" type="date" value="<?= esc(date('Y-m-d'), 'attr') ?>">
            </div>
            <div>
                <label class="form-label" for="return_notes">Keterangan</label>
                <input class="form-control" id="return_notes" name="notes" type="text">
            </div>
        </div>
        <div class="table-wrap" style="margin-top: 1rem;">
            <table class="data-table">
                <thead><tr><th>Barang</th><th>Dikeluarkan</th><th>Sudah Dikembalikan</th><th>Qty Dikembalikan Sekarang</th></tr></thead>
                <tbody>
                    <?php foreach ($lines as $line): ?>
                        <tr>
                            <td><?= esc((string) ($line['item_name_snapshot'] ?? '')) ?></td>
                            <td><?= esc($qty($line['qty_issued'] ?? 0)) ?></td>
                            <td><?= esc($qty($line['qty_returned'] ?? 0)) ?></td>
                            <td><input class="form-control" type="number" step="0.001" min="0" name="return_qty[<?= (int) $line['id'] ?>]" placeholder="0"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-outline btn-sm" type="submit" style="margin-top: 0.75rem;">Catat Pengembalian</button>
    </form>
</section>
<?php endif; ?>

<?php if (! in_array($request['status'] ?? '', ['fulfilled', 'cancelled', 'rejected'], true)): ?>
<section class="card">
    <h3 style="margin-top: 0;">Batalkan Bon</h3>
    <form method="post" action="<?= site_url('panel/persediaan/permintaan/' . (int) $request['id'] . '/batalkan') ?>">
        <?= csrf_field() ?>
        <div style="display: flex; gap: 0.5rem; align-items: end; flex-wrap: wrap;">
            <div style="flex: 1 1 320px;">
                <label class="form-label" for="cancel_reason">Alasan Pembatalan</label>
                <input class="form-control" id="cancel_reason" name="cancel_reason" type="text">
            </div>
            <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger); border-color: #fecaca;">Batalkan Bon</button>
        </div>
        <p style="font-size: 0.84rem; color: var(--text-muted); margin-top: 0.5rem;">Reservasi batch akan dilepas. Nomor yang sudah terbit tidak dihapus.</p>
    </form>
</section>
<?php endif; ?>

<?= $this->endSection() ?>
