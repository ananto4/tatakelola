<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\WaAutoReplyService;
use App\Libraries\WaMenuService;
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

        // Jawaban otomatis kustom: seluruh aturan + baris yang sedang diedit (?edit=ID).
        $editId   = (int) ($this->request->getGet('edit') ?? 0);
        $editRule = $editId > 0 ? WaAutoReplyService::find($editId) : null;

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
            'autoReplies'   => WaAutoReplyService::all(),
            'editRule'      => $editRule,
            'menuItems'     => WaMenuService::all(),
            'nextMenuNo'    => WaMenuService::nextSuggestedNumber(),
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

    // ==================================================================
    // Jawaban Otomatis Kustom (aturan exact-match keyword -> balasan)
    // ==================================================================

    /**
     * Simpan aturan baru atau perbarui yang sedang diedit (id > 0).
     * Validasi bentrok-kata-bawaan dilakukan WaAutoReplyService::validate().
     */
    public function autoReplySave()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $id       = (int) ($this->request->getPost('id') ?? 0);
        $keyword  = WaAutoReplyService::normalize((string) ($this->request->getPost('keyword') ?? ''));
        $reply    = trim((string) ($this->request->getPost('reply') ?? ''));
        $isActive = $this->request->getPost('is_active') ? 1 : 0;

        $errors = WaAutoReplyService::validate(
            (string) ($this->request->getPost('keyword') ?? ''),
            (string) ($this->request->getPost('reply') ?? '')
        );

        // Duplikat keyword (kecuali diri sendiri saat edit).
        $dup = Database::connect()->table('wa_auto_replies')
            ->where('keyword', $keyword)
            ->where('id !=', $id)
            ->countAllResults();
        if ($dup > 0) {
            $errors[] = 'Keyword "' . $keyword . '" sudah dipakai aturan lain.';
        }

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('error', implode(' ', $errors));
        }

        $now  = date('Y-m-d H:i:s');
        $data = [
            'keyword'    => $keyword,
            'reply'      => $reply,
            'is_active'  => $isActive,
            'updated_at' => $now,
        ];
        $db = Database::connect();

        if ($id > 0) {
            if (WaAutoReplyService::find($id) === null) {
                return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Aturan tidak ditemukan.');
            }

            $db->table('wa_auto_replies')->where('id', $id)->update($data);

            AuditLog::record('wa.auto_reply.update', 'wa_auto_replies', $id, [
                'keyword'   => $keyword,
                'is_active' => $isActive,
            ]);

            return redirect()->to(site_url('panel/whatsapp'))
                ->with('success', 'Aturan "' . $keyword . '" diperbarui.');
        }

        $data['created_at'] = $now;
        $db->table('wa_auto_replies')->insert($data);
        $newId = (int) $db->insertID();

        AuditLog::record('wa.auto_reply.create', 'wa_auto_replies', $newId, [
            'keyword'   => $keyword,
            'is_active' => $isActive,
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Aturan "' . $keyword . '" ditambahkan — aktif saat pesan masuk persis sama (di luar percakapan/intent bawaan).');
    }

    /** Balik status aktif/nonaktif satu aturan. */
    public function autoReplyToggle(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $rule = WaAutoReplyService::find($id);
        if ($rule === null) {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Aturan tidak ditemukan.');
        }

        $newActive = (int) $rule['is_active'] === 1 ? 0 : 1;

        Database::connect()->table('wa_auto_replies')
            ->where('id', $id)
            ->update([
                'is_active'  => $newActive,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        AuditLog::record('wa.auto_reply.toggle', 'wa_auto_replies', $id, [
            'keyword'   => (string) $rule['keyword'],
            'is_active' => $newActive,
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Aturan "' . $rule['keyword'] . '" ' . ($newActive === 1 ? 'diaktifkan.' : 'dinonaktifkan — tetap tersimpan, tidak melayani balasan.'));
    }

    /** Hapus aturan permanen (histori hits ikut hilang — data master tanpa retensi). */
    public function autoReplyDelete(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $rule = WaAutoReplyService::find($id);
        if ($rule === null) {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Aturan tidak ditemukan.');
        }

        Database::connect()->table('wa_auto_replies')->where('id', $id)->delete();

        AuditLog::record('wa.auto_reply.delete', 'wa_auto_replies', $id, [
            'keyword' => (string) $rule['keyword'],
            'hits'    => (int) $rule['hits'],
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Aturan "' . $rule['keyword'] . '" dihapus.');
    }

    /** Pratinjau nyata: kirim balasan aturan ke nomor uji (jalur WaPushService sama seperti tes umum). */
    public function autoReplyTest(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $rule = WaAutoReplyService::find($id);
        if ($rule === null) {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Aturan tidak ditemukan.');
        }

        $testNo = WaSettingService::testNumber();
        if ($testNo === '') {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Isi dan simpan nomor uji terlebih dahulu.');
        }

        $result = WaPushService::sendToPhone($testNo, (string) $rule['reply']);

        AuditLog::record('wa.auto_reply.test', 'wa_auto_replies', $id, [
            'keyword' => (string) $rule['keyword'],
            'phone'   => $testNo,
            'status'  => $result['status'],
        ]);

        if ($result['ok']) {
            return redirect()->to(site_url('panel/whatsapp'))
                ->with('success', 'Pratinjau balasan "' . $rule['keyword'] . '" terkirim ke ' . $testNo . '.');
        }

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('error', 'Pratinjau gagal: ' . $result['detail']);
    }

    // ==================================================================
    // Menu Kustom (nomor 5+) — CRUD item menu dinamis
    // ==================================================================

    /** Simpan item menu baru atau perbarui yang sedang diedit (id > 0). */
    public function menuSave()
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $id     = (int) ($this->request->getPost('id') ?? 0);
        $number = WaMenuService::normalizeNumber($this->request->getPost('menu_number'));
        $label  = trim((string) ($this->request->getPost('label') ?? ''));
        $type   = trim((string) ($this->request->getPost('action_type') ?? 'text'));
        $value  = trim((string) ($this->request->getPost('action_value') ?? ''));
        $active = $this->request->getPost('is_active') ? 1 : 0;
        $sort   = (int) ($this->request->getPost('sort_order') ?? 0);

        $errors = WaMenuService::validate($number, $label, $type, $value, $id);
        if ($errors !== []) {
            return redirect()->back()->withInput()->with('error', implode(' ', $errors));
        }

        $now  = date('Y-m-d H:i:s');
        $data = [
            'menu_number'  => $number,
            'label'        => $label,
            'action_type'  => $type,
            'action_value' => $value,
            'is_active'    => $active,
            'sort_order'   => $sort,
            'updated_at'   => $now,
        ];
        $db = \Config\Database::connect();

        if ($id > 0) {
            if (WaMenuService::find($id) === null) {
                return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Item menu tidak ditemukan.');
            }
            $db->table('wa_menu_items')->where('id', $id)->update($data);
            AuditLog::record('wa.menu.update', 'wa_menu_items', $id, [
                'menu_number' => $number,
                'label'       => $label,
                'is_active'   => $active,
            ]);
            return redirect()->to(site_url('panel/whatsapp'))
                ->with('success', 'Item menu nomor ' . $number . ' (' . $label . ') diperbarui.');
        }

        $data['created_at'] = $now;
        $db->table('wa_menu_items')->insert($data);
        $newId = (int) $db->insertID();
        AuditLog::record('wa.menu.create', 'wa_menu_items', $newId, [
            'menu_number' => $number,
            'label'       => $label,
            'is_active'   => $active,
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Menu kustom nomor ' . $number . ' (' . $label . ') ditambahkan — aktif di menu bot.');
    }

    /** Balik status aktif/nonaktif satu item menu. */
    public function menuToggle(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $item = WaMenuService::find($id);
        if ($item === null) {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Item menu tidak ditemukan.');
        }

        $newActive = (int) $item['is_active'] === 1 ? 0 : 1;
        \Config\Database::connect()->table('wa_menu_items')
            ->where('id', $id)
            ->update([
                'is_active'  => $newActive,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        AuditLog::record('wa.menu.toggle', 'wa_menu_items', $id, [
            'menu_number' => (int) $item['menu_number'],
            'is_active'   => $newActive,
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Menu nomor ' . $item['menu_number'] . ' ' . ($newActive === 1 ? 'diaktifkan.' : 'dinonaktifkan — tidak tampil di menu bot.'));
    }

    /** Hapus item menu permanen. */
    public function menuDelete(int $id)
    {
        helper(['url']);

        $deny = $this->requireManage();
        if ($deny !== null) {
            return $deny;
        }

        $item = WaMenuService::find($id);
        if ($item === null) {
            return redirect()->to(site_url('panel/whatsapp'))->with('error', 'Item menu tidak ditemukan.');
        }

        \Config\Database::connect()->table('wa_menu_items')->where('id', $id)->delete();

        AuditLog::record('wa.menu.delete', 'wa_menu_items', $id, [
            'menu_number' => (int) $item['menu_number'],
            'label'       => (string) $item['label'],
        ]);

        return redirect()->to(site_url('panel/whatsapp'))
            ->with('success', 'Menu kustom nomor ' . $item['menu_number'] . ' (' . $item['label'] . ') dihapus.');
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