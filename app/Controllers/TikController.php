<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Models\TikItemModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

/**
 * Panel Daftar Aplikasi & Infrastruktur TI — tanpa approval.
 *
 * Baca: semua pegawai (tik.view). Kelola (tambah/ubah/hapus): khusus
 * pemegang tik.manage — dicek ulang di controller karena grup route memakai
 * filter OR (pola persediaan/rapat). Inventaris melengkapi BMN: aset fisik
 * TIK tetap ranah modul BMN; tabel ini mencatat aplikasi/perangkat lunak dan
 * perangkat non-BMN (server, jaringan, UPS, dll.) beserta lisensi & masa
 * berlakunya (badge jatuh tempo ≤30 hari mengikuti pola register laporan).
 */
class TikController extends Controller
{
    private const NAME_MAX       = 150;
    private const VENDOR_MAX     = 150;
    private const SPECS_MAX      = 2000;
    private const NOTES_MAX      = 20000;
    private const USER_COUNT_MAX = 1000000;

    // ------------------------------------------------------------------ daftar

    public function index()
    {
        helper(['url', 'form']);

        $db      = Database::connect();
        $keyword = trim((string) ($this->request->getGet('q') ?? ''));
        $kind    = trim((string) ($this->request->getGet('kind') ?? ''));
        $status  = trim((string) ($this->request->getGet('status') ?? ''));
        $expiry  = trim((string) ($this->request->getGet('expiry') ?? ''));
        $today   = date('Y-m-d');
        $soon    = date('Y-m-d', strtotime($today . ' +' . TikItemModel::EXPIRY_WARN_DAYS . ' days'));

        $builder = $db->table('tik_items t')
            ->select('t.*, e.full_name AS assigned_name')
            ->join('employees e', 'e.id = t.assigned_employee_id', 'left');

        if ($keyword !== '') {
            $builder->groupStart()
                ->like('t.name', $keyword)
                ->orLike('t.vendor', $keyword)
                ->groupEnd();
        }
        if (isset(TikItemModel::KINDS[$kind])) {
            $builder->where('t.kind', $kind);
        }
        if (in_array($status, TikItemModel::STATUSES, true)) {
            $builder->where('t.status', $status);
        }
        if ($expiry === 'dekat') {
            $builder->where('t.valid_until >=', $today)
                ->where('t.valid_until <=', $soon)
                ->where('t.status', TikItemModel::STATUS_AKTIF);
        } elseif ($expiry === 'lampau') {
            $builder->where('t.valid_until <', $today)
                ->where('t.status', TikItemModel::STATUS_AKTIF);
        }

        $items = $builder->orderBy('t.kind', 'ASC')->orderBy('t.name', 'ASC')->get()->getResultArray();

        // Chip ringkas (dari SELURUH data, bukan hasil filter).
        $all      = $db->table('tik_items')->get()->getResultArray();
        $chips    = ['total' => count($all), 'aktif' => 0, 'dekat' => 0, 'lampau' => 0];
        foreach ($all as $row) {
            if ((string) $row['status'] === TikItemModel::STATUS_AKTIF) {
                $chips['aktif']++;
                $cat = TikItemModel::expiryCategory($row['valid_until'] !== null ? (string) $row['valid_until'] : null);
                if ($cat === 'dekat') {
                    $chips['dekat']++;
                } elseif ($cat === 'lampau') {
                    $chips['lampau']++;
                }
            }
        }

        return view('panel/tiks/index', [
            'activeMenu'   => 'tiks',
            'items'        => $items,
            'chips'        => $chips,
            'keyword'      => $keyword,
            'kindFilter'   => $kind,
            'statusFilter' => $status,
            'expiryFilter' => $expiry,
            'kinds'        => TikItemModel::KINDS,
            'licenseTypes' => TikItemModel::LICENSE_TYPES,
            'statusLabels' => TikItemModel::STATUS_LABELS,
            'canManage'    => can('tik.manage'),
        ]);
    }

    // ------------------------------------------------------------------ form

    public function create()
    {
        $this->guardManage();
        helper(['url', 'form']);

        return view('panel/tiks/form', [
            'activeMenu'   => 'tiks_create',
            'mode'         => 'create',
            'item'         => null,
            'employees'    => $this->activeEmployees(),
            'kinds'        => TikItemModel::KINDS,
            'licenseTypes' => TikItemModel::LICENSE_TYPES,
            'statusLabels' => TikItemModel::STATUS_LABELS,
        ]);
    }

