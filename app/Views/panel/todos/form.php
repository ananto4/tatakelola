<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <h2 style="margin: 0 0 1rem; font-size: 1.15rem;">
        <?= $mode === 'edit' ? 'Edit Tugas' : 'Tambah Tugas' ?>
    </h2>

    <form method="post" action="<?= $mode === 'edit' ? site_url('panel/todos/' . (int) $todo['id'] . '/update') : site_url('panel/todos/simpan') ?>">
        <?= csrf_field() ?>

        <div style="margin-bottom: 1rem;">
            <label class="form-label" for="title">Judul Tugas <span style="color: var(--danger);">*</span></label>
            <input class="form-control" id="title" name="title" type="text" maxlength="255" required
                   value="<?= esc(old('title', $todo['title'] ?? ''), 'attr') ?>"
                   placeholder="Contoh: Susun laporan keuangan triwulan">
        </div>

        <div style="margin-bottom: 1rem;">
            <label class="form-label" for="notes">Catatan</label>
            <textarea class="form-control" id="notes" name="notes" rows="4" maxlength="5000"
                      placeholder="Detail pekerjaan, link referensi, dsb. (opsional)"><?= esc(old('notes', $todo['notes'] ?? ''), 'attr') ?></textarea>
        </div>

        <div class="flex wrap gap-2" style="margin-bottom: 1rem;">
            <div style="flex: 1 1 160px;">
                <label class="form-label" for="due_date">Tanggal Tenggat</label>
                <input class="form-control" id="due_date" name="due_date" type="date"
                       value="<?= esc(old('due_date', $todo['due_date'] ?? ''), 'attr') ?>">
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Tugas bertenggat tampil di Kalender Kerja.
                </div>
            </div>
            <div style="flex: 0 1 130px;">
                <label class="form-label" for="due_time">Jam Tenggat</label>
                <input class="form-control" id="due_time" name="due_time" type="time"
                       value="<?= esc(old('due_time', $todo['due_time'] ?? ''), 'attr') ?>">
            </div>
            <div style="flex: 0 1 150px;">
                <label class="form-label" for="priority">Prioritas</label>
                <select class="form-control" id="priority" name="priority">
                    <?php
                    $currentPriority = old('priority', $todo['priority'] ?? 'medium');
                    foreach (\App\Models\TodoModel::PRIORITY_LABELS as $value => $label):
                    ?>
                        <option value="<?= esc($value, 'attr') ?>" <?= $currentPriority === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div style="margin-bottom: 1.25rem;">
            <label class="form-label" for="assigned_employee_ids">Ditugaskan ke (bisa lebih dari 1 pegawai — tahan Ctrl/Cmd untuk pilih banyak)</label>
            <select class="form-control" id="assigned_employee_ids" name="assigned_employee_ids[]" multiple size="8" style="max-width: 420px;">
                <?php
                $currentAssignees = old('assigned_employee_ids', $assigneeIds ?? []);
                if (! is_array($currentAssignees)) {
                    $currentAssignees = [$currentAssignees];
                }
                $currentAssignees = array_map('intval', $currentAssignees);
                foreach ($employees as $employee):
                ?>
                    <option value="<?= (int) $employee['id'] ?>" <?= in_array((int) $employee['id'], $currentAssignees, true) ? 'selected' : '' ?>>
                        <?= esc((string) $employee['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                Kosong = tugas sendiri. Tugas yang ditugaskan juga tampil di kalender setiap pegawai yang ditugaskan.
            </div>
        </div>

        <div class="flex gap-1">
            <button class="btn btn-primary" type="submit"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Tambah Tugas' ?></button>
            <a class="btn btn-outline" href="<?= site_url('panel/todos') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>
