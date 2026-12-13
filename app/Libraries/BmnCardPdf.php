<?php

namespace App\Libraries;

use App\Models\BmnAssetModel;
use App\Models\BmnMaintenanceModel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * PDF Kartu Perawatan BMN — A5 landscape (seperti kartu inventaris fisik).
 *
 * QR Code verifikasi tertanam server-side (base64 PNG, pola sama dengan
 * LeavePermitPdf). Foto BMN dan logo satker bila ada juga tertanam
 * sebagai data URI agar PDF self-contained; foto privat dibaca dari
 * writable/uploads/bmn/ dengan batas path yang sama seperti controller.
 * File TIDAK disimpan persisten (stream saja, data selalu terkini).
 */
class BmnCardPdf
{
    /** Dompdf memahami nama kertas 'a5' + orientasi landscape. */
    private const PAPER = 'a5';
    private const ORIENTATION = 'landscape';

    /**
     * @param array<string,mixed> $asset baris bmn_assets bergabung (room/pic bila ada)
     * @param array<int,array<string,mixed>> $maintenances (sudah terurut terbaru dulu)
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    public function render(array $asset, array $maintenances, array $institution, string $verifyUrl): string
    {
        $qrDataUri = $this->qrDataUri($verifyUrl);
        $html = $this->html($asset, $maintenances, $institution, $qrDataUri, $verifyUrl);

        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', 'Kartu Perawatan BMN ' . (string) ($asset['asset_code'] ?? ''));
        $dompdf->addInfo('Author', (string) ($institution['name'] ?? ''));
        $dompdf->addInfo('Subject', 'Kartu Perawatan BMN ' . (string) ($asset['name'] ?? ''));
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(self::PAPER, self::ORIENTATION);
        $dompdf->render();

        $bytes = $dompdf->output();
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('Gagal membuat PDF kartu perawatan BMN.');
        }

        return $bytes;
    }

    public function qrDataUri(string $url): string
    {
        $options = new QROptions([
            'outputType'  => QRCode::OUTPUT_IMAGE_PNG,
            'eccLevel'    => QRCode::ECC_M,
            'imageBase64' => false,
            'scale'       => 6,
        ]);

        try {
            $png = (new QRCode($options))->render($url);
        } catch (Throwable $e) {
            log_message('error', 'QR kartu BMN gagal: ' . $e->getMessage());

            return '';
        }

        return 'data:image/png;base64,' . base64_encode((string) $png);
    }

    public function photoDataUri(string $relativePath): string
    {
        return $this->fileDataUri($relativePath, WRITEPATH . 'uploads/bmn');
    }

    private function logoDataUri(string $relativePath): string
    {
        return $this->fileDataUri($relativePath, null);
    }

    private function fileDataUri(string $relativePath, ?string $mustBeUnderDir): string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return '';
        }

        $normalized = ltrim($relativePath, '/');
        if (str_starts_with($normalized, 'writable/')) {
            $normalized = substr($normalized, strlen('writable/'));
        }

        $candidates = [
            WRITEPATH . $normalized,
        ];
        if ($mustBeUnderDir !== null) {
            $candidates[] = $mustBeUnderDir . '/' . basename($relativePath);
        }

        $base = $mustBeUnderDir !== null ? realpath($mustBeUnderDir) : null;

        foreach ($candidates as $file) {
            $real = realpath($file);
            if ($real === false || ! is_file($real)) {
                continue;
            }
            if ($base !== false && strpos($real, $base) !== 0) {
                continue;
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
                continue;
            }

            $data = file_get_contents($real);
            if ($data === false || $data === '') {
                continue;
            }

            return 'data:' . $mime . ';base64,' . base64_encode($data);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $asset
     * @param array<int,array<string,mixed>> $maintenances
     * @param array{name:string,address:string,city:string,logo_path:string} $institution
     */
    private function html(array $asset, array $maintenances, array $institution, string $qrDataUri, string $verifyUrl): string
    {
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        $instName = trim((string) ($institution['name'] ?? ''));
        $instAddr = trim((string) ($institution['address'] ?? ''));
        $logoUri  = $this->logoDataUri((string) ($institution['logo_path'] ?? ''));
        $photoUri = $this->photoDataUri((string) ($asset['photo_path'] ?? ''));

        $categoryLabel  = BmnAssetModel::categoryLabel((string) ($asset['category'] ?? ''));
        $conditionLabel = BmnAssetModel::conditionLabel((string) ($asset['condition'] ?? 'good'));
        $detailLine     = (new BmnAssetModel())->detailLine($asset);

        $roomName = trim((string) ($asset['room_name'] ?? ''));
        $picName  = trim((string) ($asset['pic_display_name'] ?? ($asset['pic_full_name'] ?? '')));

        $row = static function (string $label, string $value) use ($esc): string {
            $value = trim($value);

            return '<tr><td class="k">' . $esc($label) . '</td><td class="v">' . ($value !== '' ? $esc($value) : '&mdash;') . '</td></tr>';
        };

        $maintRows = '';
        if ($maintenances === []) {
            $maintRows = '<tr><td colspan="4" style="text-align:center; color:#666;">Belum ada catatan perawatan.</td></tr>';
        } else {
            foreach ($maintenances as $m) {
                $desc = trim((string) ($m['description'] ?? ''));
                if (mb_strlen($desc) > 140) {
                    $desc = mb_substr($desc, 0, 140) . '…';
                }
                $maintRows .= '<tr>'
                    . '<td>' . $esc(LeaveFormDocx::formatDate((string) ($m['maintained_date'] ?? ''))) . '</td>'
                    . '<td>' . $esc(BmnMaintenanceModel::typeLabel((string) ($m['type'] ?? ''))) . '</td>'
                    . '<td>' . $esc($desc) . '</td>'
                    . '<td>' . $esc(trim((string) ($m['technician'] ?? '')) !== '' ? (string) $m['technician'] : '&mdash;') . '</td>'
                    . '</tr>';
            }
        }

        $photoHtml = $photoUri !== ''
            ? '<img class="photo" src="' . $photoUri . '" alt="Foto BMN">'
            : '<div class="photo-empty">Tidak ada foto</div>';

        $logoHtml = $logoUri !== ''
            ? '<img class="logo" src="' . $logoUri . '" alt="">'
            : '';

        $qrHtml = $qrDataUri !== ''
            ? '<img class="qr" src="' . $qrDataUri . '" alt="QR Verifikasi">'
            : '<div class="qr-empty">QR tidak tersedia</div>';

        return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<style>'
            . '@page { margin: 12mm 12mm 10mm 12mm; }'
            . 'body { font-family: Arial, Helvetica, sans-serif; font-size: 10px; color: #111; margin: 0; }'
            . '.kop { border-bottom: 2px solid #111; padding-bottom: 5px; margin-bottom: 6px; }'
            . '.kop-table { width: 100%; border-collapse: collapse; }'
            . '.kop-table td { vertical-align: middle; padding: 0; }'
            . '.logo { height: 34px; max-width: 60px; }'
            . '.inst-name { font-size: 13px; font-weight: bold; text-transform: uppercase; }'
            . '.inst-addr { font-size: 9px; color: #333; }'
            . 'h1 { font-size: 12px; text-align: center; margin: 4px 0 6px 0; letter-spacing: .4px; }'
            . '.sub { text-align: center; font-size: 9px; color: #555; margin-top: -3px; margin-bottom: 7px; }'
            . 'table.layout { width: 100%; border-collapse: collapse; }'
            . 'table.layout > tr > td { vertical-align: top; padding: 0; }'
            . '.photo-cell { width: 150px; padding-right: 8px !important; }'
            . '.photo { width: 140px; height: 105px; }'
            . '.photo-empty { width: 140px; height: 105px; border: 1px dashed #999; color: #777; font-size: 9px; text-align: center; padding-top: 42px; box-sizing: border-box; }'
            . 'table.data { width: 100%; border-collapse: collapse; }'
            . 'table.data td { padding: 1.5px 4px; border-bottom: 1px dotted #bbb; vertical-align: top; }'
            . 'table.data td.k { width: 118px; color: #444; font-weight: bold; }'
            . '.qr-cell { width: 108px; text-align: center; padding-left: 8px !important; }'
            . '.qr { width: 92px; height: 92px; }'
            . '.qr-url { font-size: 7px; color: #555; word-break: break-all; margin-top: 3px; }'
            . 'h2 { font-size: 10px; margin: 7px 0 3px 0; }'
            . 'table.hist { width: 100%; border-collapse: collapse; }'
            . 'table.hist th, table.hist td { border: 1px solid #888; padding: 2.5px 4px; font-size: 9px; vertical-align: top; }'
            . 'table.hist th { background: #e8e8e8; text-align: left; }'
            . '.foot { margin-top: 6px; font-size: 8px; color: #555; }'
            . '.sigrow { width: 100%; border-collapse: collapse; margin-top: 6px; }'
            . '.sigrow td { width: 50%; vertical-align: top; font-size: 9px; }'
            . '</style></head><body>'
            . '<div class="kop"><table class="kop-table"><tr>'
            . '<td style="width:48px;">' . $logoHtml . '</td>'
            . '<td><div class="inst-name">' . $esc($instName !== '' ? $instName : 'Satuan Kerja') . '</div>'
            . ($instAddr !== '' ? '<div class="inst-addr">' . $esc($instAddr) . '</div>' : '')
            . '</td></tr></table></div>'
            . '<h1>KARTU PERAWATAN BMN</h1>'
            . '<p class="sub">Kartu ini wajib menyertai aset. Pindai QR untuk melihat data terkini di sistem.</p>'
            . '<table class="layout"><tr>'
            . '<td class="photo-cell">' . $photoHtml . '</td>'
            . '<td><table class="data">'
            . $row('Kode BMN', (string) ($asset['asset_code'] ?? ''))
            . $row('Nama Barang', (string) ($asset['name'] ?? ''))
            . $row('Kategori', $categoryLabel)
            . $row('Merek / Tipe', trim((string) ($asset['brand'] ?? '') . ' ' . (string) ($asset['model_type'] ?? '')))
            . $row('Detail', $detailLine)
            . $row('Tahun Perolehan', (string) ($asset['year_acquired'] ?? ''))
            . $row('Kondisi', $conditionLabel)
            . $row('Ruangan', $roomName)
            . $row('Penanggung Jawab', $picName)
            . '</table></td>'
            . '<td class="qr-cell">' . $qrHtml . '<div class="qr-url">' . $esc($verifyUrl) . '</div></td>'
            . '</tr></table>'
            . '<h2>Riwayat Perawatan Terakhir</h2>'
            . '<table class="hist"><thead><tr>'
            . '<th style="width:92px;">Tanggal</th><th style="width:110px;">Jenis</th><th>Keterangan</th><th style="width:120px;">Pelaksana</th>'
            . '</tr></thead><tbody>' . $maintRows . '</tbody></table>'
            . '<table class="sigrow"><tr>'
            . '<td>Diketahui,<br>PIC Ruangan ' . $esc($roomName !== '' ? $roomName : '') . '<br><br><br>( ' . $esc($picName !== '' ? $picName : '…………………') . ' )</td>'
            . '<td style="text-align:right;">Dicetak dari sistem aplikasi,<br>data perawatan mengikuti catatan terbaru.<br><br><br>' . $esc((string) date('d/m/Y H:i')) . ' WIB/WITA setempat</td>'
            . '</tr></table>'
            . '<p class="foot">Verifikasi keaslian: pindai QR di atas atau buka tautan verifikasi. Halaman publik tidak menampilkan NIP maupun nilai aset.</p>'
            . '</body></html>';
    }
}
