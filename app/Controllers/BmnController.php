<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\BmnCardPdf;
use App\Libraries\BmnDocumentDocx;
use App\Libraries\BmnTemplateService;
use App\Models\BmnAssetModel;
use App\Models\BmnAssignmentModel;
use App\Models\BmnMaintenanceModel;
use App\Models\BmnRoomModel;
use App\Models\BmnSkModel;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

class BmnController extends Controller
{
    private const MAX_PHOTO_KB = 2048;

    public function index()
    {
        helper(['url', 'form']);

        $q        = trim((string) ($this->request->getGet('q') ?? ''));
        $category = trim((string) ($this->request->getGet('kategori') ?? ''));
        $roomId   = trim((string) ($this->request->getGet('ruangan') ?? ''));
        $condition = trim((string) ($this->request->getGet('kondisi') ?? ''));

        $db      = Database::connect();
        $builder = $db->table('bmn_assets a')
            ->select('a.*, r.name AS room_name, pic.full_name AS pic_full_name, pic.front_title AS pic_front_title, pic.back_title AS pic_back_title')
            ->join('bmn_rooms r', 'r.id = a.room_id', 'left')
            ->join('employees pic', 'pic.id = r.pic_employee_id', 'left')
            ->where('a.is_active', 1)
            ->orderBy('a.name', 'ASC')
            ->orderBy('a.asset_code', 'ASC');

        if ($q !== '') {
            $builder->groupStart()
                ->like('a.asset_code', $q)
                ->orLike('a.name', $q)
                ->orLike('a.serial_number', $q)
                ->orLike('a.vehicle_plate', $q)
                ->orLike('a.brand', $q)
            ->groupEnd();
        }

        if (in_array($category, ['laptop', 'vehicle', 'other'], true)) {
            $builder->where('a.category', $category);
        }

        if ($roomId !== '' && ctype_digit($roomId)) {
            $builder->where('a.room_id', (int) $roomId);
        }

        if (in_array($condition, ['good', 'minor_damage', 'major_damage'], true)) {
            $builder->where('a.condition', $condition);
        }

        $assets = $builder->get()->getResultArray();

        $assetModel = new BmnAssetModel();
        $empModel   = new EmployeeModel();
        foreach ($assets as &$asset) {
            $asset['category_label'] = BmnAssetModel::categoryLabel((string) ($asset['category'] ?? ''));
            $asset['condition_label'] = BmnAssetModel::conditionLabel((string) ($asset['condition'] ?? 'good'));
            $asset['detail_line'] = $assetModel->detailLine($asset);
            $asset['pic_display_name'] = BmnAssetModel::picDisplayName($asset);
        }
        unset($asset);

        return view('panel/bmn/index', [
            'title'       => 'Data BMN — Tata Kelola',
            'pageHeading' => 'Data BMN',
            'activeMenu'  => 'bmn',
            'assets'      => $assets,
            'rooms'       => (new BmnRoomModel())->where('is_active', 1)->orderBy('name', 'ASC')->findAll(),
            'filters'     => [
                'q'         => $q,
                'kategori'  => $category,
                'ruangan'   => $roomId,
                'kondisi'   => $condition,
            ],
        ]);
    }

    public function create()
    {
        helper(['url', 'form']);

        return view('panel/bmn/form', [
            'title'       => 'Tambah BMN — Tata Kelola',
            'pageHeading' => 'Tambah BMN',
            'activeMenu'  => 'bmn',
            'mode'        => 'create',
            'asset'       => null,
            'rooms'       => $this->roomOptions(),
        ]);
    }

