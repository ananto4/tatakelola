<?php

namespace App\Libraries;

use App\Models\SopModel;

/**
 * Cover PDF SOP: 1 halaman F4/A4 (kertas mengikuti pengaturan
 * leave.formPaper, dinormalisasi LeavePermitService::normalizePaper).
 *
 * Kop via InstitutionLetterhead (hybrid teks/image, pola MeetingDocumentPdf).
 * Isi: judul + identitas SOP (nomor rantai, kategori, unit kerja, versi,
 * tanggal berlaku/tinjau, status), maksud/scope, dan blok tanda tangan
 * penandatangan manual. Tanpa QR — SOP bukan dokumen verifikasi publik.
 */
class SopDocumentPdf
{
    /**
     * @param array<string,mixed> $sop
     * @param array{name:string,address:string,city:string} $institution
     * @return array{output:string, isPdf:bool, fallback:bool}
     */
    public function renderCover(array $sop, array $institution, string $chainNumber, string $paper): array
    {
        $html  = $this->coverHtml($sop, $institution, $chainNumber);
        $title = 'Standar Prosedur Operasional v' . (int) ($sop['version'] ?? 1) . ' — ' . trim((string) ($sop['title'] ?? ''));

        return DompdfRenderer::render(
            $html,
            $title,
            (string) ($institution['name'] ?? 'Tata Kelola'),
            'Standar Prosedur Operasional',
            $paper !== '' ? $paper : 'A4',
            'portrait',
            'sans-serif'
        );
    }

    /**
     * @param array<string,mixed> $sop
     * @param array{name:string,address:string,city:string} $institution
     */
    private function coverHtml(array $sop, array $institution, string $chainNumber): string
    {
        $labels  = SopModel::STATUS_LABELS;
        $status  = (string) ($sop['status'] ?? '');
        $number  = trim($chainNumber);
        $city    = trim((string) ($institution['city'] ?? ''));
        $printed = date('d-m-Y');

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
    @page { margin: 1.4cm 1.8cm 1.2cm 1.8cm; }
    body { font-family: sans-serif; font-size: 10.5pt; color: #111; margin: 0; line-height: 1.45; }
    <?= InstitutionLetterhead::css() ?>
    h1 { font-size: 13pt; margin: 14px 0 2px 0; text-align: center; text-transform: uppercase; }
    h2 { font-size: 11.5pt; margin: 0 0 10px 0; text-align: center; }
    .center { text-align: center; }
    table.meta { border-collapse: collapse; margin: 10px auto 0 auto; font-size: 10.5pt; }
    table.meta td { padding: 2px 8px 2px 0; vertical-align: top; }
    table.meta td.k { font-weight: bold; width: 170px; }
    .purpose { margin-top: 14px; font-size: 10pt; text-align: justify; }
    .purpose h3 { font-size: 10.5pt; margin: 0 0 4px 0; }
    .sig { margin-left: 52%; margin-top: 26px; }
    .sig .blank { height: 62px; }
    .sig .name { font-weight: bold; text-decoration: underline; }
    .foot { margin-top: 16px; font-size: 8pt; color: #555; }
    p { margin: 3px 0; }
</style></head><body>
<?= InstitutionLetterhead::renderForPdf($institution, 'Tata Kelola') ?>
<h1>Standar Prosedur Operasional</h1>
<h2><?= $this->e((string) ($sop['title'] ?? '')) ?></h2>
<div class="center">Nomor: <?= $this->e($number !== '' ? $number : '…………………………') ?></div>

<table class="meta">
    <tr><td class="k">Kategori</td><td>: <?= $this->e((string) ($sop['category_name'] ?? '—')) ?></td></tr>
    <tr><td class="k">Unit Kerja</td><td>: <?= $this->e((string) ($sop['work_unit_name'] ?? '—')) ?></td></tr>
    <tr><td class="k">Versi</td><td>: <?= (int) ($sop['version'] ?? 1) ?></td></tr>
    <tr><td class="k">Status</td><td>: <?= $this->e((string) ($labels[$status] ?? $status)) ?></td></tr>
    <tr><td class="k">Tanggal Berlaku</td><td>: <?= $this->e($this->fmtDate((string) ($sop['effective_date'] ?? ''))) ?></td></tr>
    <tr><td class="k">Tinjau Ulang</td><td>: <?= $this->e($this->fmtDate((string) ($sop['review_date'] ?? ''))) ?></td></tr>
</table>

<?php if (trim((string) ($sop['purpose'] ?? '')) !== ''): ?>
    <div class="purpose">
        <h3>Maksud &amp; Scope</h3>
        <?= nl2br($this->e((string) $sop['purpose'])) ?>
    </div>
<?php endif; ?>

<div class="sig">
    <?php if ($city !== ''): ?>
        <p><?= $this->e($city) ?>, <?= $this->e($printed) ?></p>
    <?php endif; ?>
    <p><?= $this->e((string) ($sop['signatory_position'] ?? '') !== '' ? (string) $sop['signatory_position'] : 'Penandatangan') ?></p>
    <div class="blank"></div>
    <p class="name"><?= $this->e((string) ($sop['signatory_name'] ?? '') !== '' ? (string) $sop['signatory_name'] : '…………………………') ?></p>
    <?php if (trim((string) ($sop['signatory_nip'] ?? '')) !== ''): ?>
        <p>NIP. <?= $this->e((string) $sop['signatory_nip']) ?></p>
    <?php endif; ?>
</div>

<div class="foot">
    Cover SOP v<?= (int) ($sop['version'] ?? 1) ?> dicetak <?= $this->e($printed) ?>. Dokumen prosedur lengkap tersedia pada lampiran SOP di panel Tata Kelola.
</div>
</body></html>
        <?php
        return (string) ob_get_clean();
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private function fmtDate(string $ymd): string
    {
        return LeaveFormDocx::formatDate($ymd);
    }
}