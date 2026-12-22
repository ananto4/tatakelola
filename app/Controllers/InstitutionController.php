<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\EmployeeModel;
use App\Models\InstitutionSettingModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use RuntimeException;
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
 *
 * Perbaikan:
 *  - Semua validasi (termasuk berkas) dilakukan SEBELUM operasi file.
 *  - Berkas baru dipindah dulu, DB disimpan, BARU berkas lama dihapus.
 *    Bila DB gagal, berkas baru dibersihkan (tidak ada file yatim / gambar rusak).
 *  - Penyajian gambar memakai nosniff + CSP sandbox (SVG tidak bisa menjalankan script).
 *  - Ekstensi berkas ditentukan dari MIME tervalidasi, bukan tebakan framework.
 *  - ppk_employee_id dicek harus pegawai aktif.
 */
class InstitutionController extends Controller
{
    private const LOGO_DIR = 'uploads/branding';
    private const LOGO_MAX_KB = 2048;

    private const LETTERHEAD_DIR = 'uploads/letterheads';
    private const LETTERHEAD_MAX_KB = 5120;

    /** MIME gambar yang diizinkan => ekstensi tersimpan. */
    private const IMAGE_MIMES = [
        'image/png'     => 'png',
        'image/jpeg'    => 'jpg',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
    ];

