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
    <?php
    $editing       = is_array($editRule ?? null) ? $editRule : null;
    $postedActive  = old('is_active');
    $activeChecked = $postedActive === null
        ? ($editing === null || (int) ($editing['is_active'] ?? 1) === 1)
        : (string) $postedActive === '1';
    ?>
    <h2 style="margin: 0; font-size: 1.15rem;">Jawaban Otomatis Kustom</h2>
    <p style="margin: 0.3rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Aturan <strong>pencocokan persis</strong> (kata kunci &rarr; balasan) ala FAQ untuk chat bot WhatsApp.
        Urutan prioritas ketat: percakapan yang sedang berjalan (alur tiket/cuti) &gt; pemicu transaksi bawaan
        (&quot;buat tiket&quot;/&quot;ajukan cuti&quot;) &gt; kata kunci dan angka menu bawaan (1&ndash;4) &gt;
        <strong>aturan kustom di bawah</strong> &gt; menu fitur default. Aturan tidak pernah menyela percakapan
        aktif; keyword yang bentrok dengan kata bawaan ditolak saat simpan. Keyword dinormalisasi otomatis
        (huruf kecil + spasi tunggal); balasan dikirim apa adanya.
    </p>

    <form method="post" action="<?= site_url('panel/whatsapp/auto-reply/simpan') ?>" style="margin-top: 0.9rem; border: 1px solid var(--border); border-radius: 8px; padding: 0.9rem 1rem; background: #f8fafc;">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) old('id', (int) ($editing['id'] ?? 0)) ?>">
        <strong style="font-size: 0.95rem;"><?= $editing !== null ? 'Edit aturan #' . (int) $editing['id'] : 'Tambah aturan baru' ?></strong>
        <?php if ($editing !== null): ?>
            &nbsp;<a href="<?= site_url('panel/whatsapp') ?>" style="font-size: 0.82rem;">(batal edit)</a>
        <?php endif; ?>
        <div class="flex wrap gap-2" style="align-items: end; margin-top: 0.6rem;">
            <div style="flex: 1 1 220px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Keyword pemicu <span style="color: var(--text-muted);">(dicocokkan persis setelah normalisasi)</span></label>
                <input class="form-control" name="keyword" value="<?= esc((string) old('keyword', (string) ($editing['keyword'] ?? ''))) ?>" maxlength="100" required placeholder="mis. jam operasional">
            </div>
            <div style="flex: 3 1 320px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Balasan bot <span style="color: var(--text-muted);">(maks 1000 karakter)</span></label>
                <textarea class="form-control" name="reply" rows="3" maxlength="1000" required placeholder="Teks yang dibalas bot saat pegawai mengirim keyword ini secara persis."><?= esc((string) old('reply', (string) ($editing['reply'] ?? ''))) ?></textarea>
            </div>
            <input type="hidden" name="is_active" value="0">
            <label style="display: flex; align-items: center; gap: .4rem; font-size: .86rem; padding-bottom: .45rem;">
                <input type="checkbox" name="is_active" value="1" <?= $activeChecked ? 'checked' : '' ?> style="width: 17px; height: 17px;">
                Aktif
            </label>
            <button class="btn btn-primary" type="submit"><?= $editing !== null ? 'Simpan Perubahan' : 'Tambah Aturan' ?></button>
        </div>
        <p style="margin: 0.55rem 0 0; font-size: 0.78rem; color: var(--text-muted);">
            Kata bawaan tidak bisa dijadikan keyword: batal/menu/bantuan/help/cancel, angka 1&ndash;4, intent layanan
            (cuti/helpdesk/keluar/data beserta sinonimnya), serta pemicu transaksi. Tombol <strong>Uji</strong> pada
            tabel mengirim pratinjau balasan ke nomor uji &mdash; pesan WhatsApp sungguhan.
        </p>
    </form>

    <?php if (($autoReplies ?? []) === []): ?>
        <p style="margin: 0.9rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Belum ada aturan kustom &mdash; tambahkan lewat formulir di atas. Contoh: keyword
            &quot;jam operasional&quot; dibalas dengan &quot;Jam kerja: Senin&ndash;Kamis 08.00&ndash;16.00, Jumat 08.00&ndash;17.00.&quot;
        </p>
    <?php else: ?>
        <div class="table-wrap" style="margin-top: 0.9rem;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Keyword</th>
                        <th>Balikan</th>
                        <th>Status</th>
                        <th style="text-align: right;">Dipakai</th>
                        <th>Diperbarui</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($autoReplies as $rule): $rid = (int) $rule['id']; $isEditingRow = $editing !== null && $rid === (int) $editing['id']; ?>
                    <tr<?= $isEditingRow ? ' style="background: #eef4fb;"' : '' ?>>
                        <td><code><?= esc((string) $rule['keyword']) ?></code></td>
                        <td style="max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= esc((string) $rule['reply'], 'attr') ?>"><?= esc((string) $rule['reply']) ?></td>
                        <td>
                            <?php if ((int) $rule['is_active'] === 1): ?>
                                <span class="badge badge-success">aktif</span>
                            <?php else: ?>
                                <span class="badge">nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;"><?= (int) $rule['hits'] ?></td>
                        <td style="white-space: nowrap; font-size: .85rem;"><?= esc((string) ($rule['updated_at'] ?: $rule['created_at'] ?: '-')) ?></td>
                        <td>
                            <div style="display: flex; gap: .35rem; flex-wrap: wrap; align-items: center;">
                                <form method="post" action="<?= site_url('panel/whatsapp/auto-reply/toggle/' . $rid) ?>" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit"><?= (int) $rule['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                                <a class="btn btn-outline btn-sm" href="<?= site_url('panel/whatsapp') ?>?edit=<?= $rid ?>">Edit</a>
                                <form method="post" action="<?= site_url('panel/whatsapp/auto-reply/uji/' . $rid) ?>" style="display: inline;" onsubmit="return confirm('Kirim pratinjau balasan aturan ini ke nomor uji? Pesan WhatsApp sungguhan akan terkirim.');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit">Uji</button>
                                </form>
                                <form method="post" action="<?= site_url('panel/whatsapp/auto-reply/hapus/' . $rid) ?>" style="display: inline;" onsubmit="return confirm('Hapus aturan ini secara permanen?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Menu Kustom (Nomor 5+)</h2>
    <p style="margin: 0.3rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Menu dinamis yang bisa dikelola admin. Menu sistem (1&ndash;4: cuti, helpdesk, keluar, data) tetap
        hardcoded untuk keamanan. Item di bawah ini muncul otomatis di menu fallback bot (nomor 5 ke atas).
        Pegawai cukup membalas dengan angka menu untuk menjalankan aksi (kirim link atau teks).
    </p>

    <form method="post" action="<?= site_url('panel/whatsapp/menu/simpan') ?>" style="margin-top: 0.9rem; border: 1px solid var(--border); border-radius: 8px; padding: 0.9rem 1rem; background: #f8fafc;">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) old('id', 0) ?>">
        <strong style="font-size: 0.95rem;">Tambah / Edit item menu</strong>
        <div class="flex wrap gap-2" style="align-items: end; margin-top: 0.6rem;">
            <div style="flex: 0 1 100px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Nomor <span style="color: var(--text-muted);">(min 5)</span></label>
                <input type="number" class="form-control" name="menu_number" value="<?= esc((string) old('menu_number', (string) ($nextMenuNo ?? 5))) ?>" min="5" max="99" required>
            </div>
            <div style="flex: 2 1 200px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Label menu</label>
                <input class="form-control" name="label" value="<?= esc((string) old('label', '')) ?>" maxlength="100" required placeholder="mis. Permintaan ATK">
            </div>
            <div style="flex: 1 1 120px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Tipe aksi</label>
                <select class="form-control" name="action_type">
                    <option value="text" <?= old('action_type', 'text') === 'text' ? 'selected' : '' ?>>Teks</option>
                    <option value="link" <?= old('action_type') === 'link' ? 'selected' : '' ?>>Link (URL)</option>
                </select>
            </div>
            <div style="flex: 3 1 280px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Nilai aksi <span style="color: var(--text-muted);">(URL atau teks balasan)</span></label>
                <input class="form-control" name="action_value" value="<?= esc((string) old('action_value', '')) ?>" maxlength="1000" required placeholder="mis. https://... atau teks informasi">
            </div>
            <div style="flex: 0 1 80px;">
                <label class="form-label" style="display: block; margin-bottom: .3rem;">Urut</label>
                <input type="number" class="form-control" name="sort_order" value="<?= esc((string) old('sort_order', '0')) ?>">
            </div>
            <input type="hidden" name="is_active" value="0">
            <label style="display: flex; align-items: center; gap: .4rem; font-size: .86rem; padding-bottom: .45rem;">
                <input type="checkbox" name="is_active" value="1" <?= old('is_active', '1') === '1' ? 'checked' : '' ?> style="width: 17px; height: 17px;">
                Aktif
            </label>
            <button class="btn btn-primary" type="submit">Simpan Menu</button>
        </div>
        <p style="margin: 0.55rem 0 0; font-size: 0.78rem; color: var(--text-muted);">
            Nomor 1&ndash;4 tidak bisa dipakai (dipesan untuk menu sistem). Untuk aksi <strong>link</strong>, nilai aksi harus URL lengkap (http/https).
        </p>
    </form>

    <?php if (($menuItems ?? []) === []): ?>
        <p style="margin: 0.9rem 0 0; font-size: 0.9rem; color: var(--text-muted);">
            Belum ada menu kustom &mdash; tambahkan lewat formulir di atas. Contoh: nomor 5, label
            &quot;Permintaan ATK&quot;, tipe <strong>link</strong>, nilai
            &quot;https://kelola.pa-sengkang.go.id/panel/persediaan/katalog&quot;.
        </p>
    <?php else: ?>
        <div class="table-wrap" style="margin-top: 0.9rem;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Label</th>
                        <th>Tipe</th>
                        <th>Nilai Aksi</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($menuItems as $item): $mid = (int) $item['id']; ?>
                    <tr>
                        <td><strong><?= (int) $item['menu_number'] ?></strong></td>
                        <td><?= esc((string) $item['label']) ?></td>
                        <td>
                            <?php if ($item['action_type'] === 'link'): ?>
                                <span class="badge badge-success">link</span>
                            <?php else: ?>
                                <span class="badge">teks</span>
                            <?php endif; ?>
                        </td>
                        <td style="max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= esc((string) $item['action_value'], 'attr') ?>">
                            <code><?= esc((string) $item['action_value']) ?></code>
                        </td>
                        <td>
                            <?php if ((int) $item['is_active'] === 1): ?>
                                <span class="badge badge-success">aktif</span>
                            <?php else: ?>
                                <span class="badge">nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display: flex; gap: .35rem; flex-wrap: wrap; align-items: center;">
                                <form method="post" action="<?= site_url('panel/whatsapp/menu/toggle/' . $mid) ?>" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-outline btn-sm" type="submit"><?= (int) $item['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                                <form method="post" action="<?= site_url('panel/whatsapp/menu/hapus/' . $mid) ?>" style="display: inline;" onsubmit="return confirm('Hapus menu nomor <?= (int) $item['menu_number'] ?> ini secara permanen?');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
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