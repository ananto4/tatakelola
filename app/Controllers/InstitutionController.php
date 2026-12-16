<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\EmployeeModel;
use App\Models\InstitutionSettingModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Pengaturan Satker & Aplikasi — hanya untuk pemegang permission
 * institution.manage (role admin otomatis lolos di PermissionFilter;
 * role lain bisa diberi lewat menu Peran, default tidak ada yang mendapatkannya).
 *
 * Satu baris aktif di institution_settings adalah sumber kebenaran branding.
 * Logo disimpan di writable/uploads/branding/ dan disajikan lewat logo()
 * (di luar web root, jadi tidak bisa dieksekusi sebagai PHP).
 * Kop dokumen hybrid (v1.0.64): letterhead_mode 'text' (default) memakai
 * teks+logo; 'image' memakai gambar kop penuh dari
 * writable/uploads/letterheads/ (disajikan lewat letterhead()).
 */
class InstitutionController extends Controller
{
    private const LOGO_DIR = 'uploads/branding';
    private const LOGO_MAX_KB = 2048;
    private const LOGO_MIMES = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];

    private const LETTERHEAD_DIR = 'uploads/letterheads';
    private const LETTERHEAD_MAX_KB = 5120;

    public function index()
    {
        helper(['url', 'form']);

        $model    = new InstitutionSettingModel();
        $setting  = $model->where('is_active', 1)->orderBy('id', 'DESC')->first();
        $isNew    = $setting === null;

        if ($isNew) {
            $setting = [
                'institution_name' => '',
                'parent_unit_n1_name' => '',
                'parent_unit_n2_name' => '',
                'app_name'         => 'Tata Kelola',
                'app_short_name'   => 'TK',
                'app_tagline'      => 'Sistem Manajemen Kepegawaian',
                'address'          => '',
                'city'             => trim((string) env('leave.formCity', '')),
                'phone'            => '',
                'email'            => '',
                'logo_path'        => null,
                'letterhead_mode'  => 'text',
                'letterhead_path'  => null,
                'employee_api_url' => null,
                'active_year'      => null,
                'latitude'         => null,
                'longitude'        => null,
                'location_name'    => '',
                'ppk_employee_id'  => null,
                'decree_number'    => '',
                'effective_from'   => date('Y-m-d'),
                'effective_to'     => null,
                'is_active'        => 1,
            ];
        }

        return view('panel/institution/index', [
            'title'       => 'Pengaturan Satker — ' . app_name(),
            'pageHeading' => 'Pengaturan Satker & Aplikasi',
            'activeMenu'  => 'institution',
            'setting'     => $setting,
            'isNew'       => $isNew,
            'employees'   => $this->activeEmployees(),
            'logoUrl'     => institution_logo_url(),
            'letterheadUrl' => institution_letterhead_url(),
        ]);
    }

    public function update()
    {
        helper(['url', 'form']);

        $r = $this->request;

        $rules = [
            'institution_name' => 'required|min_length[3]|max_length[255]',
            'parent_unit_n1_name' => 'permit_empty|max_length[255]',
            'parent_unit_n2_name' => 'permit_empty|max_length[255]',
            'app_name'         => 'required|min_length[2]|max_length[150]',
            'app_short_name'   => 'permit_empty|max_length[10]',
            'app_tagline'      => 'permit_empty|max_length[200]',
            'address'          => 'permit_empty|max_length[1000]',
            'city'             => 'permit_empty|max_length[100]',
            'phone'            => 'permit_empty|max_length[50]',
            'latitude'         => 'permit_empty|decimal',
            'longitude'        => 'permit_empty|decimal',
            'location_name'    => 'permit_empty|max_length[255]',
            'email'            => 'permit_empty|valid_email|max_length[150]',
            'ppk_employee_id'  => 'permit_empty|is_natural_no_zero',
            'decree_number'    => 'permit_empty|max_length[150]',
            'effective_from'   => 'required|valid_date[Y-m-d]',
            'effective_to'     => 'permit_empty|valid_date[Y-m-d]',
            'letterhead_mode'  => 'permit_empty|in_list[text,image]',
            'employee_api_url' => 'permit_empty|valid_url|max_length[500]',
            'active_year'      => 'permit_empty|integer|exact_length[4]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $model    = new InstitutionSettingModel();
        $existing = $model->where('is_active', 1)->orderBy('id', 'DESC')->first();

        $data = [
            'institution_name' => trim((string) $r->getPost('institution_name')),
            'parent_unit_n1_name' => trim((string) $r->getPost('parent_unit_n1_name')) ?: null,
            'parent_unit_n2_name' => trim((string) $r->getPost('parent_unit_n2_name')) ?: null,
            'app_name'         => trim((string) $r->getPost('app_name')),
            'app_short_name'   => trim((string) $r->getPost('app_short_name')) ?: 'TK',
            'app_tagline'      => trim((string) $r->getPost('app_tagline')),
            'address'          => trim((string) $r->getPost('address')) ?: null,
            'city'             => trim((string) $r->getPost('city')) ?: null,
            'phone'            => trim((string) $r->getPost('phone')) ?: null,
            'email'            => trim((string) $r->getPost('email')) ?: null,
            'ppk_employee_id'  => $r->getPost('ppk_employee_id') ? (int) $r->getPost('ppk_employee_id') : null,
            'decree_number'    => trim((string) $r->getPost('decree_number')) ?: null,
            'effective_from'   => (string) $r->getPost('effective_from'),
            'effective_to'     => trim((string) $r->getPost('effective_to')) ?: null,
            'is_active'        => 1,
        ];

        // Koordinat kantor: keduanya terisi atau keduanya kosong,
        // dalam rentang geografis sah.
        $latRaw = trim((string) $r->getPost('latitude'));
        $lngRaw = trim((string) $r->getPost('longitude'));
        if (($latRaw === '') !== ($lngRaw === '')) {
            return redirect()->back()->withInput()
                ->with('error', 'Latitude dan longitude titik kantor harus diisi keduanya (atau dikosongkan keduanya).');
        }
        $data['latitude']  = $latRaw === '' ? null : (float) $latRaw;
        $data['longitude'] = $lngRaw === '' ? null : (float) $lngRaw;
        if ($data['latitude'] !== null && ($data['latitude'] < -90 || $data['latitude'] > 90)) {
            return redirect()->back()->withInput()->with('error', 'Latitude harus antara -90 dan 90.');
        }
        if ($data['longitude'] !== null && ($data['longitude'] < -180 || $data['longitude'] > 180)) {
            return redirect()->back()->withInput()->with('error', 'Longitude harus antara -180 dan 180.');
        }
        $data['location_name'] = trim((string) $r->getPost('location_name')) ?: null;

        if ($data['effective_to'] !== null && $data['effective_to'] < $data['effective_from']) {
            return redirect()->back()->withInput()
                ->with('error', 'Tanggal berlaku akhir tidak boleh lebih awal dari tanggal mulai.');
        }

        // --- Logo lama dipertahankan bila tidak ada upload/hapus baru.
        $data['logo_path'] = $existing['logo_path'] ?? null;

        // --- URL API data pegawai (SIMTEPA): kosong = tombol import nonaktif.
        // Skema hanya http/https; valid_url sudah menyaring bentuk umum.
        $apiUrlRaw = trim((string) $r->getPost('employee_api_url'));
        $apiScheme = strtolower((string) (parse_url($apiUrlRaw, PHP_URL_SCHEME) ?? ''));
        if ($apiUrlRaw !== '' && ! in_array($apiScheme, ['http', 'https'], true)) {
            return redirect()->back()->withInput()
                ->with('error', 'URL API data pegawai harus diawali http:// atau https://.');
        }
        $data['employee_api_url'] = $apiUrlRaw !== '' ? $apiUrlRaw : null;

        // --- Tahun Aktif: kosong = tahun kalender berjalan; rentang sah 2000–2099.
        $activeYearRaw = trim((string) $r->getPost('active_year'));
        if ($activeYearRaw === '') {
            $data['active_year'] = null;
        } else {
            $activeYear = (int) $activeYearRaw;
            if ($activeYear < 2000 || $activeYear > 2099) {
                return redirect()->back()->withInput()
                    ->with('error', 'Tahun aktif harus antara 2000 dan 2099 (atau dikosongkan untuk mengikuti tahun kalender).');
            }
            $data['active_year'] = $activeYear;
        }

        // --- Kop dokumen (hybrid): mode + berkas dipertahankan kecuali diubah ---
        $letterheadMode = trim((string) ($r->getPost('letterhead_mode') ?? ''));
        $data['letterhead_mode'] = in_array($letterheadMode, ['text', 'image'], true)
            ? $letterheadMode
            : ((string) ($existing['letterhead_mode'] ?? 'text') ?: 'text');
        $data['letterhead_path'] = $existing['letterhead_path'] ?? null;

        if ($r->getPost('letterhead_remove')) {
            $this->deleteLetterheadFile($data['letterhead_path'] ?? null);
            $data['letterhead_path'] = null;
            $data['letterhead_mode'] = 'text';
        }

        // --- Logo: hapus ---
        if ($r->getPost('logo_remove')) {
            $this->deleteLogoFile($data['logo_path'] ?? null);
            $data['logo_path'] = null;
        }

        // --- Logo: upload baru (PNG/JPG/WebP/SVG, maks 2 MB, nama acak) ---
        $file = $r->getFile('logo');
        if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $file->isValid() || $file->hasMoved()) {
                return redirect()->back()->withInput()->with('error', 'Berkas logo tidak valid.');
            }
            if ($file->getSizeByUnit('kb') > self::LOGO_MAX_KB) {
                return redirect()->back()->withInput()->with('error', 'Ukuran logo melebihi 2 MB.');
            }
            $mime = (string) $file->getMimeType();
            if (! in_array($mime, self::LOGO_MIMES, true)) {
                return redirect()->back()->withInput()->with('error', 'Format logo harus PNG, JPG, WebP, atau SVG.');
            }

            $dir = WRITEPATH . self::LOGO_DIR;
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }

            $newName = $file->getRandomName();
            $file->move($dir, $newName);

            $this->deleteLogoFile($data['logo_path'] ?? null);
            $data['logo_path'] = self::LOGO_DIR . '/' . $newName;
        }

        // --- Kop image: upload baru (PNG/JPG/WebP/SVG, maks 5 MB, nama acak) ---
        $lhFile = $r->getFile('letterhead');
        if ($lhFile && $lhFile->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $lhFile->isValid() || $lhFile->hasMoved()) {
                return redirect()->back()->withInput()->with('error', 'Berkas kop tidak valid.');
            }
            if ($lhFile->getSizeByUnit('kb') > self::LETTERHEAD_MAX_KB) {
                return redirect()->back()->withInput()->with('error', 'Ukuran kop melebihi 5 MB.');
            }
            $lhMime = (string) $lhFile->getMimeType();
            if (! in_array($lhMime, self::LOGO_MIMES, true)) {
                return redirect()->back()->withInput()->with('error', 'Format kop harus PNG, JPG, WebP, atau SVG.');
            }

            $lhDir = WRITEPATH . self::LETTERHEAD_DIR;
            if (! is_dir($lhDir)) {
                @mkdir($lhDir, 0755, true);
            }

            $lhName = $lhFile->getRandomName();
            $lhFile->move($lhDir, $lhName);

            $this->deleteLetterheadFile($data['letterhead_path'] ?? null);
            $data['letterhead_path'] = self::LETTERHEAD_DIR . '/' . $lhName;
            $data['letterhead_mode'] = 'image';
        }

        // Mode image wajib berkas; tanpa berkas paksa kembali ke teks agar tidak kosong.
        if ($data['letterhead_mode'] === 'image' && trim((string) ($data['letterhead_path'] ?? '')) === '') {
            $data['letterhead_mode'] = 'text';
        }

        try {
            if ($existing) {
                $model->update((int) $existing['id'], $data);
                $targetId = (int) $existing['id'];
                $action   = 'institution.update';
            } else {
                $targetId = (int) $model->insert($data, true);
                $action   = 'institution.create';
            }
        } catch (Throwable $e) {
            log_message('error', 'Institution update gagal: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan pengaturan satker.');
        }

        AuditLog::record($action, 'institution_setting', $targetId, [
            'institution_name' => $data['institution_name'],
            'parent_unit_n1_name' => $data['parent_unit_n1_name'],
            'parent_unit_n2_name' => $data['parent_unit_n2_name'],
            'app_name'         => $data['app_name'],
            'city'             => $data['city'],
            'logo'             => $data['logo_path'] !== null,
            'letterhead_mode'  => $data['letterhead_mode'],
            'letterhead'       => ($data['letterhead_path'] ?? null) !== null,
            'latitude'         => $data['latitude'],
            'longitude'        => $data['longitude'],
            'location_name'    => $data['location_name'],
            // URL API berisi token satker: audit hanya mencatat status terisi, bukan nilainya.
            'employee_api_set' => $data['employee_api_url'] !== null,
        ]);

        return redirect()->to(site_url('panel/pengaturan'))
            ->with('success', 'Pengaturan satuan kerja berhasil disimpan.');
    }

    /**
     * Sajikan logo satker dari writable/ (publik baca, tidak dieksekusi PHP).
     * Didaftarkan tanpa login agar bisa tampil di halaman login.
     */
    public function logo()
    {
        helper(['url']);

        $row  = institution_setting();
        $path = $row['logo_path'] ?? null;

        if (! $path) {
            throw PageNotFoundException::forPageNotFound('Logo belum diatur.');
        }

        // Hanya basename di folder branding yang diizinkan (anti traversal).
        $file = WRITEPATH . self::LOGO_DIR . '/' . basename((string) $path);

        if (! is_file($file)) {
            throw PageNotFoundException::forPageNotFound('Berkas logo tidak ditemukan.');
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimes = [
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg'  => 'image/svg+xml',
        ];

        $mime = $mimes[$ext] ?? 'application/octet-stream';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($file));
    }

    /**
     * Sajikan pratinjau kop image dari writable/uploads/letterheads/.
     * Hanya untuk pratinjau Pengaturan (route publik agar <img> bisa
     * memuatnya tanpa sesi tambahan; berkas kop bukan rahasia).
     */
    public function letterhead()
    {
        helper(['url']);

        $row  = institution_setting();
        $path = $row['letterhead_path'] ?? null;

        if (! $path) {
            throw PageNotFoundException::forPageNotFound('Kop image belum diatur.');
        }

        $file = WRITEPATH . self::LETTERHEAD_DIR . '/' . basename((string) $path);

        if (! is_file($file)) {
            throw PageNotFoundException::forPageNotFound('Berkas kop tidak ditemukan.');
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimes = [
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg'  => 'image/svg+xml',
        ];
        $mime = $mimes[$ext] ?? 'application/octet-stream';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Cache-Control', 'private, max-age=3600')
            ->setBody((string) file_get_contents($file));
    }

    private function deleteLogoFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $file = WRITEPATH . self::LOGO_DIR . '/' . basename($path);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function deleteLetterheadFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $file = WRITEPATH . self::LETTERHEAD_DIR . '/' . basename($path);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function activeEmployees(): array
    {
        $rows     = Database::connect()->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();
        $empModel = new EmployeeModel();

        foreach ($rows as &$row) {
            $row['display_name'] = $empModel->formatDisplayName($row);
        }
        unset($row);

        return $rows;
    }
}