    /** Ekstensi tersimpan => Content-Type saat disajikan. */
    private const EXT_MIMES = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
    ];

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
                'timezone'         => null,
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

        // Self-heal file cache zona waktu: nilai DB = sumber kebenaran
        // (aman bila writable/cache dibersihkan di antara request).
        $this->syncTimezoneCache($setting['timezone'] ?? null);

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
            'timezone'         => 'permit_empty|max_length[64]',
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
            'timezone'         => trim((string) $r->getPost('timezone')) ?: null,
            'is_active'        => 1,
        ];

        // --- PPK: harus pegawai aktif (kecuali tidak berubah dari nilai tersimpan) ---
        if ($data['ppk_employee_id'] !== null
            && $data['ppk_employee_id'] !== (int) ($existing['ppk_employee_id'] ?? 0)
        ) {
            $ppkOk = Database::connect()->table('employees')
                ->where('id', $data['ppk_employee_id'])
                ->where('is_active', 1)
                ->countAllResults() > 0;
            if (! $ppkOk) {
                return redirect()->back()->withInput()
                    ->with('error', 'Pegawai PPK yang dipilih tidak ditemukan atau tidak aktif.');
            }
        }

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

        // --- Zona waktu: hanya identifier IANA valid; kosong = default aplikasi.
        if ($data['timezone'] !== null && ! in_array($data['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            return redirect()->back()->withInput()
                ->with('error', 'Zona waktu tidak valid — pilih salah satu zona yang tersedia.');
        }

        // =====================================================================
        // TAHAP 1 — Validasi berkas (BELUM menyentuh disk).
        // =====================================================================
        $logoFile = $r->getFile('logo');
        $logoExt  = null;
        $hasNewLogo = $logoFile && $logoFile->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasNewLogo) {
            $err = $this->checkImageUpload($logoFile, self::LOGO_MAX_KB, 'logo', $logoExt);
            if ($err !== null) {
                return redirect()->back()->withInput()->with('error', $err);
            }
        }

        $lhFile = $r->getFile('letterhead');
        $lhExt  = null;
        $hasNewLetterhead = $lhFile && $lhFile->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasNewLetterhead) {
            $err = $this->checkImageUpload($lhFile, self::LETTERHEAD_MAX_KB, 'kop', $lhExt);
            if ($err !== null) {
                return redirect()->back()->withInput()->with('error', $err);
            }
        }

        // =====================================================================
        // TAHAP 2 — Tentukan keadaan akhir (path, mode) + daftar yang dihapus
        // SETELAH DB sukses. Berkas lama dipertahankan bila tidak ada perubahan.
        // =====================================================================
        $oldLogo       = $existing['logo_path'] ?? null;
        $oldLetterhead = $existing['letterhead_path'] ?? null;

        $data['logo_path']       = $oldLogo;
        $data['letterhead_path'] = $oldLetterhead;

        $letterheadMode = trim((string) ($r->getPost('letterhead_mode') ?? ''));
        $data['letterhead_mode'] = in_array($letterheadMode, ['text', 'image'], true)
            ? $letterheadMode
            : ((string) ($existing['letterhead_mode'] ?? 'text') ?: 'text');

        $deleteAfterSave = []; // [['logo'|'letterhead', path], ...]

        if ($r->getPost('letterhead_remove')) {
            $deleteAfterSave[] = ['letterhead', $oldLetterhead];
            $data['letterhead_path'] = null;
            $data['letterhead_mode'] = 'text';
        }
        if ($r->getPost('logo_remove')) {
            $deleteAfterSave[] = ['logo', $oldLogo];
            $data['logo_path'] = null;
        }

        // =====================================================================
        // TAHAP 3 — Pindahkan berkas baru ke disk (dilacak untuk rollback).
        // =====================================================================
        $newFiles = []; // path absolut berkas baru, untuk dibersihkan bila gagal

        try {
            if ($hasNewLogo) {
                $rel = $this->storeUpload($logoFile, self::LOGO_DIR, (string) $logoExt);
                $newFiles[] = WRITEPATH . $rel;
                if ($oldLogo && ! $r->getPost('logo_remove')) {
                    $deleteAfterSave[] = ['logo', $oldLogo];
                }
                $data['logo_path'] = $rel;
            }

            if ($hasNewLetterhead) {
                $rel = $this->storeUpload($lhFile, self::LETTERHEAD_DIR, (string) $lhExt);
                $newFiles[] = WRITEPATH . $rel;
                if ($oldLetterhead && ! $r->getPost('letterhead_remove')) {
                    $deleteAfterSave[] = ['letterhead', $oldLetterhead];
                }
                $data['letterhead_path'] = $rel;
                $data['letterhead_mode'] = 'image';
            }
        } catch (Throwable $e) {
            $this->cleanupFiles($newFiles);
            log_message('error', 'Institution upload gagal: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan berkas unggahan.');
        }

        // Mode image wajib berkas; tanpa berkas paksa kembali ke teks agar tidak kosong.
        if ($data['letterhead_mode'] === 'image' && trim((string) ($data['letterhead_path'] ?? '')) === '') {
            $data['letterhead_mode'] = 'text';
        }

        // =====================================================================
        // TAHAP 4 — Simpan ke DB. Gagal => buang berkas baru, berkas lama utuh.
        // =====================================================================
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
            $this->cleanupFiles($newFiles);
            log_message('error', 'Institution update gagal: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan pengaturan satker.');
        }

        // =====================================================================
        // TAHAP 5 — DB sukses: sekarang aman menghapus berkas lama.
        // =====================================================================
        foreach ($deleteAfterSave as [$type, $p]) {
            if ($type === 'logo') {
                $this->deleteLogoFile($p);
            } else {
                $this->deleteLetterheadFile($p);
            }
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

        // Selaraskan file cache zona waktu (dipakai Config\App saat bootstrap).
        $this->syncTimezoneCache($data['timezone']);

        return redirect()->to(site_url('panel/pengaturan'))
            ->with('success', 'Pengaturan satuan kerja berhasil disimpan.');
    }

    /**
     * Sajikan logo satker dari writable/ (publik baca, tidak dieksekusi PHP).
     * Didaftarkan tanpa login agar bisa tampil di halaman login.
     *
     * Catatan: pastikan institution_logo_url() menambahkan versi, mis.
     * ?v=<filemtime>, agar cache 1 hari tidak menampilkan logo lama.
     */
    public function logo()
    {
        helper(['url']);

        $row = institution_setting();

        return $this->serveImage(
            self::LOGO_DIR,
            $row['logo_path'] ?? null,
            'Logo belum diatur.',
            'Berkas logo tidak ditemukan.',
            'public, max-age=86400'
        );
    }

    /**
     * Sajikan pratinjau kop image dari writable/uploads/letterheads/.
     * Hanya untuk pratinjau Pengaturan (route publik agar <img> bisa
     * memuatnya tanpa sesi tambahan; berkas kop bukan rahasia —
     * jangan taruh tanda tangan/stempel asli di gambar kop).
     */
    public function letterhead()
    {
        helper(['url']);

        $row = institution_setting();

        return $this->serveImage(
            self::LETTERHEAD_DIR,
            $row['letterhead_path'] ?? null,
            'Kop image belum diatur.',
            'Berkas kop tidak ditemukan.',
            'private, max-age=3600'
        );
    }

    // -------------------------------------------------------------------------
    // Helper berkas
    // -------------------------------------------------------------------------

    /**
     * Validasi unggahan gambar tanpa memindahkannya.
     * Mengembalikan pesan error, atau null bila sah (ekstensi aman lewat $ext).
     */
    private function checkImageUpload(UploadedFile $file, int $maxKb, string $label, ?string &$ext): ?string
    {
        $ext = null;

        if (! $file->isValid() || $file->hasMoved()) {
            return 'Berkas ' . $label . ' tidak valid.';
        }
        if ($file->getSizeByUnit('kb') > $maxKb) {
            return 'Ukuran ' . $label . ' melebihi ' . ($maxKb / 1024) . ' MB.';
        }

        $ext = $this->detectImageExt($file);
        if ($ext === null) {
            return 'Format ' . $label . ' harus PNG, JPG, WebP, atau SVG.';
        }

        return null;
    }

    /**
     * Tentukan ekstensi aman dari MIME hasil finfo. Untuk SVG, finfo kadang
     * mengembalikan text/plain atau text/xml, jadi dicek juga ekstensi klien
     * dan keberadaan tag <svg>.
     */
    private function detectImageExt(UploadedFile $file): ?string
    {
        $mime = strtolower((string) $file->getMimeType());

        if (isset(self::IMAGE_MIMES[$mime])) {
            return self::IMAGE_MIMES[$mime];
        }

        if (in_array($mime, ['text/plain', 'text/xml', 'application/xml'], true)
            && strtolower((string) $file->getClientExtension()) === 'svg'
        ) {
            $head = (string) @file_get_contents($file->getTempName(), false, null, 0, 65536);
            if (stripos($head, '<svg') !== false) {
                return 'svg';
            }
        }

        return null;
    }

    /**
     * Pindahkan unggahan ke writable/<relDir>/ dengan nama acak + ekstensi
     * tervalidasi. Mengembalikan path relatif terhadap WRITEPATH.
     *
     * @throws RuntimeException
     */
    private function storeUpload(UploadedFile $file, string $relDir, string $ext): string
    {
        $dir = WRITEPATH . $relDir;

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Folder tujuan tidak dapat dibuat: ' . $relDir);
        }
        if (! is_writable($dir)) {
            throw new RuntimeException('Folder tujuan tidak dapat ditulis: ' . $relDir);
        }

        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $file->move($dir, $name);

        return $relDir . '/' . $name;
    }

    /** @param list<string> $absolutePaths */
    private function cleanupFiles(array $absolutePaths): void
    {
        foreach ($absolutePaths as $p) {
            if (is_file($p)) {
                @unlink($p);
            }
        }
    }

    /**
     * Sajikan gambar dari writable/ dengan header pengaman.
     * - Hanya basename di folder yang ditentukan (anti traversal).
     * - nosniff + CSP sandbox: SVG yang dibuka langsung tidak bisa menjalankan script.
     */
    private function serveImage(string $relDir, ?string $path, string $msgNotSet, string $msgMissing, string $cacheControl)
    {
        if (! $path) {
            throw PageNotFoundException::forPageNotFound($msgNotSet);
        }

        $file = WRITEPATH . $relDir . '/' . basename($path);

        if (! is_file($file)) {
            throw PageNotFoundException::forPageNotFound($msgMissing);
        }

        $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = self::EXT_MIMES[$ext] ?? 'application/octet-stream';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox")
            ->setHeader('Cache-Control', $cacheControl)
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
     * Selaraskan file cache zona waktu (writable/cache/app_timezone.php) dengan
     * nilai DB: terisi = tulis identifier IANA tervalidasi; kosong = hapus file
     * (kembali ke default Config\App/.env). Dipanggil saat simpan dan saat
     * halaman dibuka (self-heal). Gagal tulis tidak menggagalkan penyimpanan.
     */
    private function syncTimezoneCache(?string $tz): void
    {
        $file = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'app_timezone.php';

        try {
            if ($tz !== null && $tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                $content = "<?php\n\nreturn " . var_export($tz, true) . ";\n";
                if (! is_file($file) || (string) file_get_contents($file) !== $content) {
                    file_put_contents($file, $content);
                }
            } elseif (is_file($file)) {
                @unlink($file);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Institution: gagal sinkron cache zona waktu: ' . $e->getMessage());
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