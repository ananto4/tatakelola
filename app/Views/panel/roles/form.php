<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$isEdit = ($mode ?? 'create') === 'edit';
$r      = $role ?? [];
$errors = session()->getFlashdata('errors') ?? [];
$action = $isEdit
    ? site_url('panel/peran/' . (int) $r['id'] . '/update')
    : site_url('panel/peran/simpan');

$old = static fn (string $k, string $d = ''): string => esc((string) (old($k) ?? $d), 'attr');

$oldPerms = old('permissions');
$selected = is_array($oldPerms) ? $oldPerms : ($checked ?? []);
$locked   = ! empty($isAdminRole);
?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul style="margin: 0; padding-left: 1.2rem;">
            <?php foreach ($errors as $err): ?><li><?= esc((string) $err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= esc($action, 'attr') ?>">
    <?= csrf_field() ?>

    <section class="card" style="margin-bottom: 1.25rem;">
        <div class="flex-between wrap gap-2" style="margin-bottom: 1.25rem;">
            <h2 style="margin: 0; font-size: 1.1rem;"><?= $isEdit ? 'Atur Peran' : 'Peran Baru' ?></h2>
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/peran') ?>">&larr; Kembali</a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem;">
            <div class="form-group">
                <label class="form-label" for="code">Kode Peran *</label>
                <?php if ($isEdit): ?>
                    <input class="form-control" id="code" type="text" value="<?= esc((string) $r['code'], 'attr') ?>" disabled>
                <?php else: ?>
                    <input class="form-control" id="code" name="code" type="text" value="<?= $old('code') ?>" required
                           pattern="[a-z][a-z0-9_]{2,49}" placeholder="mis. petugas_atk" autocomplete="off">
                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.25rem;">Huruf kecil, angka, garis bawah. Tidak bisa diubah setelah dibuat.</div>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="name">Nama Peran *</label>
                <input class="form-control" id="name" name="name" type="text" value="<?= $old('name', (string) ($r['name'] ?? '')) ?>" required maxlength="100">
            </div>

            <div class="form-group" style="grid-column: 1 / -1;">
                <label class="form-label" for="description">Deskripsi</label>
                <input class="form-control" id="description" name="description" type="text" value="<?= $old('description', (string) ($r['description'] ?? '')) ?>" maxlength="255">
            </div>
        </div>
    </section>

    <section class="card" style="margin-bottom: 1.25rem;">
        <h3 style="margin: 0 0 0.35rem; font-size: 1.05rem;">Permission</h3>
        <?php if ($locked): ?>
            <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
                Peran Administrator selalu memegang seluruh permission dan tidak dapat diubah.
            </p>
        <?php elseif (empty($actorIsAdmin)): ?>
            <p style="margin: 0 0 0.85rem; font-size: 0.88rem; color: var(--text-secondary);">
                Anda hanya dapat memberikan permission yang Anda miliki sendiri. Permission lain ditampilkan terkunci.
            </p>
        <?php endif; ?>

        <?php foreach ($byModule as $module => $perms): ?>
            <fieldset style="border: 1px solid var(--border); border-radius: 8px; padding: 0.75rem 1rem; margin: 0 0 0.85rem;">
                <legend style="font-weight: 700; padding: 0 0.4rem;"><?= esc((string) $module) ?></legend>
                <div style="display: grid; gap: 0.5rem;">
                    <?php foreach ($perms as $p): ?>
                        <?php
                        $isOn      = in_array($p['code'], $selected, true);
                        $canToggle = ! $locked && (! empty($actorIsAdmin) || can($p['code']));
                        ?>
                        <label style="display: flex; align-items: flex-start; gap: 0.55rem; <?= $canToggle ? 'cursor: pointer;' : 'opacity: 0.6;' ?>">
                            <input type="checkbox" name="permissions[]" value="<?= esc((string) $p['code'], 'attr') ?>"
                                   <?= $isOn ? 'checked' : '' ?> <?= $canToggle ? '' : 'disabled' ?> style="margin-top: 0.2rem;">
                            <span>
                                <?= esc((string) $p['description']) ?>
                                <code style="font-size: 0.76rem; color: var(--text-muted);"><?= esc((string) $p['code']) ?></code>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
    </section>

    <div class="flex gap-1">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <a class="btn btn-outline" href="<?= site_url('panel/peran') ?>">Batal</a>
    </div>
</form>

<?= $this->endSection() ?>