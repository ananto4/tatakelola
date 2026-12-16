<?php

namespace App\Controllers;

use App\Libraries\AuditLog;
use App\Libraries\DocumentNumberService;
use App\Libraries\Notifier;
use App\Libraries\StockBonDocx;
use App\Libraries\StockBonPdf;
use App\Libraries\StockSampleData;
use App\Libraries\StockService;
use App\Models\EmployeeModel;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Throwable;

/**
 * Persediaan — tanpa approval berjenjang.
 *
 * Pengelola (stock.manage): gudang, jenis barang, penerimaan (batch),
 * verifikasi permintaan, reservasi FEFO/FIFO, pengeluaran (bon tanda
 * terima), pengembalian, opname, disposal, kartu stok, laporan.
 * Pegawai (stock.request): membuat bon permintaan sendiri, mengajukan,
 * mencetak bon/tanda terima miliknya.
 *
 * Alur bon: draft -> diajukan (nomor manual/otomatis terkunci) ->
 * diverifikasi pengelola (qty approved) -> disiapkan/reservasi batch ->
 * dikeluarkan sebagian/penuh (bukti pengeluaran bernomor independen,
 * tanda terima) -> selesai. Semua mutasi stok lewat StockService
 * (transaksi + kunci batch baris); movement append-only.
 *
 * Route grup dilindungi permission:stock.manage,stock.request (OR).
 * Aksi mengelola dicek ulang di controller; pemegang stock.request
 * hanya melihat permintaan miliknya (canViewRequest).
 */
class StockController extends Controller
{
    private StockService $stock;

    public function __construct()
    {
        $this->stock = new StockService();
    }

    // ------------------------------------------------------------------ ringkasan

    public function index()
    {
        helper(['url', 'form']);
        $this->requireManage();

        $db = Database::connect();
        $today = date('Y-m-d');

        $summary = [
            'total_value'   => 0.0,
            'low_items'     => 0,
            'expiring30'    => 0,
            'expired'       => 0,
            'pending_req'   => 0,
            'reserved_req'  => 0,
        ];
        $valueRow = $db->query('SELECT COALESCE(SUM(qty_on_hand * unit_price),0) AS v FROM stock_batches')->getRowArray();
        $summary['total_value'] = (float) ($valueRow['v'] ?? 0);

        $summary['expiring30'] = (int) $db->table('stock_batches')
            ->where('qty_on_hand >', 0)
            ->where('expiry_date IS NOT NULL', null, false)
            ->where('expiry_date >=', $today)
            ->where('expiry_date <=', date('Y-m-d', strtotime('+30 days')))
            ->countAllResults();
        $summary['expired'] = (int) $db->table('stock_batches')
            ->where('qty_on_hand >', 0)
            ->where('expiry_date IS NOT NULL', null, false)
            ->where('expiry_date <', $today)
            ->countAllResults();
        $summary['pending_req'] = (int) $db->table('stock_requests')->where('status', 'submitted')->countAllResults();
        $summary['reserved_req'] = (int) $db->table('stock_requests')->whereIn('status', ['reserved', 'partially_issued'])->countAllResults();

        // Item menipis: total tersedia (on_hand - reserved) < stok minimum
        $items = $db->query(
            'SELECT i.id, i.code, i.name, i.unit, i.min_stock,
                    COALESCE(SUM(b.qty_on_hand),0) AS on_hand,
                    COALESCE(SUM(b.qty_reserved),0) AS reserved
             FROM stock_items i LEFT JOIN stock_batches b ON b.item_id = i.id
             WHERE i.is_active = 1
             GROUP BY i.id, i.code, i.name, i.unit, i.min_stock
             ORDER BY i.name ASC'
        )->getResultArray();
        $low = [];
        foreach ($items as $it) {
            $avail = (float) $it['on_hand'] - (float) $it['reserved'];
            if ((float) $it['min_stock'] > 0 && $avail < (float) $it['min_stock']) {
                $low[] = $it;
            }
        }
        $summary['low_items'] = count($low);

        $recentReceipts = $db->table('stock_receipts r')
            ->select('r.id, r.number_text, r.receipt_date, r.supplier_name, l.name AS location_name')
            ->join('stock_locations l', 'l.id = r.location_id', 'left')
            ->orderBy('r.id', 'DESC')->limit(5)->get()->getResultArray();
        $recentRequests = $db->table('stock_requests q')
            ->select('q.id, q.number_text, q.status, q.request_date, q.requester_name')
            ->orderBy('q.id', 'DESC')->limit(5)->get()->getResultArray();

        return view('panel/persediaan/index', [
            'title'          => 'Persediaan — Tata Kelola',
            'pageHeading'    => 'Persediaan',
            'activeMenu'     => 'stock',
            'summary'        => $summary,
            'items'          => $items,
            'lowItems'       => $low,
            'recentReceipts' => $recentReceipts,
            'recentRequests' => $recentRequests,
            'canManage'      => can('stock.manage'),
            'sampleCounts'   => StockSampleData::counts(),
        ]);
    }

    // ------------------------------------------------------------------ contoh data (ringkas)

    /**
     * Buat contoh persediaan: 1 gudang, 20 barang, 2 penerimaan (semua
     * bertanda CONTOH). Idempoten — klik berulang tidak membuat duplikat.
     * Khusus pengelola (stock.manage).
     */
    public function createSampleData()
    {
        helper(['url', 'form']);
        $this->requireManage();

        $emp = $this->currentEmployee();
        $userId = session()->get('user_id') ? (int) session()->get('user_id') : null;
        $userName = trim((string) (session()->get('user_name') ?? ''));

        try {
            $r = StockSampleData::create($emp, $userId, $userName !== '' ? $userName : null);
        } catch (Throwable $e) {
            log_message('error', 'Stock sample create error: ' . $e->getMessage());
            return redirect()->to(site_url('panel/persediaan'))->with('error', 'Gagal membuat contoh data persediaan: ' . $e->getMessage());
        }

        AuditLog::record('stock.sample.create', 'stock_location', $r['location_id'], [
            'items' => $r['items'], 'receipts' => $r['receipts'], 'batches' => $r['lines'],
        ]);
        $msg = $r['created']
            ? 'Contoh data persediaan dibuat: 1 gudang, ' . $r['items'] . ' jenis barang, ' . $r['receipts'] . ' penerimaan (' . $r['lines'] . ' batch). Semua bertanda CONTOH dan bisa dihapus dari halaman ini.'
            : 'Contoh data persediaan sudah ada (' . $r['items'] . ' barang, ' . $r['receipts'] . ' penerimaan) — tidak dibuat duplikat.';
        return redirect()->to(site_url('panel/persediaan'))->with('success', $msg);
    }

    /** Hapus seluruh contoh persediaan (ditolak bila sudah dipakai transaksi asli). */
    public function deleteSampleData()
    {
        helper(['url', 'form']);
        $this->requireManage();

        try {
            $r = StockSampleData::remove();
        } catch (Throwable $e) {
            log_message('error', 'Stock sample remove error: ' . $e->getMessage());
            return redirect()->to(site_url('panel/persediaan'))->with('error', $e->getMessage());
        }

        AuditLog::record('stock.sample.delete', 'stock_item', null, $r);
        return redirect()->to(site_url('panel/persediaan'))
            ->with('success', 'Contoh data persediaan dihapus: ' . $r['items'] . ' barang, ' . $r['receipts'] . ' penerimaan, ' . $r['batches'] . ' batch, ' . $r['movements'] . ' kartu stok, ' . $r['locations'] . ' gudang. Data asli tidak tersentuh.');
    }

    // ------------------------------------------------------------------ gudang

