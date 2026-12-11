<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php
$typeNo = ['CT' => 1, 'CB' => 2, 'CS' => 3, 'CM' => 4, 'CAP' => 5, 'CLTN' => 6];
$selType = $typeNo[strtoupper((string) ($request['leave_type_code'] ?? ''))] ?? 0;
$check = static fn (bool $on): string => $on ? 'X' : '';
$ln = static function (?string $v): string {
    $v = trim((string) $v);
    return $v !== '' ? esc($v) : '…………………………';
};
$sup = $supervisor ?? [];
$app = $approver ?? [];
$bal = $balances ?? [];
$issuedText = $formatDate((string) $permit['issued_date']);
$issuedBy = (string) ($signatoryPos !== '' ? $signatoryPos : 'Pejabat Berwenang');
?>

<style>
    .permit-sheet {
        background: #fff; color: #111;
        max-width: 760px; margin: 0 auto; padding: 2rem 2.4rem;
        border: 1px solid #d9dee6;
        font-family: Arial, Helvetica, sans-serif; font-size: .92rem;
    }
    .permit-headblock { margin-left: 52%; line-height: 1.5; margin-bottom: .3rem; }
    .permit-headblock .hp-place { padding-left: 3.2em; }
    .permit-title { text-align: center; margin: .9rem 0 .7rem; }
    .permit-title h2 { font-size: 1.1rem; text-transform: uppercase; margin: 0; letter-spacing: .02em; }
    .permit-title .no { margin-top: .3rem; }
    .permit-revoked { border: 2px solid #b91c1c; color: #b91c1c; font-weight: 700; text-align: center; padding: .5rem; margin-bottom: .8rem; }
    table.permit-form { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.permit-form td { border: 1px solid #111; padding: .3rem .5rem; vertical-align: middle; }
    table.permit-form tr.sect td { font-weight: 700; padding-left: 1.1rem; }
    table.permit-form .chk { text-align: center; font-size: 1.15rem; }
    table.permit-form .small { font-size: .78rem; }
    table.permit-form .strike { text-decoration: line-through; }
    table.permit-form .tall td { min-height: 34px; }
    .permit-form .sigcell { vertical-align: top; }
    .permit-form .sig-space { height: 40px; }
    .permit-form .sig-name, .permit-form .sig-nip { text-align: center; }
    .permit-form .sig-name { font-weight: 700; }
    .permit-form .sig-notes { font-size: .8rem; margin-bottom: .3rem; }
    .permit-notes { font-size: .68rem; margin-top: .6rem; line-height: 1.55; }
    .permit-notes .nrow { margin-left: 3.5em; text-indent: -3.5em; }
    .permit-verify { width: 100%; margin-top: .9rem; border-top: 1px solid #999; padding-top: .6rem; }
    .permit-verify td { vertical-align: top; }
    .permit-verify .qr-box { width: 150px; text-align: center; }
    .permit-verify .qr-box p { font-size: .68rem; color: #555; margin-top: .3rem; line-height: 1.4; }
    .permit-verify .vtext { font-size: .75rem; color: #444; line-height: 1.55; }
    @media print {
        .panel-sidebar, .panel-topbar, .no-print { display: none !important; }
        .panel-layout { display: block !important; }
        .panel-main { padding: 0 !important; }
        .permit-sheet { border: none; max-width: none; padding: 0; }
        @page { margin: 1.3cm 2cm 1.2cm 2cm; }
    }
    @media (max-width: 640px) {
        .permit-sheet { padding: 1.2rem 1rem; overflow-x: auto; }
        .permit-headblock { margin-left: 8%; }
        table.permit-form { min-width: 560px; }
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
    <div class="permit-headblock">
        <div><?= esc((string) ($institutionCity !== '' ? $institutionCity : 'Tempat')) ?>, <?= esc($issuedText) ?></div>
        <div>Kepada</div>
        <div>Yth. <?= esc($issuedBy) ?></div>
        <div>di</div>
        <div class="hp-place">Tempat</div>
    </div>

    <div class="permit-title">
        <h2>Surat Izin Cuti</h2>
        <div class="no">Nomor: <?= esc((string) $permit['permit_number']) ?></div>
    </div>

    <?php if ((string) $permit['document_status'] === 'REVOKED'): ?>
        <div class="permit-revoked">SURAT INI TELAH DICABUT — TIDAK BERLAKU</div>
    <?php endif; ?>

    <table class="permit-form">
        <tr class="sect"><td colspan="12">I.&emsp;DATA&nbsp;&nbsp;PEGAWAI</td></tr>
        <tr>
            <td colspan="2">Nama</td><td colspan="5"><?= $ln($displayName ?? null) ?></td>
            <td colspan="2">NIP</td><td colspan="3"><?= $ln((string) ($request['nip'] ?? '')) ?></td>
        </tr>
        <tr>
            <td colspan="2">Jabatan</td><td colspan="5"><?= $ln((string) ($request['snapshot_position_name'] ?? '')) ?></td>
            <td colspan="2">Masa Kerja</td><td colspan="3"><?= $ln((string) ($tenure ?? '')) ?></td>
        </tr>
        <tr><td colspan="2">Unit Kerja</td><td colspan="10"><?= $ln((string) ($request['snapshot_work_unit_name'] ?? '')) ?></td></tr>

        <tr class="sect"><td colspan="12">II.&emsp;JENIS CUTI YANG DIAMBIL **</td></tr>
        <tr>
            <td colspan="5">1.&emsp;Cuti Tahunan</td><td class="chk"><?= $check($selType === 1) ?></td>
            <td colspan="5">2.&emsp;Cuti Besar</td><td class="chk"><?= $check($selType === 2) ?></td>
        </tr>
        <tr>
            <td colspan="5">3.&emsp;Cuti Sakit</td><td class="chk"><?= $check($selType === 3) ?></td>
            <td colspan="5">4.&emsp;Cuti Melahirkan</td><td class="chk"><?= $check($selType === 4) ?></td>
        </tr>
        <tr>
            <td colspan="5">5.&emsp;Cuti Karena Alasan Penting</td><td class="chk"><?= $check($selType === 5) ?></td>
            <td colspan="5">6.&emsp;Cuti di Luar Tanggungan Negara</td><td class="chk"><?= $check($selType === 6) ?></td>
        </tr>

        <tr class="sect"><td colspan="12">III.&emsp;ALASAN CUTI</td></tr>
        <tr class="tall"><td colspan="12"><?= esc(trim((string) ($request['reason'] ?? '')) !== '' ? (string) $request['reason'] : '-') ?></td></tr>

        <tr class="sect"><td colspan="12">IV.&emsp;LAMANYA CUTI</td></tr>
        <tr>
            <td colspan="2" class="small">Selama</td>
            <td colspan="3" class="small"><?= esc((string) ($request['working_days_count'] ?? '-')) ?> (hari/bulan/tahun)*</td>
            <td colspan="2" class="small">Mulai Tanggal</td>
            <td colspan="2" class="small"><?= esc($formatDate((string) $request['start_date'])) ?></td>
            <td class="small" style="text-align:center;">s/d</td>
            <td colspan="2" class="small"><?= esc($formatDate((string) $request['end_date'])) ?></td>
        </tr>

        <tr class="sect"><td colspan="12">V.&emsp;CATATAN&nbsp;&nbsp;CUTI ***</td></tr>
        <tr>
            <td colspan="5">1.&emsp;CUTI TAHUNAN</td>
            <td colspan="6">2.&emsp;CUTI BESAR</td><td></td>
        </tr>
        <tr>
            <td>Tahun</td><td>Sisa</td><td colspan="3">Keterangan</td>
            <td colspan="6"><span class="small">3.&emsp;CUTI SAKIT</span></td><td></td>
        </tr>
        <?php foreach ([0, 1, 2] as $i): ?>
            <?php $b = $bal[$i] ?? ['label' => '', 'sisa' => '', 'ket' => '']; ?>
            <tr>
                <td><?= esc((string) $b['label']) ?></td>
                <td style="text-align:center;"><?= esc((string) $b['sisa']) ?></td>
                <td colspan="3" class="small"><?= esc((string) $b['ket']) ?></td>
                <td colspan="6"><span class="small"><?= esc((string) (['4.', '5.', '6.'][$i])) ?>&emsp;<?= esc((string) (['CUTI MELAHIRKAN', 'CUTI KARENA ALASAN PENTING', 'CUTI DI LUAR TANGGUNGAN NEGARA'][$i])) ?></span></td>
                <td></td>
            </tr>
        <?php endforeach; ?>

        <tr class="sect"><td colspan="12">VI.&emsp;ALAMAT SELAMA MENJALANKAN CUTI</td></tr>
        <tr class="tall">
            <td colspan="6" rowspan="2" style="vertical-align:top;"><?= esc(trim((string) ($request['leave_address'] ?? '')) !== '' ? (string) $request['leave_address'] : '-') ?></td>
            <td colspan="2">TELP</td><td colspan="4"><?= $ln((string) ($request['phone_number'] ?? '')) ?></td>
        </tr>
        <tr>
            <td colspan="6" class="sigcell">
                <div style="text-align:center;">Hormat Saya,</div>
                <div class="sig-space"></div>
                <div class="sig-name">(<?= $ln($displayName ?? null) ?>)</div>
                <div class="sig-nip">NIP. <?= $ln((string) ($request['nip'] ?? '')) ?></div>
            </td>
        </tr>

        <tr class="sect"><td colspan="12">VII.&emsp;PERTIMBANGAN ATASAN LANGSUNG **</td></tr>
        <tr>
            <td colspan="3" style="text-align:center;" class="small"><strong>DISETUJUI</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>PERUBAHAN ****</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>DITANGGUHKAN ****</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>TIDAK DISETUJUI ****</strong></td>
        </tr>
        <tr>
            <td colspan="3" class="chk"><?= $check(($sup['decision'] ?? '') === 'approved') ?></td>
            <td colspan="3" class="chk"><?= $check(($sup['decision'] ?? '') === 'change') ?></td>
            <td colspan="3" class="chk"><?= $check(($sup['decision'] ?? '') === 'postponed') ?></td>
            <td colspan="3" class="chk"><?= $check(($sup['decision'] ?? '') === 'rejected') ?></td>
        </tr>
        <tr>
            <td colspan="6" class="sigcell">
                <div class="sig-notes"><em>Alasan / catatan:</em><br><?= esc((string) ($sup['notes'] ?? '')) ?></div>
                <div class="sig-space"></div>
                <div class="sig-name">(<?= $ln((string) ($sup['name'] ?? '')) ?>)</div>
                <div class="sig-nip">NIP. <?= $ln((string) ($sup['nip'] ?? '')) ?></div>
            </td>
            <td colspan="6" class="sigcell"><div class="sig-space"></div></td>
        </tr>

        <tr class="sect"><td colspan="12">VIII.&emsp;KEPUTUSAN PEJABAT YANG BERWENANG MEMBERIKAN CUTI **</td></tr>
        <tr>
            <td colspan="3" style="text-align:center;" class="small"><strong>DISETUJUI</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>PERUBAHAN ****</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>DITANGGUHKAN ****</strong></td>
            <td colspan="3" style="text-align:center;" class="small"><strong>TIDAK DISETUJUI ****</strong></td>
        </tr>
        <tr>
            <td colspan="3" class="chk"><?= $check(($app['decision'] ?? '') === 'approved') ?></td>
            <td colspan="3" class="chk"><?= $check(($app['decision'] ?? '') === 'change') ?></td>
            <td colspan="3" class="chk"><?= $check(($app['decision'] ?? '') === 'postponed') ?></td>
            <td colspan="3" class="chk"><?= $check(($app['decision'] ?? '') === 'rejected') ?></td>
        </tr>
        <tr>
            <td colspan="6" class="sigcell">
                <div class="sig-notes"><em>Alasan / catatan:</em><br><?= esc((string) ($app['notes'] ?? '')) ?></div>
                <div class="sig-space"></div>
                <div class="sig-name">(<?= $ln((string) ($signatoryName ?? '')) ?>)</div>
                <div class="sig-nip">NIP. <?= $ln((string) ($signatoryNip ?? '')) ?></div>
            </td>
            <td colspan="6" class="sigcell"><div class="sig-space"></div></td>
        </tr>
    </table>

    <div class="permit-notes">
        <div>Catatan :</div>
        <div class="nrow">*&emsp;Coret yang tidak perlu</div>
        <div class="nrow">**&emsp;Pilih salah satu dengan memberi tanda centang (X)</div>
        <div class="nrow">***&emsp;diisi oleh pejabat yang menangani bidang kepegawaian sebelum PNS mengajukan Cuti</div>
        <div class="nrow">****&emsp;diberi tanda centang dan alasannya.</div>
    </div>

    <table class="permit-verify">
        <tr>
            <td class="qr-box">
                <div id="permitQr" style="display:inline-block;"></div>
                <p>Pindai untuk verifikasi keaslian surat</p>
            </td>
            <td class="vtext">
                <strong>Surat Izin Cuti Nomor <?= esc((string) $permit['permit_number']) ?></strong><br>
                Pengajuan cuti nomor <?= esc((string) $request['request_number']) ?> —
                diterbitkan di <?= esc((string) ($institutionCity !== '' ? $institutionCity : 'Tempat')) ?>, <?= esc($issuedText) ?><br>
                oleh <?= esc($issuedBy) ?> a.n. <?= esc((string) $institutionName) ?>.<br>
                Verifikasi keaslian: <?= esc((string) $verifyUrl) ?><br>
                Dokumen elektronik sistem <?= esc((string) $institutionName) ?>. Setiap akses verifikasi tercatat di sistem.
            </td>
        </tr>
    </table>
</div>

<script src="<?= base_url('assets/js/qrcode.min.js') ?>"></script>
<script>
(function () {
    var el = document.getElementById('permitQr');
    if (!el || typeof QRCode === 'undefined') { return; }
    new QRCode(el, {
        text: <?= json_encode($verifyUrl) ?>,
        width: 110,
        height: 110,
        correctLevel: QRCode.CorrectLevel.M
    });
})();
</script>

<?= $this->endSection() ?>
