<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success" role="alert"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger" role="alert"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<section class="card" style="margin-bottom: 1.25rem;">
    <h2 style="margin: 0 0 0.3rem; font-size: 1.15rem;">Kunjungan Saya</h2>
    <p style="margin: 0; font-size: 0.86rem; color: var(--text-muted);">
        Tamu yang diteruskan petugas untuk menemui Anda.
        <?php if ((int) ($pendingCount ?? 0) > 0): ?>
            <strong><?= (int) $pendingCount ?> menunggu konfirmasi Anda.</strong>
        <?php endif; ?>
    </p>
</section>

<section class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tamu</th>
                <th>Instansi / Tujuan</th>
                <th>Status</th>
                <th style="text-align: right;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr>
                    <td colspan="4" style="text-align: center; padding: 1.75rem; color: var(--text-muted);">
                        Belum ada tamu yang menemui Anda.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php $meta = $statusLabels[(string) $r['status']] ?? ['label' => (string) $r['status'], 'class' => 'badge-secondary']; ?>
                    <tr>
                        <td>
                            <div style="font-weight: 700;"><?= esc((string) $r['visitor_name']) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($r['created_at'] ?? '-')) ?><?= (string) ($r['phone'] ?? '') !== '' ? ' &bull; ' . esc((string) $r['phone']) : '' ?>
                            </div>
                        </td>
                        <td>
                            <div><?= esc((string) ($r['organization'] ?? '-')) ?></div>
                            <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <?= esc((string) ($r['purpose_name'] ?? '')) ?><?= (string) ($r['purpose_text'] ?? '') !== '' ? ' — ' . esc((string) $r['purpose_text']) : '' ?>
                            </div>
                        </td>
                        <td><span class="badge <?= esc($meta['class']) ?>"><?= esc($meta['label']) ?></span></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <?php if ((string) $r['status'] === 'ditugaskan'): ?>
                                <form action="<?= site_url('panel/buku-tamu/' . (int) $r['id'] . '/konfirmasi') ?>" method="post" style="display: inline;" onsubmit="return confirm('Konfirmasi akan menerima tamu ini? Petugas akan diberi tahu.');">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-primary btn-sm" type="submit">Konfirmasi Pertemuan</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<?= $this->endSection() ?>
