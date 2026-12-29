<?php

namespace App\Libraries;

use Config\Database;
use RuntimeException;

/**
 * Mesin posting persediaan — satu-satunya jalur mutasi stok.
 *
 * Seluruh posting berjalan dalam transaksi database dengan penguncian
 * baris batch (SELECT ... FOR UPDATE) agar stok tidak pernah negatif
 * dan tidak terpakai dua kali oleh dua permintaan bersamaan.
 *
 * Urutan alokasi batch: FEFO (tanggal kedaluwarsa terdekat, batch tanpa
 * kedaluwarsa sesudahnya), lalu FIFO (tanggal terima terlama, id terkecil).
 * Batch yang sudah kedaluwarsa terlewat dari alokasi.
 *
 * Setiap mutasi menulis baris stock_movements (append-only, tidak pernah
 * diedit/dihapus) dengan harga dan saldo snapshot.
 */
class StockService
{
    /** Format qty desimal untuk DB/print (tanpa nol di belakang berlebih). */
    public static function qty(float|string|null $value): string
    {
        $v = (float) ($value ?? 0);
        if (abs($v - round($v)) < 0.0005) {
            return (string) (int) round($v);
        }
        $s = rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
        return $s === '' ? '0' : $s;
    }

    public static function money(float|string|null $value): string
    {
        return number_format((float) ($value ?? 0), 0, ',', '.');
    }

    /**
     * Posting penerimaan: buat batch per baris + movement 'receipt'.
     *
     * @param list<array{item_id:int,batch_code:?string,expiry_date:?string,qty:float|string,unit_price:float|string,notes:?string}> $lines
     * @return list<int> batch ids dibuat
     */
    public function postReceipt(int $receiptId, string $receiptDate, int $locationId, array $lines, ?string $createdByName): array
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $batchIds = [];

