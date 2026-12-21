<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\WaPushService;
use App\Libraries\WaSettingService;
use CodeIgniter\Controller;
use Config\Database;

/**
 * Pengaturan Integrasi WhatsApp — khusus admin (wa.manage).
 *
 * Master toggle modul (push keluar + endpoint chat masuk), URL API WhatsApp
 * kustom, provider kirim, nomor uji, dan riwayat push keluar (wa_push_log).
 * Token Bearer dikelola di .env server — panel hanya menampilkan status
 * terpasang/belum, tidak pernah mengisi/menampilkan nilainya.
 */
class WaSettingController extends Controller
{
    /** Provider yang dikenal (hanya 'bot' yang diimplementasi saat ini). */
    private const PROVIDERS = ['bot', 'fonnte', 'wablas', 'custom'];

    public function index()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $settings = WaSettingService::settings();
        $db       = Database::connect();

        // Status token (env) — info terpasang/belum, bukan isian.
        $tokenOutbound = trim((string) env('wa.bot.token', '')) !== '';
        $tokenInbound  = trim((string) env('wa.api.token', '')) !== '';

        // Statistik push hari ini.
        $today       = date('Y-m-d') . ' 00:00:00';
        $pushToday   = (int) $db->table('wa_push_log')->where('created_at >=', $today)->countAllResults();
        $pushOkToday = (int) $db->table('wa_push_log')->where('created_at >=', $today)->where('ok', 1)->countAllResults();

        // Riwayat push terakhir (50 baris).
        $history = $db->table('wa_push_log')->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();

        return view('panel/whatsapp/settings', [
            'title'         => 'Pengaturan WhatsApp — Tata Kelola',
            'pageHeading'   => 'Pengaturan WhatsApp',
            'activeMenu'    => 'whatsapp',
            'settings'      => $settings,
            'tokenOutbound' => $tokenOutbound,
            'tokenInbound'  => $tokenInbound,
            'pushToday'     => $pushToday,
            'pushOkToday'   => $pushOkToday,
            'history'       => $history,
        ]);
    }

    public function update()
    {
        helper(['url', 'whatsapp']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $enabled  = $this->request->getPost('enabled') ? 1 : 0;
        $apiUrl   = trim((string) ($this->request->getPost('api_url') ?? ''));
        $provider = trim((string) ($this->request->getPost('api_provider') ?? 'bot'));
        $testNo   = trim((string) ($this->request->getPost('test_number') ?? ''));

        if ($apiUrl !== '' && ! filter_var($apiUrl, FILTER_VALIDATE_URL)) {
            return redirect()->back()->with('error', 'URL API WhatsApp tidak valid — gunakan URL lengkap (http/https), mis. http://100.64.24.87:3003.');
        }
        if (! in_array($provider, self::PROVIDERS, true)) {
            $provider = 'bot';
        }
        if ($testNo !== '') {
            $normalized = normalize_whatsapp_number($testNo);
            if ($normalized === null) {
                return redirect()->back()->with('error', 'Nomor uji tidak valid — gunakan format 08xx atau 628xx.');
            }
            $testNo = $normalized;
        }

        $before = WaSettingService::settings();
        WaSettingService::save([
            'enabled'      => $enabled,
            'api_url'      => $apiUrl !== '' ? $apiUrl : null,
            'api_provider' => $provider,
            'test_number'  => $testNo !== '' ? $testNo : null,
        ]);

        AuditLog::record('wa.settings.update', 'wa_settings', (int) ($before['id'] ?? 0), [
            'enabled'      => $enabled,
            'api_url'      => $apiUrl,
            'api_provider' => $provider,
            'test_number'  => $testNo,
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Pengaturan WhatsApp diperbarui — modul ' . ($enabled === 1 ? 'AKTIF.' : 'NONAKTIF.'));
    }

    public function test()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $testNo = WaSettingService::testNumber();
        if ($testNo === '') {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Isi dan simpan nomor uji terlebih dahulu.');
        }

        $result = WaPushService::sendToPhone(
            $testNo,
            'Tes kirim WhatsApp dari modul Pengaturan WhatsApp aplikasi. Jika Anda menerima pesan ini, integrasi berfungsi dengan benar.'
        );

        AuditLog::record('wa.test.send', 'wa_push_log', null, ['phone' => $testNo, 'status' => $result['status']]);

        if ($result['ok']) {
            return redirect()->to(site_url('panel/whatsapp'))->with('success', 'Pesan uji terkirim ke ' . $testNo . '.');
        }

        return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Pesan uji gagal: ' . $result['detail']);
    }

    /** Menolak non-admin: kembalikan respons redirect (null bila berhak). */
    private function requireManage(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (can('wa.manage')) {
            return null;
        }

        return redirect()->to(site_url('panel'))->with('error', 'Anda tidak berhak membuka halaman pengaturan WhatsApp.');
    }
}