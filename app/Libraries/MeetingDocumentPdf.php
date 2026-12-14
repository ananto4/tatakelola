<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF Rapat: undangan, notulen, dan daftar hadir.
 *
 * Dompdf 3, isRemoteEnabled=false (pola AttendanceReportPdf).
 * Kertas A4 portrait — undangan/notulen surat resmi satu arah baca;
 * daftar hadir A4 landscape agar kolom tanda tangan lega.
 * Semua isi dari snapshot meetings/minutes/participants.
 */
class MeetingDocumentPdf
{
    /**
     * @param array<string,mixed> $meeting
     * @param list<array<string,mixed>> $participants
     * @param list<array<string,mixed>> $agendas
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderInvitation(array $meeting, array $participants, array $agendas, array $institution): string
    {
        $html = $this->invitationHtml($meeting, $participants, $agendas, $institution);
        $title = 'Undangan Rapat ' . trim((string) ($meeting['invitation_number_text'] ?? ''));
        return $this->pdf($html, $title, (string) ($institution['name'] ?? 'Tata Kelola'), 'Undangan Rapat');
    }

    /**
     * @param array<string,mixed> $meeting
     * @param array<string,mixed> $minutes
     * @param list<array<string,mixed>> $items (dengan agenda_title bila ada)
     * @param list<array<string,mixed>> $participants (dengan _attendance_label bila ada)
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderMinutes(array $meeting, array $minutes, array $items, array $participants, array $institution): string
    {
        $html = $this->minutesHtml($meeting, $minutes, $items, $participants, $institution);
        $title = 'Notulen Rapat ' . trim((string) ($minutes['number_text'] ?? ''));
        return $this->pdf($html, $title, (string) ($institution['name'] ?? 'Tata Kelola'), 'Notulen Rapat');
    }

    /**
     * @param array<string,mixed> $meeting
     * @param list<array<string,mixed>> $rows baris daftar hadir (name/role/time/method/status)
     * @param array{name:string,address:string,city:string} $institution
     */
    public function renderAttendanceList(array $meeting, array $rows, array $institution): string
    {
        $html = $this->attendanceHtml($meeting, $rows, $institution);
        $title = 'Daftar Hadir Rapat ' . trim((string) ($meeting['title'] ?? ''));
        return $this->pdf($html, $title, (string) ($institution['name'] ?? 'Tata Kelola'), 'Daftar Hadir Rapat', 'landscape');
    }

