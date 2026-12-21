<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$fmt = static fn (?float $v): string => $v === null ? '-' : (abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.'));
$monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
$statusLabels = ['jatuh_tempo' => ['badge-warning', 'Jatuh Tempo'], 'terpotong' => ['badge-success', 'Terpotong'], 'ditangguh' => ['badge-danger', 'Ditangguh'], 'dilunasi' => ['badge-primary', 'Dilunasi']];
$nowYear = (int) date('Y');
$nowMonth = (int) date('n');
?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Potongan &amp; Cicilan Saya</h2>
    <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Ringkasan penghasilan dan cicilan/pinjaman yang tercatat atas nama Anda. Hubungi bendahara bila ada data yang keliru.
    </p>
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:0.75rem 1.5rem;margin:1rem 0 0;font-size:0.92rem;">
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Pinjaman Aktif</dt><dd style="margin:0.15rem 0 0;"><strong><?= esc((string) $activeLoanCount) ?></strong></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Terpotong Bulan Ini</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($deductThisMonth)) ?></strong><div style="font-size:0.82rem;color:var(--text-muted);"><?= esc($monthNames[$nowMonth]) ?> <?= esc((string) $nowYear) ?></div></dd></div>
        <div><dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Sisa Cicilan</dt><dd style="margin:0.15rem 0 0;"><strong>Rp <?= esc($fmt($remainingTotal)) ?></strong></dd></div>
    </dl>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Riwayat Penghasilan</h2>
    <?php if (($incomeByPeriod ?? []) === []): ?>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Belum ada data penghasilan tercatat.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Periode</th><th>Rincian</th><th style="text-align:right;">Total</th></tr></thead>
                <tbody>
                <?php foreach ($incomeByPeriod as $period): ?>
                    <tr>
                        <td><strong><?= esc($monthNames[$period['month']] ?? '') ?> <?= esc((string) $period['year']) ?></strong></td>
                        <td style="font-size:0.86rem;">
                            <?php foreach ($period['items'] as $item): ?>
                                <div><?= esc((string) $item['type_name']) ?>: Rp <?= esc($fmt((float) $item['amount'])) ?></div>
                            <?php endforeach; ?>
                        </td>
                        <td style="text-align:right;"><strong>Rp <?= esc($fmt($period['total'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Cicilan / Pinjaman Saya</h2>
    <?php if (($loans ?? []) === []): ?>
        <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">Tidak ada pinjaman tercatat atas nama Anda.</p>
    <?php else: ?>
        <?php foreach ($loans as $loan): ?>
            <?php
            $lid = (int) $loan['id'];
            $ins = $installmentsByLoan[$lid] ?? [];
            $paidCnt = 0; $paidAmt = 0.0; $remaining = 0.0;
            foreach ($ins as $i) {
                if (in_array((string) $i['status'], ['terpotong', 'dilunasi'], true)) { $paidCnt++; $paidAmt += (float) $i['amount']; }
                if (in_array((string) $i['status'], ['jatuh_tempo', 'ditangguh'], true)) { $remaining += (float) $i['amount']; }
            }
            ?>
            <div style="border:1px solid var(--border, #e5e7eb);border-radius:10px;padding:0.9rem;margin-bottom:0.9rem;">
                <div class="flex-between wrap gap-2">
                    <div>
                        <strong><?= esc((string) $loan['loan_number']) ?></strong>
                        &bull; <?= esc(\App\Models\BendaharaLoanModel::CREDITOR_LABELS[$loan['creditor_type']] ?? '') ?> <?= esc((string) $loan['creditor_name']) ?>
                        <?php if ((string) $loan['status'] === 'aktif'): ?>
                            <span class="badge badge-warning">Aktif</span>
                        <?php else: ?>
                            <span class="badge badge-success">Lunas</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:0.86rem;">
                        Pokok Rp <?= esc($fmt((float) $loan['principal'])) ?> &bull;
                        Progres <strong><?= esc((string) $paidCnt) ?>/<?= esc((string) $loan['installment_count']) ?></strong> &bull;
                        Sisa <strong>Rp <?= esc($fmt($remaining)) ?></strong>
                    </div>
                </div>
                <?php if (! empty($loan['purpose'])): ?>
                    <div style="font-size:0.82rem;color:var(--text-muted);margin-top:0.3rem;">Keperluan: <?= esc((string) $loan['purpose']) ?></div>
                <?php endif; ?>
                <?php if ($ins !== []): ?>
                    <div class="table-wrap" style="margin-top:0.6rem;">
                        <table class="data-table">
                            <thead><tr><th>Ke-</th><th>Jatuh Tempo</th><th style="text-align:right;">Angsuran</th><th>Status</th><th>Keterangan</th></tr></thead>
                            <tbody>
                            <?php foreach ($ins as $i): ?>
                                <?php $st = (string) $i['status']; [$bc, $bl] = $statusLabels[$st] ?? ['badge-warning', $st]; ?>
                                <tr>
                                    <td><?= esc((string) $i['installment_number']) ?></td>
                                    <td><?= esc($monthNames[(int) $i['due_month']] ?? '') ?> <?= esc((string) $i['due_year']) ?></td>
                                    <td style="text-align:right;">Rp <?= esc($fmt((float) $i['amount'])) ?></td>
                                    <td><span class="badge <?= esc($bc) ?>"><?= esc($bl) ?></span></td>
                                    <td style="font-size:0.82rem;">
                                        <?php if ($st === 'ditangguh'): ?>
                                            <strong>Alasan:</strong> <?= esc((string) ($i['postpone_reason'] ?? '-')) ?>
                                        <?php elseif ($st === 'terpotong'): ?>
                                            Terpotong <?= esc($monthNames[(int) ($i['deducted_month'] ?? 0)] ?? '') ?> <?= esc((string) ($i['deducted_year'] ?? '')) ?>
                                        <?php elseif ($st === 'dilunasi'): ?>
                                            Ikut pelunasan
                                        <?php else: ?>
                                            <span style="color:var(--text-muted);">Belum terpotong</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?= $this->endSection() ?>
