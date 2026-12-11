<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$labels = [
    'role.create' => 'Peran dibuat',
    'role.update' => 'Peran diubah',
    'role.delete' => 'Peran dihapus',
    'user.create' => 'Akun dibuat',
    'user.roles'  => 'Peran akun diubah',
    'org.unit.create' => 'Unit kerja dibuat',
    'org.unit.update' => 'Unit kerja diubah',
    'org.unit.delete' => 'Unit kerja dihapus',
    'org.position.create' => 'Jabatan dibuat',
    'org.position.update' => 'Jabatan diubah',
    'org.position.delete' => 'Jabatan dihapus',
    'delegation.create' => 'Penunjukan Plt/Plh/delegasi dibuat',
    'delegation.update' => 'Penunjukan Plt/Plh/delegasi diubah',
    'delegation.deactivate' => 'Penunjukan Plt/Plh/delegasi dinonaktifkan',
    'delegation.delete' => 'Penunjukan Plt/Plh/delegasi dihapus',
    'user.denied' => 'Percobaan ditolak (di luar hak akses)',
];
$query = static fn (int $p): string => site_url('panel/audit') . '?' . http_build_query(['action' => $action, 'page' => $p]);
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Log Audit</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Riwayat perubahan peran, permission, dan hak akses akun. <?= (int) $total ?> catatan.
            </p>
        </div>
    </div>

    <form method="get" action="<?= site_url('panel/audit') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 0 1 260px;">
            <label class="form-label" for="action" style="display: block; margin-bottom: 0.3rem;">Jenis</label>
            <select class="form-control" id="action" name="action">
                <option value="">Semua</option>
                <option value="role." <?= $action === 'role.' ? 'selected' : '' ?>>Peran</option>
                <option value="user." <?= $action === 'user.' ? 'selected' : '' ?>>Akun pengguna</option>
                <option value="org." <?= $action === 'org.' ? 'selected' : '' ?>>Organisasi (unit & jabatan)</option>
                <option value="delegation." <?= $action === 'delegation.' ? 'selected' : '' ?>>Plt / Plh & delegasi</option>
            </select>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">Terapkan</button>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Sasaran</th><th>Rincian</th><th>IP</th></tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="6" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">Belum ada catatan.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td style="white-space: nowrap;"><?= esc((string) $r['created_at']) ?></td>
                        <td><?= esc((string) ($r['actor_name'] ?: '-')) ?></td>
                        <td><?= esc($labels[$r['action']] ?? (string) $r['action']) ?></td>
                        <td><?= esc(trim((string) $r['target_type'] . ' #' . (string) $r['target_id'])) ?></td>
                        <td style="max-width: 420px; word-break: break-word; font-size: 0.82rem;"><code><?= esc((string) ($r['details'] ?? '')) ?></code></td>
                        <td><?= esc((string) ($r['ip_address'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?php if ($pages > 1): ?>
    <div class="flex gap-1" style="margin-top: 1rem; align-items: center;">
        <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= esc($query($page - 1), 'attr') ?>">&larr; Sebelumnya</a><?php endif; ?>
        <span style="font-size: 0.86rem; color: var(--text-muted);">Halaman <?= (int) $page ?> dari <?= (int) $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="<?= esc($query($page + 1), 'attr') ?>">Berikutnya &rarr;</a><?php endif; ?>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>