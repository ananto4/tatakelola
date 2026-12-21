<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$isEnabled   = (int) ($settings['enabled'] ?? 0) === 1;
$curProvider = (string) ($settings['api_provider'] ?? 'bot');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Integrasi WhatsApp</h2>
    <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Menghubungkan aplikasi dengan bot WhatsApp (wa-client): pegawai dapat membuat tiket
        helpdesk &amp; mengajukan cuti lewat chat, serta menerima push status tiket dan keputusan
        cuti. Token Bearer dikelola di <code>.env</code> server — panel hanya menampilkan statusnya.
    </p>
    <p style="margin: 0.6rem 0 0;">
        Status modul:
        <?php if ($isEnabled): ?>
            <span class="badge badge-success">AKTIF</span>
        <?php else: ?>
            <span class="badge badge-warning">NONAKTIF</span>
        <?php endif; ?>
        &nbsp;&nbsp;Token keluar (wa.bot.token):
        <?= $tokenOutbound ? '<span class="badge badge-success">terpasang</span>' : '<span class="badge badge-danger">belum</span>' ?>
        &nbsp;&nbsp;Token masuk (wa.api.token):
        <?= $tokenInbound ? '<span class="badge badge-success">terpasang</span>' : '<span class="badge badge-danger">belum</span>' ?>
    </p>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Konfigurasi</h2>
    <form method="post" action="<?= site_url('panel/whatsapp/simpan') ?>">
        <?= csrf_field() ?>
        <label style="display:flex;align-items:flex-start;gap:.5rem;cursor:pointer;margin-bottom:0.9rem;">
            <input type="checkbox" name="enabled" value="1" <?= $isEnabled ? 'checked' : '' ?> style="width:18px;height:18px;margin-top:.15rem;flex:0 0 auto;">
            <span>
                <strong>Aktifkan modul WhatsApp.</strong>
                <span style="display:block;font-size:0.82rem;color:var(--text-muted);margin-top:.15rem;">
                    Bila nonaktif, push keluar dilewati dan endpoint chat menolak pesan dengan sopan.
                </span>
            </span>
        </label>
        <div class="flex wrap gap-2" style="align-items: end; margin-bottom: 0.9rem;">
            <div style="flex: 2 1 280px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">URL API WhatsApp <span style="color:var(--text-muted);">(kosong = pakai .env wa.bot.url)</span></label>
                <input class="form-control" name="api_url" value="<?= esc((string) ($settings['api_url'] ?? ''), 'attr') ?>" maxlength="255" placeholder="mis. http://100.64.24.87:3003">
            </div>
            <div style="flex: 1 1 170px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Provider</label>
                <select class="form-control" name="api_provider">
                    <option value="bot" <?= $curProvider === 'bot' ? 'selected' : '' ?>>wa-client (bot)</option>
                    <option value="fonnte" <?= $curProvider === 'fonnte' ? 'selected' : '' ?>>Fonnte — belum didukung</option>
                    <option value="wablas" <?= $curProvider === 'wablas' ? 'selected' : '' ?>>Wablas — belum didukung</option>
                    <option value="custom" <?= $curProvider === 'custom' ? 'selected' : '' ?>>Custom — belum didukung</option>
                </select>
            </div>
            <div style="flex: 1 1 190px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Nomor uji kirim</label>
                <input class="form-control" name="test_number" value="<?= esc((string) ($settings['test_number'] ?? ''), 'attr') ?>" maxlength="20" placeholder="08xxxxxxxxxx">
            </div>
        </div>
        <button class="btn btn-primary" type="submit">Simpan Pengaturan</button>
    </form>

    <hr style="margin: 1rem 0; border: none; border-top: 1px solid var(--border);">

    <form method="post" action="<?= site_url('panel/whatsapp/uji') ?>" style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;">
        <?= csrf_field() ?>
        <button class="btn btn-outline" type="submit">Kirim Pesan Uji</button>
        <span style="font-size:0.82rem;color:var(--text-muted);">Mengirim pesan tes ke nomor uji di atas (butuh modul aktif + token keluar terpasang).</span>
    </form>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.5rem; font-size: 1.05rem;">Statistik Push Hari Ini</h2>
    <p style="margin:0;font-size:0.9rem;">
        Total upaya: <strong><?= (int) $pushToday ?></strong> &nbsp;·&nbsp;
        Berhasil: <strong><?= (int) $pushOkToday ?></strong> &nbsp;·&nbsp;
        Gagal/dilewati: <strong><?= (int) max(0, $pushToday - $pushOkToday) ?></strong>
    </p>
</section>

<section class="table-wrap">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem; padding: 0 0.25rem;">Riwayat Push — 50 Terakhir</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>Waktu</th>
                <th>Nomor</th>
                <th>Pesan</th>
                <th>Status</th>
                <th>Kode</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
        <?php if (($history ?? []) === []): ?>
            <tr><td colspan="6" style="text-align:center;padding:1.75rem;color:var(--text-muted);">Belum ada riwayat push WhatsApp.</td></tr>
        <?php else: ?>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= esc((string) ($h['created_at'] ?? '-')) ?></td>
                    <td style="white-space:nowrap;"><?= esc((string) ($h['phone'] ?? '-')) ?></td>
                    <td style="max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= esc((string) ($h['message'] ?? ''), 'attr') ?>"><?= esc((string) ($h['message'] ?? '-')) ?></td>
                    <td>
                        <?php if ((int) ($h['ok'] ?? 0) === 1): ?>
                            <span class="badge badge-success">terkirim</span>
                        <?php else: ?>
                            <span class="badge badge-danger">gagal</span>
                        <?php endif; ?>
                    </td>
                    <td><?= esc((string) ($h['http_code'] ?? '-')) ?></td>
                    <td style="max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= esc((string) ($h['error'] ?? ''), 'attr') ?>"><?= esc((string) ($h['error'] ?? '-')) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>