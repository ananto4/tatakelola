<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2" style="margin-bottom: 1rem;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">Daftar Tugas Saya</h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                Tugas Anda dan tugas yang ditugaskan ke Anda. Tugas bertenggat yang belum selesai
                otomatis tampil di <strong>Kalender Kerja</strong> dashboard.
            </p>
        </div>
        <a class="btn btn-primary btn-sm" href="<?= site_url('panel/todos/tambah') ?>">+ Tambah Tugas</a>
    </div>

    <form method="get" action="<?= site_url('panel/todos') ?>" class="flex wrap gap-2" style="align-items: end;">
        <div style="flex: 1 1 220px;">
            <label class="form-label" for="q">Cari Judul</label>
            <input class="form-control" id="q" name="q" type="text" value="<?= esc($filters['q'] ?? '', 'attr') ?>" placeholder="Contoh: laporan bulanan...">
        </div>
        <div style="flex: 0 1 170px;">
            <label class="form-label" for="status">Status</label>
            <select class="form-control" id="status" name="status">
                <?php
                $statusOptions = [
                    ''        => 'Semua (' . (int) ($counts['all'] ?? 0) . ')',
                    'open'    => 'Belum selesai (' . (int) ($counts['open'] ?? 0) . ')',
                    'overdue' => 'Jatuh tempo (' . (int) ($counts['overdue'] ?? 0) . ')',
                    'done'    => 'Selesai (' . (int) ($counts['done'] ?? 0) . ')',
                ];
                foreach ($statusOptions as $value => $label):
                ?>
                    <option value="<?= esc($value, 'attr') ?>" <?= ($filters['status'] ?? '') === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 150px;">
            <label class="form-label" for="priority">Prioritas</label>
            <select class="form-control" id="priority" name="priority">
                <option value="">Semua</option>
                <option value="high" <?= ($filters['priority'] ?? '') === 'high' ? 'selected' : '' ?>>Tinggi</option>
                <option value="medium" <?= ($filters['priority'] ?? '') === 'medium' ? 'selected' : '' ?>>Sedang</option>
                <option value="low" <?= ($filters['priority'] ?? '') === 'low' ? 'selected' : '' ?>>Rendah</option>
            </select>
        </div>
        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-outline" href="<?= site_url('panel/todos') ?>">Reset</a>
        </div>
    </form>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tugas</th>
                <th>Tenggat</th>
                <th>Prioritas</th>
                <th>Ditugaskan ke</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($todos === []): ?>
            <tr>
                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">
                    Belum ada tugas<?= ($filters['q'] ?? '') !== '' || ($filters['status'] ?? '') !== '' || ($filters['priority'] ?? '') !== '' ? ' pada filter ini' : '' ?>.
                </td>
            </tr>
        <?php endif; ?>
        <?php foreach ($todos as $todo): ?>
            <?php
            $id       = (int) $todo['id'];
            $isDone   = (int) $todo['is_done'] === 1;
            $dueDate  = (string) ($todo['due_date'] ?? '');
            $dueTime  = trim((string) ($todo['due_time'] ?? ''));
            $isOverdue = ! $isDone && $dueDate !== '' && $dueDate < date('Y-m-d');
            $priority = (string) ($todo['priority'] ?? 'medium');
            ?>
            <tr>
                <td>
                    <strong><?= esc((string) $todo['title']) ?></strong>
                    <?php if (! empty($todo['notes'])): ?>
                        <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                            <?= esc(mb_strimwidth((string) $todo['notes'], 0, 90, '…')) ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($dueDate !== ''): ?>
                        <?= esc($dueDate) ?><?= $dueTime !== '' ? ' ' . esc($dueTime) : '' ?>
                        <?php if ($isOverdue): ?>
                            <span class="badge badge-danger" style="margin-left: 0.3rem;">Lewat tenggat</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color: var(--text-muted);">—</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php
                    $priorityBadge = match ($priority) {
                        'high'   => 'badge-danger',
                        'medium' => 'badge-warning',
                        default  => 'badge-primary',
                    };
                    $priorityLabel = \App\Models\TodoModel::PRIORITY_LABELS[$priority] ?? 'Sedang';
                    ?>
                    <span class="badge <?= $priorityBadge ?>"><?= esc($priorityLabel) ?></span>
                </td>
                <td>
                    <?php
                    $names = $assigneeNames[$id] ?? [];
                    if ($names !== []) {
                        echo esc(implode(', ', $names));
                        if (count($names) > 1) {
                            echo ' <span class="badge badge-primary" style="margin-left: 0.2rem;">' . count($names) . ' pegawai</span>';
                        }
                    } else {
                        echo '<span style="color: var(--text-muted);">Saya sendiri</span>';
                    }
                    ?>
                </td>
                <td>
                    <?php if ($isDone): ?>
                        <span class="badge badge-success">Selesai<?= ! empty($todo['done_at']) ? '<br><span style="font-weight: 400;">' . esc((string) $todo['done_at']) . '</span>' : '' ?></span>
                    <?php else: ?>
                        <span class="badge badge-warning">Belum</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: right; white-space: nowrap;">
                    <form method="post" action="<?= site_url('panel/todos/' . $id . '/toggle') ?>" style="display: inline;">
                        <?= csrf_field() ?>
                        <button class="btn btn-sm <?= $isDone ? 'btn-outline' : 'btn-success' ?>" type="submit"
                                title="<?= $isDone ? 'Buka kembali' : 'Tandai selesai' ?>">
                            <?= $isDone ? '↺ Buka' : '✓ Selesai' ?>
                        </button>
                    </form>
                    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/todos/' . $id . '/edit') ?>">Edit</a>
                    <form method="post" action="<?= site_url('panel/todos/' . $id . '/hapus') ?>" style="display: inline;"
                          onsubmit="return confirm('Hapus tugas ini?');">
                        <?= csrf_field() ?>
                        <button class="btn btn-outline btn-sm" type="submit" style="color: var(--danger);">Hapus</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
