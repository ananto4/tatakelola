<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<section class="card">
    <h2 style="margin: 0 0 1rem; font-size: 1.15rem;">Buat Tiket Helpdesk / Insiden TI</h2>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('panel/helpdesk/simpan') ?>">
        <?= csrf_field() ?>

        <div style="margin-bottom: 1rem;">
            <label class="form-label" for="f-judul">Judul <span style="color: var(--danger);">*</span></label>
            <input class="form-control" id="f-judul" type="text" name="title" required maxlength="255"
                   value="<?= esc((string) old('title', '')) ?>" placeholder="Ringkas dan jelas, mis. Printer lantai 2 tidak mau mencetak">
        </div>

        <div class="grid grid-2" style="gap: 1rem; margin-bottom: 1rem;">
            <div>
                <label class="form-label" for="f-kat">Kategori <span style="color: var(--danger);">*</span></label>
                <select class="form-control" id="f-kat" name="category" required>
                    <?php foreach ($kategories as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= old('category', '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-prio">Prioritas</label>
                <select class="form-control" id="f-prio" name="priority">
                    <?php foreach ($priorities as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= old('priority', 'sedang') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                    Tinggi = mengganggu layanan banyak pegawai / operasional dihentikan.
                </div>
            </div>
        </div>

        <div style="margin-bottom: 1rem;">
            <label class="form-label" for="f-desk">Deskripsi kejadian</label>
            <textarea class="form-control" id="f-desk" name="description" rows="5" maxlength="5000"
                      placeholder="Kronologi, perangkat/akun terkait, pesan error, sejak kapan..."><?= esc((string) old('description', '')) ?></textarea>
        </div>

        <div style="display: flex; gap: 0.5rem;">
            <button class="btn btn-primary" type="submit">Kirim Tiket</button>
            <a class="btn btn-outline" href="<?= site_url('panel/helpdesk') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>