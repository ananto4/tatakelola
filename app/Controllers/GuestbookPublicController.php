<?php

namespace App\Controllers;

use App\Libraries\GuestbookService;
use App\Models\GuestPurposeModel;
use CodeIgniter\Controller;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Form publik Buku Tamu (tanpa login) — diakses dari QR code di lobby.
 *
 * Hanya hidup bila token sesi petugas aktif (lihat GuestbookService).
 * Tanpa pilihan pegawai; posisi GPS divalidasi DI SERVER
 * (haversine terhadap titik satker, radius dari guestbook_settings).
 * Kiriman yang lolos masuk antrean petugas (status menunggu).
 */
class GuestbookPublicController extends Controller
{
    public function form(string $token)
    {
        helper('url');
        $svc = new GuestbookService();

        $session = $svc->activeSession($token);
        if ($session === null) {
            return view('panel/guestbook/public-closed', [
                'title' => 'Buku Tamu — ' . app_name(),
            ]);
        }

        $purposes = [];
        try {
            $purposes = (new GuestPurposeModel())
                ->where('is_active', 1)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->findAll();
        } catch (Throwable) {
            $purposes = [];
        }

        $setting = $svc->setting();

        return view('panel/guestbook/public-form', [
            'title'       => 'Buku Tamu — ' . app_name(),
            'token'       => $token,
            'purposes'    => $purposes,
            'radius'      => $svc->radiusMeters(),
            'locationName' => (string) ($setting['location_name'] ?? ''),
        ]);
    }

    public function submit(string $token)
    {
        helper(['url', 'form']);
        $svc = new GuestbookService();

        $session = $svc->activeSession($token);
        if ($session === null) {
            return redirect()->to(site_url('buku-tamu/form/' . $token))
                ->with('error', 'Form buku tamu sudah tidak aktif. Minta petugas mengaktifkan kembali.');
        }

        $latRaw = trim((string) ($this->request->getPost('latitude') ?? ''));
        $lngRaw = trim((string) ($this->request->getPost('longitude') ?? ''));
        $lat = $latRaw !== '' ? (float) $latRaw : null;
        $lng = $lngRaw !== '' ? (float) $lngRaw : null;

        $check = $svc->validatePublicPosition($lat, $lng);
        if (! $check['ok']) {
            return redirect()->back()->withInput()->with('error', $check['message']);
        }

        $input = $this->request->getPost();
        $input['latitude']  = $lat;
        $input['longitude'] = $lng;
        $input['distance_m'] = $check['distance_m'];

        try {
            $visit = $svc->createVisit($input, GuestbookService::SOURCE_PUBLIC, null, $this->request->getIPAddress());
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Guestbook publik gagal: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan kunjungan. Coba lagi beberapa saat.');
        }

        return redirect()->to(site_url('buku-tamu/form/' . $token . '/sukses'))
            ->with('success', 'Terima kasih, ' . (string) $visit['visitor_name'] . '. Data Anda tercatat di buku tamu — silakan lapor ke petugas untuk diproses. Kedatangan Anda tercatat pukul ' . date('H:i', strtotime((string) ($visit['created_at'] ?? 'now'))) . ' WITA.');
    }

    public function success(string $token)
    {
        helper('url');

        return view('panel/guestbook/public-success', [
            'title' => 'Buku Tamu — ' . app_name(),
        ]);
    }
}