    public function locations()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $rows = Database::connect()->table('stock_locations')->orderBy('name', 'ASC')->get()->getResultArray();
        return view('panel/persediaan/locations_index', [
            'title' => 'Gudang Persediaan — Tata Kelola', 'pageHeading' => 'Gudang Persediaan',
            'activeMenu' => 'stock_locations', 'locations' => $rows, 'canManage' => true,
        ]);
    }

    public function createLocation()
    {
        helper(['url', 'form']);
        $this->requireManage();
        return view('panel/persediaan/location_form', [
            'title' => 'Tambah Gudang — Tata Kelola', 'pageHeading' => 'Tambah Gudang',
            'activeMenu' => 'stock_locations', 'mode' => 'create', 'location' => null,
            'units' => $this->unitOptions(), 'employees' => $this->employeeOptions(),
        ]);
    }

    public function storeLocation()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $data = $this->locationPayload();
        $errors = $this->validateLocation($data, null);
        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }
        $db = Database::connect();
        $db->table('stock_locations')->insert(array_merge($data, [
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]));
        AuditLog::record('stock.location.create', 'stock_location', (int) $db->insertID(), ['code' => $data['code']]);
        return redirect()->to(site_url('panel/persediaan/gudang'))->with('success', 'Gudang berhasil ditambahkan.');
    }

    public function editLocation(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $row = $this->findLocation($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Gudang tidak ditemukan.');
        }
        return view('panel/persediaan/location_form', [
            'title' => 'Ubah Gudang — Tata Kelola', 'pageHeading' => 'Ubah Gudang',
            'activeMenu' => 'stock_locations', 'mode' => 'edit', 'location' => $row,
            'units' => $this->unitOptions(), 'employees' => $this->employeeOptions(),
        ]);
    }

    public function updateLocation(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        if (! $this->findLocation($id)) {
            throw PageNotFoundException::forPageNotFound('Gudang tidak ditemukan.');
        }
        $data = $this->locationPayload();
        $errors = $this->validateLocation($data, $id);
        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }
        Database::connect()->table('stock_locations')->where('id', $id)->update(array_merge($data, [
            'updated_at' => date('Y-m-d H:i:s'),
        ]));
        AuditLog::record('stock.location.update', 'stock_location', $id, ['code' => $data['code']]);
        return redirect()->to(site_url('panel/persediaan/gudang'))->with('success', 'Gudang berhasil diperbarui.');
    }

    // ------------------------------------------------------------------ jenis barang

    public function items()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $db = Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $builder = $db->table('stock_items i')
            ->select('i.*, COALESCE(SUM(b.qty_on_hand),0) AS on_hand, COALESCE(SUM(b.qty_reserved),0) AS reserved, l.name AS location_name')
            ->join('stock_locations l', 'l.id = i.default_location_id', 'left')
            ->join('stock_batches b', 'b.item_id = i.id', 'left')
            ->groupBy('i.id')
            ->orderBy('i.name', 'ASC');
        if ($q !== '') {
            $builder->groupStart()->like('i.code', $q)->orLike('i.name', $q)->orLike('i.category', $q)->groupEnd();
        }
        return view('panel/persediaan/items_index', [
            'title' => 'Jenis Barang Persediaan — Tata Kelola', 'pageHeading' => 'Jenis Barang',
            'activeMenu' => 'stock_items', 'items' => $builder->get()->getResultArray(),
            'filters' => ['q' => $q], 'canManage' => true,
        ]);
    }

    public function createItem()
    {
        helper(['url', 'form']);
        $this->requireManage();
        return view('panel/persediaan/item_form', [
            'title' => 'Tambah Jenis Barang — Tata Kelola', 'pageHeading' => 'Tambah Jenis Barang',
            'activeMenu' => 'stock_items', 'mode' => 'create', 'item' => null,
            'locations' => $this->locationOptions(),
        ]);
    }

    public function storeItem()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $data = $this->itemPayload();
        $errors = $this->validateItem($data, null);
        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }
        $db = Database::connect();
        $db->table('stock_items')->insert(array_merge($data, [
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]));
        AuditLog::record('stock.item.create', 'stock_item', (int) $db->insertID(), ['code' => $data['code']]);
        return redirect()->to(site_url('panel/persediaan/barang'))->with('success', 'Jenis barang berhasil ditambahkan.');
    }

    public function editItem(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $row = $this->findItem($id);
        if (! $row) {
            throw PageNotFoundException::forPageNotFound('Jenis barang tidak ditemukan.');
        }
        return view('panel/persediaan/item_form', [
            'title' => 'Ubah Jenis Barang — Tata Kelola', 'pageHeading' => 'Ubah Jenis Barang',
            'activeMenu' => 'stock_items', 'mode' => 'edit', 'item' => $row,
            'locations' => $this->locationOptions(),
        ]);
    }

    public function updateItem(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        if (! $this->findItem($id)) {
            throw PageNotFoundException::forPageNotFound('Jenis barang tidak ditemukan.');
        }
        $data = $this->itemPayload();
        $errors = $this->validateItem($data, $id);
        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }
        Database::connect()->table('stock_items')->where('id', $id)->update(array_merge($data, [
            'updated_at' => date('Y-m-d H:i:s'),
        ]));
        AuditLog::record('stock.item.update', 'stock_item', $id, ['code' => $data['code']]);
        return redirect()->to(site_url('panel/persediaan/barang'))->with('success', 'Jenis barang berhasil diperbarui.');
    }

    public function stockCard(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $item = $this->findItem($id);
        if (! $item) {
            throw PageNotFoundException::forPageNotFound('Jenis barang tidak ditemukan.');
        }
        $db = Database::connect();
        $movements = $db->table('stock_movements m')
            ->select('m.*, b.batch_code, b.expiry_date, l.name AS location_name')
            ->join('stock_batches b', 'b.id = m.batch_id', 'left')
            ->join('stock_locations l', 'l.id = m.location_id', 'left')
            ->where('m.item_id', $id)
            ->orderBy('m.movement_date', 'ASC')->orderBy('m.id', 'ASC')
            ->get()->getResultArray();
        $batches = $db->table('stock_batches b')
            ->select('b.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = b.location_id', 'left')
            ->where('b.item_id', $id)
            ->orderBy('b.received_date', 'ASC')->orderBy('b.id', 'ASC')
            ->get()->getResultArray();

        return view('panel/persediaan/stock_card', [
            'title' => 'Kartu Stok — Tata Kelola', 'pageHeading' => 'Kartu Stok',
            'activeMenu' => 'stock_items', 'item' => $item,
            'movements' => $movements, 'batches' => $batches, 'canManage' => true,
        ]);
    }

    public function stockCardCsv(int $id)
    {
        $this->requireManage();
        $item = $this->findItem($id);
        if (! $item) {
            throw PageNotFoundException::forPageNotFound('Jenis barang tidak ditemukan.');
        }
        $db = Database::connect();
        $movements = $db->table('stock_movements')->where('item_id', $id)
            ->orderBy('movement_date', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Tanggal', 'Tipe', 'Batch ID', 'Qty Delta', 'Harga Satuan', 'Saldo Sesudah', 'Referensi', 'Keterangan']);
        foreach ($movements as $m) {
            fputcsv($out, [
                $m['movement_date'], $m['movement_type'], $m['batch_id'],
                StockService::qty($m['qty_delta']), $m['unit_price_snapshot'],
                StockService::qty($m['balance_after']),
                trim((string) ($m['reference_type'] ?? '')) . ' #' . (string) ($m['reference_id'] ?? ''),
                $m['notes'] ?? '',
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="kartu-stok-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($item['code'] ?? $id)) . '.csv"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    // ------------------------------------------------------------------ penerimaan

    public function createReceipt()
    {
        helper(['url', 'form']);
        $this->requireManage();
        return view('panel/persediaan/receipt_form', [
            'title' => 'Terima Barang — Tata Kelola', 'pageHeading' => 'Terima Barang',
            'activeMenu' => 'stock_receipt_create',
            'locations' => $this->locationOptions(),
            'items'     => $this->itemOptions(),
            'patterns'  => $this->activePatterns(),
            'today'     => date('Y-m-d'),
        ]);
    }

    public function storeReceipt()
    {
        helper(['url', 'form']);
        $this->requireManage();

        $locationId = (int) ($this->request->getPost('location_id') ?? 0);
        $receiptDate = trim((string) ($this->request->getPost('receipt_date') ?? date('Y-m-d')));
        $numberMode = trim((string) ($this->request->getPost('number_mode') ?? 'manual'));
        $items = array_map('intval', (array) $this->request->getPost('item_id'));
        $qtys = (array) $this->request->getPost('qty');
        $prices = (array) $this->request->getPost('unit_price');
        $batches = (array) $this->request->getPost('batch_code');
        $expiries = (array) $this->request->getPost('expiry_date');

        $lines = [];
        foreach ($items as $idx => $itemId) {
            if ($itemId <= 0) {
                continue;
            }
            $qtyRaw = str_replace(',', '.', trim((string) ($qtys[$idx] ?? '')));
            $qty = is_numeric($qtyRaw) ? (float) $qtyRaw : 0.0;
            if ($qty <= 0) {
                continue;
            }
            $priceRaw = str_replace(['.', ','], ['', '.'], trim((string) ($prices[$idx] ?? '')));
            $lines[] = [
                'item_id'    => $itemId,
                'batch_code' => $this->nullIfEmpty($batches[$idx] ?? null),
                'expiry_date' => $this->nullIfEmpty($expiries[$idx] ?? null),
                'qty'        => $qty,
                'unit_price' => is_numeric($priceRaw) ? (float) $priceRaw : 0.0,
                'notes'      => null,
            ];
        }

        if ($locationId <= 0 || ! $this->findLocation($locationId)) {
            return redirect()->back()->withInput()->with('error', 'Pilih gudang penerimaan yang valid.');
        }
        if ($lines === []) {
            return redirect()->back()->withInput()->with('error', 'Tambahkan minimal satu barang dengan qty > 0.');
        }
        if ($numberMode === 'manual' && trim((string) ($this->request->getPost('number_text') ?? '')) === '') {
            return redirect()->back()->withInput()->with('error', 'Isi nomor tanda terima (mode manual), atau pilih mode otomatis.');
        }

        $db = Database::connect();
        $sessionName = trim((string) (session()->get('user_name') ?? ''));
        $userId = session()->get('user_id') ? (int) session()->get('user_id') : null;
        $emp = $this->currentEmployee();

        $db->transStart();
        try {
            $header = [
                'number_mode'              => $numberMode === 'auto' ? 'auto' : 'manual',
                'number_text'              => $numberMode === 'auto' ? null : trim((string) $this->request->getPost('number_text')),
                'receipt_date'             => $receiptDate,
                'location_id'              => $locationId,
                'supplier_name'            => $this->nullIfEmpty($this->request->getPost('supplier_name')),
                'reference_text'           => $this->nullIfEmpty($this->request->getPost('reference_text')),
                'received_by_employee_id'  => $emp['id'] ?? null,
                'received_by_name'         => $emp['display_name'] ?? ($sessionName !== '' ? $sessionName : null),
                'notes'                    => $this->nullIfEmpty($this->request->getPost('notes')),
                'created_by_user_id'       => $userId,
                'created_by_name'          => $sessionName !== '' ? $sessionName : null,
                'created_at'               => date('Y-m-d H:i:s'),
                'updated_at'               => date('Y-m-d H:i:s'),
            ];

            if ($numberMode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                $pattern = $this->activePattern($patternId);
                if (! $pattern) {
                    throw new \RuntimeException('Pola penomoran tidak ditemukan atau tidak aktif.');
                }
                $segments = $this->postSegments($pattern);
                $issued = (new DocumentNumberService())->issue($patternId, $receiptDate, $segments, 'stock_receipt', null);
                $header = array_merge($header, [
                    'number_text'        => $issued['number_text'],
                    'number_pattern_id'  => $patternId,
                    'number_year'        => $issued['year'],
                    'number_sequence_no' => $issued['sequence_no'],
                    'number_issue_id'    => $issued['issue_id'],
                    'segments_snapshot'  => $issued['segments_snapshot'],
                ]);
            }

            $db->table('stock_receipts')->insert($header);
            $receiptId = (int) $db->insertID();

            // Bangun baris receipt_lines (batch diisi service postReceipt)
            $seq = 0;
            foreach ($lines as $line) {
                $seq++;
                $item = $this->findItem($line['item_id']);
                $db->table('stock_receipt_lines')->insert([
                    'receipt_id'          => $receiptId,
                    'item_id'             => $line['item_id'],
                    'sequence_no'         => $seq,
                    'item_name_snapshot'  => $item['name'] ?? 'Barang',
                    'item_code_snapshot'  => $item['code'] ?? '',
                    'unit_snapshot'       => $item['unit'] ?? 'pcs',
                    'batch_code'          => $line['batch_code'],
                    'expiry_date'         => $line['expiry_date'],
                    'qty_received'        => $line['qty'],
                    'unit_price'          => $line['unit_price'],
                    'created_at'          => date('Y-m-d H:i:s'),
                    'updated_at'          => date('Y-m-d H:i:s'),
                ]);
            }

            $batchIds = $this->stock->postReceipt($receiptId, $receiptDate, $locationId, $lines, $sessionName !== '' ? $sessionName : null);

            // Tautkan batch_id ke receipt_lines berurutan
            $receiptLineRows = $db->table('stock_receipt_lines')->where('receipt_id', $receiptId)->orderBy('sequence_no', 'ASC')->get()->getResultArray();
            foreach ($receiptLineRows as $i => $row) {
                if (isset($batchIds[$i])) {
                    $db->table('stock_receipt_lines')->where('id', (int) $row['id'])->update([
                        'batch_id'   => $batchIds[$i],
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi penerimaan gagal.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Stock receipt error: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Gagal mencatat penerimaan: ' . $e->getMessage());
        }

        AuditLog::record('stock.receipt.create', 'stock_receipt', $receiptId, ['lines' => count($lines)]);
        return redirect()->to(site_url('panel/persediaan/penerimaan/' . $receiptId))
            ->with('success', 'Penerimaan barang berhasil dicatat. Batch dan kartu stok telah diperbarui.');
    }

    public function showReceipt(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $db = Database::connect();
        $receipt = $db->table('stock_receipts r')
            ->select('r.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = r.location_id', 'left')
            ->where('r.id', $id)->get()->getRowArray();
        if (! $receipt) {
            throw PageNotFoundException::forPageNotFound('Penerimaan tidak ditemukan.');
        }
        $lines = $db->table('stock_receipt_lines')->where('receipt_id', $id)->orderBy('sequence_no', 'ASC')->get()->getResultArray();
        return view('panel/persediaan/receipt_show', [
            'title' => 'Detail Penerimaan — Tata Kelola', 'pageHeading' => 'Detail Penerimaan',
            'activeMenu' => 'stock_receipt_create', 'receipt' => $receipt, 'lines' => $lines,
        ]);
    }

    // ------------------------------------------------------------------ katalog & keranjang (belanja online)

    /**
     * Katalog barang: kartu per item dengan stok tersedia per gudang.
     * Keranjang menumpang draft bon pegawai (status=draft) — tidak ada
     * tabel keranjang baru dan stok tidak pernah dikunci oleh keranjang.
     */
    public function catalog()
    {
        helper(['url', 'form']);
        $db = Database::connect();
        $q        = trim((string) ($this->request->getGet('q') ?? ''));
        $category = trim((string) ($this->request->getGet('kategori') ?? ''));
        $locRaw   = $this->request->getGet('gudang');

        $catRows = $db->query("SELECT DISTINCT category FROM stock_items WHERE is_active = 1 AND category IS NOT NULL AND category <> '' ORDER BY category ASC")->getResultArray();
        $categories = array_column($catRows, 'category');

        $cart  = $this->cartContext();
        $draft = $cart['draft'];
        $locId = ($locRaw !== null && $locRaw !== '') ? (int) $locRaw : (int) ($draft['location_id'] ?? 0);
        if ($locId <= 0) {
            $first = $db->table('stock_locations')->where('is_active', 1)->orderBy('name', 'ASC')->limit(1)->get()->getRowArray();
            $locId = (int) ($first['id'] ?? 0);
        }

        $items = $this->catalogItems($q, $category, $locId);

        return view('panel/persediaan/catalog', [
            'title'        => 'Katalog Persediaan — Tata Kelola',
            'pageHeading'  => 'Katalog Persediaan',
            'activeMenu'   => 'stock_catalog',
            'items'        => $items,
            'categories'   => $categories,
            'locations'    => $this->locationOptions(),
            'locationId'   => $locId,
            'filters'      => ['q' => $q, 'kategori' => $category],
            'cartCount'    => count($cart['lines']),
            'cartDraftId'  => $draft ? (int) $draft['id'] : 0,
            'employeeLinked' => $cart['employee'] !== null,
        ]);
    }

    public function cart()
    {
        helper(['url', 'form']);
        $ctx   = $this->cartContext();
        $draft = $ctx['draft'];
        $lines = $ctx['lines'];
        $locId = $draft ? (int) ($draft['location_id'] ?? 0) : 0;

        $available = [];
        foreach ($lines as $l) {
            $available[(int) $l['item_id']] = $this->availableQty((int) $l['item_id'], $locId ?: null);
        }
        $totals = $this->cartTotals($lines);

        return view('panel/persediaan/cart', [
            'title'       => 'Keranjang — Tata Kelola',
            'pageHeading' => 'Keranjang Permintaan',
            'activeMenu'  => 'stock_cart',
            'employee'    => $ctx['employee'],
            'draft'       => $draft,
            'draftExists' => $draft !== null,
            'lines'       => $lines,
            'available'   => $available,
            'totalItems'  => $totals['count'],
            'totalQty'    => $totals['qty'],
            'locations'   => $this->locationOptions(),
            'employees'   => $this->employeeOptions(),
            'patterns'    => $this->activePatterns(),
        ]);
    }

    public function cartAdd()
    {
        helper(['url', 'form']);
        $ctx = $this->cartContext();
        $emp = $ctx['employee'];
        $itemId = (int) ($this->request->getPost('item_id') ?? 0);
        $locId  = (int) ($this->request->getPost('location_id') ?? 0);
        $back   = site_url('panel/persediaan/katalog' . ($locId > 0 ? '?gudang=' . $locId : ''));

        if (! $emp) {
            return redirect()->to($back)->with('error', 'Akun Anda belum tertaut ke data pegawai. Hubungi administrator untuk mengaktifkan keranjang.');
        }
        $item = $itemId > 0 ? $this->findItem($itemId) : null;
        if (! $item || ! (int) ($item['is_active'] ?? 1)) {
            return redirect()->to($back)->with('error', 'Barang tidak ditemukan atau tidak aktif.');
        }
        $qtyRaw = str_replace(',', '.', trim((string) ($this->request->getPost('qty') ?? '1')));
        $qty = is_numeric($qtyRaw) ? (float) $qtyRaw : 1.0;
        if ($qty <= 0) {
            $qty = 1.0;
        }
        $avail = $this->availableQty($itemId, $locId ?: null);
        if ($avail <= 0) {
            return redirect()->to($back)->with('error', 'Stok "' . $item['name'] . '" habis di gudang terpilih. Keranjang tidak ditambah.');
        }
        if ($qty > $avail) {
            $qty = $avail;
        }

        $db       = Database::connect();
        $draftId  = 0;
        $db->transStart();
        try {
            $draft   = $this->ensureCartDraft($emp, $locId);
            $draftId = (int) $draft['id'];
            $now     = date('Y-m-d H:i:s');
            $existing = $db->table('stock_request_lines')
                ->where('request_id', $draftId)->where('item_id', $itemId)
                ->get()->getRowArray();
            if ($existing) {
                $newQty = min($avail, (float) $existing['qty_requested'] + $qty);
                $db->table('stock_request_lines')->where('id', (int) $existing['id'])->update([
                    'qty_requested'       => $newQty,
                    'item_name_snapshot'  => $item['name'],
                    'item_code_snapshot'  => $item['code'],
                    'unit_snapshot'       => $item['unit'],
                    'updated_at'          => $now,
                ]);
            } else {
                $maxRow = $db->table('stock_request_lines')->selectMax('sequence_no')
                    ->where('request_id', $draftId)->get()->getRowArray();
                $db->table('stock_request_lines')->insert([
                    'request_id'          => $draftId,
                    'item_id'             => $itemId,
                    'sequence_no'         => (int) ($maxRow['sequence_no'] ?? 0) + 1,
                    'item_name_snapshot'  => $item['name'],
                    'item_code_snapshot'  => $item['code'],
                    'unit_snapshot'       => $item['unit'],
                    'qty_requested'       => $qty,
                    'qty_approved'        => 0,
                    'qty_issued'          => 0,
                    'qty_returned'        => 0,
                    'status'              => 'open',
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
            }
            $db->table('stock_requests')->where('id', $draftId)->update(['updated_at' => $now]);
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi keranjang gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->to($back)->with('error', 'Gagal menambah ke keranjang: ' . $e->getMessage());
        }

        AuditLog::record('stock.cart.add', 'stock_request', $draftId, ['item_id' => $itemId, 'qty' => $qty]);
        return redirect()->to(site_url('panel/persediaan/keranjang'))
            ->with('success', '"' . $item['name'] . '" ditambahkan ke keranjang.');
    }

    public function cartUpdate()
    {
        helper(['url', 'form']);
        $ctx   = $this->cartContext();
        $draft = $ctx['draft'];
        if (! $draft) {
            return redirect()->to(site_url('panel/persediaan/keranjang'))->with('error', 'Keranjang kosong.');
        }
        $draftId = (int) $draft['id'];
        $lineId  = (int) ($this->request->getPost('line_id') ?? 0);
        $qtyRaw  = str_replace(',', '.', trim((string) ($this->request->getPost('qty') ?? '')));
        $qty     = is_numeric($qtyRaw) ? (float) $qtyRaw : 0.0;

        $db   = Database::connect();
        $line = $db->table('stock_request_lines')
            ->where('id', $lineId)->where('request_id', $draftId)
            ->get()->getRowArray();
        if (! $line) {
            return redirect()->to(site_url('panel/persediaan/keranjang'))->with('error', 'Baris keranjang tidak ditemukan.');
        }
        if ($qty <= 0) {
            $db->table('stock_request_lines')->where('id', $lineId)->delete();
            $db->table('stock_requests')->where('id', $draftId)->update(['updated_at' => date('Y-m-d H:i:s')]);
            AuditLog::record('stock.cart.remove', 'stock_request', $draftId, ['line_id' => $lineId]);
            return redirect()->to(site_url('panel/persediaan/keranjang'))->with('success', 'Baris dihapus dari keranjang.');
        }
        $locId = (int) ($draft['location_id'] ?? 0);
        $avail = $this->availableQty((int) $line['item_id'], $locId ?: null);
        if ($avail > 0 && $qty > $avail) {
            $qty = $avail;
        }
        $db->table('stock_request_lines')->where('id', $lineId)->update([
            'qty_requested' => $qty,
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
        $db->table('stock_requests')->where('id', $draftId)->update(['updated_at' => date('Y-m-d H:i:s')]);
        AuditLog::record('stock.cart.update', 'stock_request', $draftId, ['line_id' => $lineId, 'qty' => $qty]);
        return redirect()->to(site_url('panel/persediaan/keranjang'))->with('success', 'Jumlah diperbarui.');
    }

    public function cartRemoveLine()
    {
        helper(['url', 'form']);
        $ctx   = $this->cartContext();
        $draft = $ctx['draft'];
        if (! $draft) {
            return redirect()->to(site_url('panel/persediaan/keranjang'))->with('error', 'Keranjang kosong.');
        }
        $draftId = (int) $draft['id'];
        $lineId  = (int) ($this->request->getPost('line_id') ?? 0);
        $db      = Database::connect();
        $db->table('stock_request_lines')->where('id', $lineId)->where('request_id', $draftId)->delete();
        $db->table('stock_requests')->where('id', $draftId)->update(['updated_at' => date('Y-m-d H:i:s')]);
        AuditLog::record('stock.cart.remove', 'stock_request', $draftId, ['line_id' => $lineId]);
        return redirect()->to(site_url('panel/persediaan/keranjang'))->with('success', 'Baris dihapus dari keranjang.');
    }

    public function cartClear()
    {
        helper(['url', 'form']);
        $ctx   = $this->cartContext();
        $draft = $ctx['draft'];
        if ($draft) {
            $db = Database::connect();
            $db->table('stock_request_lines')->where('request_id', (int) $draft['id'])->delete();
            $db->table('stock_requests')->where('id', (int) $draft['id'])->update([
                'purpose_text' => null,
                'notes'        => null,
                'needed_date'  => null,
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
            AuditLog::record('stock.cart.clear', 'stock_request', (int) $draft['id'], []);
        }
        return redirect()->to(site_url('panel/persediaan/keranjang'))->with('success', 'Keranjang dikosongkan.');
    }

    /**
     * Checkout keranjang: simpan draft, atau ajukan bon langsung
     * (nomor manual/otomatis seperti submitRequest existing).
     * Validasi stok per item terhadap gudang bon dilakukan di server.
     */
    public function cartCheckout()
    {
        helper(['url', 'form']);
        $ctx   = $this->cartContext();
        $emp   = $ctx['employee'];
        $draft = $ctx['draft'];
        $lines = $ctx['lines'];

        if (! $emp) {
            return redirect()->to(site_url('panel/persediaan/katalog'))
                ->with('error', 'Akun Anda belum tertaut ke data pegawai.');
        }
        if (! $draft || $lines === []) {
            return redirect()->to(site_url('panel/persediaan/keranjang'))
                ->with('error', 'Keranjang kosong. Tambahkan barang dari katalog terlebih dahulu.');
        }
        $draftId = (int) $draft['id'];
        $locId   = (int) ($draft['location_id'] ?? 0);
        $action  = trim((string) ($this->request->getPost('action') ?? 'draft'));

        if ($action === 'submit') {
            $short = [];
            foreach ($lines as $l) {
                $avail = $this->availableQty((int) $l['item_id'], $locId ?: null);
                if ((float) $l['qty_requested'] > $avail + 0.0005) {
                    $short[] = $l['item_name_snapshot'] . ' (diminta ' . StockService::qty($l['qty_requested']) . ' ' . $l['unit_snapshot']
                        . ', tersedia ' . StockService::qty($avail) . ')';
                }
            }
            if ($short !== []) {
                return redirect()->to(site_url('panel/persediaan/keranjang'))
                    ->with('error', 'Stok tidak mencukupi di gudang terpilih: ' . implode('; ', $short)
                        . '. Sesuaikan jumlah di keranjang atau pilih gudang lain di katalog.');
            }
            $mode = trim((string) ($this->request->getPost('number_mode') ?? 'manual'));
            if ($mode !== 'auto' && trim((string) ($this->request->getPost('number_text') ?? '')) === '') {
                return redirect()->to(site_url('panel/persediaan/keranjang'))
                    ->with('error', 'Isi nomor bon (mode manual) atau pilih pola otomatis.');
            }
        }

        $needed     = $this->nullIfEmpty($this->request->getPost('needed_date'));
        $purpose    = $this->nullIfEmpty($this->request->getPost('purpose_text'));
        $notes      = $this->nullIfEmpty($this->request->getPost('notes'));
        $receiverId = (int) ($this->request->getPost('receiver_employee_id') ?? 0);
        $receiver   = $receiverId > 0 ? $this->findEmployee($receiverId) : $emp;

        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');
        $update = [
            'needed_date'             => $needed,
            'purpose_text'            => $purpose,
            'notes'                   => $notes,
            'receiver_employee_id'    => $receiver['id'] ?? null,
            'receiver_name'           => $receiver['display_name'] ?? null,
            'receiver_nip'            => $receiver['nip'] ?? null,
            'receiver_position'       => $receiver['position_name'] ?? null,
            'receiver_work_unit_name' => $receiver['work_unit_name'] ?? null,
            'updated_at'              => $now,
        ];

        $db->transStart();
        try {
            if ($action === 'submit') {
                $mode = trim((string) ($this->request->getPost('number_mode') ?? 'manual'));
                $update['status']       = 'submitted';
                $update['submitted_at'] = $now;
                if ($mode === 'auto') {
                    $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                    $pattern   = $this->activePattern($patternId);
                    if (! $pattern) {
                        throw new \RuntimeException('Pola penomoran tidak ditemukan atau tidak aktif. Pilih pola atau gunakan nomor manual.');
                    }
                    $issued = (new DocumentNumberService())->issue(
                        $patternId,
                        (string) $draft['request_date'],
                        $this->postSegments($pattern),
                        'stock_request',
                        $draftId
                    );
                    $update = array_merge($update, [
                        'number_mode'        => 'auto',
                        'number_text'        => $issued['number_text'],
                        'number_pattern_id'  => $patternId,
                        'number_year'        => $issued['year'],
                        'number_sequence_no' => $issued['sequence_no'],
                        'number_issue_id'    => $issued['issue_id'],
                        'segments_snapshot'  => $issued['segments_snapshot'],
                    ]);
                } else {
                    $update['number_mode'] = 'manual';
                    $update['number_text'] = trim((string) ($this->request->getPost('number_text') ?? ''));
                }
            }
            $db->table('stock_requests')->where('id', $draftId)->where('status', 'draft')->update($update);
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi checkout gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/keranjang'))
                ->with('error', 'Gagal checkout: ' . $e->getMessage());
        }

        if ($action === 'submit') {
            AuditLog::record('stock.request.submit', 'stock_request', $draftId, ['number' => $update['number_text'] ?? '', 'source' => 'cart']);
            $this->notifyManagers(
                'Permintaan persediaan baru',
                'Bon ' . ($update['number_text'] ?? '') . ' dari ' . ($draft['requester_name'] ?? '') . ' menunggu verifikasi.',
                'stock_request',
                $draftId
            );
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $draftId))
                ->with('success', 'Bon berhasil diajukan' . (! empty($update['number_text']) ? ' dengan nomor ' . $update['number_text'] : '')
                    . '. Pengurus persediaan akan memverifikasi.');
        }

        AuditLog::record('stock.cart.checkout_draft', 'stock_request', $draftId, []);
        return redirect()->to(site_url('panel/persediaan/keranjang'))
            ->with('success', 'Keranjang disimpan sebagai draft. Anda dapat melanjutkan belanja atau mengajukan bon kapan saja.');
    }

    // ------------------------------------------------------------------ permintaan (bon)

    public function requests()
    {
        helper(['url', 'form']);
        $db = Database::connect();
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        $status = trim((string) ($this->request->getGet('status') ?? ''));

        $builder = $db->table('stock_requests q')
            ->select('q.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = q.location_id', 'left')
            ->orderBy('q.id', 'DESC');

        if (! can('stock.manage')) {
            $empId = (int) (session()->get('employee_id') ?? 0);
            $builder->where('q.requester_employee_id', $empId);
        }
        if ($q !== '') {
            $builder->groupStart()->like('q.number_text', $q)->orLike('q.requester_name', $q)->groupEnd();
        }
        if (in_array($status, ['draft', 'submitted', 'reserved', 'partially_issued', 'fulfilled', 'rejected', 'cancelled'], true)) {
            $builder->where('q.status', $status);
        }

        return view('panel/persediaan/requests_index', [
            'title' => 'Permintaan Persediaan (Bon) — Tata Kelola', 'pageHeading' => 'Permintaan Persediaan (Bon)',
            'activeMenu' => 'stock_requests',
            'requests' => $builder->get()->getResultArray(),
            'filters' => ['q' => $q, 'status' => $status],
            'canManage' => can('stock.manage'),
            'statusLabels' => $this->requestStatusLabels(),
        ]);
    }

    public function createRequest()
    {
        helper(['url', 'form']);
        return view('panel/persediaan/request_form', [
            'title' => 'Buat Bon Permintaan — Tata Kelola', 'pageHeading' => 'Buat Bon Permintaan',
            'activeMenu' => 'stock_requests', 'mode' => 'create', 'request' => null, 'lines' => [],
            'locations' => $this->locationOptions(),
            'items'     => $this->itemOptions(),
            'employees' => $this->employeeOptions(),
            'patterns'  => $this->activePatterns(),
            'today'     => date('Y-m-d'),
        ]);
    }

    public function storeRequest()
    {
        helper(['url', 'form']);
        $data = $this->requestPayload(true);
        if ($data['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $data['error']);
        }
        $db = Database::connect();
        $emp = $this->currentEmployee();
        $db->table('stock_requests')->insert(array_merge($data['header'], [
            'created_by_user_id' => session()->get('user_id') ? (int) session()->get('user_id') : null,
            'created_by_name'    => $emp['display_name'] ?? (string) (session()->get('user_name') ?? ''),
            'created_at'         => date('Y-m-d H:i:s'),
            'updated_at'         => date('Y-m-d H:i:s'),
        ]));
        $id = (int) $db->insertID();
        $this->saveRequestLines($id, $data['lines']);
        AuditLog::record('stock.request.create', 'stock_request', $id, ['lines' => count($data['lines'])]);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
            ->with('success', 'Draft bon permintaan berhasil dibuat. Klik Ajukan untuk mengirim ke pengurus persediaan.');
    }

    public function showRequest(int $id)
    {
        helper(['url', 'form']);
        $bundle = $this->requestBundle($id);
        if (! $this->canViewRequest($bundle['request'])) {
            throw PageNotFoundException::forPageNotFound('Permintaan tidak ditemukan.');
        }
        $db = Database::connect();
        $allocations = $db->query(
            'SELECT a.*, l.item_name_snapshot, l.item_id, b.batch_code, b.expiry_date, b.unit_price
             FROM stock_allocations a
             JOIN stock_request_lines l ON l.id = a.request_line_id
             JOIN stock_batches b ON b.id = a.batch_id
             WHERE l.request_id = ?
             ORDER BY l.sequence_no ASC, b.received_date ASC, b.id ASC',
            [$id]
        )->getResultArray();
        $issues = $db->table('stock_issues')->where('request_id', $id)->orderBy('issue_date', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();

        return view('panel/persediaan/request_show', [
            'title' => 'Detail Bon Permintaan — Tata Kelola', 'pageHeading' => 'Detail Bon Permintaan',
            'activeMenu' => 'stock_requests',
            'request' => $bundle['request'], 'lines' => $bundle['lines'],
            'allocations' => $allocations, 'issues' => $issues,
            'items' => $this->itemOptions(), 'employees' => $this->employeeOptions(),
            'patterns' => $this->activePatterns(),
            'canManage' => can('stock.manage'),
            'statusLabels' => $this->requestStatusLabels(),
        ]);
    }

    public function editRequest(int $id)
    {
        helper(['url', 'form']);
        $bundle = $this->requestBundle($id);
        if ((string) $bundle['request']['status'] !== 'draft' || ! $this->canViewRequest($bundle['request'])) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Hanya bon berstatus Draft yang dapat diubah.');
        }
        return view('panel/persediaan/request_form', [
            'title' => 'Ubah Bon Permintaan — Tata Kelola', 'pageHeading' => 'Ubah Bon Permintaan',
            'activeMenu' => 'stock_requests', 'mode' => 'edit',
            'request' => $bundle['request'], 'lines' => $bundle['lines'],
            'locations' => $this->locationOptions(),
            'items'     => $this->itemOptions(),
            'employees' => $this->employeeOptions(),
            'patterns'  => $this->activePatterns(),
            'today'     => date('Y-m-d'),
        ]);
    }

    public function updateRequest(int $id)
    {
        helper(['url', 'form']);
        $bundle = $this->requestBundle($id);
        if ((string) $bundle['request']['status'] !== 'draft' || ! $this->canViewRequest($bundle['request'])) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Hanya bon berstatus Draft yang dapat diubah.');
        }
        $data = $this->requestPayload(true, $bundle['request']);
        if ($data['error'] !== null) {
            return redirect()->back()->withInput()->with('error', $data['error']);
        }
        $db = Database::connect();
        $db->transStart();
        $db->table('stock_requests')->where('id', $id)->update(array_merge($data['header'], [
            'updated_at' => date('Y-m-d H:i:s'),
        ]));
        $db->table('stock_request_lines')->where('request_id', $id)->delete();
        $this->saveRequestLines($id, $data['lines']);
        $db->transComplete();
        AuditLog::record('stock.request.update', 'stock_request', $id, []);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('success', 'Bon permintaan berhasil diperbarui.');
    }

    public function submitRequest(int $id)
    {
        helper(['url', 'form']);
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        if (! $this->canViewRequest($req)) {
            throw PageNotFoundException::forPageNotFound('Permintaan tidak ditemukan.');
        }
        if ((string) $req['status'] !== 'draft') {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Hanya bon berstatus Draft yang dapat diajukan.');
        }
        if ($bundle['lines'] === []) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Bon belum memiliki item. Lengkapi item terlebih dahulu.');
        }

        $mode = trim((string) ($this->request->getPost('number_mode') ?? 'manual'));
        $db = Database::connect();
        $db->transStart();
        try {
            $update = [
                'status'       => 'submitted',
                'submitted_at' => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ];
            if ($mode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                $pattern = $this->activePattern($patternId);
                if (! $pattern) {
                    throw new \RuntimeException('Pola penomoran tidak ditemukan atau tidak aktif. Pilih pola atau gunakan nomor manual.');
                }
                $segments = $this->postSegments($pattern);
                $issued = (new DocumentNumberService())->issue(
                    $patternId,
                    (string) $req['request_date'],
                    $segments,
                    'stock_request',
                    $id
                );
                $update = array_merge($update, [
                    'number_mode'        => 'auto',
                    'number_text'        => $issued['number_text'],
                    'number_pattern_id'  => $patternId,
                    'number_year'        => $issued['year'],
                    'number_sequence_no' => $issued['sequence_no'],
                    'number_issue_id'    => $issued['issue_id'],
                    'segments_snapshot'  => $issued['segments_snapshot'],
                ]);
            } else {
                $text = trim((string) ($this->request->getPost('number_text') ?? ''));
                if ($text === '') {
                    throw new \RuntimeException('Isi nomor bon (mode manual) atau pilih pola otomatis.');
                }
                $update['number_mode'] = 'manual';
                $update['number_text'] = $text;
            }
            $db->table('stock_requests')->where('id', $id)->update($update);
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi pengajuan gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Gagal mengajukan bon: ' . $e->getMessage());
        }

        AuditLog::record('stock.request.submit', 'stock_request', $id, ['number' => $update['number_text'] ?? '']);
        $this->notifyManagers('Permintaan persediaan baru', 'Bon ' . ($update['number_text'] ?? '') . ' dari ' . ($req['requester_name'] ?? '') . ' menunggu verifikasi.', 'stock_request', $id);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
            ->with('success', 'Bon berhasil diajukan' . (! empty($update['number_text']) ? ' dengan nomor ' . $update['number_text'] : '') . '. Pengurus persediaan akan memverifikasi.');
    }

    public function verifyRequest(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        if (! in_array((string) $req['status'], ['submitted', 'reserved', 'partially_issued'], true)) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Bon tidak dalam status yang dapat diverifikasi.');
        }
        $approved = (array) $this->request->getPost('qty_approved');
        $db = Database::connect();
        $db->transStart();
        try {
            foreach ($bundle['lines'] as $line) {
                $lineId = (int) $line['id'];
                $raw = str_replace(',', '.', trim((string) ($approved[$lineId] ?? $approved[$line['sequence_no']] ?? '')));
                $qtyApproved = is_numeric($raw) ? max(0.0, (float) $raw) : 0.0;
                $qtyApproved = min($qtyApproved, (float) $line['qty_requested']);
                // Tidak boleh mengurangi di bawah yang sudah dikeluarkan.
                $qtyApproved = max($qtyApproved, (float) $line['qty_issued']);
                $status = $line['status'];
                if ($qtyApproved <= 0 && (float) $line['qty_issued'] <= 0) {
                    $status = 'rejected';
                } elseif ($status === 'rejected') {
                    $status = 'open';
                }
                $db->table('stock_request_lines')->where('id', $lineId)->update([
                    'qty_approved' => $qtyApproved,
                    'status'       => $status,
                    'updated_at'   => date('Y-m-d H:i:s'),
                ]);
            }
            $emp = $this->currentEmployee();
            $db->table('stock_requests')->where('id', $id)->update([
                'verified_by_employee_id' => $emp['id'] ?? null,
                'verified_by_name'        => $emp['display_name'] ?? (string) (session()->get('user_name') ?? ''),
                'verified_at'             => date('Y-m-d H:i:s'),
                'updated_at'              => date('Y-m-d H:i:s'),
            ]);
            $db->transComplete();
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Gagal menyimpan verifikasi: ' . $e->getMessage());
        }
        AuditLog::record('stock.request.verify', 'stock_request', $id, []);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
            ->with('success', 'Jumlah yang disetujui disimpan. Klik Siapkan Barang untuk mereservasi batch (FEFO/FIFO).');
    }

    public function prepareRequest(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        if (! in_array((string) $req['status'], ['submitted', 'reserved', 'partially_issued'], true)) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Bon tidak dapat disiapkan pada status ini.');
        }
        $today = date('Y-m-d');
        $totalShort = 0.0;
        $totalReserved = 0.0;
        try {
            foreach ($bundle['lines'] as $line) {
                if ((float) $line['qty_approved'] <= 0 || in_array($line['status'], ['rejected', 'cancelled', 'fulfilled'], true)) {
                    continue;
                }
                $result = $this->stock->reserveForLine((int) $line['id'], $today);
                $totalReserved += $result['reserved'];
                $totalShort += $result['shortage'];
            }
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Gagal menyiapkan barang: ' . $e->getMessage());
        }
        $db = Database::connect();
        $this->stock->refreshRequestStatus($db, $id);
        // refreshRequestStatus tidak menaikkan submitted->reserved bila belum ada issue;
        // set manual bila ada reservasi.
        $fresh = $db->table('stock_requests')->where('id', $id)->get()->getRowArray();
        if ($fresh && $fresh['status'] === 'submitted') {
            $hasAlloc = $db->table('stock_allocations a')
                ->join('stock_request_lines l', 'l.id = a.request_line_id', 'inner')
                ->where('l.request_id', $id)
                ->whereIn('a.status', ['reserved', 'partially_issued'])
                ->countAllResults() > 0;
            if ($hasAlloc) {
                $db->table('stock_requests')->where('id', $id)->update([
                    'status' => 'reserved', 'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        AuditLog::record('stock.request.prepare', 'stock_request', $id, ['reserved' => $totalReserved, 'shortage' => $totalShort]);
        $msg = 'Reservasi batch selesai: ' . StockService::qty($totalReserved) . ' unit direservasi.';
        if ($totalShort > 0) {
            $msg .= ' Kurang ' . StockService::qty($totalShort) . ' unit dari stok tersedia (backorder).';
        }
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('success', $msg);
    }

    public function issueRequest(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        if (! in_array((string) $req['status'], ['reserved', 'partially_issued', 'submitted'], true)) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Bon tidak dapat dikeluarkan pada status ini.');
        }

        $mode = trim((string) ($this->request->getPost('number_mode') ?? 'manual'));
        $allocQtys = (array) $this->request->getPost('alloc_qty'); // allocation_id => qty
        $issues = [];
        foreach ($allocQtys as $allocId => $raw) {
            $qty = is_numeric(str_replace(',', '.', trim((string) $raw))) ? (float) str_replace(',', '.', trim((string) $raw)) : 0.0;
            if ($qty > 0) {
                $issues[] = ['allocation_id' => (int) $allocId, 'qty' => $qty];
            }
        }
        if ($issues === []) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Isi jumlah dikeluarkan pada minimal satu alokasi batch.');
        }

        $emp = $this->currentEmployee();
        $receiverName = trim((string) ($this->request->getPost('received_by_name') ?? ''));
        $receiverId = (int) ($this->request->getPost('received_by_employee_id') ?? 0);
        $receiverRow = $receiverId > 0 ? $this->findEmployee($receiverId) : null;
        if ($receiverRow !== null) {
            $receiverName = $receiverRow['display_name'];
        }
        if ($receiverName === '') {
            $receiverName = (string) ($req['receiver_name'] ?? $req['requester_name'] ?? '');
        }

        $header = [
            'request_id'                       => $id,
            'number_mode'                      => $mode === 'auto' ? 'auto' : 'manual',
            'number_text'                      => $mode === 'auto' ? null : $this->nullIfEmpty($this->request->getPost('number_text')),
            'issue_date'                       => trim((string) ($this->request->getPost('issue_date') ?? date('Y-m-d'))),
            'issued_by_employee_id'            => $emp['id'] ?? null,
            'issued_by_name'                   => $emp['display_name'] ?? (string) (session()->get('user_name') ?? ''),
            'issued_by_nip'                    => $emp['nip'] ?? null,
            'issued_by_position'               => $emp['position_name'] ?? null,
            'received_by_name'                 => $receiverName !== '' ? $receiverName : null,
            'received_by_nip'                  => $receiverRow['nip'] ?? ($req['receiver_nip'] ?? null),
            'received_by_position'             => $receiverRow['position_name'] ?? ($req['receiver_position'] ?? null),
            'received_by_work_unit_name'       => $receiverRow['work_unit_name'] ?? ($req['receiver_work_unit_name'] ?? null),
            'notes'                            => $this->nullIfEmpty($this->request->getPost('notes')),
        ];
        if ($header['number_mode'] === 'manual' && empty($header['number_text'])) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Isi nomor bukti pengeluaran (mode manual), atau pilih mode otomatis.');
        }

        $db = Database::connect();
        try {
            if ($mode === 'auto') {
                $patternId = (int) ($this->request->getPost('number_pattern_id') ?? 0);
                $pattern = $this->activePattern($patternId);
                if (! $pattern) {
                    throw new \RuntimeException('Pola penomoran bukti pengeluaran tidak ditemukan atau tidak aktif.');
                }
                $segments = $this->postSegments($pattern);
                $issued = (new DocumentNumberService())->issue($patternId, $header['issue_date'], $segments, 'stock_issue', null);
                $header = array_merge($header, [
                    'number_text'        => $issued['number_text'],
                    'number_pattern_id'  => $patternId,
                    'number_year'        => $issued['year'],
                    'number_sequence_no' => $issued['sequence_no'],
                    'number_issue_id'    => $issued['issue_id'],
                    'segments_snapshot'  => $issued['segments_snapshot'],
                ]);
            }
            $issueId = $this->stock->postIssue($header, $issues, (string) (session()->get('user_name') ?? ''));
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
                ->with('error', 'Gagal mengeluarkan barang: ' . $e->getMessage());
        }

        // Simpan penerima aktual ke header permintaan untuk bon berikutnya.
        if ($receiverName !== '') {
            $db->table('stock_requests')->where('id', $id)->update([
                'receiver_name' => $receiverName,
                'receiver_nip'  => $header['received_by_nip'],
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
        }

        AuditLog::record('stock.issue.create', 'stock_issue', $issueId, ['request_id' => $id, 'number' => $header['number_text'] ?? '']);
        $this->notifyRequester($req, 'Barang dikeluarkan', 'Bon ' . ($req['number_text'] ?? ('#' . $id)) . ': bukti pengeluaran ' . ($header['number_text'] ?? ('#' . $issueId)) . ' telah dibuat. Barang siap diterima; silakan cetak tanda terima.');
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))
            ->with('success', 'Pengeluaran berhasil dicatat' . (! empty($header['number_text']) ? ' (Bukti ' . $header['number_text'] . ')' : '') . '. Cetak Tanda Terima untuk diserahkan kepada penerima.');
    }

    public function returnRequest(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        $returns = (array) $this->request->getPost('return_qty'); // request_line_id => qty
        $notes = trim((string) ($this->request->getPost('notes') ?? ''));
        $movDate = trim((string) ($this->request->getPost('return_date') ?? date('Y-m-d')));
        $db = Database::connect();
        $any = false;
        try {
            $db->transStart();
            foreach ($returns as $lineId => $raw) {
                $qty = is_numeric(str_replace(',', '.', trim((string) $raw))) ? (float) str_replace(',', '.', trim((string) $raw)) : 0.0;
                if ($qty <= 0) {
                    continue;
                }
                $line = $db->query('SELECT * FROM stock_request_lines WHERE id = ? FOR UPDATE', [(int) $lineId])->getRowArray();
                if (! $line || (int) $line['request_id'] !== $id) {
                    continue;
                }
                $maxBack = (float) $line['qty_issued'] - (float) $line['qty_returned'];
                if ($qty > $maxBack + 0.0005) {
                    throw new \RuntimeException('Qty pengembalian melebihi yang sudah dikeluarkan untuk sebuah item.');
                }
                // Cari alokasi ter-recent yang fulfilled/partial untuk batch asal.
                $alloc = $db->query(
                    'SELECT * FROM stock_allocations WHERE request_line_id = ? ORDER BY id DESC LIMIT 1',
                    [$lineId]
                )->getRowArray();
                if (! $alloc) {
                    continue;
                }
                $batch = $db->query('SELECT * FROM stock_batches WHERE id = ? FOR UPDATE', [(int) $alloc['batch_id']])->getRowArray();
                if (! $batch) {
                    continue;
                }
                $newOnHand = (float) $batch['qty_on_hand'] + $qty;
                $db->table('stock_batches')->where('id', (int) $batch['id'])->update([
                    'qty_on_hand' => $newOnHand,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
                $db->table('stock_request_lines')->where('id', (int) $lineId)->update([
                    'qty_returned' => (float) $line['qty_returned'] + $qty,
                    'updated_at'   => date('Y-m-d H:i:s'),
                ]);
                $db->table('stock_movements')->insert([
                    'batch_id'            => (int) $batch['id'],
                    'item_id'             => (int) $line['item_id'],
                    'location_id'         => (int) $batch['location_id'],
                    'movement_type'       => 'return',
                    'movement_date'       => $movDate,
                    'qty_delta'           => $qty,
                    'unit_price_snapshot' => (float) $batch['unit_price'],
                    'balance_after'       => $newOnHand,
                    'reference_type'      => 'request',
                    'reference_id'        => $id,
                    'notes'               => 'Pengembalian barang' . ($notes !== '' ? ': ' . $notes : ''),
                    'created_by_name'     => (string) (session()->get('user_name') ?? ''),
                    'created_at'          => date('Y-m-d H:i:s'),
                ]);
                $any = true;
            }
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi pengembalian gagal.');
            }
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Gagal mencatat pengembalian: ' . $e->getMessage());
        }
        if (! $any) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Isi qty pengembalian minimal satu item.');
        }
        AuditLog::record('stock.request.return', 'stock_request', $id, []);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('success', 'Pengembalian barang berhasil dicatat dan stok dikembalikan ke batch asal.');
    }

    public function rejectRequest(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $bundle = $this->requestBundle($id);
        $reason = trim((string) ($this->request->getPost('reject_reason') ?? ''));
        if ($reason === '') {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Alasan penolakan wajib diisi.');
        }
        // Tolak: lepas reservasi bila ada, tandai rejected.
        $this->stock->releaseRequest($id, (string) (session()->get('user_name') ?? ''));
        $db = Database::connect();
        $db->table('stock_requests')->where('id', $id)->update([
            'status'        => 'rejected',
            'reject_reason' => $reason,
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
        AuditLog::record('stock.request.reject', 'stock_request', $id, ['reason' => $reason]);
        $this->notifyRequester($bundle['request'], 'Permintaan ditolak', 'Bon ' . ($bundle['request']['number_text'] ?? ('#' . $id)) . ' ditolak. Alasan: ' . $reason);
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('success', 'Bon ditolak. Reservasi batch telah dilepas.');
    }

    public function cancelRequest(int $id)
    {
        helper(['url', 'form']);
        $bundle = $this->requestBundle($id);
        $req = $bundle['request'];
        if (! $this->canViewRequest($req)) {
            throw PageNotFoundException::forPageNotFound('Permintaan tidak ditemukan.');
        }
        if (in_array((string) $req['status'], ['fulfilled', 'cancelled'], true)) {
            return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('error', 'Bon sudah selesai/dibatalkan dan tidak dapat dibatalkan lagi.');
        }
        $reason = trim((string) ($this->request->getPost('cancel_reason') ?? ''));
        $this->stock->releaseRequest($id, (string) (session()->get('user_name') ?? ''));
        $db = Database::connect();
        $db->table('stock_requests')->where('id', $id)->update([
            'status'          => 'cancelled',
            'cancel_reason'   => $reason !== '' ? $reason : null,
            'cancelled_at'    => date('Y-m-d H:i:s'),
            'cancelled_by_name' => (string) (session()->get('user_name') ?? ''),
            'updated_at'      => date('Y-m-d H:i:s'),
        ]);
        AuditLog::record('stock.request.cancel', 'stock_request', $id, ['reason' => $reason]);
        if (can('stock.manage')) {
            $this->notifyRequester($req, 'Permintaan dibatalkan', 'Bon ' . ($req['number_text'] ?? ('#' . $id)) . ' telah dibatalkan oleh pengurus.');
        }
        return redirect()->to(site_url('panel/persediaan/permintaan/' . $id))->with('success', 'Bon dibatalkan. Reservasi batch telah dilepas (nomor yang sudah terbit tidak dihapus).');
    }

    // ------------------------------------------------------------------ cetak bon

    public function bonPdf(int $id)
    {
        return $this->streamBon($id, 'pdf', false);
    }

    public function bonWord(int $id)
    {
        return $this->streamBon($id, 'word', false);
    }

    public function receiptPdf(int $id)
    {
        return $this->streamBon($id, 'pdf', true);
    }

    public function receiptWord(int $id)
    {
        return $this->streamBon($id, 'word', true);
    }

    private function streamBon(int $id, string $format, bool $receiptOnly)
    {
        $bundle = $this->requestBundle($id);
        if (! $this->canViewRequest($bundle['request'])) {
            throw PageNotFoundException::forPageNotFound('Permintaan tidak ditemukan.');
        }
        $db = Database::connect();
        $issues = $db->table('stock_issues')->where('request_id', $id)->orderBy('issue_date', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
        $issueLines = [];
        if ($issues !== []) {
            $ids = array_column($issues, 'id');
            $issueLines = $db->table('stock_issue_lines')->whereIn('issue_id', $ids)->orderBy('issue_id', 'ASC')->orderBy('sequence_no', 'ASC')->get()->getResultArray();
        }
        $institution = $this->institutionData();
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '-', trim((string) ($bundle['request']['number_text'] ?? '')));
        if ($safe === '') {
            $safe = 'bon-' . $id;
        }

        if ($format === 'pdf') {
            $pdf = new StockBonPdf();
            $result = $pdf->render($bundle['request'], $bundle['lines'], $receiptOnly ? $issues : $issues, $issueLines, $institution);
            if (! $result['isPdf']) {
                // Dompdf tidak tersedia di hosting: halaman cetak browser.
                return $this->response
                    ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                    ->setHeader('Cache-Control', 'private, no-store')
                    ->setBody($result['output']);
            }
            return $this->response
                ->setHeader('Content-Type', 'application/pdf')
                ->setHeader('Content-Disposition', 'inline; filename="bon-persediaan-' . $safe . '.pdf"')
                ->setBody($result['output']);
        }

        $docx = (new StockBonDocx())->build($bundle['request'], $bundle['lines'], $issues, $issueLines, $institution);
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->setHeader('Content-Disposition', 'attachment; filename="bon-persediaan-' . $safe . '.docx"')
            ->setBody($docx);
    }

    // ------------------------------------------------------------------ opname & disposal

    public function opnames()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $rows = Database::connect()->table('stock_opnames o')
            ->select('o.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = o.location_id', 'left')
            ->orderBy('o.id', 'DESC')->get()->getResultArray();
        return view('panel/persediaan/opnames_index', [
            'title' => 'Stock Opname — Tata Kelola', 'pageHeading' => 'Stock Opname',
            'activeMenu' => 'stock_opnames', 'opnames' => $rows, 'canManage' => true,
        ]);
    }

    public function createOpname()
    {
        helper(['url', 'form']);
        $this->requireManage();
        return view('panel/persediaan/opname_form', [
            'title' => 'Buat Stock Opname — Tata Kelola', 'pageHeading' => 'Buat Stock Opname',
            'activeMenu' => 'stock_opnames',
            'locations' => $this->locationOptions(),
            'employees' => $this->employeeOptions(),
            'today' => date('Y-m-d'),
        ]);
    }

    public function storeOpname()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $locationId = (int) ($this->request->getPost('location_id') ?? 0);
        $opnameDate = trim((string) ($this->request->getPost('opname_date') ?? date('Y-m-d')));
        if ($locationId <= 0 || ! $this->findLocation($locationId)) {
            return redirect()->back()->withInput()->with('error', 'Pilih gudang opname yang valid.');
        }
        $db = Database::connect();
        $emp = $this->currentEmployee();
        $db->transStart();
        try {
            $db->table('stock_opnames')->insert([
                'opname_date'                  => $opnameDate,
                'location_id'                  => $locationId,
                'status'                       => 'draft',
                'counted_by_employee_id'       => $emp['id'] ?? null,
                'counted_by_name'              => $emp['display_name'] ?? (string) (session()->get('user_name') ?? ''),
                'notes'                        => $this->nullIfEmpty($this->request->getPost('notes')),
                'created_at'                   => date('Y-m-d H:i:s'),
                'updated_at'                   => date('Y-m-d H:i:s'),
            ]);
            $opnameId = (int) $db->insertID();

            $batches = $db->table('stock_batches')->where('location_id', $locationId)->get()->getResultArray();
            foreach ($batches as $batch) {
                $qtyCounted = (float) $batch['qty_on_hand']; // default = sistem; petugas mengubah di detail bila perlu di masa depan
                $db->table('stock_opname_lines')->insert([
                    'opname_id'             => $opnameId,
                    'batch_id'              => (int) $batch['id'],
                    'item_id'               => (int) $batch['item_id'],
                    'qty_system_snapshot'   => (float) $batch['qty_on_hand'],
                    'qty_counted'           => $qtyCounted,
                    'qty_diff'              => 0,
                    'created_at'            => date('Y-m-d H:i:s'),
                    'updated_at'            => date('Y-m-d H:i:s'),
                ]);
            }
            $db->transComplete();
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', 'Gagal membuat opname: ' . $e->getMessage());
        }
        AuditLog::record('stock.opname.create', 'stock_opname', $opnameId, []);
        return redirect()->to(site_url('panel/persediaan/opname/' . $opnameId))
            ->with('success', 'Draft stock opname dibuat dari snapshot stok saat ini. Posting untuk menerapkan penyesuaian.');
    }

    public function showOpname(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $db = Database::connect();
        $opname = $db->table('stock_opnames o')
            ->select('o.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = o.location_id', 'left')
            ->where('o.id', $id)->get()->getRowArray();
        if (! $opname) {
            throw PageNotFoundException::forPageNotFound('Stock opname tidak ditemukan.');
        }
        $lines = $db->query(
            'SELECT ol.*, i.name AS item_name, i.code AS item_code, i.unit, b.batch_code, b.expiry_date
             FROM stock_opname_lines ol
             JOIN stock_items i ON i.id = ol.item_id
             JOIN stock_batches b ON b.id = ol.batch_id
             WHERE ol.opname_id = ?
             ORDER BY i.name ASC, b.received_date ASC, b.id ASC',
            [$id]
        )->getResultArray();
        return view('panel/persediaan/opname_show', [
            'title' => 'Detail Stock Opname — Tata Kelola', 'pageHeading' => 'Detail Stock Opname',
            'activeMenu' => 'stock_opnames', 'opname' => $opname, 'lines' => $lines, 'canManage' => true,
        ]);
    }

    public function postOpname(int $id)
    {
        helper(['url', 'form']);
        $this->requireManage();
        $db = Database::connect();
        $opname = $db->table('stock_opnames')->where('id', $id)->get()->getRowArray();
        if (! $opname) {
            throw PageNotFoundException::forPageNotFound('Stock opname tidak ditemukan.');
        }
        if ((string) $opname['status'] === 'posted') {
            return redirect()->to(site_url('panel/persediaan/opname/' . $id))->with('error', 'Opname sudah diposting.');
        }
        // Simpan qty_counted dari form bila ada.
        $counted = (array) $this->request->getPost('qty_counted'); // line_id => qty
        try {
            $db->transStart();
            foreach ($counted as $lineId => $raw) {
                $qty = is_numeric(str_replace(',', '.', trim((string) $raw))) ? (float) str_replace(',', '.', trim((string) $raw)) : null;
                if ($qty === null) {
                    continue;
                }
                $db->table('stock_opname_lines')->where('id', (int) $lineId)->where('opname_id', $id)->update([
                    'qty_counted' => $qty,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
            }
            $db->transComplete();
            $this->stock->postOpname($id, (string) $opname['opname_date'], (string) (session()->get('user_name') ?? ''));
        } catch (Throwable $e) {
            return redirect()->to(site_url('panel/persediaan/opname/' . $id))->with('error', 'Gagal memposting opname: ' . $e->getMessage());
        }
        AuditLog::record('stock.opname.post', 'stock_opname', $id, []);
        return redirect()->to(site_url('panel/persediaan/opname/' . $id))->with('success', 'Stock opname diposting. Penyesuaian stok telah dicatat pada kartu stok.');
    }

    public function createDisposal()
    {
        helper(['url', 'form']);
        $this->requireManage();
        return view('panel/persediaan/disposal_form', [
            'title' => 'Penghapusan Persediaan — Tata Kelola', 'pageHeading' => 'Penghapusan Persediaan',
            'activeMenu' => 'stock',
            'batches' => $this->detachableBatches(),
            'employees' => $this->employeeOptions(),
            'today' => date('Y-m-d'),
        ]);
    }

    public function storeDisposal()
    {
        helper(['url', 'form']);
        $this->requireManage();
        $batchId = (int) ($this->request->getPost('batch_id') ?? 0);
        $batch = $batchId > 0 ? Database::connect()->table('stock_batches')->where('id', $batchId)->get()->getRowArray() : null;
        if (! $batch) {
            return redirect()->back()->withInput()->with('error', 'Pilih batch yang valid.');
        }
        $qty = is_numeric(str_replace(',', '.', trim((string) ($this->request->getPost('qty_disposed') ?? ''))))
            ? (float) str_replace(',', '.', trim((string) ($this->request->getPost('qty_disposed')))) : 0.0;
        $emp = $this->currentEmployee();
        try {
            $this->stock->postDisposal([
                'batch_id'               => $batchId,
                'item_id'                => (int) $batch['item_id'],
                'location_id'            => (int) $batch['location_id'],
                'disposal_date'          => trim((string) ($this->request->getPost('disposal_date') ?? date('Y-m-d'))),
                'qty_disposed'           => $qty,
                'reason'                 => in_array(trim((string) ($this->request->getPost('reason') ?? '')), ['expired', 'damaged', 'obsolete', 'other'], true) ? trim((string) $this->request->getPost('reason')) : 'damaged',
                'method'                 => $this->nullIfEmpty($this->request->getPost('method')),
                'notes'                  => $this->nullIfEmpty($this->request->getPost('notes')),
                'handled_by_employee_id' => $emp['id'] ?? null,
                'handled_by_name'        => $emp['display_name'] ?? (string) (session()->get('user_name') ?? ''),
            ], (string) (session()->get('user_name') ?? ''));
        } catch (Throwable $e) {
            return redirect()->back()->withInput()->with('error', 'Gagal mencatat penghapusan: ' . $e->getMessage());
        }
        AuditLog::record('stock.disposal.create', 'stock_disposal', $batchId, ['qty' => $qty]);
        return redirect()->to(site_url('panel/persediaan'))->with('success', 'Penghapusan persediaan berhasil dicatat.');
    }

    public function inventoryCsv()
    {
        $this->requireManage();
        $db = Database::connect();
        $rows = $db->query(
            'SELECT i.code, i.name, i.category, i.unit, i.min_stock, l.name AS location_name,
                    COALESCE(SUM(b.qty_on_hand),0) AS on_hand,
                    COALESCE(SUM(b.qty_reserved),0) AS reserved,
                    COALESCE(SUM(b.qty_on_hand * b.unit_price),0) AS value
             FROM stock_items i
             LEFT JOIN stock_locations l ON l.id = i.default_location_id
             LEFT JOIN stock_batches b ON b.item_id = i.id
             GROUP BY i.id, i.code, i.name, i.category, i.unit, i.min_stock, l.name
             ORDER BY i.name ASC'
        )->getResultArray();

        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Kode', 'Nama Barang', 'Kategori', 'Satuan', 'Lokasi Default', 'Stok Minimum', 'On Hand', 'Reserved', 'Tersedia', 'Nilai (Rp)']);
        foreach ($rows as $r) {
            $avail = (float) $r['on_hand'] - (float) $r['reserved'];
            fputcsv($out, [
                $r['code'], $r['name'], $r['category'] ?? '', $r['unit'], $r['location_name'] ?? '',
                StockService::qty($r['min_stock']), StockService::qty($r['on_hand']),
                StockService::qty($r['reserved']), StockService::qty($avail),
                number_format((float) $r['value'], 2, '.', ''),
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="rekap-persediaan.csv"')
            ->setBody("\xEF\xBB\xBF" . (string) $csv);
    }

    // ------------------------------------------------------------------ helper

    private function requireManage(): void
    {
        if (! can('stock.manage')) {
            throw PageNotFoundException::forPageNotFound('Anda tidak memiliki akses mengelola persediaan.');
        }
    }

    private function currentEmployee(): ?array
    {
        $empId = session()->get('employee_id');
        if (! $empId) {
            return null;
        }
        $row = $this->findEmployee((int) $empId);
        return $row;
    }

    private function findEmployee(int $id): ?array
    {
        $db = Database::connect();
        $row = $db->table('employees e')
            ->select('e.id, e.nip, e.full_name, e.front_title, e.back_title, p.name AS position_name, w.name AS work_unit_name')
            ->join('positions p', 'p.id = e.position_id', 'left')
            ->join('work_units w', 'w.id = p.work_unit_id', 'left')
            ->where('e.id', $id)->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $row['display_name'] = (new EmployeeModel())->formatDisplayName($row);
        return $row;
    }

    private function employeeOptions(): array
    {
        $rows = Database::connect()->table('employees')
            ->select('id, nip, full_name, front_title, back_title')
            ->where('is_active', 1)->orderBy('full_name', 'ASC')->get()->getResultArray();
        $model = new EmployeeModel();
        foreach ($rows as &$r) {
            $r['display_name'] = $model->formatDisplayName($r);
        }
        unset($r);
        return $rows;
    }

    private function unitOptions(): array
    {
        return Database::connect()->table('work_units')->select('id, name')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();
    }

    private function locationOptions(): array
    {
        return Database::connect()->table('stock_locations')->select('id, code, name, is_active')->orderBy('name', 'ASC')->get()->getResultArray();
    }

    private function itemOptions(): array
    {
        return Database::connect()->table('stock_items')->select('id, code, name, unit, category, is_active')->orderBy('name', 'ASC')->get()->getResultArray();
    }

    private function activePatterns(): array
    {
        return Database::connect()->table('document_number_patterns')
            ->select('id, code, name, template, is_active')
            ->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();
    }

    private function activePattern(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Database::connect()->table('document_number_patterns')->where('id', $id)->where('is_active', 1)->get()->getRowArray();
        return $row ?: null;
    }

    /** @param array<string,mixed> $pattern */
    private function postSegments(array $pattern): array
    {
        $segments = [];
        foreach (DocumentNumberService::segmentTokens((string) $pattern['template']) as $token) {
            $v = trim((string) ($this->request->getPost('seg_' . $token) ?? ''));
            if ($v !== '') {
                $segments[$token] = $v;
            }
        }
        return $segments;
    }

    private function findLocation(int $id): ?array
    {
        $row = Database::connect()->table('stock_locations')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    private function findItem(int $id): ?array
    {
        $row = Database::connect()->table('stock_items')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    private function locationPayload(): array
    {
        return [
            'code'             => trim((string) ($this->request->getPost('code') ?? '')),
            'name'             => trim((string) ($this->request->getPost('name') ?? '')),
            'work_unit_id'     => ($this->request->getPost('work_unit_id') ? (int) $this->request->getPost('work_unit_id') : null),
            'pic_employee_id'  => ($this->request->getPost('pic_employee_id') ? (int) $this->request->getPost('pic_employee_id') : null),
            'address'          => $this->nullIfEmpty($this->request->getPost('address')),
            'is_active'        => $this->request->getPost('is_active') !== null ? 1 : 0,
        ];
    }

    private function validateLocation(array $data, ?int $excludeId): array
    {
        $errors = [];
        if (($data['code'] ?? '') === '') {
            $errors['code'] = 'Kode gudang wajib diisi.';
        }
        if (($data['name'] ?? '') === '') {
            $errors['name'] = 'Nama gudang wajib diisi.';
        }
        if (! empty($data['code'])) {
            $q = Database::connect()->table('stock_locations')->where('code', $data['code']);
            if ($excludeId) {
                $q->where('id !=', $excludeId);
            }
            if ($q->countAllResults() > 0) {
                $errors['code'] = 'Kode gudang sudah dipakai.';
            }
        }
        return $errors;
    }

    private function itemPayload(): array
    {
        $minRaw = str_replace(',', '.', trim((string) ($this->request->getPost('min_stock') ?? '0')));
        return [
            'code'                => trim((string) ($this->request->getPost('code') ?? '')),
            'name'                => trim((string) ($this->request->getPost('name') ?? '')),
            'category'            => $this->nullIfEmpty($this->request->getPost('category')),
            'unit'                => trim((string) ($this->request->getPost('unit') ?? 'pcs')) ?: 'pcs',
            'default_location_id' => ($this->request->getPost('default_location_id') ? (int) $this->request->getPost('default_location_id') : null),
            'min_stock'           => is_numeric($minRaw) ? (float) $minRaw : 0,
            'is_active'           => $this->request->getPost('is_active') !== null ? 1 : 0,
            'notes'               => $this->nullIfEmpty($this->request->getPost('notes')),
        ];
    }

    private function validateItem(array $data, ?int $excludeId): array
    {
        $errors = [];
        if (($data['code'] ?? '') === '') {
            $errors['code'] = 'Kode barang wajib diisi.';
        }
        if (($data['name'] ?? '') === '') {
            $errors['name'] = 'Nama barang wajib diisi.';
        }
        if (! empty($data['code'])) {
            $q = Database::connect()->table('stock_items')->where('code', $data['code']);
            if ($excludeId) {
                $q->where('id !=', $excludeId);
            }
            if ($q->countAllResults() > 0) {
                $errors['code'] = 'Kode barang sudah dipakai.';
            }
        }
        return $errors;
    }

    /**
     * @return array{header:array<string,mixed>,lines:list<array<string,mixed>>,error:?string}
     */
    private function requestPayload(bool $forCreate, ?array $existing = null): array
    {
        $requestDate = trim((string) ($this->request->getPost('request_date') ?? date('Y-m-d')));
        $neededDate = $this->nullIfEmpty($this->request->getPost('needed_date'));
        $locationIdRaw = $this->request->getPost('location_id');
        $locationId = $locationIdRaw ? (int) $locationIdRaw : null;

        // Peminta: pegawai login yang membuat, atau pilihan form (pengelola bisa atas nama).
        $requesterId = (int) ($this->request->getPost('requester_employee_id') ?? 0);
        if ($requesterId <= 0) {
            $requesterId = (int) (session()->get('employee_id') ?? 0);
        }
        $requester = $requesterId > 0 ? $this->findEmployee($requesterId) : null;
        if (! $requester) {
            return ['header' => [], 'lines' => [], 'error' => 'Peminta tidak ditemukan. Tautkan akun Anda ke data pegawai terlebih dahulu.'];
        }

        $receiverId = (int) ($this->request->getPost('receiver_employee_id') ?? 0);
        $receiver = $receiverId > 0 ? $this->findEmployee($receiverId) : $requester;

        $itemIds = array_map('intval', (array) $this->request->getPost('item_id'));
        $qtys = (array) $this->request->getPost('qty_requested');
        $lines = [];
        foreach ($itemIds as $idx => $itemId) {
            if ($itemId <= 0) {
                continue;
            }
            $qtyRaw = str_replace(',', '.', trim((string) ($qtys[$idx] ?? '')));
            $qty = is_numeric($qtyRaw) ? (float) $qtyRaw : 0.0;
            if ($qty <= 0) {
                continue;
            }
            $item = $this->findItem($itemId);
            if (! $item) {
                continue;
            }
            $lines[] = [
                'item_id'             => $itemId,
                'item_name_snapshot'  => $item['name'],
                'item_code_snapshot'  => $item['code'],
                'unit_snapshot'       => $item['unit'],
                'qty_requested'       => $qty,
            ];
        }
        if ($lines === []) {
            return ['header' => [], 'lines' => [], 'error' => 'Tambahkan minimal satu barang dengan jumlah diminta > 0.'];
        }

        $header = [
            'status'                      => 'draft',
            'number_mode'                 => 'none',
            'request_date'                => $requestDate,
            'needed_date'                 => $neededDate,
            'location_id'                 => $locationId,
            'requester_employee_id'       => $requester['id'],
            'requester_name'              => $requester['display_name'],
            'requester_nip'               => $requester['nip'] ?? null,
            'requester_position'          => $requester['position_name'] ?? null,
            'requester_work_unit_name'    => $requester['work_unit_name'] ?? null,
            'receiver_employee_id'        => $receiver['id'] ?? null,
            'receiver_name'               => $receiver['display_name'] ?? null,
            'receiver_nip'                => $receiver['nip'] ?? null,
            'receiver_position'           => $receiver['position_name'] ?? null,
            'receiver_work_unit_name'     => $receiver['work_unit_name'] ?? null,
            'purpose_text'                => $this->nullIfEmpty($this->request->getPost('purpose_text')),
            'notes'                       => $this->nullIfEmpty($this->request->getPost('notes')),
        ];
        if ($existing !== null) {
            // Pertahankan nomor/status yang sudah ada saat update draft.
            unset($header['status']);
        }

        return ['header' => $header, 'lines' => $lines, 'error' => null];
    }

    /** @param list<array<string,mixed>> $lines */
    private function saveRequestLines(int $requestId, array $lines): void
    {
        $db = Database::connect();
        $seq = 0;
        foreach ($lines as $line) {
            $seq++;
            $db->table('stock_request_lines')->insert([
                'request_id'           => $requestId,
                'item_id'              => $line['item_id'],
                'sequence_no'          => $seq,
                'item_name_snapshot'   => $line['item_name_snapshot'],
                'item_code_snapshot'   => $line['item_code_snapshot'],
                'unit_snapshot'        => $line['unit_snapshot'],
                'qty_requested'        => $line['qty_requested'],
                'qty_approved'         => 0,
                'qty_issued'           => 0,
                'qty_returned'         => 0,
                'status'               => 'open',
                'created_at'           => date('Y-m-d H:i:s'),
                'updated_at'           => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /** @return array{request:array<string,mixed>,lines:list<array<string,mixed>>} */
    private function requestBundle(int $id): array
    {
        $db = Database::connect();
        $request = $db->table('stock_requests q')
            ->select('q.*, l.name AS location_name')
            ->join('stock_locations l', 'l.id = q.location_id', 'left')
            ->where('q.id', $id)->get()->getRowArray();
        if (! $request) {
            throw PageNotFoundException::forPageNotFound('Permintaan tidak ditemukan.');
        }
        $lines = $db->table('stock_request_lines')->where('request_id', $id)->orderBy('sequence_no', 'ASC')->get()->getResultArray();
        return ['request' => $request, 'lines' => $lines];
    }

    private function canViewRequest(array $request): bool
    {
        if (can('stock.manage')) {
            return true;
        }
        $empId = session()->get('employee_id');
        if (! $empId) {
            return false;
        }
        return isset($request['requester_employee_id'])
            && (int) $request['requester_employee_id'] === (int) $empId;
    }

    private function requestStatusLabels(): array
    {
        return [
            'draft'            => 'Draft',
            'submitted'        => 'Diajukan',
            'reserved'         => 'Siap Diambil',
            'partially_issued' => 'Diserahkan Sebagian',
            'fulfilled'        => 'Selesai',
            'rejected'         => 'Ditolak',
            'cancelled'        => 'Dibatalkan',
        ];
    }

    // ------------------------------------------------------------------ helper katalog & keranjang

    /** Stok tersedia (on_hand - reserved) satu item, opsional per gudang. */
    private function availableQty(int $itemId, ?int $locationId = null): float
    {
        $db   = Database::connect();
        $bind = [$itemId];
        $sql  = 'SELECT COALESCE(SUM(b.qty_on_hand),0) AS oh, COALESCE(SUM(b.qty_reserved),0) AS rv
                 FROM stock_batches b WHERE b.item_id = ?';
        if ($locationId !== null && $locationId > 0) {
            $sql .= ' AND b.location_id = ?';
            $bind[] = $locationId;
        }
        $row  = $db->query($sql, $bind)->getRowArray();
        $avail = (float) ($row['oh'] ?? 0) - (float) ($row['rv'] ?? 0);
        return max(0.0, $avail);
    }

    /**
     * Item katalog aktif dengan stok tersedia di gudang terpilih
     * (0 gudang = semua gudang). Item stok habis tetap ditampilkan
     * agar pegawai tahu harus menunggu penerimaan.
     *
     * @return list<array<string,mixed>>
     */
    private function catalogItems(string $q, string $category, int $locationId): array
    {
        $db    = Database::connect();
        $where = ['i.is_active = 1'];
        $bind  = [];
        if ($q !== '') {
            $where[] = '(i.name LIKE ? OR i.code LIKE ?)';
            $bind[]  = '%' . $q . '%';
            $bind[]  = '%' . $q . '%';
        }
        if ($category !== '') {
            $where[] = 'i.category = ?';
            $bind[]  = $category;
        }
        $locJoin = $locationId > 0 ? 'LEFT JOIN stock_batches b ON b.item_id = i.id AND b.location_id = ' . (int) $locationId
                                   : 'LEFT JOIN stock_batches b ON b.item_id = i.id';
        $sql = 'SELECT i.id, i.code, i.name, i.category, i.unit, i.min_stock, i.default_location_id,
                       COALESCE(SUM(b.qty_on_hand),0) AS on_hand,
                       COALESCE(SUM(b.qty_reserved),0) AS reserved
                FROM stock_items i ' . $locJoin . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY i.id, i.code, i.name, i.category, i.unit, i.min_stock, i.default_location_id
                ORDER BY i.category ASC, i.name ASC';
        $rows = $db->query($sql, $bind)->getResultArray();
        foreach ($rows as &$r) {
            $r['available'] = max(0.0, (float) $r['on_hand'] - (float) $r['reserved']);
            $r['low']       = (float) $r['min_stock'] > 0 && $r['available'] < (float) $r['min_stock'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Konteks keranjang pegawai login: pegawai, draft bon terakhir
     * miliknya (status=draft), dan baris-barisnya. Tanpa membuat apa pun.
     *
     * @return array{employee:?array,draft:?array,lines:list<array<string,mixed>>}
     */
    private function cartContext(): array
    {
        $emp = $this->currentEmployee();
        if (! $emp) {
            return ['employee' => null, 'draft' => null, 'lines' => []];
        }
        $db    = Database::connect();
        $draft = $db->table('stock_requests')
            ->where('requester_employee_id', (int) $emp['id'])
            ->where('status', 'draft')
            ->orderBy('id', 'DESC')->limit(1)
            ->get()->getRowArray();
        if (! $draft) {
            return ['employee' => $emp, 'draft' => null, 'lines' => []];
        }
        $lines = $db->table('stock_request_lines')
            ->where('request_id', (int) $draft['id'])
            ->orderBy('sequence_no', 'ASC')
            ->get()->getResultArray();
        return ['employee' => $emp, 'draft' => $draft, 'lines' => $lines];
    }

    /**
     * Ambil draft keranjang pegawai; buat baru bila belum ada atau
     * gudangnya berbeda dari yang diminta (satu gudang per keranjang).
     *
     * @param array<string,mixed> $employee baris findEmployee()
     * @return array<string,mixed>
     */
    private function ensureCartDraft(array $employee, int $locationId): array
    {
        $db  = Database::connect();
        $empId = (int) $employee['id'];
        $existing = $db->table('stock_requests')
            ->where('requester_employee_id', $empId)
            ->where('status', 'draft')
            ->orderBy('id', 'DESC')->limit(1)
            ->get()->getRowArray();

        if ($existing) {
            $curLoc = (int) ($existing['location_id'] ?? 0);
            if ($locationId <= 0 || $curLoc === $locationId || $curLoc === 0) {
                if ($locationId > 0 && $curLoc === 0) {
                    $db->table('stock_requests')->where('id', (int) $existing['id'])
                        ->update(['location_id' => $locationId, 'updated_at' => date('Y-m-d H:i:s')]);
                    $existing['location_id'] = $locationId;
                }
                return $existing;
            }
            // Gudang berbeda: draft lama ditinggalkan sebagai draft biasa;
            // draft berikutnya dibuat terpisah untuk gudang baru. Draft lama
            // tetap bisa dibuka dari daftar Permintaan (form manual existing).
        }

        $now = date('Y-m-d H:i:s');
        $db->table('stock_requests')->insert([
            'status'                      => 'draft',
            'number_mode'                 => 'none',
            'request_date'                => date('Y-m-d'),
            'location_id'                 => $locationId > 0 ? $locationId : null,
            'requester_employee_id'       => $empId,
            'requester_name'              => $employee['display_name'] ?? $employee['full_name'] ?? '',
            'requester_nip'               => $employee['nip'] ?? null,
            'requester_position'          => $employee['position_name'] ?? null,
            'requester_work_unit_name'    => $employee['work_unit_name'] ?? null,
            'receiver_employee_id'        => $empId,
            'receiver_name'               => $employee['display_name'] ?? $employee['full_name'] ?? '',
            'receiver_nip'                => $employee['nip'] ?? null,
            'receiver_position'           => $employee['position_name'] ?? null,
            'receiver_work_unit_name'     => $employee['work_unit_name'] ?? null,
            'created_by_user_id'          => session()->get('user_id') ? (int) session()->get('user_id') : null,
            'created_by_name'             => $employee['display_name'] ?? (string) (session()->get('user_name') ?? ''),
            'created_at'                  => $now,
            'updated_at'                  => $now,
        ]);
        $id = (int) $db->insertID();
        return $db->table('stock_requests')->where('id', $id)->get()->getRowArray() ?? ['id' => $id, 'location_id' => $locationId ?: null];
    }

    /** @param list<array<string,mixed>> $lines @return array{count:int,qty:float} */
    private function cartTotals(array $lines): array
    {
        $qty = 0.0;
        foreach ($lines as $l) {
            $qty += (float) ($l['qty_requested'] ?? 0);
        }
        return ['count' => count($lines), 'qty' => $qty];
    }

    private function detachableBatches(): array
    {
        return Database::connect()->query(
            'SELECT b.id, b.batch_code, b.expiry_date, b.qty_on_hand, b.qty_reserved, i.name AS item_name, i.code AS item_code, i.unit, l.name AS location_name
             FROM stock_batches b
             JOIN stock_items i ON i.id = b.item_id
             JOIN stock_locations l ON l.id = b.location_id
             WHERE b.qty_on_hand > b.qty_reserved
             ORDER BY i.name ASC, b.received_date ASC, b.id ASC'
        )->getResultArray();
    }

    private function notifyManagers(string $title, string $body, string $refType, int $refId): void
    {
        try {
            $db = Database::connect();
            $userIds = $db->query(
                'SELECT DISTINCT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = ?',
                ['hr_verifier']
            )->getResultArray();
            foreach ($userIds as $row) {
                Notifier::notify((int) $row['user_id'], $title, $body, $refType, $refId);
            }
        } catch (Throwable $e) {
            log_message('error', 'Stock notify managers failed: ' . $e->getMessage());
        }
    }

    private function notifyRequester(array $request, string $title, string $body): void
    {
        try {
            $empId = $request['requester_employee_id'] ?? null;
            if (! $empId) {
                return;
            }
            $user = Database::connect()->table('users')->where('employee_id', (int) $empId)->select('id')->get()->getRowArray();
            if ($user) {
                Notifier::notify((int) $user['id'], $title, $body, 'stock_request', (int) $request['id']);
            }
        } catch (Throwable $e) {
            log_message('error', 'Stock notify requester failed: ' . $e->getMessage());
        }
    }

    /** @return array{name:string,parent_n1:string,parent_n2:string,address:string,city:string,logo_path:string} */
    private function institutionData(): array
    {
        $row = Database::connect()->table('institution_settings')
            ->where('is_active', 1)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        if (! $row) {
            return ['name' => (string) (app_name() ?? ''), 'parent_n1' => '', 'parent_n2' => '', 'address' => '', 'city' => '', 'logo_path' => '', 'letterhead_mode' => 'text', 'letterhead_path' => ''];
        }
        return [
            'name'              => trim((string) ($row['institution_name'] ?? ($row['app_name'] ?? ''))),
            'parent_n1'         => trim((string) ($row['parent_unit_n1_name'] ?? '')),
            'parent_n2'         => trim((string) ($row['parent_unit_n2_name'] ?? '')),
            'address'           => trim((string) ($row['address'] ?? '')),
            'city'              => trim((string) ($row['city'] ?? '')),
            'logo_path'         => trim((string) ($row['logo_path'] ?? '')),
            'letterhead_mode'   => trim((string) ($row['letterhead_mode'] ?? 'text')),
            'letterhead_path'   => trim((string) ($row['letterhead_path'] ?? '')),
        ];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : $v;
    }
}
