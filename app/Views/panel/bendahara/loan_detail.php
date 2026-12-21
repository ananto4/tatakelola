<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php
$fmt = static fn (?float $v): string => $v === null ? '-' : (abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.'));
$monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$statusLabels = ['jatuh_tempo' => ['badge-warning', 'Jatuh Tempo'], 'terpotong' => ['badge-success', 'Terpotong'], 'ditangguh' => ['badge-danger', 'Ditangguh'], 'dilunasi' => ['badge-primary', 'Dilunasi']];
$empName = $employee ? trim(implode(' ', array_filter([(string) ($employee['front_title'] ?? ''), (string) ($employee['full_name'] ?? ''), (string) ($employee['back_title'] ?? '')]))) : '-';
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div class="flex-between wrap gap-2">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">
                Pinjaman <?= esc((string) $loan['loan_number']) ?>
                <?php if ((string) $loan['status'] === 'aktif'): ?>
                    <span class="badge badge-warning">Aktif</span>
                <?php else: ?>
                    <span class="badge badge-success">Lunas</span>
                <?php endif; ?>
            </h2>
            <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
                <?= esc(\App\Models\BendaharaLoanModel::CREDITOR_LABELS[$loan['creditor_type']] ?? '') ?> · <?= esc((string) $loan['creditor_name']) ?>
                &bull; Pegawai: <strong><?= esc($empName) ?></strong>
                <?php if (! empty($loan['purpose'])): ?>&bull; Keperluan: <?= esc((string) $loan['purpose']) ?><?php endif; ?>
            </p>
        </div>
        <div class="flex gap-1 wrap">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/bendahara/cicilan') ?>">Kembali ke Daftar</a>
            <?php if ((string) $loan['status'] === 'aktif'): ?>
                <form method="post" action="<?= site_url('panel/bendahara/cicilan/' . (int) $loan['id'] . '/lunasi') ?>" onsubmit="return confirm('Lunasi pinjaman ini? Sisa terbayar Rp <?= esc(addslashes($fmt($remaining))) ?> (semua angsuran belum terbayar menjadi dilunasi).');">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary btn-sm" type="submit">Lunasi Sisa (Rp <?= esc($fmt($remaining)) ?>)</button>
                </form>
                <form method="post" action="<?= site_url('panel/bendahara/cicilan/' . (int) $loan['id'] . '/hapus') ?>" onsubmit="return confirm('Hapus pinjaman ini? Hanya bisa bila belum ada angsuran terpotong/dilunasi.');">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit">Hapus</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:0.75rem 1.5rem;margin:1rem 0 0;font-size:0.92rem;">
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Pokok</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt((float) $loan['principal'])) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Jumlah Cicilan</dt><dd style="margin:0.15rem 0 0;"><strong><?= esc((string) $loan['installment_count']) ?>×</strong> @ Rp <?= esc($fmt((float) $loan['installment_amount'])) ?></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Mulai</dt><dd style="margin:0.15rem 0 0;"><strong><?= esc($monthNames[(int) $loan['start_month']] ?? '') ?> <?= esc((string) $loan['start_year']) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Terbayar</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($paidAmount)) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Sisa</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($remaining)) ?></strong></dd></div>
        <?php if (! empty($loan['paid_off_at'])): ?>
            <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Dilunaskan</dt><dd style="margin:0.15rem 0 0;"><?= esc((string) $loan['paid_off_at']) ?></dd></div>
        <?php endif; ?>
    </dl>
    <?php if (! empty($loan['notes'])): ?>
        <p style="margin: 0.75rem 0 0; font-size: 0.86rem; color: var(--text-muted);">Catatan: <?= esc((string) $loan['notes']) ?></p>
    <?php endif; ?>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead><tr><th>Ke-</th><th>Jatuh Tempo</th><th>Angsuran</th><th>Status</th><th>Keterangan</th><th style="text-align:right;">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($installments as $ins): ?>
            <?php
            $iid = (int) $ins['id'];
            $st  = (string) $ins['status'];
            [$badgeCls, $badgeLbl] = $statusLabels[$st] ?? ['badge-warning', $st];
            ?>
            <tr>
                <td><strong><?= esc((string) $ins['installment_number']) ?></strong></td>
                <td><?= esc($monthNames[(int) $ins['due_month']] ?? '') ?> <?= esc((string) $ins['due_year']) ?></td>
                <td>Rp <?= esc($fmt((float) $ins['amount'])) ?></td>
                <td><span class="badge <?= esc($badgeCls) ?>"><?= esc($badgeLbl) ?></span></td>
                <td style="font-size:0.82rem;">
                    <?php if ($st === 'terpotong'): ?>
                        Terpotong <?= esc($monthNames[(int) ($ins['deducted_month'] ?? 0)] ?? '') ?> <?= esc((string) ($ins['deducted_year'] ?? '')) ?>
                    <?php elseif ($st === 'ditangguh'): ?>
                        <strong>Alasan:</strong> <?= esc((string) ($ins['postpone_reason'] ?? '-')) ?>
                        <div style="color:var(--text-muted);">Ditangguh <?= esc((string) ($ins['postponed_at'] ?? '')) ?></div>
                    <?php elseif ($st === 'dilunasi'): ?>
                        Ikut pelunasan pinjaman
                    <?php else: ?>
                        <span style="color:var(--text-muted);">Belum terpotong</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right;">
                    <?php if ($st === 'jatuh_tempo'): ?>
                        <form method="post" action="<?= site_url('panel/bendahara/angsuran/' . $iid . '/potong') ?>" style="display:inline;" onsubmit="return confirm('Tandai angsuran ke-<?= (int) $ins['installment_number'] ?> terpotong?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="deducted_year" value="<?= esc((string) (int) date('Y')) ?>">
                            <input type="hidden" name="deducted_month" value="<?= esc((string) (int) date('n')) ?>">
                            <button class="btn btn-outline btn-sm" type="submit">Tandai Terpotong</button>
                        </form>
                        <details style="display:inline-block;margin-left:0.3rem;">
                            <summary class="btn btn-outline btn-sm" style="display:inline-block;cursor:pointer;">Tangguh…</summary>
                            <form method="post" action="<?= site_url('panel/bendahara/angsuran/' . $iid . '/tangguh') ?>" style="margin-top:0.4rem;min-width:260px;">
                                <?= csrf_field() ?>
                                <input class="form-control" name="postpone_reason" required maxlength="255" placeholder="Alasan penangguhan (wajib)" style="margin-bottom:0.4rem;">
                                <div class="flex gap-1" style="margin-bottom:0.4rem;">
                                    <select class="form-control" name="new_due_month" style="flex:1;">
                                        <option value="">Bulan baru (kosong = +1)</option>
                                        <?php foreach ($monthNames as $num => $label): ?>
                                            <option value="<?= $num ?>"><?= esc($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input class="form-control" name="new_due_year" type="number" min="2000" max="2100" style="flex:0 1 90px;" placeholder="Tahun" value="">
                                </div>
                                <button class="btn btn-primary btn-sm" type="submit">Tangguhkan</button>
                            </form>
                        </details>
                    <?php elseif ($st === 'ditangguh'): ?>
                        <form method="post" action="<?= site_url('panel/bendahara/angsuran/' . $iid . '/batal-tangguh') ?>" style="display:inline;" onsubmit="return confirm('Batalkan penangguhan angsuran ini?');">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline btn-sm" type="submit">Batal Tangguh</button>
                        </form>
                    <?php else: ?>
                        <span style="color:var(--text-muted);font-size:0.82rem;">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
