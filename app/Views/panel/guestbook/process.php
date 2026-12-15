<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.8rem; font-size: 1.15rem;">Detail Kunjungan</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem; font-size: 0.92rem;">
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Nama Tamu</div><strong><?= esc((string) $visit['visitor_name']) ?></strong></div>
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Instansi</div><?= esc((string) ($visit['organization'] ?? '-')) ?></div>
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Telepon</div><?= esc((string) ($visit['phone'] ?? '-')) ?></div>
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Jenis / Jumlah</div><?= esc((string) ($visit['visitor_type'] ?? '')) ?> / <?= (int) ($visit['party_count'] ?? 1) ?> orang</div>
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Tujuan</div><?= esc((string) ($visit['purpose_name'] ?? '-')) ?><?= (string) ($visit['purpose_text'] ?? '') !== '' ? ' — ' . esc((string) $visit['purpose_text']) : '' ?></div>
        <div><div style="color: var(--text-muted); font-size: 0.8rem;">Waktu Catat</div><?= esc((string) ($visit['created_at'] ?? '-')) ?> WITA (<?= ($visit['source'] ?? '') === 'publik' ? 'Form QR' : 'Petugas' ?>)</div>
        <?php if (($visit['distance_m'] ?? null) !== null): ?>
            <div><div style="color: var(--text-muted); font-size: 0.8rem;">Jarak GPS</div>±<?= (int) $visit['distance_m'] ?> meter dari kantor</div>
        <?php endif; ?>
        <?php if ((string) ($visit['vehicle_plate'] ?? '') !== ''): ?>
            <div><div style="color: var(--text-muted); font-size: 0.8rem;">Plat Kendaraan</div><?= esc((string) $visit['vehicle_plate']) ?></div>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.3rem; font-size: 1.15rem;">Pilih Pegawai yang Ditemui</h2>
    <p style="margin: 0 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Bila pegawai dipilih, notifikasi inbox/FCM terkirim dan pegawai diminta mengonfirmasi pertemuan.
        Bila tanpa pegawai, kunjungan tetap dicatat selesai diproses.
    </p>

    <form method="post" action="<?= site_url('panel/buku-tamu/' . (int) $visit['id'] . '/proses') ?>">
        <?= csrf_field() ?>
        <div style="max-width: 520px;">
            <label class="form-label" for="employee_id">Pegawai</label>
            <select class="form-control" id="employee_id" name="employee_id">
                <option value="0">— Tanpa pegawai (tetap dicatat) —</option>
                <?php foreach ($employees as $e): ?>
                    <?php $label = trim(((string) ($e['front_title'] ?? '')) . ' ' . (string) $e['full_name'] . ' ' . trim((string) ($e['back_title'] ?? ''))); ?>
                    <option value="<?= (int) $e['id'] ?>"><?= esc($label) ?><?= (string) ($e['position_name'] ?? '') !== '' ? ' — ' . esc((string) $e['position_name']) : '' ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex gap-1" style="margin-top: 1.25rem;">
            <button class="btn btn-primary" type="submit">Teruskan / Catat</button>
            <a class="btn btn-outline" href="<?= site_url('panel/buku-tamu') ?>">Kembali</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>