    public function edit(int $id)
    {
        $this->guardManage();
        helper(['url', 'form']);
        $item = $this->findItem($id);

        return view('panel/tiks/form', [
            'activeMenu'   => 'tiks',
            'mode'         => 'edit',
            'item'         => $item,
            'employees'    => $this->activeEmployees(),
            'kinds'        => TikItemModel::KINDS,
            'licenseTypes' => TikItemModel::LICENSE_TYPES,
            'statusLabels' => TikItemModel::STATUS_LABELS,
        ]);
    }

    // ------------------------------------------------------------------ aksi tulis

    public function store()
    {
        $this->guardManage();
        helper(['url', 'form']);

        $data    = $this->payload();
        $message = $this->validatePayload($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user  = (int) (session()->get('user_id') ?? 0);
        $data['created_by'] = $user > 0 ? $user : null;
        $data['updated_by'] = $user > 0 ? $user : null;

        $model = new TikItemModel();
        $model->insert($data);

        AuditLog::record('tik.create', 'tik_item', (int) $model->getInsertID(), ['name' => $data['name']]);

        return redirect()->to(site_url('panel/tik'))->with('success', 'Item TI "' . $data['name'] . '" tercatat.');
    }

    public function update(int $id)
    {
        $this->guardManage();
        helper(['url', 'form']);
        $item = $this->findItem($id);

        $data    = $this->payload();
        $message = $this->validatePayload($data);
        if ($message !== null) {
            return redirect()->back()->withInput()->with('error', $message);
        }

        $user = (int) (session()->get('user_id') ?? 0);
        $data['updated_by'] = $user > 0 ? $user : null;

        (new TikItemModel())->update($id, $data);

        AuditLog::record('tik.update', 'tik_item', $id, [
            'old_name' => (string) $item['name'],
            'new_name' => $data['name'],
        ]);

        return redirect()->to(site_url('panel/tik'))->with('success', 'Item TI diperbarui.');
    }

    public function delete(int $id)
    {
        $this->guardManage();
        helper(['url', 'form']);
        $item = $this->findItem($id);

        (new TikItemModel())->delete($id);

        AuditLog::record('tik.delete', 'tik_item', $id, ['name' => (string) $item['name']]);

        return redirect()->to(site_url('panel/tik'))->with('success', 'Item TI "' . $item['name'] . '" dihapus.');
    }

    // ------------------------------------------------------------------ ekspor

    public function exportExcel()
    {
        helper(['url']);

        $items = (new TikItemModel())
            ->orderBy('kind', 'ASC')
            ->orderBy('name', 'ASC')
            ->findAll();

        $tmp = tempnam(WRITEPATH, 'tik-xlsx-');
        if ($tmp === false) {
            throw PageNotFoundException::forPageNotFound('Server gagal menyiapkan file ekspor.');
        }

        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($this->buildWorkbook($items)))->save($tmp);
        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);

