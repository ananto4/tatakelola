<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$fmt = static fn (?float $v): string => $v === null ? '-' : number_format($v, 0, ',', '.');
$months = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$years = range((int) date('Y') - 1, (int) date('Y') + 5);
?>

<section class="card" style="max-width: 760px;">
    <h2 style="margin: 0; font-size: 1.15rem;">Catat Pinjaman / Kredit Baru</h2>
    <p style="margin: 0.2rem 0 1rem; font-size: 0.86rem; color: var(--text-muted);">
        Nomor pinjaman otomatis <code>CK-{tahun}-{urut}</code> dan terkunci setelah disimpan.
        Angsuran per bulan = pokok ÷ jumlah cicilan (sisa pembulatan di cicilan awal).
    </p>
    <form method="post" action="<?= site_url('panel/bendahara/cicilan/simpan') ?>">
        <?= csrf_field() ?>
        <div class="flex wrap gap-2">
            <div style="flex: 1 1 260px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Pegawai *</label>
                <select class="form-control" name="employee_id" required>
                    <option value="">— pilih pegawai —</option>
                    <?php foreach ($employees as $e): ?>
                        <?php $name = trim(implode(' ', array_filter([(string) ($e['front_title'] ?? ''), (string) $e['full_name'], (string) ($e['back_title'] ?? '')]))); ?>
                        <option value="<?= (int) $e['id'] ?>"><?= esc($name) ?> (<?= esc((string) $e['nip']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 0 1 140px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Jenis Kreditur *</label>
                <select class="form-control" name="creditor_type" required>
                    <?php foreach ($creditorTypes as $slug => $label): ?>
                        <option value="<?= esc((string) $slug) ?>"><?= esc((string) $label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1 1 220px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Nama Kreditur *</label>
                <input class="form-control" name="creditor_name" required maxlength="150" placeholder="mis. KOPKOP MA / Bank Mandiri">
            </div>
            <div style="flex: 1 1 200px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Pokok (Rp) *</label>
                <input class="form-control" name="principal" required inputmode="decimal" placeholder="mis. 12000000">
            </div>
            <div style="flex: 0 1 120px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Jumlah Cicilan *</label>
                <input class="form-control" name="installment_count" type="number" min="1" max="600" required placeholder="12">
            </div>
            <div style="flex: 0 1 130px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Mulai *</label>
                <select class="form-control" name="start_month" required>
                    <?php foreach ($months as $num => $label): ?>
                        <option value="<?= $num ?>" <?= $num === $month ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 0 1 110px;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Tahun *</label>
                <select class="form-control" name="start_year" required>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= esc((string) $y) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1 1 100%;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Keperluan (opsional)</label>
                <input class="form-control" name="purpose" maxlength="255" placeholder="mis.Repair rumah / modal">
            </div>
            <div style="flex: 1 1 100%;">
                <label class="form-label" style="display:block;margin-bottom:.3rem;">Catatan (opsional)</label>
                <textarea class="form-control" name="notes" rows="2" maxlength="1000"></textarea>
            </div>
        </div>
        <div class="flex gap-1" style="margin-top: 1rem;">
            <button class="btn btn-primary" type="submit">Simpan Pinjaman</button>
            <a class="btn btn-outline" href="<?= site_url('panel/bendahara/cicilan') ?>">Batal</a>
        </div>
    </form>
</section>

<?= $this->endSection() ?>