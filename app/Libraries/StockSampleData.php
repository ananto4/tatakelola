<?php

namespace App\Libraries;

use Config\Database;
use RuntimeException;
use Throwable;

/**
 * Contoh data Persediaan (ringkas) — 1 gudang, 20 jenis barang, 2 penerimaan.
 *
 * Data contoh BERTANDA jelas agar mudah dibedakan dan dihapus bersih:
 * - Gudang  : kode GUD-CONTOH
 * - Barang  : kode diawali CONTOH-
 * - Penerimaan: nomor CONTOH/TRM/{tahun}/00x, pemasok berawalan "CONTOH —"
 * - Catatan item: berawalan "[CONTOH]"
 *
 * Pembuatan idempoten (klik tombol dua kali tidak dobel) dan posting stok
 * melewati StockService::postReceipt() yang sama seperti penerimaan asli,
 * sehingga batch + kartu stok (movement 'receipt') selalu konsisten.
 * Penerimaan contoh sengaja membuat kondisi beragam: 18 barang tersedia,
 * tinta warna menipis (1 < stok minimum 3), baterai AAA tanpa batch (stok
 * habis), dan hand sanitizer kedaluwarsa 18 hari lagi (peringatan ≤30 hari).
 *
 * Penghapusan hanya menyentuh baris bertanda CONTOH dan DITOLAK bila item/
 * batch/gudang contoh sudah dipakai transaksi asli (bon, alokasi, issue,
 * opname, disposal, movement non-penerimaan, penerimaan non-contoh) —
 * data asli tidak pernah ikut terhapus.
 */
class StockSampleData
{
    public const LOCATION_CODE = 'GUD-CONTOH';

    /**
     * @return list<array{code:string,name:string,category:string,unit:string,min_stock:float,price:float,receipt:int,expiry_days:?int}>
     */
    public static function itemDefinitions(): array
    {
        // receipt: 1 = penerimaan pertama, 2 = penerimaan kedua, 0 = tanpa stok.
        return [
            ['code' => 'CONTOH-ATK-001', 'name' => 'Kertas HVS A4 70 gsm', 'category' => 'ATK', 'unit' => 'rim', 'min_stock' => 10, 'price' => 55000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-002', 'name' => 'Kertas F4 70 gsm', 'category' => 'ATK', 'unit' => 'rim', 'min_stock' => 5, 'price' => 58000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-003', 'name' => 'Tinta Printer Hitam', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 2, 'price' => 95000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-004', 'name' => 'Tinta Printer Warna', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 3, 'price' => 92000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-005', 'name' => 'Pulpen (isi 12)', 'category' => 'ATK', 'unit' => 'box', 'min_stock' => 2, 'price' => 36000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-006', 'name' => 'Pensil 2B (isi 12)', 'category' => 'ATK', 'unit' => 'pack', 'min_stock' => 3, 'price' => 18000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-007', 'name' => 'Map Kertas', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 20, 'price' => 1500, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-008', 'name' => 'Stopmap', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 20, 'price' => 2000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-009', 'name' => 'Lem Kertas', 'category' => 'ATK', 'unit' => 'pcs', 'min_stock' => 5, 'price' => 8000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-010', 'name' => 'Amplop Coklat (isi 25)', 'category' => 'ATK', 'unit' => 'pack', 'min_stock' => 5, 'price' => 18000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-ATK-011', 'name' => 'Binder Clip Campur (isi 100)', 'category' => 'ATK', 'unit' => 'box', 'min_stock' => 5, 'price' => 15000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-KEB-001', 'name' => 'Sabun Cuci Tangan 250 ml', 'category' => 'Kebersihan', 'unit' => 'botol', 'min_stock' => 5, 'price' => 12000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-KEB-002', 'name' => 'Hand Sanitizer 500 ml', 'category' => 'Kebersihan', 'unit' => 'botol', 'min_stock' => 4, 'price' => 25000, 'receipt' => 2, 'expiry_days' => 18],
            ['code' => 'CONTOH-KEB-003', 'name' => 'Tisu Toilet (isi 2 roll)', 'category' => 'Kebersihan', 'unit' => 'roll', 'min_stock' => 12, 'price' => 6000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-KEB-004', 'name' => 'Tisu Muka (250 lembar)', 'category' => 'Kebersihan', 'unit' => 'box', 'min_stock' => 10, 'price' => 8000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-KEB-005', 'name' => 'Trash Bag Besar (isi 20)', 'category' => 'Kebersihan', 'unit' => 'roll', 'min_stock' => 5, 'price' => 15000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-KON-001', 'name' => 'Air Mineral 600 ml (isi 24)', 'category' => 'Konsumsi', 'unit' => 'dus', 'min_stock' => 5, 'price' => 55000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-KON-002', 'name' => 'Kopi Bubuk 200 g', 'category' => 'Konsumsi', 'unit' => 'pack', 'min_stock' => 3, 'price' => 28000, 'receipt' => 2, 'expiry_days' => null],
            ['code' => 'CONTOH-LAIN-001', 'name' => 'Baterai AA (isi 4)', 'category' => 'Lainnya', 'unit' => 'pack', 'min_stock' => 4, 'price' => 25000, 'receipt' => 1, 'expiry_days' => null],
            ['code' => 'CONTOH-LAIN-002', 'name' => 'Baterai AAA (isi 4)', 'category' => 'Lainnya', 'unit' => 'pack', 'min_stock' => 4, 'price' => 25000, 'receipt' => 0, 'expiry_days' => null],
        ];
    }

