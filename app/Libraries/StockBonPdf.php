<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF Bon Persediaan — A4, satu dokumen memuat BON PERMINTAAN dan,
 * bila sudah ada pengeluaran, TANDA TERIMA di halaman berikutnya.
 * Pola sama BmnCardPdf (Dompdf server-side, tanpa file persisten).
 *
 * @see StockBonDocx untuk versi Word dari data yang sama.
 */
class StockBonPdf
{
    public const PAPER = 'a4';
    public const ORIENTATION = 'portrait';

    /**
     * @param array<string,mixed> $request stock_requests + location_name
     * @param list<array<string,mixed>> $lines stock_request_lines
     * @param list<array<string,mixed>> $issues stock_issues (terurut tanggal)
     * @param list<array<string,mixed>> $issueLines stock_issue_lines tergabung
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    public function render(array $request, array $lines, array $issues, array $issueLines, array $institution): string
    {
        $html = $this->html($request, $lines, $issues, $issueLines, $institution);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', 'Bon Permintaan Persediaan ' . (string) ($request['number_text'] ?? ''));
        $dompdf->addInfo('Author', (string) ($institution['name'] ?? ''));
        $dompdf->addInfo('Subject', 'Bon Permintaan Persediaan');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(self::PAPER, self::ORIENTATION);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF bon persediaan.');
        }

        return $bytes;
    }

    private function html(array $request, array $lines, array $issues, array $issueLines, array $institution): string
    {
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $fmtDate = static fn (?string $d): string => LeaveFormDocx::formatDate((string) ($d ?? ''));

        $instName = trim((string) ($institution['name'] ?? ''));
        $instAddr = trim((string) ($institution['address'] ?? ''));
        $logoUri  = $this->logoDataUri((string) ($institution['logo_path'] ?? ''));

        $kop = '';
        if ($instName !== '') {
            $kop .= '<div class="kop-name">' . $esc(mb_strtoupper($instName)) . '</div>';
        }
        if ($instAddr !== '') {
            $kop .= '<div class="kop-addr">' . $esc($instAddr) . '</div>';
        }
        $kop .= '<div class="kop-sep"></div>';

        $logoHtml = $logoUri !== '' ? '<img class="logo" src="' . $logoUri . '" alt="">' : '';

        // --- BON PERMINTAAN ---
        $number = trim((string) ($request['number_text'] ?? ''));
        $rows = '';
        $no = 0;
        $totalApproved = 0.0;
        foreach ($lines as $line) {
            $no++;
            $approved = (float) ($line['qty_approved'] ?? 0);
            $totalApproved += $approved;
            $rows .= '<tr>'
                . '<td>' . $no . '</td>'
                . '<td>' . $esc((string) ($line['item_name_snapshot'] ?? '')) . '<br><span class="muted">' . $esc((string) ($line['item_code_snapshot'] ?? '')) . '</span></td>'
                . '<td>' . $esc(StockService::qty($line['qty_requested'] ?? 0)) . '</td>'
                . '<td>' . $esc(StockService::qty($line['unit_snapshot'] ?? '')) . '</td>'
                . '<td>' . ($approved > 0 ? $esc(StockService::qty($approved)) : '&mdash;') . '</td>'
                . '<td>' . $esc((string) ($line['status'] ?? '')) . '</td>'
                . '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="6" class="center muted">Belum ada item.</td></tr>';
        }

        $bon = '<div class="title">BON PERMINTAAN PERSEDIAAN</div>'
            . '<div class="subtitle">Nomor: ' . $esc($number !== '' ? $number : '…………………………') . '</div>'
            . '<table class="meta">'
            . '<tr><td class="k">Tanggal Permintaan</td><td>: ' . $esc($fmtDate($request['request_date'] ?? '')) . '</td>'
            . '<td class="k">Tanggal Dibutuhkan</td><td>: ' . $esc($fmtDate($request['needed_date'] ?? '')) . '</td></tr>'
            . '<tr><td class="k">Peminta</td><td colspan="3">: ' . $esc(trim((string) ($request['requester_name'] ?? '')) !== '' ? (string) $request['requester_name'] : '—')
            . (! empty($request['requester_position']) ? ' — ' . $esc((string) $request['requester_position']) : '')
            . (! empty($request['requester_work_unit_name']) ? ' (' . $esc((string) $request['requester_work_unit_name']) . ')' : '') . '</td></tr>'
            . '<tr><td class="k">Gudang</td><td colspan="3">: ' . $esc((string) ($request['location_name'] ?? '—')) . '</td></tr>'
            . '<tr><td class="k">Keperluan</td><td colspan="3">: ' . $esc((string) ($request['purpose_text'] ?? '—')) . '</td></tr>'
            . '</table>'
            . '<table class="items"><thead><tr>'
            . '<th style="width:6%">No</th><th>Nama Barang</th><th style="width:13%">Diminta</th><th style="width:11%">Satuan</th><th style="width:13%">Disetujui</th><th style="width:17%">Status</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<div class="sign-grid">'
            . '<div class="sign"><div>Peminta,</div><div class="sign-space"></div><div class="sign-name">' . $esc((string) ($request['requester_name'] ?? '…………………………')) . '</div>'
            . (! empty($request['requester_nip']) ? '<div>NIP. ' . $esc((string) $request['requester_nip']) . '</div>' : '') . '</div>'
            . '<div class="sign"><div>Pengurus Persediaan,</div><div class="sign-space"></div><div class="sign-name">' . $esc((string) ($request['verified_by_name'] ?? '…………………………')) . '</div></div>'
            . '</div>';

        // --- TANDA TERIMA (bila ada pengeluaran) ---
        $receipt = '';
        if ($issues !== []) {
            $issueLinesById = [];
            foreach ($issueLines as $il) {
                $issueLinesById[(int) $il['issue_id']][] = $il;
            }
            $receipt .= '<div class="page-break"></div><div class="title">TANDA TERIMA PERSEDIAAN</div>';
            foreach ($issues as $issue) {
                $inum = trim((string) ($issue['number_text'] ?? ''));
                $receipt .= '<div class="subtitle">Bukti Pengeluaran Nomor: ' . $esc($inum !== '' ? $inum : '…………………………') . ' &bull; Tanggal: ' . $esc($fmtDate($issue['issue_date'] ?? '')) . '</div>'
                    . '<table class="meta">'
                    . '<tr><td class="k">Dikeluarkan oleh</td><td colspan="3">: ' . $esc(trim((string) ($issue['issued_by_name'] ?? '')) !== '' ? (string) $issue['issued_by_name'] : '—')
                    . (! empty($issue['issued_by_position']) ? ' — ' . $esc((string) $issue['issued_by_position']) : '') . '</td></tr>'
                    . '<tr><td class="k">Diterima oleh</td><td colspan="3">: ' . $esc(trim((string) ($issue['received_by_name'] ?? '')) !== '' ? (string) $issue['received_by_name'] : '—')
                    . (! empty($issue['received_by_position']) ? ' — ' . $esc((string) $issue['received_by_position']) : '')
                    . (! empty($issue['received_by_work_unit_name']) ? ' (' . $esc((string) $issue['received_by_work_unit_name']) . ')' : '') . '</td></tr>'
                    . '</table>';
                $irows = '';
                $ino = 0;
                foreach ($issueLinesById[(int) $issue['id']] ?? [] as $il) {
                    $ino++;
                    $irows .= '<tr><td>' . $ino . '</td>'
                        . '<td>' . $esc((string) ($il['item_name_snapshot'] ?? ''))
                        . (! empty($il['batch_code_snapshot']) ? '<br><span class="muted">Batch: ' . $esc((string) $il['batch_code_snapshot']) . '</span>' : '')
                        . '</td>'
                        . '<td>' . $esc(StockService::qty($il['qty_issued'] ?? 0)) . '</td>'
                        . '<td>' . $esc((string) ($il['unit_snapshot'] ?? '')) . '</td>'
                        . '</tr>';
                }
                if ($irows === '') {
                    $irows = '<tr><td colspan="4" class="center muted">Tidak ada item.</td></tr>';
                }
                $receipt .= '<table class="items"><thead><tr>'
                    . '<th style="width:6%">No</th><th>Nama Barang</th><th style="width:14%">Jumlah Diterima</th><th style="width:11%">Satuan</th>'
                    . '</tr></thead><tbody>' . $irows . '</tbody></table>';
            }
            $receipt .= '<div class="sign-grid">'
                . '<div class="sign"><div>Yang Menyerahkan (Pengurus),</div><div class="sign-space"></div><div class="sign-name">' . $esc((string) ($issues[0]['issued_by_name'] ?? '…………………………')) . '</div>'
                . (! empty($issues[0]['issued_by_nip']) ? '<div>NIP. ' . $esc((string) $issues[0]['issued_by_nip']) . '</div>' : '') . '</div>'
                . '<div class="sign"><div>Yang Menerima,</div><div class="sign-space"></div><div class="sign-name">' . $esc((string) ($issues[0]['received_by_name'] ?? '…………………………')) . '</div>'
                . (! empty($issues[0]['received_by_nip']) ? '<div>NIP. ' . $esc((string) $issues[0]['received_by_nip']) . '</div>' : '') . '</div>'
                . '</div>';
        }

        $css = '<style>'
            . '@page { margin: 14mm 14mm 12mm 14mm; }'
            . 'body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: #111; margin: 0; }'
            . '.wrap { max-width: 100%; }'
            . '.kop { text-align: center; margin-bottom: 10px; }'
            . '.kop-row { display: flex; align-items: center; justify-content: center; gap: 14px; }'
            . '.logo { max-height: 52px; max-width: 72px; object-fit: contain; }'
            . '.kop-name { font-size: 15pt; font-weight: bold; text-transform: uppercase; }'
            . '.kop-addr { font-size: 9.5pt; color: #444; margin-top: 2px; }'
            . '.kop-sep { border-top: 3px double #111; margin-top: 8px; }'
            . '.title { text-align: center; font-size: 15pt; font-weight: bold; margin: 10px 0 2px; letter-spacing: .02em; }'
            . '.subtitle { text-align: center; font-size: 11pt; margin-bottom: 12px; }'
            . 'table.meta { border-collapse: collapse; width: 100%; margin-bottom: 12px; font-size: 10.5pt; }'
            . 'table.meta td { padding: 2px 4px; vertical-align: top; }'
            . 'table.meta td.k { font-weight: bold; width: 24%; }'
            . 'table.items { border-collapse: collapse; width: 100%; margin-bottom: 14px; font-size: 10.5pt; }'
            . 'table.items th, table.items td { border: 1px solid #333; padding: 5px 6px; vertical-align: top; }'
            . 'table.items th { background: #eef2f7; text-align: center; }'
            . '.muted { color: #555; font-size: 9pt; }'
            . '.center { text-align: center; }'
            . '.sign-grid { display: flex; gap: 40px; margin-top: 18px; }'
            . '.sign { flex: 1; font-size: 10.5pt; }'
            . '.sign-space { height: 64px; }'
            . '.sign-name { font-weight: bold; text-decoration: underline; }'
            . '.page-break { page-break-before: always; }'
            . '</style>';

        return '<!doctype html><html lang="id"><head><meta charset="utf-8">' . $css . '</head><body><div class="wrap">'
            . '<div class="kop">' . ($logoHtml !== '' || $kop !== '' ? '<div class="kop-row">' . $logoHtml . '<div>' . $kop . '</div></div>' : $kop) . '</div>'
            . $bon . $receipt
            . '</div></body></html>';
    }

    private function logoDataUri(string $relativePath): string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return '';
        }
        $normalized = ltrim($relativePath, '/');
        if (str_starts_with($normalized, 'writable/')) {
            $normalized = substr($normalized, strlen('writable/'));
        }
        $real = realpath(WRITEPATH . $normalized);
        if ($real === false || ! is_file($real)) {
            return '';
        }
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => null,
        };
        if ($mime === null) {
            return '';
        }
        $data = file_get_contents($real);
        if ($data === false || $data === '') {
            return '';
        }
        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }
}
