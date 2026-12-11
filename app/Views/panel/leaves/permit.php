<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<style>
    .permit-sheet {
        background: #fff; color: #111;
        max-width: 760px; margin: 0 auto; padding: 2.5rem 3rem;
        border: 1px solid #d9dee6;
    }
    .permit-head { text-align: center; border-bottom: 3px double #111; padding-bottom: 1rem; margin-bottom: 1.5rem; }
    .permit-head img { width: 64px; height: 64px; object-fit: contain; }
    .permit-head .inst { font-size: 1.15rem; font-weight: 700; text-transform: uppercase; margin-top: .5rem; }
    .permit-head .addr { font-size: .85rem; color: #444; }
    .permit-title { text-align: center; margin: 1.5rem 0 1rem; }
    .permit-title h2 { font-size: 1.15rem; text-decoration: underline; text-transform: uppercase; margin: 0; }
    .permit-title .no { margin-top: .35rem; }
    .permit-body p { line-height: 1.7; margin: .6rem 0; text-align: justify; }
    .permit-table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
    .permit-table td { padding: .35rem .5rem; vertical-align: top; }
    .permit-table td.k { width: 180px; }
    .permit-sign { margin-top: 2.5rem; display: grid; grid-template-columns: 1fr 280px; gap: 2rem; }
    .permit-sign .qr-box { text-align: center; }
    .permit-sign .qr-box canvas, .permit-sign .qr-box img { margin: 0 auto; }
    .permit-sign .sig-name { margin-top: 3.5rem; font-weight: 700; text-decoration: underline; }
    @media print {
        .panel-sidebar, .panel-topbar, .no-print { display: none !important; }
        .panel-layout { display: block !important; }
        .panel-main { padding: 0 !important; }
        .permit-sheet { border: none; max-width: none; padding: 0; }
    }
</style>

<div class="no-print" style="max-width:760px; margin:0 auto 1rem; display:flex; gap:.5rem; flex-wrap:wrap;">
    <a class="btn btn-outline btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id']) ?>">&larr; Kembali ke Detail</a>
    <a class="btn btn-primary btn-sm" href="<?= site_url('panel/cuti/' . (int) $request['id'] . '/surat/pdf') ?>">Unduh PDF Surat Izin</a>
    <button class="btn btn-outline btn-sm no-print" type="button" onclick="window.print()">Cetak Halaman Ini</button>
    <?php if ((string) $permit['document_status'] === 'REVOKED'): ?>
        <span class="badge" style="background:#fee2e2; color:#991b1b; align-self:center;">SURAT DICABUT</span>
    <?php endif; ?>
</div>

<div class="permit-sheet">
    <div class="permit-head">
        <?php $logoUrl = institution_logo_url(); ?>
        <?php if ($logoUrl !== ''): ?>
            <img src="<?= esc($logoUrl) ?>" alt="">
        <?php endif; ?>
        <div class="inst"><?= esc((string) $institutionName) ?></div>
        <?php $addr = institution('address'); ?>
        <?php if ($addr !== ''): ?>
            <div class="addr"><?= esc($addr) ?></div>
        <?php endif; ?>
    </div>

    <div class="permit-title">
        <h2>Surat Izin Cuti</h2>
        <div class="no">Nomor: <?= esc((string) $permit['permit_number']) ?></div>
    </div>

    <div class="permit-body">
        <p>
            Berdasarkan pengajuan cuti nomor <strong><?= esc((string) $request['request_number']) ?></strong>,
            dengan ini diberikan izin cuti kepada pegawai berikut:
        </p>

        <table class="permit-table">
            <tr><td class="k">Nama</td><td>: <?= esc((string) ($displayName ?? '-')) ?></td></tr>
            <tr><td class="k">Jenis Cuti</td><td>: <?= esc((string) ($request['leave_type_name'] ?? '-')) ?></td></tr>
            <tr><td class="k">Masa Cuti</td>
                <td>: <?= esc($formatDate((string) $request['start_date'])) ?> s.d. <?= esc($formatDate((string) $request['end_date'])) ?>
                (<?= esc((string) $request['working_days_count']) ?> hari kerja)</td></tr>
            <tr><td class="k">Tanggal Terbit</td><td>: <?= esc($formatDate((string) $permit['issued_date'])) ?></td></tr>
        </table>

        <p>
            Selama menjalani cuti, yang bersangkutan agar menjaga nama baik instansi dan dapat dihubungi kembali
            apabila diperlukan. Demikian surat izin ini diterbitkan untuk dipergunakan sebagaimana mestinya.
        </p>

        <div class="permit-sign">
            <div class="qr-box">
                <div id="permitQr" style="display:inline-block;"></div>
                <p style="font-size:.75rem; color:#555; margin-top:.4rem;">
                    Pindai untuk verifikasi keaslian surat
                </p>
            </div>
            <div style="text-align:left;">
                <p style="margin:0;">
                    <?= esc((string) ($institutionCity !== '' ? $institutionCity : 'Tempat')) ?>,
                    <?= esc($formatDate((string) $permit['issued_date'])) ?>
                </p>
                <p style="margin:0;"><?= esc((string) ($signatoryPos !== '' ? $signatoryPos : 'Pejabat Berwenang')) ?>,</p>
                <div class="sig-name"><?= esc((string) ($signatoryName ?? '-')) ?></div>
                <?php if (! empty($signatoryNip)): ?>
                    <p style="margin:.2rem 0 0;">NIP. <?= esc((string) $signatoryNip) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/qrcode.min.js') ?>"></script>
<script>
(function () {
    var el = document.getElementById('permitQr');
    if (!el || typeof QRCode === 'undefined') { return; }
    new QRCode(el, {
        text: <?= json_encode($verifyUrl) ?>,
        width: 120,
        height: 120,
        correctLevel: QRCode.CorrectLevel.M
    });
})();
</script>

<?= $this->endSection() ?>
