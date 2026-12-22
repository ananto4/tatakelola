<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.15rem;">Laporan Helpdesk / Insiden TI</h2>
    <p style="margin: 0.2rem 0 0; font-size: 0.86rem; color: var(--text-muted);">
        Periode: <strong><?= esc((string) $periodLabel) ?></strong>.
        «Tiket masuk» = tiket yang dibuat pada periode; «Selesai pada periode» = waktu selesai (resolved_at) jatuh pada periode;
        tabel dimensi memakai kohort tiket yang dibuat pada periode.
    </p>
    <form method="get" action="<?= site_url('panel/helpdesk/laporan') ?>" class="flex wrap gap-2" style="align-items: end; margin-top: 0.9rem;">
        <div style="flex: 1 1 150px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Jenis Laporan</label>
            <select class="form-control" name="type" onchange="this.form.submit()">
                <option value="bulanan" <?= $type === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
                <option value="triwulan" <?= $type === 'triwulan' ? 'selected' : '' ?>>Triwulanan</option>
                <option value="tahunan" <?= $type === 'tahunan' ? 'selected' : '' ?>>Tahunan</option>
            </select>
        </div>
        <div style="flex: 0 1 110px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Tahun</label>
            <select class="form-control" name="tahun">
                <?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div style="flex: 0 1 140px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Bulan</label>
            <select class="form-control" name="bulan" <?= $type !== 'bulanan' ? 'disabled' : '' ?>>
                <?php foreach ($monthNames as $m => $name): ?>
                    <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= esc((string) $name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 0 1 120px;">
            <label class="form-label" style="display:block;margin-bottom:.3rem;">Triwulan</label>
            <select class="form-control" name="triwulan" <?= $type !== 'triwulan' ? 'disabled' : '' ?>>
                <option value="1" <?= $quarter === 1 ? 'selected' : '' ?>>I</option>
                <option value="2" <?= $quarter === 2 ? 'selected' : '' ?>>II</option>
                <option value="3" <?= $quarter === 3 ? 'selected' : '' ?>>III</option>
                <option value="4" <?= $quarter === 4 ? 'selected' : '' ?>>IV</option>
            </select>
        </div>
        <button class="btn btn-primary" type="submit">Tampilkan</button>
        <a class="btn btn-outline" href="<?= site_url('panel/helpdesk/laporan/excel') ?>?type=<?= esc((string) $type, 'attr') ?>&tahun=<?= (int) $year ?>&bulan=<?= (int) $month ?>&triwulan=<?= (int) $quarter ?>">Unduh Excel</a>
    </form>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0; font-size: 1.05rem;">Ringkasan — <?= esc((string) $periodLabel) ?></h2>
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:0.75rem 1.5rem;margin:1rem 0 0;font-size:0.92rem;">
        <div>
            <dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Tiket Masuk</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $summary['masuk'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Selesai Pada Periode</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $summary['resolved'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Backlog Saat Ini</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $summary['backlog'] ?></strong>
                <div style="font-size:0.8rem;color:var(--text-muted);">terbuka + diproses (kondisi sekarang)</div>
            </dd>
        </div>
        <div>
            <dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Dibatalkan</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $summary['cancelled'] ?></strong>
                <div style="font-size:0.8rem;color:var(--text-muted);">dari tiket masuk periode ini</div>
            </dd>
        </div>
        <div>
            <dt style="color:var(--text-muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:.04em;">Rata-Rata Waktu Selesai</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= esc((string) $summary['avgLabel']) ?></strong>
                <div style="font-size:0.8rem;color:var(--text-muted);">tiket selesai pada periode</div>
            </dd>
        </div>
    </dl>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">
        Tren <?= $type === 'tahunan' ? '5 Tahun Terakhir' : ($type === 'triwulan' ? 'dalam Triwulan' : 'dalam Tahun (12 Bulan)') ?>
    </h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Periode</th>
                    <th style="text-align:right;">Masuk</th>
                    <th style="text-align:right;">Selesai</th>
                    <th style="text-align:right;">Rata-Rata Waktu Selesai</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($trend as $t): ?>
                <tr>
                    <td><?= esc((string) $t['label']) ?></td>
                    <td style="text-align:right;"><?= (int) $t['masuk'] ?></td>
                    <td style="text-align:right;"><?= (int) $t['selesai'] ?></td>
                    <td style="text-align:right;"><?= esc((string) $t['avgLabel']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Per Kategori</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kategori</th>
                    <th style="text-align:right;">Masuk</th>
                    <th style="text-align:right;">Selesai</th>
                    <th style="text-align:right;">Belum Selesai</th>
                    <th style="text-align:right;">% Selesai</th>
                    <th style="text-align:right;">Rata-Rata Waktu</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($categories === []): ?>
                <tr><td colspan="6" style="text-align:center;padding:1.25rem;color:var(--text-muted);">Tidak ada tiket pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($categories as $r): ?>
                    <tr>
                        <td><?= esc((string) $r['label']) ?></td>
                        <td style="text-align:right;"><?= (int) $r['jml'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['selesai'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['belum'] ?></td>
                        <td style="text-align:right;"><?= number_format((float) $r['pct'], 1, ',', '.') ?>%</td>
                        <td style="text-align:right;"><?= esc((string) $r['avgLabel']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Per Prioritas</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Prioritas</th>
                    <th style="text-align:right;">Masuk</th>
                    <th style="text-align:right;">Selesai</th>
                    <th style="text-align:right;">Belum Selesai</th>
                    <th style="text-align:right;">% Selesai</th>
                    <th style="text-align:right;">Rata-Rata Waktu</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($priorities === []): ?>
                <tr><td colspan="6" style="text-align:center;padding:1.25rem;color:var(--text-muted);">Tidak ada tiket pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($priorities as $r): ?>
                    <tr>
                        <td><?= esc((string) $r['label']) ?></td>
                        <td style="text-align:right;"><?= (int) $r['jml'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['selesai'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['belum'] ?></td>
                        <td style="text-align:right;"><?= number_format((float) $r['pct'], 1, ',', '.') ?>%</td>
                        <td style="text-align:right;"><?= esc((string) $r['avgLabel']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Per Status Akhir (kohort periode)</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Status</th>
                    <th style="text-align:right;">Jumlah</th>
                    <th style="text-align:right;">% dari Kohort</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($statuses === []): ?>
                <tr><td colspan="3" style="text-align:center;padding:1.25rem;color:var(--text-muted);">Tidak ada tiket pada periode ini.</td></tr>
            <?php else: ?>
                <?php $totalStatus = array_sum(array_map(static fn (array $r): int => (int) $r['jml'], $statuses)); ?>
                <?php foreach ($statuses as $r): ?>
                    <tr>
                        <td><?= esc((string) $r['label']) ?></td>
                        <td style="text-align:right;"><?= (int) $r['jml'] ?></td>
                        <td style="text-align:right;"><?= $totalStatus > 0 ? number_format((int) $r['jml'] / $totalStatus * 100, 1, ',', '.') : '0,0' ?>%</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Per PIC Penanganan</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>PIC</th>
                    <th style="text-align:right;">Ditangani</th>
                    <th style="text-align:right;">Selesai</th>
                    <th style="text-align:right;">Belum Selesai</th>
                    <th style="text-align:right;">% Selesai</th>
                    <th style="text-align:right;">Rata-Rata Waktu</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($pics === []): ?>
                <tr><td colspan="6" style="text-align:center;padding:1.25rem;color:var(--text-muted);">Tidak ada tiket pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($pics as $r): ?>
                    <tr>
                        <td><?= esc((string) $r['label']) ?></td>
                        <td style="text-align:right;"><?= (int) $r['jml'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['selesai'] ?></td>
                        <td style="text-align:right;"><?= (int) $r['belum'] ?></td>
                        <td style="text-align:right;"><?= number_format((float) $r['pct'], 1, ',', '.') ?>%</td>
                        <td style="text-align:right;"><?= esc((string) $r['avgLabel']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">10 Pemohon Terbanyak</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Pemohon</th>
                    <th style="text-align:right;">Jumlah Tiket</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($topRequesters === []): ?>
                <tr><td colspan="2" style="text-align:center;padding:1.25rem;color:var(--text-muted);">Tidak ada tiket pada periode ini.</td></tr>
            <?php else: ?>
                <?php foreach ($topRequesters as $r): ?>
                    <tr>
                        <td><?= esc((string) $r['label']) ?></td>
                        <td style="text-align:right;"><?= (int) $r['jml'] ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>

<?= $this->endSection() ?>