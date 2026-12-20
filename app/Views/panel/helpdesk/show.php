<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card">
    <div style="display: flex; justify-content: space-between; align-items: start; gap: 1rem; flex-wrap: wrap;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">
                <?= esc((string) $ticket['ticket_number']) ?> — <?= esc((string) $ticket['title']) ?>
            </h2>
            <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
                Dibuat <?= esc(date('d/m/Y H:i', strtotime((string) $ticket['created_at']))) ?>
                <?php if (($ticket['creator_name'] ?? '') !== ''): ?>
                    oleh <strong><?= esc((string) $ticket['creator_name']) ?></strong>
                <?php endif; ?>
            </p>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= site_url('panel/helpdesk') ?>">← Kembali</a>
    </div>

    <div class="grid grid-4" style="gap: 0.75rem; margin-top: 1rem; text-align: center;">
        <div class="card" style="padding: 0.75rem;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Status</div>
            <div style="font-weight: 700;"><?= esc($statusLabels[(string) $ticket['status']] ?? (string) $ticket['status']) ?></div>
        </div>
        <div class="card" style="padding: 0.75rem;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Prioritas</div>
            <div style="font-weight: 700;"><?= esc($priorities[(string) $ticket['priority']] ?? (string) $ticket['priority']) ?></div>
        </div>
        <div class="card" style="padding: 0.75rem;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">Kategori</div>
            <div style="font-weight: 700; font-size: 0.9rem;"><?= esc($kategories[(string) $ticket['category']] ?? (string) $ticket['category']) ?></div>
        </div>
        <div class="card" style="padding: 0.75rem;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">PIC</div>
            <div style="font-weight: 700; font-size: 0.9rem;"><?= esc((string) ($ticket['assigned_name'] ?? 'Belum ditugaskan')) ?></div>
        </div>
    </div>

    <?php if (($ticket['description'] ?? '') !== ''): ?>
        <div style="margin-top: 1rem;">
            <h3 style="font-size: 1rem; margin: 0 0 0.5rem;">Deskripsi</h3>
            <div style="white-space: pre-line; border: 1px solid var(--border); border-radius: var(--radius); padding: 0.75rem;"><?= esc((string) $ticket['description']) ?></div>
        </div>
    <?php endif; ?>

    <?php if (($ticket['resolution'] ?? '') !== ''): ?>
        <div style="margin-top: 1rem;">
            <h3 style="font-size: 1rem; margin: 0 0 0.5rem;">Resolusi / catatan penanganan</h3>
            <div style="white-space: pre-line; border: 1px solid var(--border); border-radius: var(--radius); padding: 0.75rem; background: var(--success-bg, transparent);"><?= esc((string) $ticket['resolution']) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <form method="post" action="<?= site_url('panel/helpdesk/' . (int) $ticket['id'] . '/status') ?>" style="margin-top: 1.25rem; border-top: 1px solid var(--border); padding-top: 1rem;">
            <?= csrf_field() ?>
            <h3 style="font-size: 1rem; margin: 0 0 0.75rem;">Penanganan (Pengelola TI)</h3>
            <div class="grid grid-2" style="gap: 1rem;">
                <div>
                    <label class="form-label" for="f-status">Status</label>
                    <select class="form-control" id="f-status" name="status" required>
                        <?php foreach (['terbuka' => 'Terbuka', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'ditutup' => 'Ditutup'] as $key => $label): ?>
                            <option value="<?= esc($key) ?>" <?= (string) $ticket['status'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f-pic">PIC penanganan</label>
                    <select class="form-control" id="f-pic" name="assigned_employee_id">
                        <option value="">— belum ditugaskan —</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= (int) ($ticket['assigned_employee_id'] ?? 0) === (int) $emp['id'] ? 'selected' : '' ?>>
                                <?= esc((string) $emp['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="margin-top: 0.75rem;">
                <label class="form-label" for="f-res">Catatan resolusi (opsional)</label>
                <textarea class="form-control" id="f-res" name="resolution" rows="3" maxlength="20000"><?= esc((string) ($ticket['resolution'] ?? '')) ?></textarea>
            </div>
            <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.75rem;">Simpan Penanganan</button>
        </form>
    <?php endif; ?>

    <?php if ($isOwner && (string) $ticket['status'] === 'terbuka'): ?>
        <form method="post" action="<?= site_url('panel/helpdesk/' . (int) $ticket['id'] . '/batal') ?>"
              onsubmit="return confirm('Batalkan tiket <?= esc((string) $ticket['ticket_number'], 'js') ?>? Tindakan ini permanen.');"
              style="margin-top: 0.75rem;">
            <?= csrf_field() ?>
            <button class="btn btn-danger btn-sm" type="submit">Batalkan Tiket</button>
        </form>
    <?php endif; ?>
</section>

<section class="card" style="margin-top: 1rem;">
    <h3 style="font-size: 1rem; margin: 0 0 0.75rem;">Diskusi (<?= count($updates) ?> pesan)</h3>

    <?php if ($updates === []): ?>
        <p style="color: var(--text-muted); margin: 0 0 1rem; font-size: 0.9rem;">Belum ada pesan.</p>
    <?php endif; ?>

    <?php foreach ($updates as $u): ?>
        <div style="border: 1px solid var(--border); border-radius: var(--radius); padding: 0.6rem 0.75rem; margin-bottom: 0.5rem;">
            <div style="font-size: 0.8rem; color: var(--text-muted);">
                <strong><?= esc((string) ($u['author_name'] ?? 'Sistem')) ?></strong>
                · <?= esc(date('d/m/Y H:i', strtotime((string) $u['created_at']))) ?>
            </div>
            <div style="white-space: pre-line; margin-top: 0.25rem;"><?= esc((string) $u['message']) ?></div>
        </div>
    <?php endforeach; ?>

    <form method="post" action="<?= site_url('panel/helpdesk/' . (int) $ticket['id'] . '/komentar') ?>" style="margin-top: 0.75rem;">
        <?= csrf_field() ?>
        <label class="form-label" for="f-pesan">Tulis pesan</label>
        <textarea class="form-control" id="f-pesan" name="message" rows="3" required maxlength="5000"
                  placeholder="Informasi tambahan, konfirmasi perbaikan, dsb."></textarea>
        <button class="btn btn-primary btn-sm" type="submit" style="margin-top: 0.5rem;">Kirim Pesan</button>
    </form>
</section>

<?= $this->endSection() ?>