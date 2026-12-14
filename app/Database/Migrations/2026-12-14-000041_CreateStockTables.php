<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Persediaan (tanpa approval berjenjang) — gudang, item, batch
 * penerimaan, permintaan pegawai (bon), reservasi, pengeluaran/tanda
 * terima, kartu stok (movement), stock opname, dan disposal.
 *
 * Persediaan berbeda dari BMN aset tetap (bmn_assets yang individual
 * berseri): di sini barang habis pakai berbasis jumlah per batch.
 * - stock_locations: gudang/lokasi simpan + PIC.
 * - stock_items: jenis barang (kode unik, satuan, stok minimum).
 * - stock_batches: batch penerimaan per item+lokasi (qty masuk/tersisa/
 *   reserved, harga satuan, kedaluwarsa, pemasok). Alokasi pengeluaran
 *   memakai FEFO (kedaluwarsa terdekat) lalu FIFO (batch terlama).
 * - stock_receipts/lines: penerimaan dari pengadaan; memposting batch
 *   + movement 'receipt'. Nomor manual/otomatis terkunci.
 * - stock_requests/lines: permintaan pegawai (bon permintaan). Status:
 *   draft → submitted → reserved/partially_issued → fulfilled;
 *   rejected/cancelled. Nomor bon manual/otomatis terkunci saat ajukan.
 *   Pemohon/PIC penerima disimpan sebagai snapshot.
 * - stock_allocations: reservasi batch per baris permintaan; dikeluarkan
 *   sebagian/penuh lewat stock_issues (bon tanda terima). Nomor bukti
 *   manual/otomatis independen dari nomor bon.
 * - stock_movements: buku persediaan append-only (receipt/issue/return/
 *   adjustment/disposal/reversal) dengan harga snapshot. Tidak diedit.
 * - stock_opnames/lines: stock opname per lokasi; posting membuat
 *   movement 'adjustment' untuk selisih.
 * - stock_disposals: penghapusan barang rusak/kedaluwarsa/usang.
 */
class CreateStockTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('stock_locations')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 50, 'unique' => true, 'comment' => 'Kode gudang unik, mis. GUD-UTAMA'],
                'name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'work_unit_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'pic_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'address' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addForeignKey('work_unit_id', 'work_units', 'id', 'CASCADE', 'SET NULL', 'fk_stock_loc_unit');
            $this->forge->addForeignKey('pic_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_loc_pic');
            $this->forge->createTable('stock_locations');
        }

        if (! $this->db->tableExists('stock_items')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'code' => ['type' => 'VARCHAR', 'constraint' => 50, 'unique' => true, 'comment' => 'Kode barang unik, mis. ATK-001'],
                'name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'category' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'comment' => 'Kategori bebas, mis. ATK/Kebersihan'],
                'unit' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pcs', 'comment' => 'Satuan: pcs/box/rim/liter/kg'],
                'default_location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'min_stock' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0', 'comment' => 'Stok minimum untuk peringatan menipis'],
                'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['is_active', 'name'], false, false, 'idx_stock_items_active_name');
            $this->forge->addForeignKey('default_location_id', 'stock_locations', 'id', 'CASCADE', 'SET NULL', 'fk_stock_items_loc');
            $this->forge->createTable('stock_items');
        }

        if (! $this->db->tableExists('stock_batches')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'receipt_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'batch_code' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'comment' => 'Kode batch dari pemasok (opsional)'],
                'received_date' => ['type' => 'DATE'],
                'expiry_date' => ['type' => 'DATE', 'null' => true],
                'supplier_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'unit_price' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0'],
                'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_on_hand' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_reserved' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['item_id', 'location_id'], false, false, 'idx_stock_batches_item_loc');
            $this->forge->addKey(['expiry_date'], false, false, 'idx_stock_batches_expiry');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_batches_item');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_batches_loc');
            $this->forge->createTable('stock_batches');
        }

        if (! $this->db->tableExists('stock_receipts')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'number_mode' => ['type' => 'ENUM', 'constraint' => ['manual', 'auto'], 'default' => 'manual'],
                'number_text' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'unique' => true],
                'number_pattern_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'number_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_issue_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'segments_snapshot' => ['type' => 'TEXT', 'null' => true],
                'receipt_date' => ['type' => 'DATE'],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'supplier_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'reference_text' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'No. kontrak/surat pengadaan (opsional)'],
                'received_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'received_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'created_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['receipt_date'], false, false, 'idx_stock_receipts_date');
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_stock_receipts_number');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_receipts_loc');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_stock_receipts_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_stock_receipts_issue');
            $this->forge->addForeignKey('received_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_receipts_receiver');
            $this->forge->createTable('stock_receipts');
        }

        if (! $this->db->tableExists('stock_receipt_lines')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'receipt_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'item_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255],
                'item_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 50],
                'unit_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30],
                'batch_code' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'expiry_date' => ['type' => 'DATE', 'null' => true],
                'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3'],
                'unit_price' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0'],
                'notes' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['receipt_id', 'sequence_no'], false, false, 'idx_stock_receipt_lines_order');
            $this->forge->addForeignKey('receipt_id', 'stock_receipts', 'id', 'CASCADE', 'CASCADE', 'fk_stock_receipt_lines_receipt');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_receipt_lines_item');
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'SET NULL', 'fk_stock_receipt_lines_batch');
            $this->forge->createTable('stock_receipt_lines');
        }

        if (! $this->db->tableExists('stock_requests')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['draft', 'submitted', 'reserved', 'partially_issued', 'fulfilled', 'rejected', 'cancelled'],
                    'default'    => 'draft',
                    'comment'    => 'draft/submitted/reserved/partially_issued/fulfilled/rejected/cancelled',
                ],
                'number_mode' => ['type' => 'ENUM', 'constraint' => ['none', 'manual', 'auto'], 'default' => 'none', 'comment' => 'Nomor bon diterbitkan saat diajukan'],
                'number_text' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'unique' => true],
                'number_pattern_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'number_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_issue_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'segments_snapshot' => ['type' => 'TEXT', 'null' => true],
                'request_date' => ['type' => 'DATE'],
                'needed_date' => ['type' => 'DATE', 'null' => true],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'requester_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'requester_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'requester_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'requester_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'requester_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'receiver_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'receiver_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Tanda terima: nama penerima aktual (snapshot)'],
                'receiver_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'receiver_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'receiver_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'purpose_text' => ['type' => 'TEXT', 'null' => true, 'comment' => 'Keperluan permintaan'],
                'submitted_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'verified_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'verified_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'verified_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'reject_reason' => ['type' => 'TEXT', 'null' => true],
                'cancel_reason' => ['type' => 'TEXT', 'null' => true],
                'cancelled_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'cancelled_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'created_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['status', 'request_date'], false, false, 'idx_stock_requests_status_date');
            $this->forge->addKey(['requester_employee_id', 'status'], false, false, 'idx_stock_requests_requester');
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_stock_requests_number');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'SET NULL', 'fk_stock_requests_loc');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_stock_requests_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_stock_requests_issue');
            $this->forge->addForeignKey('requester_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_requests_requester');
            $this->forge->addForeignKey('receiver_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_requests_receiver');
            $this->forge->createTable('stock_requests');
        }

        if (! $this->db->tableExists('stock_request_lines')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'request_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'item_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255],
                'item_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 50],
                'unit_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30],
                'qty_requested' => ['type' => 'DECIMAL', 'constraint' => '14,3'],
                'qty_approved' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_issued' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_returned' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['open', 'reserved', 'partially_issued', 'fulfilled', 'rejected', 'cancelled'],
                    'default'    => 'open',
                ],
                'reject_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['request_id', 'sequence_no'], false, false, 'idx_stock_req_lines_order');
            $this->forge->addForeignKey('request_id', 'stock_requests', 'id', 'CASCADE', 'CASCADE', 'fk_stock_req_lines_request');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_req_lines_item');
            $this->forge->createTable('stock_request_lines');
        }

        if (! $this->db->tableExists('stock_allocations')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'request_line_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'qty_reserved' => ['type' => 'DECIMAL', 'constraint' => '14,3'],
                'qty_issued' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['reserved', 'partially_issued', 'fulfilled', 'released'],
                    'default'    => 'reserved',
                ],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['request_line_id', 'status'], false, false, 'idx_stock_alloc_line_status');
            $this->forge->addKey(['batch_id', 'status'], false, false, 'idx_stock_alloc_batch_status');
            $this->forge->addForeignKey('request_line_id', 'stock_request_lines', 'id', 'CASCADE', 'CASCADE', 'fk_stock_alloc_line');
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_alloc_batch');
            $this->forge->createTable('stock_allocations');
        }

        if (! $this->db->tableExists('stock_issues')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'request_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'number_mode' => ['type' => 'ENUM', 'constraint' => ['manual', 'auto'], 'default' => 'manual'],
                'number_text' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true, 'unique' => true, 'comment' => 'Nomor bukti pengeluaran/tanda terima'],
                'number_pattern_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_year' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'number_sequence_no' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'number_issue_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'segments_snapshot' => ['type' => 'TEXT', 'null' => true],
                'issue_date' => ['type' => 'DATE'],
                'issued_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'issued_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'issued_by_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'issued_by_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'received_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'received_by_nip' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'received_by_position' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'received_by_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['request_id', 'issue_date'], false, false, 'idx_stock_issues_request');
            $this->forge->addUniqueKey(['number_pattern_id', 'number_year', 'number_sequence_no'], 'uq_stock_issues_number');
            $this->forge->addForeignKey('request_id', 'stock_requests', 'id', 'CASCADE', 'CASCADE', 'fk_stock_issues_request');
            $this->forge->addForeignKey('number_pattern_id', 'document_number_patterns', 'id', 'CASCADE', 'SET NULL', 'fk_stock_issues_pattern');
            $this->forge->addForeignKey('number_issue_id', 'document_number_issues', 'id', 'CASCADE', 'SET NULL', 'fk_stock_issues_issue');
            $this->forge->addForeignKey('issued_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_issues_issuer');
            $this->forge->createTable('stock_issues');
        }

        if (! $this->db->tableExists('stock_issue_lines')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'issue_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'allocation_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'sequence_no' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
                'item_name_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255],
                'item_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 50],
                'unit_snapshot' => ['type' => 'VARCHAR', 'constraint' => 30],
                'batch_code_snapshot' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'qty_issued' => ['type' => 'DECIMAL', 'constraint' => '14,3'],
                'unit_price_snapshot' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0'],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['issue_id', 'sequence_no'], false, false, 'idx_stock_issue_lines_order');
            $this->forge->addForeignKey('issue_id', 'stock_issues', 'id', 'CASCADE', 'CASCADE', 'fk_stock_issue_lines_issue');
            $this->forge->addForeignKey('allocation_id', 'stock_allocations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_issue_lines_alloc');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_issue_lines_item');
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_issue_lines_batch');
            $this->forge->createTable('stock_issue_lines');
        }

        if (! $this->db->tableExists('stock_movements')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'movement_type' => [
                    'type'       => 'ENUM',
                    'constraint' => ['receipt', 'issue', 'return', 'adjustment', 'disposal', 'reversal'],
                    'comment'    => 'receipt/issue/return/adjustment/disposal/reversal',
                ],
                'movement_date' => ['type' => 'DATE'],
                'qty_delta' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'comment' => 'Positif masuk, negatif keluar'],
                'unit_price_snapshot' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0'],
                'balance_after' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0', 'comment' => 'Saldo batch setelah mutasi'],
                'reference_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true, 'comment' => 'receipt/request/issue/opname/disposal'],
                'reference_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'notes' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['batch_id', 'movement_date'], false, false, 'idx_stock_movements_batch_date');
            $this->forge->addKey(['item_id', 'location_id', 'movement_date'], false, false, 'idx_stock_movements_item');
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_movements_batch');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_movements_item');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_movements_loc');
            $this->forge->createTable('stock_movements');
        }

        if (! $this->db->tableExists('stock_opnames')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'opname_date' => ['type' => 'DATE'],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'posted'], 'default' => 'draft'],
                'counted_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'counted_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'posted_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'posted_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_opnames_loc');
            $this->forge->addForeignKey('counted_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_opnames_counter');
            $this->forge->createTable('stock_opnames');
        }

        if (! $this->db->tableExists('stock_opname_lines')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'opname_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'qty_system_snapshot' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_counted' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_diff' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'notes' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['opname_id', 'batch_id'], 'uq_stock_opname_lines_batch');
            $this->forge->addForeignKey('opname_id', 'stock_opnames', 'id', 'CASCADE', 'CASCADE', 'fk_stock_opname_lines_opname');
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_opname_lines_batch');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_opname_lines_item');
            $this->forge->createTable('stock_opname_lines');
        }

        if (! $this->db->tableExists('stock_disposals')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'batch_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'disposal_date' => ['type' => 'DATE'],
                'qty_disposed' => ['type' => 'DECIMAL', 'constraint' => '14,3'],
                'reason' => ['type' => 'ENUM', 'constraint' => ['expired', 'damaged', 'obsolete', 'other'], 'default' => 'damaged'],
                'method' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'comment' => 'Musnah/lelang/dll.'],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'handled_by_employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'handled_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addForeignKey('batch_id', 'stock_batches', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_disposals_batch');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_disposals_item');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'RESTRICT', 'fk_stock_disposals_loc');
            $this->forge->addForeignKey('handled_by_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_stock_disposals_handler');
            $this->forge->createTable('stock_disposals');
        }
    }

    public function down()
    {
        $this->forge->dropTable('stock_disposals', true);
        $this->forge->dropTable('stock_opname_lines', true);
        $this->forge->dropTable('stock_opnames', true);
        $this->forge->dropTable('stock_movements', true);
        $this->forge->dropTable('stock_issue_lines', true);
        $this->forge->dropTable('stock_issues', true);
        $this->forge->dropTable('stock_allocations', true);
        $this->forge->dropTable('stock_request_lines', true);
        $this->forge->dropTable('stock_requests', true);
        $this->forge->dropTable('stock_receipt_lines', true);
        $this->forge->dropTable('stock_receipts', true);
        $this->forge->dropTable('stock_batches', true);
        $this->forge->dropTable('stock_items', true);
        $this->forge->dropTable('stock_locations', true);
    }
}