        AuditLog::record('tik.export.excel', 'tik_item', null, ['count' => count($items)]);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="Daftar-Aplikasi-Infrastruktur-TI.xlsx"')
            ->setHeader('Content-Length', (string) strlen($binary))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($binary);
    }

    private function buildWorkbook(array $items): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws    = $sheet->getActiveSheet();
        $ws->setTitle('Inventaris TI');

        $inst = institution('institution_name', app_name());
        $ws->setCellValue('A1', 'DAFTAR APLIKASI & INFRASTRUKTUR TI');
        $ws->setCellValue('A2', (string) $inst);
        $ws->setCellValue('A3', 'Dicetak: ' . date('d-m-Y'));
        $ws->getStyle('A1:C1')->getFont()->setBold(true)->setSize(13);

        $headers = ['No', 'Nama', 'Jenis', 'Vendor/Pengembang', 'PIC', 'Status', 'Lisensi', 'Masa Berlaku s.d.', 'Jumlah Pengguna', 'Spesifikasi', 'Catatan'];
        $col     = 'A';
        foreach ($headers as $h) {
            $ws->setCellValue($col . '5', $h);
            $ws->getStyle($col . '5')->getFont()->setBold(true);
            $col++;
        }

        $row = 6;
        foreach ($items as $i => $item) {
            $ws->setCellValue('A' . $row, $i + 1);
            $ws->setCellValue('B' . $row, (string) $item['name']);
            $ws->setCellValue('C' . $row, TikItemModel::KINDS[(string) $item['kind']] ?? (string) $item['kind']);
            $ws->setCellValue('D' . $row, (string) ($item['vendor'] ?? ''));
            $ws->setCellValue('E' . $row, (string) ($item['assigned_name'] ?? ''));
            $ws->setCellValue('F' . $row, TikItemModel::STATUS_LABELS[(string) $item['status']] ?? (string) $item['status']);
            $ws->setCellValue('G' . $row, TikItemModel::LICENSE_TYPES[(string) ($item['license_type'] ?? '')] ?? (string) ($item['license_type'] ?? ''));
            $ws->setCellValue('H' . $row, (string) ($item['valid_until'] ?? ''));
            $ws->setCellValue('I' . $row, $item['user_count'] !== null ? (int) $item['user_count'] : '');
            $ws->setCellValue('J' . $row, (string) ($item['specifications'] ?? ''));
            $ws->setCellValue('K' . $row, (string) ($item['notes'] ?? ''));
            $row++;
        }

        foreach (range(0, 10) as $c) {
            $ws->getColumnDimension(chr(ord('A') + $c))->setAutoSize(true);
        }

        return $sheet;
    }

    // ------------------------------------------------------------------ internal

    private function guardManage(): void
    {
        if (! can('tik.manage')) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /** @return array<string,mixed> */
    private function payload(): array
    {
        $post = $this->request;

        return [
            'name'                 => trim((string) $post->getPost('name')),
            'kind'                 => trim((string) $post->getPost('kind')),
            'vendor'               => $this->nullIfEmpty($post->getPost('vendor')),
            'assigned_employee_id' => ((int) ($post->getPost('assigned_employee_id') ?? 0)) > 0 ? (int) $post->getPost('assigned_employee_id') : null,
            'status'               => trim((string) $post->getPost('status')) !== '' ? trim((string) $post->getPost('status')) : TikItemModel::STATUS_AKTIF,
            'license_type'         => $this->nullIfEmpty($post->getPost('license_type')),
            'valid_until'          => $this->nullIfEmpty($post->getPost('valid_until')),
            'user_count'           => $this->intOrNull($post->getPost('user_count')),
            'specifications'       => $this->nullIfEmpty($post->getPost('specifications')),
            'notes'                => $this->nullIfEmpty($post->getPost('notes')),
        ];
    }

    private function validatePayload(array $data): ?string
    {
        if ($data['name'] === '') {
            return 'Nama item wajib diisi.';
        }
        if (mb_strlen($data['name']) > self::NAME_MAX) {
            return 'Nama item maksimal ' . self::NAME_MAX . ' karakter.';
        }
        if (! isset(TikItemModel::KINDS[$data['kind']])) {
            return 'Jenis item tidak valid.';
        }
        if ($data['vendor'] !== null && mb_strlen($data['vendor']) > self::VENDOR_MAX) {
            return 'Vendor maksimal ' . self::VENDOR_MAX . ' karakter.';
        }
        if (! in_array($data['status'], TikItemModel::STATUSES, true)) {
            return 'Status tidak valid.';
        }
        if ($data['license_type'] !== null && ! isset(TikItemModel::LICENSE_TYPES[$data['license_type']])) {
            return 'Jenis lisensi tidak valid.';
        }
        if ($data['valid_until'] !== null) {
            $d = \DateTime::createFromFormat('Y-m-d', (string) $data['valid_until']);
            if ($d === false || $d->format('Y-m-d') !== (string) $data['valid_until']) {
                return 'Masa berlaku harus tanggal valid (YYYY-MM-DD).';
            }
        }
        if ($data['user_count'] !== null && ($data['user_count'] < 0 || $data['user_count'] > self::USER_COUNT_MAX)) {
            return 'Jumlah pengguna tidak valid.';
        }
        if ($data['specifications'] !== null && mb_strlen($data['specifications']) > self::SPECS_MAX) {
            return 'Spesifikasi terlalu panjang (maks ±' . self::SPECS_MAX . ' karakter).';
        }
        if ($data['notes'] !== null && mb_strlen($data['notes']) > self::NOTES_MAX) {
            return 'Catatan terlalu panjang (maks ±' . self::NOTES_MAX . ' karakter).';
        }
        if ($data['assigned_employee_id'] !== null) {
            $valid = Database::connect()->table('employees')
                ->where('id', (int) $data['assigned_employee_id'])
                ->where('is_active', 1)
                ->countAllResults();
            if ($valid !== 1) {
                return 'PIC tidak valid atau tidak aktif.';
            }
        }

        return null;
    }

    private function findItem(int $id): array
    {
        $item = (new TikItemModel())->find($id);
        if ($item === null) {
            throw PageNotFoundException::forPageNotFound('Item TI tidak ditemukan.');
        }

        return $item;
    }

    /** @return list<array{id:int|string,full_name:string}> */
    private function activeEmployees(): array
    {
        return Database::connect()->table('employees')
            ->select('id, full_name')
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function intOrNull(mixed $value): ?int
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '' || ! ctype_digit(ltrim($trimmed, '+'))) {
            return null;
        }

        return (int) $trimmed;
    }
}