        $db->transStart();
        try {
            foreach ($lines as $line) {
                $item = $db->table('stock_items')->where('id', (int) $line['item_id'])->get()->getRowArray();
                if (! $item) {
                    throw new RuntimeException('Item penerimaan tidak ditemukan.');
                }
                $qty = (float) $line['qty'];
                if ($qty <= 0) {
                    throw new RuntimeException('Qty penerimaan harus lebih dari 0.');
                }
                $price = (float) ($line['unit_price'] ?? 0);

                $db->table('stock_batches')->insert([
                    'item_id'       => (int) $line['item_id'],
                    'location_id'   => $locationId,
                    'receipt_id'    => $receiptId,
                    'batch_code'    => $line['batch_code'] ?? null,
                    'received_date' => $receiptDate,
                    'expiry_date'   => $line['expiry_date'] ?? null,
                    'supplier_name' => null,
                    'unit_price'    => $price,
                    'qty_received'  => $qty,
                    'qty_on_hand'   => $qty,
                    'qty_reserved'  => 0,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $batchId = (int) $db->insertID();
                $batchIds[] = $batchId;

                $db->table('stock_movements')->insert([
                    'batch_id'            => $batchId,
                    'item_id'             => (int) $line['item_id'],
                    'location_id'         => $locationId,
                    'movement_type'       => 'receipt',
                    'movement_date'       => $receiptDate,
                    'qty_delta'           => $qty,
                    'unit_price_snapshot' => $price,
                    'balance_after'       => $qty,
                    'reference_type'      => 'receipt',
                    'reference_id'        => $receiptId,
                    'notes'               => 'Penerimaan barang',
                    'created_by_name'     => $createdByName,
                    'created_at'          => $now,
                ]);
            }
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return $batchIds;
    }

    /**
     * Reservasi batch untuk satu baris permintaan (qty yang disetujui
     * dikurangi yang sudah teralokasi aktif). FEFO lalu FIFO.
     *
     * @return array{reserved:float,shortage:float,allocations:list<array{id:int,batch_id:int,qty:float}>}
     */
    public function reserveForLine(int $requestLineId, string $today): array
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        try {
            $line = $db->query('SELECT * FROM stock_request_lines WHERE id = ? FOR UPDATE', [$requestLineId])->getRowArray();
            if (! $line) {
                throw new RuntimeException('Baris permintaan tidak ditemukan.');
            }
            $request = $db->query('SELECT * FROM stock_requests WHERE id = ? FOR UPDATE', [(int) $line['request_id']])->getRowArray();
            if (! $request) {
                throw new RuntimeException('Permintaan tidak ditemukan.');
            }

            $approved = (float) $line['qty_approved'];
            $already = (float) $db->query(
                'SELECT COALESCE(SUM(qty_reserved),0) AS s FROM stock_allocations WHERE request_line_id = ? AND status IN (?, ?)',
                [$requestLineId, 'reserved', 'partially_issued']
            )->getRowArray()['s'];
            // Qty yang masih perlu direservasi = approved - allocated - issued
            $issued = (float) $line['qty_issued'];
            $need = $approved - $already - $issued;
            if ($need <= 0) {
                $db->transComplete();
                return ['reserved' => 0.0, 'shortage' => 0.0, 'allocations' => []];
            }

            $itemId = (int) $line['item_id'];
            $locationId = $request['location_id'] !== null ? (int) $request['location_id'] : null;

            $builder = $db->table('stock_batches')
                ->select('id, qty_on_hand, qty_reserved, expiry_date, received_date')
                ->where('item_id', $itemId)
                ->where('qty_on_hand > qty_reserved', null, false);
            if ($locationId !== null) {
                $builder->where('location_id', $locationId);
            }
            // FEFO: kedaluwarsa terdekat dulu; tanpa kedaluwarsa terakhir. Lalu FIFO.
            $builder->orderBy('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END', '', false)
                ->orderBy('expiry_date', 'ASC')
                ->orderBy('received_date', 'ASC')
                ->orderBy('id', 'ASC');

            $candidates = $builder->get()->getResultArray();
            $remaining = $need;
            $allocations = [];

            foreach ($candidates as $batch) {
                if ($remaining <= 0) {
                    break;
                }
                // Lewati batch kedaluwarsa.
                if (! empty($batch['expiry_date']) && $batch['expiry_date'] < $today) {
                    continue;
                }
                $locked = $db->query(
                    'SELECT id, qty_on_hand, qty_reserved FROM stock_batches WHERE id = ? FOR UPDATE',
                    [(int) $batch['id']]
                )->getRowArray();
                if (! $locked) {
                    continue;
                }
                $available = (float) $locked['qty_on_hand'] - (float) $locked['qty_reserved'];
                if ($available <= 0) {
                    continue;
                }
                $take = min($remaining, $available);
                $db->table('stock_allocations')->insert([
                    'request_line_id' => $requestLineId,
                    'batch_id'        => (int) $locked['id'],
                    'qty_reserved'    => $take,
                    'qty_issued'      => 0,
                    'status'          => 'reserved',
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
                $allocId = (int) $db->insertID();
                $db->table('stock_batches')->where('id', (int) $locked['id'])->update([
                    'qty_reserved' => (float) $locked['qty_reserved'] + $take,
                    'updated_at'   => $now,
                ]);
                $allocations[] = ['id' => $allocId, 'batch_id' => (int) $locked['id'], 'qty' => $take];
                $remaining -= $take;
            }

            $reservedNow = $need - $remaining;
            if ($allocations !== []) {
                $db->table('stock_request_lines')->where('id', $requestLineId)->update([
                    'status'     => (float) $line['qty_issued'] > 0 ? 'partially_issued' : 'reserved',
                    'updated_at' => $now,
                ]);
            }

            $db->transComplete();

            return ['reserved' => $reservedNow, 'shortage' => $remaining, 'allocations' => $allocations];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /** Lepaskan seluruh reservasi aktif milik satu permintaan (pembatalan). */
    public function releaseRequest(int $requestId, ?string $byName): void
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        try {
            $rows = $db->query(
                'SELECT a.id, a.batch_id, a.qty_reserved FROM stock_allocations a
                 JOIN stock_request_lines l ON l.id = a.request_line_id
                 WHERE l.request_id = ? AND a.status IN (?, ?) FOR UPDATE',
                [$requestId, 'reserved', 'partially_issued']
            )->getResultArray();

            foreach ($rows as $row) {
                $locked = $db->query('SELECT qty_reserved FROM stock_batches WHERE id = ? FOR UPDATE', [(int) $row['batch_id']])->getRowArray();
                if ($locked) {
                    $newReserved = max(0.0, (float) $locked['qty_reserved'] - (float) $row['qty_reserved']);
                    $db->table('stock_batches')->where('id', (int) $row['batch_id'])->update([
                        'qty_reserved' => $newReserved,
                        'updated_at'   => $now,
                    ]);
                }
                $db->table('stock_allocations')->where('id', (int) $row['id'])->update([
                    'qty_reserved' => 0,
                    'status'       => 'released',
                    'updated_at'   => $now,
                ]);
            }
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Posting pengeluaran (bon tanda terima) untuk alokasi terpilih.
     *
     * @param list<array{allocation_id:int,qty:float|string}> $issues qty per alokasi
     * @return int issue id
     */
    public function postIssue(array $issueHeader, array $issues, ?string $createdByName): int
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        try {
            $requestId = (int) $issueHeader['request_id'];
            $request = $db->query('SELECT * FROM stock_requests WHERE id = ? FOR UPDATE', [$requestId])->getRowArray();
            if (! $request) {
                throw new RuntimeException('Permintaan tidak ditemukan.');
            }

            $db->table('stock_issues')->insert(array_merge($issueHeader, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $issueId = (int) $db->insertID();
            $seq = 0;
            $touchedLines = [];

            foreach ($issues as $issue) {
                $allocId = (int) $issue['allocation_id'];
                $qty = (float) $issue['qty'];
                if ($qty <= 0) {
                    continue;
                }
                $alloc = $db->query('SELECT * FROM stock_allocations WHERE id = ? FOR UPDATE', [$allocId])->getRowArray();
                if (! $alloc || ! in_array($alloc['status'], ['reserved', 'partially_issued'], true)) {
                    throw new RuntimeException('Alokasi tidak aktif untuk pengeluaran.');
                }
                if ($qty > (float) $alloc['qty_reserved'] + 0.0005) {
                    throw new RuntimeException('Qty pengeluaran melebihi qty tereservasi.');
                }
                $batch = $db->query('SELECT * FROM stock_batches WHERE id = ? FOR UPDATE', [(int) $alloc['batch_id']])->getRowArray();
                if (! $batch) {
                    throw new RuntimeException('Batch tidak ditemukan.');
                }
                $line = $db->query('SELECT * FROM stock_request_lines WHERE id = ? FOR UPDATE', [(int) $alloc['request_line_id']])->getRowArray();
                if (! $line) {
                    throw new RuntimeException('Baris permintaan tidak ditemukan.');
                }

                $newOnHand = (float) $batch['qty_on_hand'] - $qty;
                if ($newOnHand < -0.0005) {
                    throw new RuntimeException('Qty pengeluaran melebihi stok batch.');
                }
                $newReserved = max(0.0, (float) $batch['qty_reserved'] - $qty);
                $newAllocReserved = max(0.0, (float) $alloc['qty_reserved'] - $qty);
                $newAllocIssued = (float) $alloc['qty_issued'] + $qty;

                $db->table('stock_batches')->where('id', (int) $batch['id'])->update([
                    'qty_on_hand'  => $newOnHand,
                    'qty_reserved' => $newReserved,
                    'updated_at'   => $now,
                ]);
                $db->table('stock_allocations')->where('id', $allocId)->update([
                    'qty_reserved' => $newAllocReserved,
                    'qty_issued'   => $newAllocIssued,
                    'status'       => $newAllocReserved <= 0.0005 ? 'fulfilled' : 'partially_issued',
                    'updated_at'   => $now,
                ]);

                $seq++;
                $db->table('stock_issue_lines')->insert([
                    'issue_id'             => $issueId,
                    'allocation_id'        => $allocId,
                    'item_id'              => (int) $line['item_id'],
                    'batch_id'             => (int) $batch['id'],
                    'sequence_no'          => $seq,
                    'item_name_snapshot'   => $line['item_name_snapshot'],
                    'item_code_snapshot'   => $line['item_code_snapshot'],
                    'unit_snapshot'        => $line['unit_snapshot'],
                    'batch_code_snapshot'  => $batch['batch_code'] ?? null,
                    'qty_issued'           => $qty,
                    'unit_price_snapshot'  => (float) $batch['unit_price'],
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);

                $db->table('stock_movements')->insert([
                    'batch_id'            => (int) $batch['id'],
                    'item_id'             => (int) $line['item_id'],
                    'location_id'         => (int) $batch['location_id'],
                    'movement_type'       => 'issue',
                    'movement_date'       => (string) ($issueHeader['issue_date'] ?? date('Y-m-d')),
                    'qty_delta'           => -$qty,
                    'unit_price_snapshot' => (float) $batch['unit_price'],
                    'balance_after'       => $newOnHand,
                    'reference_type'      => 'issue',
                    'reference_id'        => $issueId,
                    'notes'               => 'Pengeluaran bon ' . (string) ($request['number_text'] ?? ''),
                    'created_by_name'     => $createdByName,
                    'created_at'          => $now,
                ]);

                $newLineIssued = (float) $line['qty_issued'] + $qty;
                $approved = (float) $line['qty_approved'];
                $db->table('stock_request_lines')->where('id', (int) $line['id'])->update([
                    'qty_issued' => $newLineIssued,
                    'status'     => $newLineIssued >= $approved - 0.0005 ? 'fulfilled' : 'partially_issued',
                    'updated_at' => $now,
                ]);
                $touchedLines[(int) $line['id']] = true;
            }

            if ($seq === 0) {
                throw new RuntimeException('Tidak ada barang yang dikeluarkan.');
            }

            $this->refreshRequestStatus($db, $requestId, $now);
            $db->transComplete();

            return $issueId;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /** Hitung ulang status header permintaan dari barisnya. */
    public function refreshRequestStatus($db, int $requestId, ?string $now = null): void
    {
        $now ??= date('Y-m-d H:i:s');
        $req = $db->table('stock_requests')->where('id', $requestId)->get()->getRowArray();
        if (! $req || in_array($req['status'], ['draft', 'cancelled', 'rejected'], true)) {
            return;
        }
        $lines = $db->table('stock_request_lines')->where('request_id', $requestId)->get()->getResultArray();
        if ($lines === []) {
            return;
        }
        $allFulfilled = true;
        $anyIssued = false;
        $anyActive = false;
        foreach ($lines as $l) {
            if ($l['status'] === 'rejected' || $l['status'] === 'cancelled') {
                continue;
            }
            $anyActive = true;
            if ((float) $l['qty_issued'] > 0) {
                $anyIssued = true;
            }
            if ($l['status'] !== 'fulfilled') {
                $allFulfilled = false;
            }
        }
        if (! $anyActive) {
            return;
        }
        $status = $allFulfilled ? 'fulfilled' : ($anyIssued ? 'partially_issued' : 'reserved');
        $db->table('stock_requests')->where('id', $requestId)->update([
            'status'     => $status,
            'updated_at' => $now,
        ]);
    }

    /** Posting disposal: kurangi on_hand (dan reserved bila perlu) + movement. */
    public function postDisposal(array $data, string $createdByName): int
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        try {
            $batch = $db->query('SELECT * FROM stock_batches WHERE id = ? FOR UPDATE', [(int) $data['batch_id']])->getRowArray();
            if (! $batch) {
                throw new RuntimeException('Batch tidak ditemukan.');
            }
            $qty = (float) $data['qty_disposed'];
            $available = (float) $batch['qty_on_hand'] - (float) $batch['qty_reserved'];
            if ($qty <= 0 || $qty > $available + 0.0005) {
                throw new RuntimeException('Qty penghapusan harus > 0 dan tidak melebihi stok tersedia (di luar reservasi).');
            }
            $newOnHand = (float) $batch['qty_on_hand'] - $qty;
            $db->table('stock_batches')->where('id', (int) $batch['id'])->update([
                'qty_on_hand' => $newOnHand,
                'updated_at'  => $now,
            ]);
            $db->table('stock_disposals')->insert(array_merge($data, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $disposalId = (int) $db->insertID();
            $db->table('stock_movements')->insert([
                'batch_id'            => (int) $batch['id'],
                'item_id'             => (int) $batch['item_id'],
                'location_id'         => (int) $batch['location_id'],
                'movement_type'       => 'disposal',
                'movement_date'       => (string) $data['disposal_date'],
                'qty_delta'           => -$qty,
                'unit_price_snapshot' => (float) $batch['unit_price'],
                'balance_after'       => $newOnHand,
                'reference_type'      => 'disposal',
                'reference_id'        => $disposalId,
                'notes'               => 'Penghapusan: ' . (string) ($data['reason'] ?? ''),
                'created_by_name'     => $createdByName,
                'created_at'          => $now,
            ]);
            $db->transComplete();
            return $disposalId;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Posting stock opname: perbarui qty_on_hand batch sesuai hitungan
     * fisik (tidak boleh di bawah qty_reserved) + movement 'adjustment'.
     */
    public function postOpname(int $opnameId, string $opnameDate, ?string $createdByName): void
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        try {
            $opname = $db->query('SELECT * FROM stock_opnames WHERE id = ? FOR UPDATE', [$opnameId])->getRowArray();
            if (! $opname) {
                throw new RuntimeException('Opname tidak ditemukan.');
            }
            if ($opname['status'] === 'posted') {
                throw new RuntimeException('Opname sudah diposting.');
            }
            $lines = $db->table('stock_opname_lines')->where('opname_id', $opnameId)->get()->getResultArray();
            foreach ($lines as $line) {
                $batch = $db->query('SELECT * FROM stock_batches WHERE id = ? FOR UPDATE', [(int) $line['batch_id']])->getRowArray();
                if (! $batch) {
                    continue;
                }
                $counted = (float) $line['qty_counted'];
                if ($counted < (float) $batch['qty_reserved'] - 0.0005) {
                    throw new RuntimeException('Hasil opname tidak boleh lebih kecil dari qty tereservasi pada sebuah batch.');
                }
                $diff = $counted - (float) $batch['qty_on_hand'];
                $db->table('stock_batches')->where('id', (int) $batch['id'])->update([
                    'qty_on_hand' => $counted,
                    'updated_at'  => $now,
                ]);
                if (abs($diff) > 0.0005) {
                    $db->table('stock_movements')->insert([
                        'batch_id'            => (int) $batch['id'],
                        'item_id'             => (int) $batch['item_id'],
                        'location_id'         => (int) $batch['location_id'],
                        'movement_type'       => 'adjustment',
                        'movement_date'       => $opnameDate,
                        'qty_delta'           => $diff,
                        'unit_price_snapshot' => (float) $batch['unit_price'],
                        'balance_after'       => $counted,
                        'reference_type'      => 'opname',
                        'reference_id'        => $opnameId,
                        'notes'               => 'Penyesuaian stock opname',
                        'created_by_name'     => $createdByName,
                        'created_at'          => $now,
                    ]);
                }
                $db->table('stock_opname_lines')->where('id', (int) $line['id'])->update([
                    'qty_system_snapshot' => (float) $batch['qty_on_hand'],
                    'qty_diff'            => $diff,
                    'updated_at'          => $now,
                ]);
            }
            $db->table('stock_opnames')->where('id', $opnameId)->update([
                'status'       => 'posted',
                'posted_at'    => $now,
                'posted_by_name' => $createdByName,
                'updated_at'   => $now,
            ]);
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    // ------------------------------------------------------------------ usulan pembelian

    /**
     * Catat kekurangan satu baris bon ke daftar usulan pembelian.
     * Satu baris bon hanya punya satu baris usulan bersumber 'shortage'
     * (di-upsert). Kekurangan 0 menutup usulan yang masih terbuka.
     */
    public function recordShortage(int $requestId, int $requestLineId, float $shortage): void
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $line = $db->table('stock_request_lines')->where('id', $requestLineId)->get()->getRowArray();
        if (! $line || (int) ($line['item_id'] ?? 0) <= 0) {
            // Barang usulan belum dipetakan ke master → belum bisa dibelanjakan.
            return;
        }
        $req = $db->table('stock_requests')->where('id', $requestId)->get()->getRowArray();
        $existing = $db->table('stock_purchase_needs')
            ->where('request_line_id', $requestLineId)->where('source', 'shortage')
            ->get()->getRowArray();

        if ($shortage <= 0.0005) {
            if ($existing && in_array((string) $existing['status'], ['open', 'in_purchase'], true)) {
                $db->table('stock_purchase_needs')->where('id', (int) $existing['id'])->update([
                    'qty_needed' => 0,
                    'status'     => 'closed',
                    'notes'      => 'Tertutup otomatis: stok mencukupi saat bon disiapkan ulang.',
                    'updated_at' => $now,
                ]);
            }
            return;
        }

        $data = [
            'item_id'      => (int) $line['item_id'],
            'item_code'    => (string) ($line['item_code_snapshot'] ?? ''),
            'item_name'    => (string) $line['item_name_snapshot'],
            'unit'         => (string) ($line['unit_snapshot'] ?? 'pcs'),
            'location_id'  => $req['location_id'] ?? null,
            'request_id'   => $requestId,
            'request_line_id' => $requestLineId,
            'qty_needed'   => $shortage,
            'needed_date'  => $req['needed_date'] ?? null,
            'updated_at'   => $now,
        ];

        if ($existing) {
            // Kekurangan muncul lagi setelah usulan ditutup/diterima → buka kembali.
            if (in_array((string) $existing['status'], ['received', 'closed', 'cancelled'], true)) {
                $data['status']       = 'open';
                $data['qty_received'] = 0;
            }
            $db->table('stock_purchase_needs')->where('id', (int) $existing['id'])->update($data);
            return;
        }

        $data += [
            'source'            => 'shortage',
            'status'            => 'open',
            'qty_received'      => 0,
            'requested_by_name' => $req['requester_name'] ?? null,
            'created_at'        => $now,
        ];
        $db->table('stock_purchase_needs')->insert($data);
    }

    /**
     * Terapkan hasil penerimaan ke daftar usulan pembelian: usulan item
     * yang sama dipenuhi berurutan (tanggal butuh lalu id), lalu bon yang
     * kekurangannya tercatat direservasi otomatis.
     *
     * @param list<array{id:int,item_id:int,qty:float}> $receiptLines
     * @return array<int,float> request_id => qty yang berhasil direservasi otomatis
     */
    public function applyReceiptToNeeds(int $receiptId, array $receiptLines): array
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $affectedRequests = [];
        foreach ($receiptLines as $rl) {
            $itemId = (int) ($rl['item_id'] ?? 0);
            $qty    = (float) ($rl['qty'] ?? 0);
            if ($itemId <= 0 || $qty <= 0) {
                continue;
            }
            $needs = $db->table('stock_purchase_needs')
                ->where('item_id', $itemId)
                ->whereIn('status', ['open', 'in_purchase'])
                ->orderBy('needed_date IS NULL', 'ASC', false)
                ->orderBy('needed_date', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()->getResultArray();

            $remain = $qty;
            foreach ($needs as $need) {
                if ($remain <= 0.0005) {
                    break;
                }
                $needQty = (float) $need['qty_needed'] - (float) $need['qty_received'];
                if ($needQty <= 0.0005) {
                    continue;
                }
                $take = min($remain, $needQty);
                $newReceived = (float) $need['qty_received'] + $take;
                $fully = $newReceived + 0.0005 >= (float) $need['qty_needed'];

                $db->table('stock_purchase_needs')->where('id', (int) $need['id'])->update([
                    'qty_received'    => $newReceived,
                    'receipt_line_id' => (int) ($rl['id'] ?? 0) ?: null,
                    'status'          => $fully ? 'received' : (string) $need['status'],
                    'updated_at'      => $now,
                ]);
                $remain -= $take;
                if (! empty($need['request_id'])) {
                    $affectedRequests[(int) $need['request_id']] = true;
                }
            }
        }

        $reserved = [];
        if ($affectedRequests === []) {
            return $reserved;
        }

        // Reservasi otomatis bon yang tadi kekurangan stok.
        $today = date('Y-m-d');
        foreach (array_keys($affectedRequests) as $reqId) {
            $req = $db->table('stock_requests')->where('id', $reqId)->get()->getRowArray();
            if (! $req || ! in_array((string) $req['status'], ['submitted', 'reserved', 'partially_issued'], true)) {
                continue;
            }
            $lines = $db->table('stock_request_lines')
                ->where('request_id', $reqId)
                ->where('qty_approved >', 0)
                ->whereNotIn('status', ['rejected', 'cancelled', 'fulfilled'])
                ->get()->getResultArray();
            $totalReserved = 0.0;
            foreach ($lines as $line) {
                if ((int) ($line['item_id'] ?? 0) <= 0) {
                    continue;
                }
                $res = $this->reserveForLine((int) $line['id'], $today);
                $totalReserved += $res['reserved'];
            }
            if ($totalReserved <= 0) {
                continue;
            }
            $this->refreshRequestStatus($db, $reqId);
            $fresh = $db->table('stock_requests')->where('id', $reqId)->get()->getRowArray();
            if ($fresh && (string) $fresh['status'] === 'submitted') {
                $db->table('stock_requests')->where('id', $reqId)->update([
                    'status'     => 'reserved',
                    'updated_at' => $now,
                ]);
            }
            $reserved[$reqId] = $totalReserved;
        }

        return $reserved;
    }
}