    /** Jumlah & status data contoh saat ini (untuk kartu dashboard). */
    public static function counts(): array
    {
        $db = Database::connect();
        $out = [
            'exists'      => false,
            'location_id' => null,
            'location'    => 0,
            'items'       => 0,
            'receipts'    => 0,
            'batches'     => 0,
        ];
        $loc = $db->table('stock_locations')->where('code', self::LOCATION_CODE)->get()->getRowArray();
        if ($loc) {
            $out['exists'] = true;
            $out['location'] = 1;
            $out['location_id'] = (int) $loc['id'];
        }
        $out['items'] = (int) $db->table('stock_items')->like('code', 'CONTOH-', 'after')->countAllResults();
        $out['receipts'] = (int) $db->table('stock_receipts')->like('number_text', 'CONTOH/', 'after')->countAllResults();
        if ($out['items'] > 0) {
            $ids = array_column(
                $db->table('stock_items')->select('id')->like('code', 'CONTOH-', 'after')->get()->getResultArray(),
                'id'
            );
            if ($ids !== []) {
                $out['batches'] = (int) $db->table('stock_batches')->whereIn('item_id', $ids)->countAllResults();
            }
        }
        return $out;
    }

    /**
     * Buat contoh data bila belum ada (idempoten per baris: gudang, barang,
     * dan penerimaan yang sudah ada dilewati).
     *
     * @param ?array{id:int,display_name?:string} $employee pegawai login (penerima)
     * @return array{created:bool,location_id:int,items:int,receipts:int,lines:int}
     */
    public static function create(?array $employee, ?int $userId, ?string $userName): array
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $year = date('Y');
        $before = self::counts();

