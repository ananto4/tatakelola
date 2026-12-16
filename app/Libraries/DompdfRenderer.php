<?php

namespace App\Libraries;

use Throwable;

/**
 * Renderer PDF server-side dengan fallback halaman cetak browser.
 *
 * Di hosting yang lengkap, HTML dokumen dirender Dompdf menjadi PDF
 * seperti semula. Bila folder vendor/dompdf di hosting tidak utuh
 * (class Dompdf\Options / Dompdf\Dompdf tidak ditemukan, atau error
 * autoload dari CodeIgniter), renderer TIDAK melempar halaman Error:
 * ia mengembalikan HTML dokumen yang sama, dihias dengan toolbar
 * cetak dan script auto-print, supaya pengguna tetap bisa mencetak /
 * menyimpan sebagai PDF dari browser (Ctrl+P).
 *
 * Pemanggil wajib membedakan hasil PDF vs HTML-fallback lewat
 * isPdf() sebelum memasang header Content-Type/Content-Disposition.
 *
 * @see GuestbookQrHtml untuk pola fallback HTML (QR Buku Tamu, v1.0.80+)
 */
final class DompdfRenderer
{
    /**
     * @return array{output:string, isPdf:bool, fallback:bool}
     */
    public static function render(
        string $html,
        string $title,
        string $author,
        string $subject,
        string $paper = 'a4',
        string $orientation = 'portrait',
        string $defaultFont = ''
    ): array {
        try {
            // Guard vendor dompdf: class_exists ber-autoload bisa
            // melempar ErrorException di CI4 bila berkas vendor hilang
            // di shared hosting — seluruh badan masuk try/catch.
            if (! class_exists(\Dompdf\Dompdf::class) || ! class_exists(\Dompdf\Options::class)) {
                return self::fallback($html, $title);
            }

            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', false);
            if ($defaultFont !== '') {
                $options->set('defaultFont', $defaultFont);
            }

            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->addInfo('Title', $title !== '' ? $title : $subject);
            $dompdf->addInfo('Author', $author !== '' ? $author : 'Tata Kelola');
            $dompdf->addInfo('Subject', $subject);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper($paper !== '' ? $paper : 'a4', $orientation !== '' ? $orientation : 'portrait');
            $dompdf->render();

            $bytes = $dompdf->output();
            if ($bytes === false || $bytes === '') {
                return self::fallback($html, $title);
            }

            return ['output' => $bytes, 'isPdf' => true, 'fallback' => false];
        } catch (Throwable $e) {
            log_message('warning', 'DompdfRenderer fallback HTML: ' . $e->getMessage());

            return self::fallback($html, $title);
        }
    }

    /** Apakah vendor dompdf tersedia (tanpa memicu autoload error)? */
    public static function available(): bool
    {
        try {
            return class_exists(\Dompdf\Dompdf::class) && class_exists(\Dompdf\Options::class);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ubah HTML dokumen menjadi halaman cetak browser: banner petunjuk
     * + toolbar Cetak + auto-print. CSS @page/asli tetap dihormati
     * browser saat mencetak (ukuran kertas mengikuti @page dokumen).
     *
     * @return array{output:string, isPdf:bool, fallback:bool}
     */
    public static function fallback(string $html, string $title = ''): array
    {
        $notice = '<div class="dp-notice" style="font-family:Arial,Helvetica,sans-serif;background:#fff3cd;'
            . 'border:1px solid #d9a400;color:#664d03;padding:10px 14px;margin:0 0 14px 0;font-size:11pt;">'
            . 'Pembuat PDF server (Dompdf) tidak tersedia di hosting ini, sehingga dokumen ditampilkan '
            . 'sebagai halaman cetak. Tekan tombol <strong>Cetak / Simpan PDF</strong> di bawah '
            . '(atau Ctrl+P) lalu pilih <em>Simpan sebagai PDF</em> pada printer tujuan.'
            . '</div>';

        $toolbar = '<div class="dp-toolbar">'
            . '<button type="button" onclick="window.print()">Cetak / Simpan PDF</button>'
            . '</div>';

        $style = '<style>'
            . '.dp-toolbar{margin:0 0 12px 0;font-family:Arial,Helvetica,sans-serif;}'
            . '.dp-toolbar button{background:#0b5ed7;color:#fff;border:0;border-radius:6px;'
            . 'padding:10px 18px;font-size:12pt;cursor:pointer;}'
            . '.dp-toolbar button:hover{background:#0a58ca;}'
            . '@media print{.dp-notice,.dp-toolbar{display:none !important;}}'
            . '</style>';

        $script = '<script>(function(){try{if(window.print){window.print();}}catch(e){}})();</script>';

        $docTitle = htmlspecialchars($title !== '' ? $title : 'Dokumen', ENT_QUOTES, 'UTF-8');

        // Sisipkan banner+toolbar tepat setelah <body...>.
        if (preg_match('/<body[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE) === 1) {
            $pos  = $m[0][1] + strlen($m[0][0]);
            $html = substr($html, 0, $pos) . $notice . $toolbar . substr($html, $pos);
        } else {
            $html = $notice . $toolbar . $html;
        }

        // Sisipkan CSS toolbar sebelum </head> (atau di awal bila tak ada).
        if (stripos($html, '</head>') !== false) {
            $html = str_ireplace('</head>', $style . '</head>', $html);
        } else {
            $html = $style . $html;
        }

        // Sisipkan title + auto-print sebelum penutup </body>.
        $extra = '<title>' . $docTitle . '</title>' . $script;
        if (stripos($html, '</body>') !== false) {
            $html = str_ireplace('</body>', $extra . '</body>', $html);
        } else {
            $html .= $extra;
        }

        return ['output' => $html, 'isPdf' => false, 'fallback' => true];
    }
}
