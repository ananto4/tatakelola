<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
        <div>
            <h2 style="margin: 0; font-size: 1.15rem;">
                Run Backup #<?= (int) $run['id'] ?>
                <?php
                $map = [
                    'ok'      => ['badge-success', 'OK'],
                    'failed'  => ['badge-danger', 'GAGAL'],
                    'error'   => ['badge-danger', 'ERROR'],
                    'skipped' => ['badge-warning', 'SKIP'],
                ];
                [$bCls, $bLbl] = $map[(string) $run['status']] ?? ['', strtoupper((string) $run['status'])];
                ?>
                <span class="badge <?= esc($bCls) ?>"><?= esc($bLbl) ?></span>
            </h2>
            <p style="color: var(--text-muted); margin: 0.25rem 0 0; font-size: 0.9rem;">
                Job: <strong><?= esc((string) (($job['label'] ?? '') !== '' ? $job['label'] : ($job['job_key'] ?? '#' . $run['job_id']))) ?></strong>
                <?php if ($job !== null): ?><code style="font-size: 0.78rem;"><?= esc((string) $job['job_key']) ?></code><?php endif; ?>
                · Waktu terima: <strong><?= esc((string) $run['created_at']) ?></strong> (jam server aplikasi)
            </p>
        </div>
        <div class="no-print" style="display: flex; gap: 0.5rem;">
            <a class="btn btn-outline btn-sm" href="<?= site_url('panel/monitor-backup') ?>">&larr; Kembali</a>
            <button class="btn btn-outline btn-sm" type="button" onclick="window.print()">Cetak</button>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Metadata Run</h2>
    <dl style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:0.75rem 1.5rem; margin:0; font-size:0.9rem;">
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Kunci Idempoten (client_run_key)</dt>
            <dd style="margin:0.15rem 0 0;"><code style="font-size:0.8rem;"><?= esc((string) $run['client_run_key']) ?></code></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Host Sumber (pelapor)</dt>
            <dd style="margin:0.15rem 0 0;"><?= esc((string) ($run['source_host'] ?? '—')) ?></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Exit Code Skrip</dt>
            <dd style="margin:0.15rem 0 0;"><?= $run['exit_code'] !== null ? (int) $run['exit_code'] : '—' ?></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Target Gagal / Total</dt>
            <dd style="margin:0.15rem 0 0;"><strong><?= (int) $run['fail_count'] ?>/<?= (int) $run['target_total'] ?></strong></dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Durasi (waktu server pelapor)</dt>
            <dd style="margin:0.15rem 0 0;">
                <?= $run['started_at'] !== null || $run['finished_at'] !== null
                    ? esc((string) ($run['started_at'] ?? '?')) . ' → ' . esc((string) ($run['finished_at'] ?? '?')) . ' <span style="color:var(--text-muted);font-size:.78rem;">(informatif)</span>'
                    : '—' ?>
            </dd>
        </div>
        <div>
            <dt style="color:var(--text-muted); font-size:0.78rem; text-transform:uppercase; letter-spacing:.04em;">Notifikasi Masalah</dt>
            <dd style="margin:0.15rem 0 0;">
                <?php if ((int) $run['notified'] === 1): ?>
                    <span class="badge badge-warning">Telah dicoba dikirim</span>
                    <div style="font-size:0.78rem; color:var(--text-muted);">ke pemegang backup.manage + admin (maks satu upaya per run)</div>
                <?php elseif (in_array((string) $run['status'], ['failed', 'error', 'skipped'], true)): ?>
                    <span class="badge">Tidak dikirim</span>
                    <div style="font-size:0.78rem; color:var(--text-muted);">skip tunggal bukan masalah; failed/error hanya diam bila job nonaktif</div>
                <?php else: ?>
                    <span class="badge badge-success">Tidak diperlukan</span>
                    <div style="font-size:0.78rem; color:var(--text-muted);">run OK — tidak ada yang perlu dinotifikasikan</div>
                <?php endif; ?>
            </dd>
        </div>
    </dl>
    <?php if (($run['note'] ?? null) !== null && (string) $run['note'] !== ''): ?>
        <p style="margin: 0.9rem 0 0; font-size: 0.88rem; background:#f4f6f8; border-radius:6px; padding:.6rem .8rem;">
            <strong style="font-size:.78rem; text-transform:uppercase; letter-spacing:.04em; color:var(--text-muted); display:block; margin-bottom:.2rem;">Catatan pelapor</strong>
            <?= esc((string) $run['note']) ?>
        </p>
    <?php endif; ?>
</section>

<section class="card">
    <h2 style="margin: 0 0 0.75rem; font-size: 1.05rem;">Hasil Per Target Sinkronisasi (<?= count($targets) ?>)</h2>
    <section class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Path Sumber</th>
                    <th>Path Tujuan</th>
                    <th>Status</th>
                    <th style="text-align:right;">Exit</th>
                    <th>Pesan</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($targets === []): ?>
                <tr><td colspan="5" style="text-align:center; padding:1.25rem; color:var(--text-muted);">Run ini tidak membawa daftar target (mis. status skipped/error sebelum loop).</td></tr>
            <?php else: ?>
                <?php foreach ($targets as $t): ?>
                    <tr>
                        <td><code style="font-size:0.8rem;"><?= esc((string) $t['source_path']) ?></code></td>
                        <td><code style="font-size:0.8rem;"><?= esc((string) ($t['dest_path'] ?? '—')) ?></code></td>
                        <td>
                            <?php if ((string) $t['status'] === 'fail'): ?>
                                <span class="badge badge-danger">GAGAL</span>
                            <?php else: ?>
                                <span class="badge badge-success">OK</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;"><?= $t['exit_code'] !== null ? (int) $t['exit_code'] : '—' ?></td>
                        <td style="font-size:.82rem; max-width:340px;" title="<?= esc((string) ($t['message'] ?? '')) ?>"><?= esc(mb_substr((string) ($t['message'] ?? ''), 0, 100)) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
    <p style="color: var(--text-muted); font-size: 0.8rem; margin: 0.6rem 0 0;">
        Sumber kebenaran: payload report dari server pelapor. Status run keseluruhan dihitung ulang oleh aplikasi
        (klien mengaku OK padahal ada target gagal = GAGAL).
    </p>
</section>

<?= $this->endSection() ?>