        $db->transStart();
        try {
            // --- Gudang contoh ---
            $loc = $db->table('stock_locations')->where('code', self::LOCATION_CODE)->get()->getRowArray();
            if (! $loc) {
                $db->table('stock_locations')->insert([
                    'code'              => self::LOCATION_CODE,
                    'name'              => 'CONTOH — Gudang Utama',
                    'pic_employee_id'   => $employee['id'] ?? null,
                    'address'           => 'Gudang contoh (bisa dihapus dari dashboard Persediaan)',
                    'is_active'         => 1,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $locationId = (int) $db->insertID();
            } else {
                $locationId = (int) $loc['id'];
            }

            // --- 20 jenis barang contoh ---
            $itemIds = [];
            foreach (self::itemDefinitions() as $def) {
                $row = $db->table('stock_items')->where('code', $def['code'])->get()->getRowArray();
                if (! $row) {
                    $db->table('stock_items')->insert([
                        'code'                => $def['code'],
                        'name'                => $def['name'],
                        'category'            => $def['category'],
                        'unit'                => $def['unit'],
                        'default_location_id' => $locationId,
                        'min_stock'           => $def['min_stock'],
                        'is_active'           => 1,
                        'notes'               => '[CONTOH] Data contoh persediaan — hapus dari dashboard Persediaan bila tidak diperlukan.',
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);
                    $row = ['id' => (int) $db->insertID()];
                }
                $itemIds[$def['code']] = (int) $row['id'];
            }

            // --- 2 penerimaan contoh (posting via StockService) ---
            $receiptDefs = [
                [
                    'no'       => 1,
                    'days_ago' => 30,
                    'supplier' => 'CONTOH — CV Sumber Jaya',
                    'lines'    => [
                        ['code' => 'CONTOH-ATK-001', 'qty' => 50],
                        ['code' => 'CONTOH-ATK-002', 'qty' => 20],
                        ['code' => 'CONTOH-ATK-003', 'qty' => 6],
                        ['code' => 'CONTOH-ATK-005', 'qty' => 10],
                        ['code' => 'CONTOH-ATK-006', 'qty' => 15],
                        ['code' => 'CONTOH-ATK-007', 'qty' => 100],
                        ['code' => 'CONTOH-ATK-008', 'qty' => 100],
                        ['code' => 'CONTOH-KEB-001', 'qty' => 24],
                        ['code' => 'CONTOH-KEB-003', 'qty' => 48],
                        ['code' => 'CONTOH-KEB-004', 'qty' => 36],
                        ['code' => 'CONTOH-KON-001', 'qty' => 20],
                        ['code' => 'CONTOH-LAIN-001', 'qty' => 12],
                    ],
                ],
                [
                    'no'       => 2,
                    'days_ago' => 7,
                    'supplier' => 'CONTOH — PT Makmur Abadi',
                    'lines'    => [
                        ['code' => 'CONTOH-ATK-004', 'qty' => 1],   // menipis: 1 < minimum 3
                        ['code' => 'CONTOH-ATK-009', 'qty' => 12],
                        ['code' => 'CONTOH-ATK-010', 'qty' => 10],
                        ['code' => 'CONTOH-ATK-011', 'qty' => 10],
                        ['code' => 'CONTOH-KEB-002', 'qty' => 12],  // kedaluwarsa +18 hari
                        ['code' => 'CONTOH-KEB-005', 'qty' => 12],
                        ['code' => 'CONTOH-KON-002', 'qty' => 10],
                    ],
                ],
            ];
            $defs = [];
            foreach (self::itemDefinitions() as $d) {
                $defs[$d['code']] = $d;
            }

            $receiptsMade = 0;
            $linesMade = 0;
            $stock = new StockService();
            foreach ($receiptDefs as $rd) {
                $numberText = 'CONTOH/TRM/' . $year . '/' . str_pad((string) $rd['no'], 3, '0', STR_PAD_LEFT);
                $exists = $db->table('stock_receipts')->where('number_text', $numberText)->countAllResults();
                if ($exists > 0) {
                    continue;
                }
                $receiptDate = date('Y-m-d', strtotime('-' . (int) $rd['days_ago'] . ' days'));
                $db->table('stock_receipts')->insert([
                    'number_mode'             => 'manual',
                    'number_text'             => $numberText,
                    'receipt_date'            => $receiptDate,
                    'location_id'             => $locationId,
                    'supplier_name'           => $rd['supplier'],
                    'reference_text'          => '[CONTOH] Pengadaan contoh',
                    'received_by_employee_id' => $employee['id'] ?? null,
                    'received_by_name'        => $employee['display_name'] ?? $userName,
                    'notes'                   => '[CONTOH] Penerimaan contoh persediaan.',
                    'created_by_user_id'      => $userId,
                    'created_by_name'         => $userName,
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ]);
                $receiptId = (int) $db->insertID();

                $serviceLines = [];
                $seq = 0;
                foreach ($rd['lines'] as $ln) {
                    $seq++;
                    $d = $defs[$ln['code']];
                    $expiry = $d['expiry_days'] !== null
                        ? date('Y-m-d', strtotime('+' . (int) $d['expiry_days'] . ' days'))
                        : null;
                    $serviceLines[] = [
                        'item_id'     => $itemIds[$ln['code']],
                        'batch_code'  => 'CONTOH-B' . $seq,
                        'expiry_date' => $expiry,
                        'qty'         => $ln['qty'],
                        'unit_price'  => $d['price'],
                        'notes'       => '[CONTOH]',
                    ];
                    $db->table('stock_receipt_lines')->insert([
                        'receipt_id'         => $receiptId,
                        'item_id'            => $itemIds[$ln['code']],
                        'sequence_no'        => $seq,
                        'item_name_snapshot' => $d['name'],
                        'item_code_snapshot' => $d['code'],
                        'unit_snapshot'      => $d['unit'],
                        'batch_code'         => 'CONTOH-B' . $seq,
                        'expiry_date'        => $expiry,
                        'qty_received'       => $ln['qty'],
                        'unit_price'         => $d['price'],
                        'notes'              => '[CONTOH]',
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ]);
                }
                $batchIds = $stock->postReceipt($receiptId, $receiptDate, $locationId, $serviceLines, $userName);
                $rows = $db->table('stock_receipt_lines')->where('receipt_id', $receiptId)->orderBy('sequence_no', 'ASC')->get()->getResultArray();
                foreach ($rows as $i => $row) {
                    if (isset($batchIds[$i])) {
                        $db->table('stock_receipt_lines')->where('id', (int) $row['id'])->update([
                            'batch_id'   => $batchIds[$i],
                            'updated_at' => $now,
                        ]);
                    }
                }
                $receiptsMade++;
                $linesMade += count($serviceLines);
            }

            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi pembuatan contoh persediaan gagal.');
            }
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $after = self::counts();
        $created = ($before['items'] === 0 && $after['items'] > 0) || $receiptsMade > 0;

        return [
            'created'     => $created,
            'location_id' => $locationId,
            'items'       => $after['items'],
            'receipts'    => $after['receipts'],
            'lines'       => $after['batches'],
        ];
    }

    /**
     * Alasan penghapusan contoh ditolak (kosong = aman dihapus):
     * item/batch/gudang contoh sudah dipakai transaksi non-contoh.
     *
     * @return list<string>
     */
    public static function blockingReasons(): array
    {
        $db = Database::connect();
        $c = self::counts();
        if (! $c['exists'] && $c['items'] === 0) {
            return [];
        }
        $reasons = [];

        $itemIds = array_column(
            $db->table('stock_items')->select('id')->like('code', 'CONTOH-', 'after')->get()->getResultArray(),
            'id'
        );
        $batchIds = $itemIds !== [] ? array_column(
            $db->table('stock_batches')->select('id')->whereIn('item_id', $itemIds)->get()->getResultArray(),
            'id'
        ) : [];
        $receiptIds = array_column(
            $db->table('stock_receipts')->select('id')->like('number_text', 'CONTOH/', 'after')->get()->getResultArray(),
            'id'
        );

        $countIn = static function (string $table, string $col, array $ids) use ($db): int {
            if ($ids === []) {
                return 0;
            }
            return (int) $db->table($table)->whereIn($col, $ids)->countAllResults();
        };

        if ($countIn('stock_request_lines', 'item_id', $itemIds) > 0) {
            $reasons[] = 'sudah ada bon permintaan yang memakai barang contoh';
        }
        if ($itemIds !== []) {
            $otherReceipts = (int) $db->query(
                'SELECT COUNT(*) AS c FROM stock_receipt_lines WHERE item_id IN (' . implode(',', array_map('intval', $itemIds)) . ')'
                . ($receiptIds !== [] ? ' AND receipt_id NOT IN (' . implode(',', array_map('intval', $receiptIds)) . ')' : '')
            )->getRowArray()['c'];
            if ($otherReceipts > 0) {
                $reasons[] = 'sudah ada penerimaan asli yang memakai barang contoh';
            }
        }
        if ($countIn('stock_allocations', 'batch_id', $batchIds) > 0) {
            $reasons[] = 'batch contoh sudah tereservasi untuk bon';
        }
        if ($countIn('stock_issue_lines', 'batch_id', $batchIds) > 0) {
            $reasons[] = 'batch contoh sudah dikeluarkan lewat tanda terima';
        }
        if ($countIn('stock_opname_lines', 'batch_id', $batchIds) > 0) {
            $reasons[] = 'batch contoh sudah masuk stock opname';
        }
        if ($countIn('stock_disposals', 'batch_id', $batchIds) > 0) {
            $reasons[] = 'batch contoh sudah pernah dihapus (disposal)';
        }
        if ($batchIds !== []) {
            $moves = (int) $db->query(
                'SELECT COUNT(*) AS c FROM stock_movements WHERE batch_id IN (' . implode(',', array_map('intval', $batchIds)) . ') AND movement_type <> ?',
                ['receipt']
            )->getRowArray()['c'];
            if ($moves > 0) {
                $reasons[] = 'kartu stok contoh sudah punya mutasi selain penerimaan';
            }
        }
        if ($c['location_id']) {
            $locId = (int) $c['location_id'];
            if ((int) $db->table('stock_opnames')->where('location_id', $locId)->countAllResults() > 0) {
                $reasons[] = 'gudang contoh sudah dipakai stock opname';
            }
            if ((int) $db->table('stock_receipts')->where('location_id', $locId)->like('number_text', 'CONTOH/', 'before')->countAllResults() > 0) {
                $reasons[] = 'gudang contoh sudah dipakai penerimaan asli';
            }
        }
        return $reasons;
    }

    /**
     * Hapus SELURUH data contoh dalam satu transaksi.
     *
     * @return array{locations:int,items:int,receipts:int,batches:int,movements:int}
     * @throws RuntimeException bila masih dipakai transaksi asli
     */
    public static function remove(): array
    {
        $reasons = self::blockingReasons();
        if ($reasons !== []) {
            throw new RuntimeException('Contoh tidak dapat dihapus: ' . implode('; ', $reasons) . '. Hapus/merapikan transaksi tersebut dulu, atau nonaktifkan gudang dan barang contoh secara manual.');
        }

        $db = Database::connect();
        $c = self::counts();
        $result = ['locations' => 0, 'items' => 0, 'receipts' => 0, 'batches' => 0, 'movements' => 0];
        if (! $c['exists'] && $c['items'] === 0 && $c['receipts'] === 0) {
            return $result;
        }

        $itemIds = array_column(
            $db->table('stock_items')->select('id')->like('code', 'CONTOH-', 'after')->get()->getResultArray(),
            'id'
        );
        $batchIds = $itemIds !== [] ? array_column(
            $db->table('stock_batches')->select('id')->whereIn('item_id', $itemIds)->get()->getResultArray(),
            'id'
        ) : [];
        $receiptIds = array_column(
            $db->table('stock_receipts')->select('id')->like('number_text', 'CONTOH/', 'after')->get()->getResultArray(),
            'id'
        );

        $db->transStart();
        try {
            if ($batchIds !== []) {
                $ids = implode(',', array_map('intval', $batchIds));
                $result['movements'] = (int) $db->query('SELECT COUNT(*) AS c FROM stock_movements WHERE batch_id IN (' . $ids . ')')->getRowArray()['c'];
                $db->query('DELETE FROM stock_movements WHERE batch_id IN (' . $ids . ')');
            }
            if ($receiptIds !== []) {
                $ids = implode(',', array_map('intval', $receiptIds));
                $db->query('DELETE FROM stock_receipt_lines WHERE receipt_id IN (' . $ids . ')');
                $db->query('DELETE FROM stock_receipts WHERE id IN (' . $ids . ')');
                $result['receipts'] = count($receiptIds);
            }
            if ($batchIds !== []) {
                $ids = implode(',', array_map('intval', $batchIds));
                $db->query('DELETE FROM stock_batches WHERE id IN (' . $ids . ')');
                $result['batches'] = count($batchIds);
            }
            if ($itemIds !== []) {
                $ids = implode(',', array_map('intval', $itemIds));
                $db->query('DELETE FROM stock_items WHERE id IN (' . $ids . ')');
                $result['items'] = count($itemIds);
            }
            if ($c['location_id']) {
                $db->table('stock_locations')->where('id', (int) $c['location_id'])->delete();
                $result['locations'] = 1;
            }
            $db->transComplete();
            if ($db->transStatus() === false) {
                throw new RuntimeException('Transaksi penghapusan contoh persediaan gagal.');
            }
        } catch (Throwable $e) {
            $db->transRollback();
            throw $e;
        }
        return $result;
    }
}
