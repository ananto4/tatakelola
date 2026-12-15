<?php

namespace App\Controllers;

use App\Libraries\GuestbookQrHtml;
use App\Libraries\GuestbookService;
use App\Models\GuestbookSettingModel;
use App\Models\GuestPurposeModel;
use App\Models\GuestVisitModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Buku Tamu — panel petugas & pegawai.
 *
 * Petugas (guestbook.manage): antrean publik, proses (pilih pegawai /
 * tanpa pegawai), catat manual, tandai masuk/keluar, aktivasi form
 * publik + cetak QR (HTML), master tujuan, titik GPS satker.
 * Pegawai (guestbook.view): Kunjungan Saya + konfirmasi pertemuan.
 */
class GuestbookController extends Controller
{
    private GuestbookService $svc;

    protected function initService(): void
    {
        $this->svc = new GuestbookService();
    }

    private function officerId(): int
    {
        return (int) (session()->get('user_id') ?? 0);
    }

    private function employeeId(): int
    {
        return (int) (session()->get('employee_id') ?? 0);
    }

    private function canManage(): bool
    {
        return can('guestbook.manage');
    }

    // ------------------------------------------------------------------ antrean & daftar

    public function index()
    {
        helper(['url', 'form']);
        $this->initService();

        $q      = trim((string) ($this->request->getGet('q') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));
        $date   = trim((string) ($this->request->getGet('tanggal') ?? date('Y-m-d')));

        $builder = Database::connect()->table('guest_visits');
        if ($date !== '') {
            $builder->where('DATE(created_at)', $date);
        }
        if ($status !== '' && in_array($status, [GuestbookService::STATUS_WAITING, GuestbookService::STATUS_ASSIGNED, GuestbookService::STATUS_CONFIRMED, GuestbookService::STATUS_INSIDE, GuestbookService::STATUS_DONE, GuestbookService::STATUS_CANCELLED], true)) {
            $builder->where('status', $status);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('visitor_name', $q)
                ->orLike('organization', $q)
                ->orLike('employee_name', $q)
                ->groupEnd();
        }
        $rows = $builder->orderBy('created_at', 'DESC')->limit(200)->get()->getResultArray();

        $pendingCount = $this->svc->pendingOfficerCount();
        $token        = $this->canManage() ? $this->svc->officerActiveToken($this->officerId()) : null;
        $publicUrl    = $token !== null ? site_url('buku-tamu/form/' . $token) : null;

        return view('panel/guestbook/index', [
            'title'        => 'Buku Tamu — ' . app_name(),
            'pageHeading'  => 'Buku Tamu',
            'activeMenu'   => 'guestbook_queue',
            'rows'         => $rows,
            'filters'      => ['q' => $q, 'status' => $status, 'tanggal' => $date],
            'pendingCount' => $pendingCount,
            'publicActive' => $token !== null,
            'publicUrl'    => $publicUrl,
            'canManage'    => $this->canManage(),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function visitsAll()
    {
        helper(['url', 'form']);
        $this->initService();

        $this->requireManage();

        $q     = trim((string) ($this->request->getGet('q') ?? ''));
        $from  = trim((string) ($this->request->getGet('dari') ?? date('Y-m-01')));
        $to    = trim((string) ($this->request->getGet('sampai') ?? date('Y-m-d')));
        $stats = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = Database::connect()->table('guest_visits');
        if ($from !== '') {
            $builder->where('DATE(created_at) >=', $from);
        }
        if ($to !== '') {
            $builder->where('DATE(created_at) <=', $to);
        }
        if ($stats !== '') {
            $builder->where('status', $stats);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('visitor_name', $q)
                ->orLike('organization', $q)
                ->orLike('employee_name', $q)
                ->orLike('purpose_name', $q)
                ->groupEnd();
        }
        $rows = $builder->orderBy('created_at', 'DESC')->limit(500)->get()->getResultArray();

        if ($this->request->getGet('unduh') === 'csv') {
            return $this->csvResponse($rows, $from, $to);
        }

        return view('panel/guestbook/all', [
            'title'        => 'Semua Kunjungan — Buku Tamu',
            'pageHeading'  => 'Semua Kunjungan',
            'activeMenu'   => 'guestbook_all',
            'rows'         => $rows,
            'filters'      => ['q' => $q, 'dari' => $from, 'sampai' => $to, 'status' => $stats],
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function myVisits()
    {
        helper(['url', 'form']);
        $this->initService();

        $empId = $this->employeeId();
        $rows  = [];
        if ($empId > 0) {
            $rows = Database::connect()->table('guest_visits')
                ->where('employee_id', $empId)
                ->orderBy('created_at', 'DESC')
                ->limit(200)
                ->get()
                ->getResultArray();
        }

        return view('panel/guestbook/mine', [
            'title'        => 'Kunjungan Saya — Buku Tamu',
            'pageHeading'  => 'Kunjungan Saya',
            'activeMenu'   => 'guestbook_mine',
            'rows'         => $rows,
            'pendingCount' => $this->svc->pendingForEmployee($empId),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    // ------------------------------------------------------------------ buat manual (petugas)

    public function create()
    {
        helper(['url', 'form']);
        $this->requireManage();

        return view('panel/guestbook/create', [
            'title'       => 'Catat Tamu Manual — Buku Tamu',
            'pageHeading' => 'Catat Tamu Manual',
            'activeMenu'  => 'guestbook_queue',
            'purposes'    => $this->activePurposes(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        try {
            $visit = $this->svc->createVisit($this->request->getPost(), GuestbookService::SOURCE_OFFICER, $this->officerId(), $this->request->getIPAddress());
            return redirect()->to(site_url('panel/buku-tamu'))
                ->with('success', 'Kunjungan ' . (string) $visit['visitor_name'] . ' tercatat di antrean. Silakan proses: pilih pegawai yang ditemui atau tanpa pegawai.');
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ proses petugas

    public function processForm(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();

        $visit = (new GuestVisitModel())->find($id);
        if (! $visit) {
            throw PageNotFoundException::forPageNotFound('Kunjungan tidak ditemukan.');
        }

        return view('panel/guestbook/process', [
            'title'       => 'Proses Kunjungan — Buku Tamu',
            'pageHeading' => 'Proses Kunjungan',
            'activeMenu'  => 'guestbook_queue',
            'visit'       => $visit,
            'employees'   => $this->activeEmployees(),
        ]);
    }

    public function process(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        $employeeId = (int) ($this->request->getPost('employee_id') ?? 0);
        try {
            $visit = $this->svc->assignEmployee($id, $employeeId, $this->officerId());
            $msg = $employeeId > 0
                ? 'Kunjungan ' . (string) $visit['visitor_name'] . ' diteruskan ke ' . (string) ($visit['employee_name'] ?? 'pegawai') . ' (notifikasi terkirim).'
                : 'Kunjungan ' . (string) $visit['visitor_name'] . ' dicatat tanpa pegawai yang ditemui.';
            return redirect()->to(site_url('panel/buku-tamu'))->with('success', $msg);
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function checkIn(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        try {
            $this->svc->checkIn($id, $this->officerId());
            return redirect()->to(site_url('panel/buku-tamu'))->with('success', 'Tamu ditandai sudah berada di dalam.');
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function checkOut(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        try {
            $this->svc->checkOut($id, $this->officerId());
            return redirect()->to(site_url('panel/buku-tamu'))->with('success', 'Tamu ditandai pulang. Kunjungan selesai.');
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ konfirmasi pegawai

    public function confirm(int $id)
    {
        helper(['url', 'form']);
        $this->initService();

        $empId = $this->employeeId();
        if ($empId <= 0) {
            return redirect()->to(site_url('panel/buku-tamu/kunjungan-saya'))
                ->with('error', 'Akun Anda tidak terhubung ke data pegawai. Hubungi administrator.');
        }

        try {
            $this->svc->confirmVisit($id, $empId, $this->officerId());
            return redirect()->to(site_url('panel/buku-tamu/kunjungan-saya'))
                ->with('success', 'Pertemuan dikonfirmasi. Petugas telah diberi tahu.');
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ aktivasi & QR

    public function activate()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        $token = $this->svc->activate($this->officerId());

        return redirect()->to(site_url('panel/buku-tamu'))
            ->with('success', 'Form publik diaktifkan. Cetak QR dari tombol “Cetak QR” — tautan: ' . site_url('buku-tamu/form/' . $token));
    }

    public function deactivate()
    {
        helper(['url']);
        $this->requireManage();
        $this->initService();

        $this->svc->deactivate($this->officerId());

        return redirect()->to(site_url('panel/buku-tamu'))->with('success', 'Form publik dinonaktifkan. QR yang sudah tercetak tidak lagi dapat dipakai.');
    }

    public function qrPrint()
    {
        helper(['url']);
        $this->requireManage();
        $this->initService();

        $token = $this->svc->officerActiveToken($this->officerId());
        if ($token === null) {
            return redirect()->to(site_url('panel/buku-tamu'))
                ->with('error', 'Form publik belum aktif. Klik “Aktifkan Form Publik” terlebih dahulu.');
        }

        // Halaman HTML cetak dirender langsung di controller (bukan PDF
        // Dompdf, dan bukan file view terpisah): file view baru tidak
        // selalu ikut terpasang bila updater berhenti di tengah karena
        // izin folder di shared hosting, sedangkan halaman ini harus
        // selalu bisa dibuka begitu method-nya terpasang. QR digambar
        // JavaScript lokal di browser (bukan library PHP chillerlan —
        // di cPanel class vendor bisa "not found"); gambar server dari
        // GuestbookQrHtml hanya fallback bila library tersedia.
        try {
            $session   = $this->svc->activeSession($token);
            $qrGen     = new GuestbookQrHtml();
            $publicUrl = site_url('buku-tamu/form/' . $token);
            $expiresAt = (string) (($session['expires_at'] ?? '') !== '' ? $session['expires_at'] : date('Y-m-d H:i:s', time() + 3600));

            $institution = [
                'name'    => institution('institution_name', app_name()),
                'address' => institution('address'),
                'city'    => institution('city'),
            ];
            $qrDataUri    = $qrGen->qrDataUri($publicUrl);
            $expiresLabel = $qrGen->formatDateTime($expiresAt);

            $e     = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
            $name  = $e($institution['name'] !== '' ? $institution['name'] : app_name());
            $addr  = $e($institution['address']);
            $city  = $e($institution['city']);
            $url   = $e($publicUrl);
            $exp   = $e($expiresLabel);
            $qrImg = '<div id="guestQr" class="qr-img" style="display:flex; align-items:center; justify-content:center;min-height:300px;">Memuat QR...</div>'
                . ($qrDataUri !== ''
                    ? '<img id="guestQrImg" class="qr-img" style="display:none;" src="' . $e($qrDataUri) . '" alt="QR Buku Tamu">'
                    : '');

            $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>QR Buku Tamu — ' . $name . '</title>'
                . '<link rel="stylesheet" href="' . $e(base_url('assets/css/tatakelola.css')) . '">'
                . '<style>'
                . '@page { size: A4 portrait; margin: 14mm; }'
                . 'body { background: #eef1f5; font-family: sans-serif; }'
                . '.qr-print { background: #fff; max-width: 640px; margin: 0 auto; padding: 28px 24px; border: 2px solid #111; text-align: center; }'
                . '.inst-name { font-size: 19px; font-weight: 700; text-transform: uppercase; }'
                . '.inst-addr { font-size: 13px; color: #555; }'
                . '.qr-title { font-size: 26px; font-weight: 700; margin: 14px 0 4px; }'
                . '.qr-sub { font-size: 14px; color: #444; }'
                . '.qr-img { width: 300px; height: 300px; margin: 18px auto 6px; }'
                . '.qr-url { font-size: 11px; color: #555; word-break: break-all; margin-top: 8px; }'
                . '.qr-exp { font-size: 12px; color: #b3261e; margin-top: 6px; }'
                . '.toolbar { max-width: 640px; margin: 0 auto 12px; display: flex; gap: 8px; flex-wrap: wrap; }'
                . '@media print { body { background: #fff; } .toolbar, .no-print { display: none !important; } .qr-print { border: 2px solid #111; max-width: none; margin: 0; } }'
                . '</style></head><body style="padding: 16px;">'
                . '<div class="toolbar no-print">'
                . '<a class="btn btn-outline btn-sm" href="' . $e(site_url('panel/buku-tamu')) . '">&larr; Kembali ke Buku Tamu</a> '
                . '<button class="btn btn-primary btn-sm" type="button" onclick="window.print()">Cetak / Simpan PDF</button>'
                . '</div>'
                . '<main class="qr-print">'
                . '<div class="inst-name">' . $name . '</div>'
                . ($addr !== '' ? '<div class="inst-addr">' . $addr . '</div>' : '')
                . ($city !== '' ? '<div class="inst-addr">' . $city . '</div>' : '')
                . '<div class="qr-title">BUKU TAMU DIGITAL</div>'
                . '<div class="qr-sub">Pindai QR code ini untuk mengisi buku tamu.<br>Posisi Anda harus berada di lingkungan kantor (radius 100 meter).</div>'
                . '<div style="margin-top: 6px;">' . $qrImg . '</div>'
                . '<div class="qr-url">' . $url . '</div>'
                . '<div class="qr-exp">Tautan aktif sampai: ' . $exp . ' — setelah itu minta petugas mengaktifkan kembali.</div>'
                . '</main>'
                . '<script src="' . $e(base_url('assets/js/qrcode.min.js')) . '"></script>'
                . '<script>'
                . '(function () {'
                . ' var el = document.getElementById(\'guestQr\');'
                . ' var img = document.getElementById(\'guestQrImg\');'
                . ' var showFallback = function () { if (img) { img.style.display = \'block\'; if (el) { el.style.display = \'none\'; } } else if (el) { el.textContent = \'QR tidak tersedia\'; } };'
                . ' if (!el || typeof QRCode === \'undefined\') { showFallback(); return; }'
                . ' el.textContent = \'\';'
                . ' try { new QRCode(el, { text: ' . json_encode($publicUrl) . ', width: 300, height: 300, correctLevel: QRCode.CorrectLevel.M }); }'
                . ' catch (err) { showFallback(); }'
                . '})();'
                . '</script>'
                . '</body></html>';

            return $this->response->setBody($html);
        } catch (Throwable $e) {
            // Sertakan kelas + pesan asli di log dan di flash singkat agar
            // kegagalan berikutnya bisa didiagnosis tanpa menebak.
            log_message('error', 'Guestbook QR HTML gagal: ' . get_class($e) . ' — ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return redirect()->to(site_url('panel/buku-tamu'))
                ->with('error', 'Gagal menyiapkan halaman QR (' . get_class($e) . ': ' . $e->getMessage() . '). Periksa log aplikasi lalu coba lagi.');
        }
    }

    // ------------------------------------------------------------------ tujuan

    public function purposes()
    {
        helper(['url', 'form']);
        $this->requireManage();

        $rows = (new GuestPurposeModel())->orderBy('sort_order', 'ASC')->orderBy('name', 'ASC')->findAll();

        return view('panel/guestbook/purposes', [
            'title'       => 'Tujuan Kunjungan — Buku Tamu',
            'pageHeading' => 'Tujuan Kunjungan',
            'activeMenu'  => 'guestbook_purposes',
            'rows'        => $rows,
        ]);
    }

    public function purposeStore()
    {
        helper(['url', 'form']);
        $this->requireManage();

        $name = trim((string) ($this->request->getPost('name') ?? ''));
        if ($name === '') {
            return redirect()->back()->withInput()->with('error', 'Nama tujuan wajib diisi.');
        }
        $model = new GuestPurposeModel();
        $max   = (int) ($model->selectMax('sort_order')->first()['sort_order'] ?? 0);
        $model->insert(['name' => mb_substr($name, 0, 100), 'is_active' => 1, 'sort_order' => $max + 1], true);

        return redirect()->to(site_url('panel/buku-tamu/tujuan'))->with('success', 'Tujuan “' . $name . '” ditambahkan.');
    }

    public function purposeToggle(int $id)
    {
        helper(['url']);
        $this->requireManage();

        $model = new GuestPurposeModel();
        $row   = $model->find($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Tujuan tidak ditemukan.');
        }
        $model->update($id, ['is_active' => empty($row['is_active']) ? 1 : 0]);

        return redirect()->to(site_url('panel/buku-tamu/tujuan'))->with('success', 'Status tujuan diubah.');
    }

    // ------------------------------------------------------------------ pengaturan titik GPS

    public function settingsForm()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        return view('panel/guestbook/settings', [
            'title'       => 'Pengaturan Buku Tamu — Titik GPS',
            'pageHeading' => 'Pengaturan Buku Tamu',
            'activeMenu'  => 'guestbook_settings',
            'setting'     => $this->svc->setting(),
        ]);
    }

    public function settingsSave()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $this->initService();

        $latRaw = trim((string) ($this->request->getPost('latitude') ?? ''));
        $lngRaw = trim((string) ($this->request->getPost('longitude') ?? ''));
        $radius = max(10, min(5000, (int) ($this->request->getPost('radius_m') ?? 100)));
        $locName = trim((string) ($this->request->getPost('location_name') ?? ''));

        if ($latRaw === '' || $lngRaw === '') {
            return redirect()->back()->withInput()->with('error', 'Latitude dan longitude wajib diisi (titik tengah kantor).');
        }
        $lat = (float) $latRaw;
        $lng = (float) $lngRaw;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return redirect()->back()->withInput()->with('error', 'Koordinat tidak valid.');
        }

        $model = new GuestbookSettingModel();
        $row   = $model->settingRow();
        $data  = [
            'latitude'      => number_format($lat, 7, '.', ''),
            'longitude'     => number_format($lng, 7, '.', ''),
            'radius_m'      => $radius,
            'location_name' => $locName !== '' ? mb_substr($locName, 0, 150) : null,
            'updated_by'    => $this->officerId(),
            'updated_at'    => date('Y-m-d H:i:s'),
        ];
        if ($row) {
            $model->update((int) $row['id'], $data);
        } else {
            $model->insert($data, true);
        }

        return redirect()->to(site_url('panel/buku-tamu/pengaturan'))
            ->with('success', 'Titik GPS dan radius disimpan. Radius berlaku ' . $radius . ' meter dari titik kantor.');
    }

    // ------------------------------------------------------------------ helper

    private function requireManage(): void
    {
        if (! $this->canManage()) {
            throw PageNotFoundException::forPageNotFound('Hanya petugas buku tamu yang dapat membuka halaman ini.');
        }
    }

    /** @return list<array<string,mixed>> */
    private function activePurposes(): array
    {
        try {
            return (new GuestPurposeModel())
                ->where('is_active', 1)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->findAll();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string,mixed>> */
    private function activeEmployees(): array
    {
        try {
            return Database::connect()->table('employees e')
                ->select('e.id, e.full_name, e.front_title, e.back_title, p.name AS position_name')
                ->join('positions p', 'p.id = e.position_id', 'left')
                ->where('e.is_active', 1)
                ->orderBy('e.full_name', 'ASC')
                ->get()
                ->getResultArray();
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,array{label:string,class:string}> */
    private function statusLabels(): array
    {
        return [
            GuestbookService::STATUS_WAITING   => ['label' => 'Menunggu diproses', 'class' => 'badge-warning'],
            GuestbookService::STATUS_ASSIGNED  => ['label' => 'Menunggu konfirmasi pegawai', 'class' => 'badge-primary'],
            GuestbookService::STATUS_CONFIRMED => ['label' => 'Dikonfirmasi pegawai', 'class' => 'badge-primary'],
            GuestbookService::STATUS_INSIDE    => ['label' => 'Sedang di dalam', 'class' => 'badge-success'],
            GuestbookService::STATUS_DONE      => ['label' => 'Selesai', 'class' => 'badge-secondary'],
            GuestbookService::STATUS_CANCELLED => ['label' => 'Batal', 'class' => 'badge-danger'],
        ];
    }

    /** @param list<array<string,mixed>> $rows */
    private function csvResponse(array $rows, string $from, string $to)
    {
        $labels = $this->statusLabels();
        $out = "Waktu;Nama Tamu;Jenis;Instansi;Telepon;Tujuan;Jumlah;Pegawai Ditemui;Status;Sumber;Jarak (m);Masuk;Keluar\n";
        foreach ($rows as $r) {
            $cells = [
                (string) ($r['created_at'] ?? ''),
                (string) ($r['visitor_name'] ?? ''),
                (string) ($r['visitor_type'] ?? ''),
                (string) ($r['organization'] ?? ''),
                (string) ($r['phone'] ?? ''),
                (string) ($r['purpose_name'] ?? '') . ((string) ($r['purpose_text'] ?? '') !== '' ? ' — ' . (string) $r['purpose_text'] : ''),
                (string) ($r['party_count'] ?? ''),
                (string) ($r['employee_name'] ?? ''),
                $labels[(string) ($r['status'] ?? '')]['label'] ?? (string) ($r['status'] ?? ''),
                (string) ($r['source'] ?? ''),
                (string) ($r['distance_m'] ?? ''),
                (string) ($r['checked_in_at'] ?? ''),
                (string) ($r['checked_out_at'] ?? ''),
            ];
            $cells = array_map(static fn ($c) => '"' . str_replace('"', '""', $c) . '"', $cells);
            $out .= implode(';', $cells) . "\n";
        }

        return $this->response
            ->setContentType('text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="buku-tamu-' . ($from ?: 'semua') . '-' . ($to ?: 'semua') . '.csv"')
            ->setBody("\xEF\xBB\xBF" . $out);
    }
}