    private function pdf(string $html, string $title, string $author, string $subject, string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'sans-serif');

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', trim($title) !== '' ? $title : $subject);
        $dompdf->addInfo('Author', $author !== '' ? $author : 'Tata Kelola');
        $dompdf->addInfo('Subject', $subject);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF rapat.');
        }

        return $bytes;
    }

    // ------------------------------------------------------------------ HTML

    /**
     * @param list<array<string,mixed>> $participants
     * @param list<array<string,mixed>> $agendas
     * @param array{name:string,address:string,city:string} $institution
     */
    private function invitationHtml(array $meeting, array $participants, array $agendas, array $institution): string
    {
        $number = trim((string) ($meeting['invitation_number_text'] ?? ''));
        $place = trim((string) ($institution['city'] ?? ''));
        $datePlace = $place !== '' ? $place : '…………………………';

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
    @page { margin: 1.4cm 1.8cm 1.4cm 1.8cm; }
    body { font-family: sans-serif; font-size: 10.5pt; color: #111; margin: 0; line-height: 1.45; }
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 12px; }
    .kop .inst { font-size: 14pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 9.5pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 2px 0; text-align: center; text-transform: uppercase; }
    .center { text-align: center; }
    .meta { font-size: 10.5pt; margin: 10px 0; }
    .meta table { border-collapse: collapse; }
    .meta td { padding: 1px 6px 1px 0; vertical-align: top; }
    .meta td.k { font-weight: bold; width: 130px; }
    table.data { width: 100%; border-collapse: collapse; font-size: 9.5pt; margin: 6px 0 10px 0; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 4px 6px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; }
    h2 { font-size: 11pt; margin: 14px 0 4px 0; }
    .sig { margin-left: 55%; margin-top: 22px; }
    .sig .blank { height: 64px; }
    .foot { margin-top: 14px; font-size: 8pt; color: #555; }
    p { margin: 4px 0; }
</style></head><body>
<div class="kop">
    <div class="inst"><?= $this->e(strtoupper(trim((string) ($institution['name'] ?? 'Tata Kelola')))) ?></div>
    <?php if (trim((string) ($institution['address'] ?? '')) !== ''): ?><div class="addr"><?= $this->e((string) $institution['address']) ?></div><?php endif; ?>
</div>
<h1>Undangan Rapat</h1>
<div class="center">Nomor: <?= $this->e($number !== '' ? $number : '…………………………') ?></div>
<div class="center">Tanggal: <?= $this->e($this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></div>

<div class="meta"><table>
    <tr><td class="k">Perihal</td><td>: <?= $this->e((string) ($meeting['title'] ?? '')) ?></td></tr>
    <tr><td class="k">Hari/Tanggal</td><td>: <?= $this->e($this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></td></tr>
    <tr><td class="k">Pukul</td><td>: <?= $this->e($this->fmtTimeRange($meeting)) ?> WITA</td></tr>
    <tr><td class="k">Tempat</td><td>: <?= $this->e((string) ($meeting['place_name'] ?? '—')) ?></td></tr>
    <?php if (trim((string) ($meeting['chair_name'] ?? '')) !== ''): ?><tr><td class="k">Pimpinan Rapat</td><td>: <?= $this->e(trim((string) $meeting['chair_name']) . (trim((string) ($meeting['chair_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['chair_position']) . ')' : '')) ?></td></tr><?php endif; ?>
    <?php if (trim((string) ($meeting['note_taker_name'] ?? '')) !== ''): ?><tr><td class="k">Notulis</td><td>: <?= $this->e(trim((string) $meeting['note_taker_name']) . (trim((string) ($meeting['note_taker_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['note_taker_position']) . ')' : '')) ?></td></tr><?php endif; ?>
</table></div>

<?php if (trim((string) ($meeting['agenda_text'] ?? '')) !== ''): ?>
    <h2>Agenda</h2>
    <p><?= nl2br($this->e((string) $meeting['agenda_text'])) ?></p>
<?php endif; ?>

<?php if ($agendas !== []): ?>
    <h2>Susunan Agenda</h2>
    <table class="data"><thead><tr><th style="width:6%">No</th><th>Bahasan</th><th style="width:28%">Penyaji</th><th style="width:14%">Waktu</th></tr></thead><tbody>
    <?php $i = 1; foreach ($agendas as $a): ?>
        <tr><td><?= $i++ ?></td><td><?= $this->e((string) ($a['title'] ?? '')) ?></td><td><?= $this->e(trim((string) ($a['presenter_name'] ?? '')) !== '' ? (string) $a['presenter_name'] : '—') ?></td><td><?= ! empty($a['duration_minutes']) ? (int) $a['duration_minutes'] . ' menit' : '—' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
<?php endif; ?>

<?php if ($participants !== []): ?>
    <h2>Daftar Undangan</h2>
    <table class="data"><thead><tr><th style="width:6%">No</th><th>Nama</th><th style="width:18%">NIP</th><th style="width:28%">Jabatan</th><th style="width:16%">Peran</th></tr></thead><tbody>
    <?php $i = 1; foreach ($participants as $p): ?>
        <tr><td><?= $i++ ?></td><td><?= $this->e((string) ($p['participant_name'] ?? '')) ?></td><td><?= $this->e((string) ($p['participant_nip'] ?? '')) ?></td><td><?= $this->e($this->posText($p, 'participant_position_name', 'participant_work_unit_name')) ?></td><td><?= $this->e((string) ($p['role_text'] ?? 'Peserta')) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
<?php endif; ?>

<p>Demikian undangan ini disampaikan. Kehadiran Saudara sangat diharapkan tepat waktu.</p>

<div class="sig">
    <div><?= $this->e($datePlace . ', ' . $this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></div>
    <div><strong><?= $this->e(trim((string) ($meeting['signature_position'] ?? '')) !== '' ? (string) $meeting['signature_position'] : 'Pejabat yang Berwenang') ?></strong></div>
    <div class="blank"></div>
    <div><strong><?= $this->e(trim((string) ($meeting['signature_name'] ?? '')) !== '' ? (string) $meeting['signature_name'] : '…………………………') ?></strong></div>
    <?php if (trim((string) ($meeting['signature_nip'] ?? '')) !== ''): ?><div>NIP. <?= $this->e((string) $meeting['signature_nip']) ?></div><?php endif; ?>
</div>
</body></html>
        <?php
        $html = ob_get_clean();
        return $html === false ? '' : $html;
    }

    /**
     * @param list<array<string,mixed>> $items
     * @param list<array<string,mixed>> $participants
     * @param array{name:string,address:string,city:string} $institution
     */
    private function minutesHtml(array $meeting, array $minutes, array $items, array $participants, array $institution): string
    {
        $number = trim((string) ($minutes['number_text'] ?? ''));
        $place = trim((string) ($institution['city'] ?? ''));
        $datePlace = $place !== '' ? $place : '…………………………';

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
    @page { margin: 1.4cm 1.8cm 1.4cm 1.8cm; }
    body { font-family: sans-serif; font-size: 10.5pt; color: #111; margin: 0; line-height: 1.45; }
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 12px; }
    .kop .inst { font-size: 14pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 9.5pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 2px 0; text-align: center; text-transform: uppercase; }
    .center { text-align: center; }
    .meta { font-size: 10.5pt; margin: 10px 0; }
    .meta table { border-collapse: collapse; }
    .meta td { padding: 1px 6px 1px 0; vertical-align: top; }
    .meta td.k { font-weight: bold; width: 150px; }
    table.data { width: 100%; border-collapse: collapse; font-size: 9pt; margin: 6px 0 10px 0; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 4px 6px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; }
    h2 { font-size: 11pt; margin: 14px 0 4px 0; }
    .sig { margin-left: 55%; margin-top: 22px; }
    .sig .blank { height: 64px; }
    p { margin: 4px 0; }
</style></head><body>
<div class="kop">
    <div class="inst"><?= $this->e(strtoupper(trim((string) ($institution['name'] ?? 'Tata Kelola')))) ?></div>
    <?php if (trim((string) ($institution['address'] ?? '')) !== ''): ?><div class="addr"><?= $this->e((string) $institution['address']) ?></div><?php endif; ?>
</div>
<h1>Notulen Rapat</h1>
<div class="center">Nomor: <?= $this->e($number !== '' ? $number : '…………………………') ?></div>
<div class="center">Tanggal: <?= $this->e($this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></div>

<div class="meta"><table>
    <tr><td class="k">Perihal</td><td>: <?= $this->e((string) ($meeting['title'] ?? '')) ?></td></tr>
    <tr><td class="k">Waktu</td><td>: <?= $this->e($this->fmtDate((string) ($meeting['meeting_date'] ?? '')) . ', pukul ' . $this->fmtTimeRange($meeting) . ' WITA') ?></td></tr>
    <tr><td class="k">Tempat</td><td>: <?= $this->e((string) ($meeting['place_name'] ?? '—')) ?></td></tr>
    <?php if (trim((string) ($meeting['chair_name'] ?? '')) !== ''): ?><tr><td class="k">Pimpinan Rapat</td><td>: <?= $this->e(trim((string) $meeting['chair_name']) . (trim((string) ($meeting['chair_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['chair_position']) . ')' : '')) ?></td></tr><?php endif; ?>
    <?php if (trim((string) ($meeting['note_taker_name'] ?? '')) !== ''): ?><tr><td class="k">Notulis</td><td>: <?= $this->e(trim((string) $meeting['note_taker_name']) . (trim((string) ($meeting['note_taker_position'] ?? '')) !== '' ? ' (' . trim((string) $meeting['note_taker_position']) . ')' : '')) ?></td></tr><?php endif; ?>
</table></div>

<?php if (trim((string) ($minutes['summary_text'] ?? '')) !== ''): ?>
    <h2>Ringkasan Pembahasan</h2>
    <p><?= nl2br($this->e((string) $minutes['summary_text'])) ?></p>
<?php endif; ?>

<?php if ($items !== []): ?>
    <h2>Hasil Pembahasan dan Tindak Lanjut</h2>
    <table class="data"><thead><tr><th style="width:4%">No</th><th style="width:16%">Agenda</th><th style="width:26%">Keputusan</th><th style="width:26%">Tindak Lanjut</th><th style="width:14%">PIC</th><th style="width:8%">Tenggat</th><th style="width:8%">Status</th></tr></thead><tbody>
    <?php $i = 1; foreach ($items as $it): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><?= $this->e(trim((string) ($it['agenda_title'] ?? '')) !== '' ? (string) $it['agenda_title'] : '—') ?></td>
            <td><?= nl2br($this->e((string) ($it['decision_text'] ?? ''))) ?></td>
            <td><?= nl2br($this->e((string) ($it['follow_up_text'] ?? ''))) ?></td>
            <td><?= $this->e(trim((string) ($it['pic_name'] ?? '')) !== '' ? (string) $it['pic_name'] : '—') ?></td>
            <td><?= $this->e(trim((string) ($it['due_date'] ?? '')) !== '' ? $this->fmtDate((string) $it['due_date']) : '—') ?></td>
            <td><?= ($it['follow_up_status'] ?? 'open') === 'done' ? 'Selesai' : 'Belum' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table>
<?php endif; ?>

<?php if (trim((string) ($minutes['notes_text'] ?? '')) !== ''): ?>
    <h2>Catatan Lain</h2>
    <p><?= nl2br($this->e((string) $minutes['notes_text'])) ?></p>
<?php endif; ?>

<?php if ($participants !== []): ?>
    <h2>Peserta</h2>
    <table class="data"><thead><tr><th style="width:6%">No</th><th>Nama</th><th style="width:24%">Peran</th><th style="width:22%">Kehadiran</th></tr></thead><tbody>
    <?php $i = 1; foreach ($participants as $p): ?>
        <tr><td><?= $i++ ?></td><td><?= $this->e((string) ($p['participant_name'] ?? '')) ?></td><td><?= $this->e((string) ($p['role_text'] ?? 'Peserta')) ?></td><td><?= $this->e((string) ($p['_attendance_label'] ?? ($p['attendance_status'] ?? 'invited'))) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
<?php endif; ?>

<div class="sig">
    <div><?= $this->e($datePlace . ', ' . $this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></div>
    <div><strong><?= $this->e(trim((string) ($minutes['signature_position'] ?? '')) !== '' ? (string) $minutes['signature_position'] : 'Pejabat yang Berwenang') ?></strong></div>
    <div class="blank"></div>
    <div><strong><?= $this->e(trim((string) ($minutes['signature_name'] ?? '')) !== '' ? (string) $minutes['signature_name'] : '…………………………') ?></strong></div>
    <?php if (trim((string) ($minutes['signature_nip'] ?? '')) !== ''): ?><div>NIP. <?= $this->e((string) $minutes['signature_nip']) ?></div><?php endif; ?>
</div>
</body></html>
        <?php
        $html = ob_get_clean();
        return $html === false ? '' : $html;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array{name:string,address:string,city:string} $institution
     */
    private function attendanceHtml(array $meeting, array $rows, array $institution): string
    {
        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
<style>
    @page { margin: 1.2cm 1.0cm 1.4cm 1.0cm; }
    body { font-family: sans-serif; font-size: 9.5pt; color: #111; margin: 0; line-height: 1.4; }
    .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 10px; }
    .kop .inst { font-size: 13pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; }
    .kop .addr { font-size: 9.5pt; margin-top: 2px; }
    h1 { font-size: 13pt; margin: 0 0 6px 0; text-align: center; text-transform: uppercase; }
    .meta { font-size: 9.5pt; margin-bottom: 8px; }
    .meta table { border-collapse: collapse; }
    .meta td { padding: 1px 6px 1px 0; vertical-align: top; }
    .meta td.k { font-weight: bold; width: 130px; }
    table.data { width: 100%; border-collapse: collapse; font-size: 9pt; }
    table.data th, table.data td { border: 0.5pt solid #555; padding: 5px 6px; vertical-align: top; }
    table.data th { background: #e8edf2; text-align: left; }
    table.data td.sig { height: 26px; }
    .foot { position: fixed; bottom: -0.9cm; left: 0; right: 0; font-size: 7.5pt; color: #555; text-align: center; }
    .pagenum:after { content: counter(page); }
</style></head><body>
<div class="kop">
    <div class="inst"><?= $this->e(strtoupper(trim((string) ($institution['name'] ?? 'Tata Kelola')))) ?></div>
    <?php if (trim((string) ($institution['address'] ?? '')) !== ''): ?><div class="addr"><?= $this->e((string) $institution['address']) ?></div><?php endif; ?>
</div>
<h1>Daftar Hadir Rapat</h1>
<div class="meta"><table>
    <tr><td class="k">Perihal</td><td>: <?= $this->e((string) ($meeting['title'] ?? '')) ?></td></tr>
    <tr><td class="k">Hari/Tanggal</td><td>: <?= $this->e($this->fmtDate((string) ($meeting['meeting_date'] ?? ''))) ?></td></tr>
    <tr><td class="k">Tempat</td><td>: <?= $this->e((string) ($meeting['place_name'] ?? '—')) ?></td></tr>
</table></div>

<table class="data"><thead><tr><th style="width:4%">No</th><th style="width:26%">Nama</th><th style="width:16%">Peran</th><th style="width:11%">Waktu Hadir</th><th style="width:11%">Metode</th><th style="width:12%">Status</th><th style="width:20%">Tanda Tangan</th></tr></thead><tbody>
<?php if ($rows === []): ?>
    <tr><td colspan="7" style="text-align:center; padding:14px;">Belum ada peserta.</td></tr>
<?php else: $i = 1; foreach ($rows as $r): ?>
    <tr><td><?= $i++ ?></td><td><?= $this->e((string) ($r['name'] ?? '')) ?></td><td><?= $this->e((string) ($r['role'] ?? 'Peserta')) ?></td><td><?= $this->e((string) ($r['time'] ?? '—')) ?></td><td><?= $this->e((string) ($r['method'] ?? '—')) ?></td><td><?= $this->e((string) ($r['status'] ?? '—')) ?></td><td class="sig"></td></tr>
<?php endforeach; endif; ?>
</tbody></table>

<div class="foot">Daftar Hadir — <?= $this->e(trim((string) ($institution['name'] ?? 'Tata Kelola'))) ?> &nbsp;|&nbsp; Halaman <span class="pagenum"></span></div>
</body></html>
        <?php
        $html = ob_get_clean();
        return $html === false ? '' : $html;
    }

    // ------------------------------------------------------------------ util

    /**
     * @param array<string,mixed> $row
     */
    private function posText(array $row, string $posKey, string $unitKey): string
    {
        $pos  = trim((string) ($row[$posKey] ?? ''));
        $unit = trim((string) ($row[$unitKey] ?? ''));
        if ($pos !== '' && $unit !== '') {
            return $pos . ' — ' . $unit;
        }

        return $pos !== '' ? $pos : ($unit !== '' ? $unit : '—');
    }

    /**
     * @param array<string,mixed> $meeting
     */
    private function fmtTimeRange(array $meeting): string
    {
        $start = trim((string) ($meeting['start_time'] ?? ''));
        $end   = trim((string) ($meeting['end_time'] ?? ''));
        $out   = $start !== '' ? substr($start, 0, 5) : '—';
        if ($end !== '') {
            $out .= ' s.d. ' . substr($end, 0, 5);
        }

        return $out;
    }

    private function fmtDate(string $v): string
    {
        $v = trim($v);
        if ($v === '') {
            return '—';
        }
        $ts = strtotime($v);
        if ($ts === false) {
            return $v;
        }
        static $days = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        static $months = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        $dow = (int) date('N', $ts);
        $dom = (int) date('j', $ts);
        $mon = (int) date('n', $ts);
        $yr  = date('Y', $ts);

        return ($days[$dow] ?? '') . ', ' . $dom . ' ' . ($months[$mon] ?? '') . ' ' . $yr;
    }

    private function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}