    public function store()
    {
        helper(['url', 'form']);

        if (! $this->validate($this->assetRules(), $this->assetMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->assetPayload();

        try {
            $data['verify_token'] = $this->newToken();
            $photoPath = $this->handlePhotoUpload(null);
            if ($photoPath !== false) {
                $data['photo_path'] = $photoPath;
            }

            $model = new BmnAssetModel();
            $model->insert($data);
            $id = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'BMN store error: ' . $e->getMessage());
            if (! empty($data['photo_path'] ?? null)) {
                $this->deletePhotoFile((string) $data['photo_path']);
            }

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menyimpan BMN. Kode BMN mungkin sudah terdaftar.');
        }

        AuditLog::record('bmn.create', 'bmn_asset', $id, [
            'asset_code' => $data['asset_code'],
            'name'       => $data['name'],
            'category'   => $data['category'],
        ]);

        return redirect()->to(site_url('panel/bmn/' . $id))
            ->with('success', 'BMN berhasil ditambahkan.');
    }

    public function show(int $id)
    {
        helper(['url', 'form']);

        $asset = $this->findAssetJoined($id);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        $maintenances = (new BmnMaintenanceModel())
            ->where('asset_id', $id)
            ->orderBy('maintained_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        $assignments = (new BmnAssignmentModel())
            ->where('asset_id', $id)
            ->orderBy('id', 'DESC')
            ->findAll();

        $active = null;
        foreach ($assignments as $assignment) {
            if (($assignment['status'] ?? '') === 'active') {
                $active = $assignment;
                break;
            }
        }

        $skOptions = (new BmnSkModel())->orderBy('sk_date', 'DESC')->orderBy('id', 'DESC')->findAll();

        $skById = [];
        foreach ($skOptions as $skRow) {
            $skById[(int) $skRow['id']] = $skRow;
        }

        return view('panel/bmn/show', [
            'title'        => 'Detail BMN — Tata Kelola',
            'pageHeading'  => 'Detail BMN',
            'activeMenu'   => 'bmn',
            'asset'        => $asset,
            'maintenances' => $maintenances,
            'assignments'  => $assignments,
            'activeAssignment' => $active,
            'skOptions'    => $skOptions,
            'skById'       => $skById,
            'employees'    => $this->activeEmployees(),
            'signatory'    => $this->defaultSignatory(),
        ]);
    }

    public function edit(int $id)
    {
        helper(['url', 'form']);

        $asset = (new BmnAssetModel())->find($id);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        return view('panel/bmn/form', [
            'title'       => 'Edit BMN — Tata Kelola',
            'pageHeading' => 'Edit BMN',
            'activeMenu'  => 'bmn',
            'mode'        => 'edit',
            'asset'       => $asset,
            'rooms'       => $this->roomOptions(),
        ]);
    }

    public function update(int $id)
    {
        helper(['url', 'form']);

        $model    = new BmnAssetModel();
        $existing = $model->find($id);
        if (! $existing) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        if (! $this->validate($this->assetRules($id), $this->assetMessages())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $data = $this->assetPayload();

        try {
            $photoPath = $this->handlePhotoUpload((string) ($existing['photo_path'] ?? ''));
            if ($photoPath !== false && $photoPath !== null) {
                $oldPhoto = (string) ($existing['photo_path'] ?? '');
                $data['photo_path'] = $photoPath;
                $model->update($id, $data);
                if ($oldPhoto !== '' && $oldPhoto !== $photoPath) {
                    $this->deletePhotoFile($oldPhoto);
                }
            } else {
                $model->update($id, $data);
            }
        } catch (Throwable $e) {
            log_message('error', 'BMN update error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal memperbarui BMN. Kode BMN mungkin sudah digunakan aset lain.');
        }

        AuditLog::record('bmn.update', 'bmn_asset', $id, [
            'asset_code' => $data['asset_code'],
            'name'       => $data['name'],
            'category'   => $data['category'],
        ]);

        return redirect()->to(site_url('panel/bmn/' . $id))
            ->with('success', 'BMN berhasil diperbarui.');
    }

    public function delete(int $id)
    {
        $model    = new BmnAssetModel();
        $existing = $model->find($id);

        if (! $existing) {
            return redirect()->to(site_url('panel/bmn'))
                ->with('error', 'BMN tidak ditemukan.');
        }

        try {
            $model->delete($id);
            $photo = (string) ($existing['photo_path'] ?? '');
            if ($photo !== '') {
                $this->deletePhotoFile($photo);
            }
        } catch (Throwable $e) {
            log_message('error', 'BMN delete error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn'))
                ->with('error', 'Gagal menghapus BMN. Aset mungkin masih memiliki riwayat yang terikat.');
        }

        AuditLog::record('bmn.delete', 'bmn_asset', $id, [
            'asset_code' => (string) ($existing['asset_code'] ?? ''),
            'name'       => (string) ($existing['name'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/bmn'))
            ->with('success', 'BMN berhasil dihapus.');
    }

    /** Sajikan foto BMN privat (hanya pemegang bmn.manage; route sudah berfilter). */
    public function photo(int $id)
    {
        $asset = (new BmnAssetModel())->find($id);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        $full = $this->photoFullPath((string) ($asset['photo_path'] ?? ''));
        if ($full === null) {
            throw PageNotFoundException::forPageNotFound('Foto tidak tersedia.');
        }

        $mime = mime_content_type($full) ?: 'image/jpeg';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody(file_get_contents($full));
    }

    public function card(int $id)
    {
        helper(['url', 'form']);

        $asset = $this->findAssetJoined($id);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        $maintenances = (new BmnMaintenanceModel())
            ->where('asset_id', $id)
            ->orderBy('maintained_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll(10);

        $verifyUrl = site_url('verify-bmn/' . (string) $asset['verify_token']);

        return view('panel/bmn/card', [
            'title'        => 'Kartu Perawatan BMN — Tata Kelola',
            'pageHeading'  => 'Kartu Perawatan BMN',
            'activeMenu'   => 'bmn',
            'asset'        => $asset,
            'maintenances' => $maintenances,
            'verifyUrl'    => $verifyUrl,
            'qrDataUri'    => (new BmnCardPdf())->qrDataUri($verifyUrl),
            'photoDataUri' => (new BmnCardPdf())->photoDataUri((string) ($asset['photo_path'] ?? '')),
            'institution'  => $this->institutionData(),
        ]);
    }

    public function cardPdf(int $id)
    {
        helper(['url']);

        $asset = $this->findAssetJoined($id);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        $maintenances = (new BmnMaintenanceModel())
            ->where('asset_id', $id)
            ->orderBy('maintained_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll(10);

        $verifyUrl = site_url('verify-bmn/' . (string) $asset['verify_token']);
        $pdf = new BmnCardPdf();
        $result = $pdf->render($asset, $maintenances, $this->institutionData(), $verifyUrl);

        if (! $result['isPdf']) {
            // Dompdf tidak tersedia di hosting: halaman cetak browser.
            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($result['output']);
        }

        $filename = 'Kartu-Perawatan-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $asset['asset_code']) . '.pdf';
        $bytes = $result['output'];

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($bytes);
    }

    public function storeMaintenance(int $assetId)
    {
        helper(['url', 'form']);

        $asset = (new BmnAssetModel())->find($assetId);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        $rules = [
            'maintained_date' => 'required|valid_date[Y-m-d]',
            'type'            => 'permit_empty|in_list[periodic,repair,inspection,cleaning,other]',
            'description'     => 'required|min_length[3]|max_length[5000]',
            'technician'      => 'permit_empty|max_length[150]',
            'cost'            => 'permit_empty|is_natural_no_zero|less_than_equal_to[999999999999999]',
            'next_due_date'   => 'permit_empty|valid_date[Y-m-d]',
            'notes'           => 'permit_empty|max_length[5000]',
        ];

        if (! $this->validate($rules, $this->maintenanceMessages())) {
            return redirect()->to(site_url('panel/bmn/' . $assetId . '#perawatan'))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $costRaw = trim((string) $this->request->getPost('cost'));

        try {
            (new BmnMaintenanceModel())->insert([
                'asset_id'        => $assetId,
                'maintained_date' => trim((string) $this->request->getPost('maintained_date')),
                'type'            => trim((string) ($this->request->getPost('type') ?: 'periodic')),
                'description'     => trim((string) $this->request->getPost('description')),
                'technician'      => $this->nullIfEmpty($this->request->getPost('technician')),
                'cost'            => $costRaw !== '' ? (int) $costRaw : null,
                'next_due_date'   => $this->nullIfEmpty($this->request->getPost('next_due_date')),
                'notes'           => $this->nullIfEmpty($this->request->getPost('notes')),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'BMN maintenance store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn/' . $assetId . '#perawatan'))
                ->with('error', 'Gagal menyimpan catatan perawatan.');
        }

        AuditLog::record('bmn.maintenance.create', 'bmn_asset', $assetId, [
            'asset_code' => (string) $asset['asset_code'],
        ]);

        return redirect()->to(site_url('panel/bmn/' . $assetId . '#perawatan'))
            ->with('success', 'Catatan perawatan berhasil ditambahkan.');
    }

    public function deleteMaintenance(int $assetId, int $maintenanceId)
    {
        $model = new BmnMaintenanceModel();
        $row   = $model->where('id', $maintenanceId)->where('asset_id', $assetId)->first();

        if (! $row) {
            return redirect()->to(site_url('panel/bmn/' . $assetId . '#perawatan'))
                ->with('error', 'Catatan perawatan tidak ditemukan.');
        }

        $model->delete($maintenanceId);

        AuditLog::record('bmn.maintenance.delete', 'bmn_maintenance', $maintenanceId, [
            'asset_id' => $assetId,
        ]);

        return redirect()->to(site_url('panel/bmn/' . $assetId . '#perawatan'))
            ->with('success', 'Catatan perawatan berhasil dihapus.');
    }

    public function storeAssignment(int $assetId)
    {
        helper(['url', 'form']);

        $asset = $this->findAssetJoined($assetId);
        if (! $asset) {
            throw PageNotFoundException::forPageNotFound('BMN tidak ditemukan.');
        }

        // Hanya satu penugasan aktif per aset.
        $activeCount = (new BmnAssignmentModel())
            ->where('asset_id', $assetId)
            ->where('status', 'active')
            ->countAllResults();
        if ($activeCount > 0) {
            return redirect()->to(site_url('panel/bmn/' . $assetId . '#penugasan'))
                ->with('error', 'Aset ini masih memiliki pengguna aktif. Kembalikan dulu sebelum menambahkan ke SK.');
        }

        $skId = (int) ($this->request->getPost('sk_id') ?? 0);
        $sk   = $skId > 0 ? (new BmnSkModel())->find($skId) : null;
        if (! $sk) {
            return redirect()->to(site_url('panel/bmn/' . $assetId . '#penugasan'))
                ->with('errors', ['sk_id' => 'Pilih SK Pengguna BMN yang valid.'])
                ->withInput();
        }

        $userId = (int) ($sk['user_employee_id'] ?? 0);
        $user   = $this->findActiveEmployee($userId);
        if (! $user) {
            return redirect()->to(site_url('panel/bmn/' . $assetId . '#penugasan'))
                ->with('errors', ['sk_id' => 'Pengguna BMN pada SK ini tidak ditemukan atau sudah nonaktif.']);
        }

        try {
            $model = new BmnAssignmentModel();
            $model->insert($this->assignmentRow($sk, $asset, $user));
            $assignmentId = (int) $model->getInsertID();
        } catch (Throwable $e) {
            log_message('error', 'BMN assignment store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn/' . $assetId . '#penugasan'))
                ->with('error', 'Gagal menambahkan aset ke SK pengguna.');
        }

        AuditLog::record('bmn.assignment.create', 'bmn_assignment', $assignmentId, [
            'asset_code' => (string) $asset['asset_code'],
            'sk_number'  => (string) ($sk['sk_number'] ?? ''),
        ]);

        return redirect()->to(site_url('panel/bmn/sk/' . (int) $sk['id']))
            ->with('success', 'Aset berhasil ditambahkan ke SK pengguna. Selanjutnya catat BAST penyerahan bila diperlukan.');
    }

    // ------------------------------------------------------------------
    // SK Pengguna BMN (dokumen induk: 1 SK banyak aset & banyak BAST)
    // ------------------------------------------------------------------

    public function skIndex()
    {
        helper(['url', 'form']);

        $rows = Database::connect()->table('bmn_sk s')
            ->select("s.*,
                (SELECT COUNT(*) FROM bmn_assignments a WHERE a.sk_id = s.id) AS asset_count,
                (SELECT COUNT(*) FROM bmn_assignments a WHERE a.sk_id = s.id AND a.status = 'active') AS active_count,
                (SELECT COUNT(*) FROM bmn_assignments a WHERE a.sk_id = s.id AND a.handover_number IS NOT NULL AND a.handover_number <> '') AS handover_count,
                (SELECT COUNT(*) FROM bmn_assignments a WHERE a.sk_id = s.id AND a.return_number IS NOT NULL AND a.return_number <> '') AS return_count")
            ->orderBy('s.sk_date', 'DESC')
            ->orderBy('s.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('panel/bmn/sk_index', [
            'title'       => 'SK Pengguna BMN — Tata Kelola',
            'pageHeading' => 'SK Pengguna BMN',
            'activeMenu'  => 'bmn_sk',
            'skList'      => $rows,
        ]);
    }

    public function skCreate()
    {
        helper(['url', 'form']);

        $prefillId = (int) ($this->request->getGet('asset_id') ?? 0);

        return view('panel/bmn/sk_form', [
            'title'       => 'Terbitkan SK Pengguna BMN — Tata Kelola',
            'pageHeading' => 'Terbitkan SK Pengguna BMN',
            'activeMenu'  => 'bmn_sk',
            'employees'   => $this->activeEmployees(),
            'assets'      => $this->assignableAssets(),
            'signatory'   => $this->defaultSignatory(),
            'prefillAssetId' => $prefillId,
        ]);
    }

    public function skStore()
    {
        helper(['url', 'form']);

        $rules = [
            'user_employee_id' => 'required|is_natural_no_zero',
            'sk_number'        => 'required|max_length[100]|is_unique[bmn_sk.sk_number]',
            'sk_date'          => 'required|valid_date[Y-m-d]',
            'notes'            => 'permit_empty|max_length[5000]',
        ];

        $messages = $this->assignmentMessages();
        $messages['sk_number'] = [
            'required'   => 'Nomor SK wajib diisi.',
            'is_unique'  => 'Nomor SK ini sudah digunakan.',
            'max_length' => 'Nomor SK maksimal 100 karakter.',
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $userId = (int) $this->request->getPost('user_employee_id');
        $user   = $this->findActiveEmployee($userId);
        if (! $user) {
            return redirect()->back()->withInput()
                ->with('errors', ['user_employee_id' => 'Pengguna BMN tidak ditemukan atau sudah nonaktif.']);
        }

        $assetIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($this->request->getPost('asset_ids') ?? [])
        ), static fn(int $v): bool => $v > 0)));

        if ($assetIds === []) {
            return redirect()->back()->withInput()
                ->with('errors', ['asset_ids' => 'Pilih minimal satu aset BMN untuk SK ini.']);
        }

        // Hanya aset aktif dan tidak sedang punya penugasan aktif yang boleh
        // ditautkan ke SK.
        $assetsById = [];
        foreach ($this->assignableAssets() as $asset) {
            $assetsById[(int) $asset['id']] = $asset;
        }

        $chosen = [];
        $blocked = [];
        foreach ($assetIds as $assetId) {
            if (! isset($assetsById[$assetId])) {
                $blocked[] = '#' . $assetId;
                continue;
            }
            $chosen[] = $assetsById[$assetId];
        }
        if ($blocked !== []) {
            return redirect()->back()->withInput()
                ->with('errors', ['asset_ids' => 'Aset berikut tidak dapat dipilih (nonaktif/tidak ada/masih ada pengguna aktif): ' . implode(', ', $blocked) . '.']);
        }

        $signatory = $this->resolveSignatory($this->request->getPost('sk_signatory_id'));

        $empModel = new EmployeeModel();
        $db = Database::connect();
        $db->transBegin();

        try {
            $skModel = new BmnSkModel();
            $skModel->insert([
                'sk_number'             => trim((string) $this->request->getPost('sk_number')),
                'sk_date'               => trim((string) $this->request->getPost('sk_date')),
                'user_employee_id'      => (int) $user['id'],
                'user_full_name'        => $empModel->formatDisplayName($user),
                'user_nip'              => trim((string) ($user['nip'] ?? '')) !== '' ? (string) $user['nip'] : null,
                'user_position_name'    => (string) ($user['position_name'] ?? ''),
                'user_work_unit_name'   => (string) ($user['work_unit_name'] ?? ''),
                'sk_signatory_employee_id' => $signatory['id'],
                'sk_signatory_name' => $signatory['name'],
                'sk_signatory_nip' => $signatory['nip'],
                'sk_signatory_position_name' => $signatory['position'],
                'notes'                 => $this->nullIfEmpty($this->request->getPost('notes')),
            ]);
            $skId = (int) $skModel->getInsertID();
            $sk   = $skModel->find($skId);

            $assignModel = new BmnAssignmentModel();
            foreach ($chosen as $asset) {
                $assignModel->insert($this->assignmentRow($sk, $asset, $user));
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'BMN SK store error: ' . $e->getMessage());

            return redirect()->back()->withInput()
                ->with('error', 'Gagal menerbitkan SK pengguna. Nomor SK mungkin sudah digunakan.');
        }

        AuditLog::record('bmn.sk.create', 'bmn_sk', $skId, [
            'sk_number'   => trim((string) $this->request->getPost('sk_number')),
            'asset_count' => count($chosen),
        ]);

        return redirect()->to(site_url('panel/bmn/sk/' . $skId))
            ->with('success', 'SK pengguna berhasil diterbitkan dengan ' . count($chosen) . ' aset. Selanjutnya catat BAST penyerahan per aset bila diperlukan.');
    }

    public function skShow(int $id)
    {
        helper(['url', 'form']);

        $sk = (new BmnSkModel())->find($id);
        if (! $sk) {
            throw PageNotFoundException::forPageNotFound('SK Pengguna BMN tidak ditemukan.');
        }

        $assignments = Database::connect()->table('bmn_assignments ba')
            ->select('ba.*, a.category AS asset_category, a.asset_code AS asset_code_live, a.name AS asset_name_live, a.room_id AS asset_room_id, r.name AS room_name_live')
            ->join('bmn_assets a', 'a.id = ba.asset_id', 'left')
            ->join('bmn_rooms r', 'r.id = a.room_id', 'left')
            ->where('ba.sk_id', $id)
            ->orderBy('ba.id', 'ASC')
            ->get()
            ->getResultArray();

        return view('panel/bmn/sk_show', [
            'title'       => 'Detail SK Pengguna BMN — Tata Kelola',
            'pageHeading' => 'Detail SK Pengguna BMN',
            'activeMenu'  => 'bmn_sk',
            'sk'          => $sk,
            'assignments' => $assignments,
        ]);
    }

    public function skWordBySk(int $skId)
    {
        helper(['url']);

        $sk = (new BmnSkModel())->find($skId);
        if (! $sk) {
            throw PageNotFoundException::forPageNotFound('SK Pengguna BMN tidak ditemukan.');
        }

        $assignments = Database::connect()->table('bmn_assignments ba')
            ->select('ba.*, a.category AS asset_category')
            ->join('bmn_assets a', 'a.id = ba.asset_id', 'left')
            ->where('ba.sk_id', $skId)
            ->orderBy('ba.id', 'ASC')
            ->get()
            ->getResultArray();

        $filename    = 'SK-Pengguna-BMN-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($sk['sk_number'] ?? ('ID-' . $skId))) . '.docx';
        $institution = $this->institutionData();

        $bytes = (new BmnTemplateService())->renderOrNull(BmnTemplateService::TYPE_SK, $sk, $institution, $assignments);
        if ($bytes !== null) {
            return $this->docxResponse($bytes, $filename);
        }

        $docx = (new BmnDocumentDocx())->buildSk($sk, $institution, $assignments);

        return $this->docxResponse($docx, $filename);
    }

    public function skWord(int $assignmentId)
    {
        helper(['url']);

        $assignment = $this->findAssignmentJoined($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound('Penugasan BMN tidak ditemukan.');
        }

        $this->assertDocumentAccess($assignment);

        // Baris penugasan baru menunjuk SK induk -> cetak SK lengkap (semua aset).
        if (! empty($assignment['sk_id'])) {
            return $this->skWordBySk((int) $assignment['sk_id']);
        }

        $filename    = 'SK-Pengguna-BMN-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($assignment['sk_number'] ?? ('ID-' . $assignmentId))) . '.docx';
        $institution = $this->institutionData();

        $bytes = (new BmnTemplateService())->renderOrNull(BmnTemplateService::TYPE_SK, $assignment, $institution);
        if ($bytes !== null) {
            return $this->docxResponse($bytes, $filename);
        }

        $docx = (new BmnDocumentDocx())->buildSk($assignment, $institution);

        return $this->docxResponse($docx, $filename);
    }

    public function storeHandover(int $assignmentId)
    {
        helper(['url', 'form']);

        $assignment = (new BmnAssignmentModel())->find($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound('Penugasan BMN tidak ditemukan.');
        }

        if (($assignment['handover_number'] ?? '') !== '') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'BAST penyerahan untuk penugasan ini sudah dicatat dan terkunci.');
        }

        $asset = (new BmnAssetModel())->find((int) $assignment['asset_id']);
        if (($asset['category'] ?? '') === 'other') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'BAST penyerahan hanya untuk laptop dan kendaraan.');
        }

        $rules = [
            'handover_number'    => 'required|max_length[100]|is_unique[bmn_assignments.handover_number]',
            'handover_date'      => 'required|valid_date[Y-m-d]',
            'handover_condition' => 'required|min_length[3]|max_length[5000]',
            'handover_notes'     => 'permit_empty|max_length[5000]',
        ];

        if (! $this->validate($rules, $this->handoverMessages())) {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $byId   = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        $byName = trim((string) (session()->get('user_name') ?? ''));

        try {
            (new BmnAssignmentModel())->update($assignmentId, [
                'handover_number'           => trim((string) $this->request->getPost('handover_number')),
                'handover_date'             => trim((string) $this->request->getPost('handover_date')),
                'handover_condition'        => trim((string) $this->request->getPost('handover_condition')),
                'handover_notes'            => $this->nullIfEmpty($this->request->getPost('handover_notes')),
                'handover_by_employee_id'   => $byId,
                'handover_by_name'          => $byName !== '' ? $byName : null,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'BMN handover store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'Gagal mencatat BAST penyerahan. Nomor BAST mungkin sudah digunakan.');
        }

        AuditLog::record('bmn.handover.create', 'bmn_assignment', $assignmentId, [
            'handover_number' => trim((string) $this->request->getPost('handover_number')),
        ]);

        return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
            ->with('success', 'BAST penyerahan berhasil dicatat.');
    }

    public function handoverWord(int $assignmentId)
    {
        helper(['url']);

        $assignment = $this->findAssignmentJoined($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound('Penugasan BMN tidak ditemukan.');
        }

        $this->assertDocumentAccess($assignment);

        if (($assignment['handover_number'] ?? '') === '') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'BAST penyerahan belum dicatat untuk penugasan ini.');
        }

        $filename    = 'BAST-Penyerahan-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $assignment['handover_number']) . '.docx';
        $institution = $this->institutionData();

        $bytes = (new BmnTemplateService())->renderOrNull(BmnTemplateService::TYPE_HANDOVER, $assignment, $institution);
        if ($bytes !== null) {
            return $this->docxResponse($bytes, $filename);
        }

        $docx = (new BmnDocumentDocx())->buildBastHandover($assignment, $institution);

        return $this->docxResponse($docx, $filename);
    }

    public function storeReturn(int $assignmentId)
    {
        helper(['url', 'form']);

        $assignment = (new BmnAssignmentModel())->find($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound('Penugasan BMN tidak ditemukan.');
        }

        if (($assignment['status'] ?? '') === 'returned') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'Penugasan ini sudah dikembalikan dan terkunci.');
        }

        $asset = (new BmnAssetModel())->find((int) $assignment['asset_id']);
        if (($asset['category'] ?? '') === 'other') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'BAST pengembalian hanya untuk laptop dan kendaraan.');
        }

        $rules = [
            'return_number'    => 'required|max_length[100]|is_unique[bmn_assignments.return_number]',
            'return_date'      => 'required|valid_date[Y-m-d]',
            'return_condition' => 'required|min_length[3]|max_length[5000]',
            'return_notes'     => 'permit_empty|max_length[5000]',
        ];

        if (! $this->validate($rules, $this->returnMessages())) {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('errors', $this->validator->getErrors())
                ->withInput();
        }

        $byId   = session()->get('employee_id') ? (int) session()->get('employee_id') : null;
        $byName = trim((string) (session()->get('user_name') ?? ''));

        try {
            (new BmnAssignmentModel())->update($assignmentId, [
                'return_number'             => trim((string) $this->request->getPost('return_number')),
                'return_date'               => trim((string) $this->request->getPost('return_date')),
                'return_condition'          => trim((string) $this->request->getPost('return_condition')),
                'return_notes'              => $this->nullIfEmpty($this->request->getPost('return_notes')),
                'returned_by_employee_id'   => $byId,
                'returned_by_name'          => $byName !== '' ? $byName : null,
                'status'                    => 'returned',
            ]);
        } catch (Throwable $e) {
            log_message('error', 'BMN return store error: ' . $e->getMessage());

            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'Gagal mencatat BAST pengembalian. Nomor BAST mungkin sudah digunakan.');
        }

        AuditLog::record('bmn.return.create', 'bmn_assignment', $assignmentId, [
            'return_number' => trim((string) $this->request->getPost('return_number')),
        ]);

        return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
            ->with('success', 'BAST pengembalian berhasil dicatat. Aset kini dapat di-SK-kan ke pengguna baru.');
    }

    public function returnWord(int $assignmentId)
    {
        helper(['url']);

        $assignment = $this->findAssignmentJoined($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound('Penugasan BMN tidak ditemukan.');
        }

        $this->assertDocumentAccess($assignment);

        if (($assignment['return_number'] ?? '') === '') {
            return redirect()->to(site_url('panel/bmn/' . (int) $assignment['asset_id'] . '#penugasan'))
                ->with('error', 'BAST pengembalian belum dicatat untuk penugasan ini.');
        }

        $filename    = 'BAST-Pengembalian-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $assignment['return_number']) . '.docx';
        $institution = $this->institutionData();

        $bytes = (new BmnTemplateService())->renderOrNull(BmnTemplateService::TYPE_RETURN, $assignment, $institution);
        if ($bytes !== null) {
            return $this->docxResponse($bytes, $filename);
        }

        $docx = (new BmnDocumentDocx())->buildBastReturn($assignment, $institution);

        return $this->docxResponse($docx, $filename);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    private function assertDocumentAccess(array $assignment): void
    {
        // Route sudah berfilter permission:bmn.manage; dokumen hanya
        // diunduh dari halaman detail aset yang sama.
        if (($assignment['sk_number'] ?? '') === '') {
            throw PageNotFoundException::forPageNotFound('SK penugasan belum diterbitkan.');
        }
    }

    private function docxResponse(string $docx, string $filename)
    {
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($docx))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($docx);
    }

    private function findAssetJoined(int $id): ?array
    {
        $row = Database::connect()->table('bmn_assets a')
            ->select('a.*, r.name AS room_name, r.pic_employee_id AS room_pic_employee_id, wu.name AS room_work_unit_name, pic.full_name AS pic_full_name, pic.front_title AS pic_front_title, pic.back_title AS pic_back_title, pic.nip AS pic_nip, pos.name AS pic_position_name')
            ->join('bmn_rooms r', 'r.id = a.room_id', 'left')
            ->join('work_units wu', 'wu.id = r.work_unit_id', 'left')
            ->join('employees pic', 'pic.id = r.pic_employee_id', 'left')
            ->join('positions pos', 'pos.id = pic.position_id', 'left')
            ->where('a.id', $id)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $row['category_label']  = BmnAssetModel::categoryLabel((string) ($row['category'] ?? ''));
        $row['condition_label'] = BmnAssetModel::conditionLabel((string) ($row['condition'] ?? 'good'));
        $row['detail_line']     = (new BmnAssetModel())->detailLine($row);
        $row['pic_display_name'] = BmnAssetModel::picDisplayName($row);

        return $row;
    }

    private function findAssignmentJoined(int $id): ?array
    {
        return Database::connect()->table('bmn_assignments ba')
            ->select('ba.*, a.category AS asset_category, a.vehicle_plate, a.serial_number')
            ->join('bmn_assets a', 'a.id = ba.asset_id', 'left')
            ->where('ba.id', $id)
            ->get()
            ->getRowArray();
    }

    /**
     * Susun baris bmn_assignments untuk satu aset berdasarkan SK induk.
     * Snapshot pengguna diambil dari SK (terkunci) dan snapshot aset dari
     * data aset saat ini; kolom sk_* tetap diisi agar dokumen/BAST lama
     * yang membaca bmn_assignments.sk_* tetap benar.
     *
     * @param array<string,mixed> $sk
     * @param array<string,mixed> $asset
     * @param array<string,mixed> $user
     *
     * @return array<string,mixed>
     */
    private function assignmentRow(array $sk, array $asset, array $user): array
    {
        $assetModel = new BmnAssetModel();
        $detail     = $assetModel->detailLine($asset);

        return [
            'sk_id'                     => (int) $sk['id'],
            'asset_id'                  => (int) $asset['id'],
            'user_employee_id'          => (int) ($sk['user_employee_id'] ?? 0),
            'status'                    => 'active',
            'user_full_name'            => (string) ($sk['user_full_name'] ?? ''),
            'user_nip'                  => $sk['user_nip'] ?? null,
            'user_position_name'        => (string) ($sk['user_position_name'] ?? ''),
            'user_work_unit_name'       => (string) ($sk['user_work_unit_name'] ?? ''),
            'asset_name_snapshot'       => (string) ($asset['name'] ?? ''),
            'asset_code_snapshot'       => (string) ($asset['asset_code'] ?? ''),
            'asset_detail_snapshot'     => $detail !== '' ? $detail : null,
            'room_name_snapshot'        => (string) ($asset['room_name'] ?? ''),
            'sk_number'                 => (string) ($sk['sk_number'] ?? ''),
            'sk_date'                   => (string) ($sk['sk_date'] ?? ''),
            'sk_signatory_employee_id'  => $sk['sk_signatory_employee_id'] ?? null,
            'sk_signatory_name'         => $sk['sk_signatory_name'] ?? null,
            'sk_signatory_nip'          => $sk['sk_signatory_nip'] ?? null,
            'sk_signatory_position_name' => $sk['sk_signatory_position_name'] ?? null,
            'notes'                     => $sk['notes'] ?? null,
        ];
    }

    /**
     * Aset aktif yang belum memiliki penugasan aktif (layak dimasukkan ke SK).
     *
     * @return list<array<string,mixed>>
     */
    private function assignableAssets(): array
    {
        return Database::connect()->table('bmn_assets a')
            ->select('a.id, a.asset_code, a.name, a.category, a.brand, a.model_type, a.serial_number, a.vehicle_plate, a.room_id, r.name AS room_name')
            ->join('bmn_rooms r', 'r.id = a.room_id', 'left')
            ->where('a.is_active', 1)
            ->where("a.id NOT IN (SELECT asset_id FROM bmn_assignments WHERE status = 'active')", null, false)
            ->orderBy('a.name', 'ASC')
            ->orderBy('a.asset_code', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function roomOptions(): array
    {
        return Database::connect()->table('bmn_rooms r')
            ->select('r.*, pic.full_name AS pic_full_name, pic.front_title AS pic_front_title, pic.back_title AS pic_back_title')
            ->join('employees pic', 'pic.id = r.pic_employee_id', 'left')
            ->where('r.is_active', 1)
            ->orderBy('r.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function activeEmployees(): array
    {
        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.is_active', 1)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function findActiveEmployee(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return Database::connect()->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name, wu.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units wu', 'wu.id = p.work_unit_id', 'left')
            ->where('e.id', $id)
            ->where('e.is_active', 1)
            ->get()
            ->getRowArray();
    }

    /**
     * Penandatangan SK default: PPK aktif dari Pengaturan Satker.
     *
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function defaultSignatory(): array
    {
        $setting = institution_setting();
        $ppkId   = isset($setting['ppk_employee_id']) && $setting['ppk_employee_id'] !== null && $setting['ppk_employee_id'] !== ''
            ? (int) $setting['ppk_employee_id']
            : 0;

        if ($ppkId <= 0) {
            return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        $emp = $this->findActiveEmployee($ppkId);
        if (! $emp) {
            $row = Database::connect()->table('employees')->select('id, nip, full_name, front_title, back_title')->where('id', $ppkId)->get()->getRowArray();
            if (! $row) {
                return ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
            }
            $emp = $row + ['position_name' => ''];
        }

        return [
            'id'       => (int) $emp['id'],
            'name'     => (new EmployeeModel())->formatDisplayName($emp),
            'nip'      => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
            'position' => (string) ($emp['position_name'] ?? ''),
        ];
    }

    /**
     * @return array{id:int|null,name:string,nip:?string,position:string}
     */
    private function resolveSignatory(mixed $chosenId): array
    {
        $chosenId = is_numeric($chosenId) ? (int) $chosenId : 0;
        if ($chosenId > 0) {
            $emp = $this->findActiveEmployee($chosenId);

            return $emp
                ? [
                    'id'       => (int) $emp['id'],
                    'name'     => (new EmployeeModel())->formatDisplayName($emp),
                    'nip'      => trim((string) ($emp['nip'] ?? '')) !== '' ? (string) $emp['nip'] : null,
                    'position' => (string) ($emp['position_name'] ?? ''),
                ]
                : ['id' => null, 'name' => '', 'nip' => null, 'position' => ''];
        }

        return $this->defaultSignatory();
    }

    /**
     * @return array{name:string,address:string,city:string,logo_path:string}
     */
    private function institutionData(): array
    {
        return [
            'name'            => institution('institution_name', app_name()),
            'parent_n1'       => institution('parent_unit_n1_name'),
            'parent_n2'       => institution('parent_unit_n2_name'),
            'address'         => institution('address'),
            'city'            => institution('city'),
            'logo_path'       => institution('logo_path'),
            'letterhead_mode' => institution('letterhead_mode', 'text'),
            'letterhead_path' => institution('letterhead_path'),
        ];
    }

    private function newToken(): string
    {
        if (function_exists('random_bytes')) {
            $bytes = random_bytes(16);
            $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
            $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
            $hex = bin2hex($bytes);

            return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
        }

        return sprintf('%08x-%04x-%04x-%04x-%04x%08x', mt_rand(), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand());
    }

    /**
     * @return array<string,string>
     */
    private function assetRules(?int $excludeId = null): array
    {
        $unique = $excludeId !== null
            ? 'is_unique[bmn_assets.asset_code,id,' . $excludeId . ']'
            : 'is_unique[bmn_assets.asset_code]';

        return [
            'asset_code'    => 'required|max_length[100]|' . $unique,
            'name'          => 'required|min_length[2]|max_length[255]',
            'category'      => 'required|in_list[laptop,vehicle,other]',
            'brand'         => 'permit_empty|max_length[100]',
            'model_type'    => 'permit_empty|max_length[150]',
            'serial_number' => 'permit_empty|max_length[100]',
            'vehicle_plate' => 'permit_empty|max_length[20]',
            'vehicle_year'  => 'permit_empty|is_natural|less_than_equal_to[2100]',
            'engine_number' => 'permit_empty|max_length[100]',
            'chassis_number' => 'permit_empty|max_length[100]',
            'year_acquired' => 'permit_empty|is_natural|less_than_equal_to[2100]',
            'condition'     => 'permit_empty|in_list[good,minor_damage,major_damage]',
            'value'         => 'permit_empty|is_natural_no_zero|less_than_equal_to[999999999999999]',
            'room_id'       => 'permit_empty|is_natural_no_zero',
            'notes'         => 'permit_empty|max_length[5000]',
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function assetMessages(): array
    {
        return [
            'asset_code' => [
                'required'   => 'Kode BMN wajib diisi.',
                'is_unique'  => 'Kode BMN ini sudah terdaftar.',
                'max_length' => 'Kode BMN maksimal 100 karakter.',
            ],
            'name' => [
                'required'   => 'Nama barang wajib diisi.',
                'min_length' => 'Nama barang minimal 2 karakter.',
            ],
            'room_id' => [
                'is_natural_no_zero' => 'Ruangan yang dipilih tidak valid.',
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function assetPayload(): array
    {
        $valueRaw = trim((string) $this->request->getPost('value'));
        $vYearRaw = trim((string) $this->request->getPost('vehicle_year'));
        $yAcqRaw  = trim((string) $this->request->getPost('year_acquired'));
        $roomRaw  = trim((string) $this->request->getPost('room_id'));

        return [
            'asset_code'    => trim((string) $this->request->getPost('asset_code')),
            'name'          => trim((string) $this->request->getPost('name')),
            'category'      => trim((string) ($this->request->getPost('category') ?: 'other')),
            'brand'         => $this->nullIfEmpty($this->request->getPost('brand')),
            'model_type'    => $this->nullIfEmpty($this->request->getPost('model_type')),
            'serial_number' => $this->nullIfEmpty($this->request->getPost('serial_number')),
            'vehicle_plate' => $this->nullIfEmpty($this->request->getPost('vehicle_plate')),
            'vehicle_year'  => $vYearRaw !== '' ? (int) $vYearRaw : null,
            'engine_number' => $this->nullIfEmpty($this->request->getPost('engine_number')),
            'chassis_number' => $this->nullIfEmpty($this->request->getPost('chassis_number')),
            'year_acquired' => $yAcqRaw !== '' ? (int) $yAcqRaw : null,
            'condition'     => trim((string) ($this->request->getPost('condition') ?: 'good')),
            'value'         => $valueRaw !== '' ? (int) $valueRaw : null,
            'room_id'       => $roomRaw !== '' ? (int) $roomRaw : null,
            'notes'         => $this->nullIfEmpty($this->request->getPost('notes')),
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function maintenanceMessages(): array
    {
        return [
            'maintained_date' => [
                'required'   => 'Tanggal perawatan wajib diisi.',
                'valid_date' => 'Format tanggal perawatan tidak valid.',
            ],
            'description' => [
                'required'   => 'Keterangan perawatan wajib diisi.',
                'min_length' => 'Keterangan perawatan minimal 3 karakter.',
            ],
            'next_due_date' => [
                'valid_date' => 'Format jadwal berikutnya tidak valid.',
            ],
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function assignmentMessages(): array
    {
        return [
            'user_employee_id' => [
                'required'           => 'Pengguna BMN wajib dipilih.',
                'is_natural_no_zero' => 'Pengguna BMN yang dipilih tidak valid.',
            ],
            'sk_number' => [
                'required'   => 'Nomor SK wajib diisi.',
                'is_unique'  => 'Nomor SK ini sudah digunakan.',
            ],
            'sk_date' => [
                'required'   => 'Tanggal SK wajib diisi.',
                'valid_date' => 'Format tanggal SK tidak valid.',
            ],
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function handoverMessages(): array
    {
        return [
            'handover_number' => [
                'required'   => 'Nomor BAST penyerahan wajib diisi.',
                'is_unique'  => 'Nomor BAST ini sudah digunakan.',
            ],
            'handover_date' => [
                'required'   => 'Tanggal penyerahan wajib diisi.',
                'valid_date' => 'Format tanggal tidak valid.',
            ],
            'handover_condition' => [
                'required'   => 'Kondisi/kelengkapan barang wajib diisi.',
                'min_length' => 'Kondisi/kelengkapan minimal 3 karakter.',
            ],
        ];
    }

    /**
     * @return array<string,array<string,string>>
     */
    private function returnMessages(): array
    {
        return [
            'return_number' => [
                'required'   => 'Nomor BAST pengembalian wajib diisi.',
                'is_unique'  => 'Nomor BAST pengembalian ini sudah digunakan.',
            ],
            'return_date' => [
                'required'   => 'Tanggal pengembalian wajib diisi.',
                'valid_date' => 'Format tanggal tidak valid.',
            ],
            'return_condition' => [
                'required'   => 'Kondisi/kelengkapan saat kembali wajib diisi.',
                'min_length' => 'Kondisi/kelengkapan minimal 3 karakter.',
            ],
        ];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Upload foto BMN ke writable/uploads/bmn/ (privat).
     *
     * @return string|false|null path relatif bila sukses, false bila berkas tidak valid,
     *                         null bila tidak ada berkas baru yang diunggah
     */
    private function handlePhotoUpload(?string $currentPath): string|false|null
    {
        $file = $this->request->getFile('photo');
        if ($file === null || ! $file->isValid()) {
            if ($file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                return false;
            }

            return null;
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimes, true) || $file->getSizeByUnit('kb') > self::MAX_PHOTO_KB) {
            return false;
        }

        $targetDir = WRITEPATH . 'uploads/bmn';
        if (! is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $newName = $file->getRandomName();
        $file->move($targetDir, $newName);

        return 'uploads/bmn/' . $newName;
    }

    private function photoFullPath(string $relativePath): ?string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return null;
        }

        $base = realpath(WRITEPATH . 'uploads/bmn');
        if ($base === false) {
            return null;
        }

        $normalized = ltrim($relativePath, '/');
        if (str_starts_with($normalized, 'writable/')) {
            $normalized = substr($normalized, strlen('writable/'));
        }

        $full = realpath(WRITEPATH . $normalized);
        if ($full === false || strpos($full, $base) !== 0 || ! is_file($full)) {
            return null;
        }

        return $full;
    }

    private function deletePhotoFile(string $relativePath): void
    {
        $full = $this->photoFullPath($relativePath);
        if ($full !== null) {
            @unlink($full);
        }
    }
}
