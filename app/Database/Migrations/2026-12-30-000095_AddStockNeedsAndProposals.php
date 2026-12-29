<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Usulan barang baru pada bon + daftar kekurangan/usulan pembelian.
 *
 * - stock_purchase_needs: catatan kekurangan stok yang harus dibelanjakan
 *   pada pengadaan berikutnya. Sumber: 'shortage' (kekurangan saat bon
 *   disiapkan), 'min_stock' (di bawah stok minimum), 'catalog' (pegawai
 *   mengajukan dari katalog saat stok habis), 'new_item' (barang baru dari
 *   bon), 'manual' (pengelola). Siklus status: open -> in_purchase ->
 *   received -> closed (atau cancelled). qty_received terakumulasi dari
 *   penerimaan yang ditautkan.
 * - stock_request_lines: barang yang belum ada di master boleh diminta
 *   (item_id NULL + requested_name/unit/category), dengan proposal_status
 *   menunggu keputusan pengelola (dipetakan ke master / dibuat item baru /
 *   ditolak).
 */
class AddStockNeedsAndProposals extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('stock_purchase_needs')) {
            $this->forge->addField([
                'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'item_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'comment' => 'Barang master; NULL untuk usulan barang baru'],
                'item_code' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                'item_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'unit' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pcs'],
                'category' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'location_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'request_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'request_line_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'receipt_line_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'comment' => 'Baris penerimaan terakhir yang memenuhi usulan'],
                'source' => [
                    'type'       => 'ENUM',
                    'constraint' => ['shortage', 'min_stock', 'catalog', 'new_item', 'manual'],
                    'default'    => 'shortage',
                ],
                'qty_needed' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0'],
                'qty_received' => ['type' => 'DECIMAL', 'constraint' => '14,3', 'default' => '0', 'comment' => 'Qty yang sudah terpenuhi oleh penerimaan'],
                'needed_date' => ['type' => 'DATE', 'null' => true],
                'status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['open', 'in_purchase', 'received', 'closed', 'cancelled'],
                    'default'    => 'open',
                ],
                'purchase_ref' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Nomor dokumen pengadaan/kontrak'],
                'purchase_date' => ['type' => 'DATE', 'null' => true],
                'purchase_notes' => ['type' => 'TEXT', 'null' => true],
                'requested_by_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_by_user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['status', 'item_id'], false, false, 'idx_stock_needs_status_item');
            $this->forge->addKey(['source'], false, false, 'idx_stock_needs_source');
            $this->forge->addUniqueKey(['request_line_id', 'source'], 'uq_stock_needs_line_source');
            $this->forge->addForeignKey('item_id', 'stock_items', 'id', 'CASCADE', 'SET NULL', 'fk_stock_needs_item');
            $this->forge->addForeignKey('location_id', 'stock_locations', 'id', 'CASCADE', 'SET NULL', 'fk_stock_needs_loc');
            $this->forge->addForeignKey('request_id', 'stock_requests', 'id', 'CASCADE', 'SET NULL', 'fk_stock_needs_request');
            $this->forge->addForeignKey('request_line_id', 'stock_request_lines', 'id', 'CASCADE', 'SET NULL', 'fk_stock_needs_request_line');
            $this->forge->addForeignKey('receipt_line_id', 'stock_receipt_lines', 'id', 'CASCADE', 'SET NULL', 'fk_stock_needs_receipt_line');
            $this->forge->createTable('stock_purchase_needs');
        }

        if (! $this->db->fieldExists('item_source', 'stock_request_lines')) {
            $this->forge->addColumn('stock_request_lines', [
                'requested_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'comment' => 'Nama barang usulan bila belum ada di master'],
                'requested_unit' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'requested_category' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'item_source' => ['type' => 'ENUM', 'constraint' => ['master', 'new'], 'default' => 'master'],
                'proposal_status' => ['type' => 'ENUM', 'constraint' => ['none', 'pending', 'mapped', 'approved', 'rejected'], 'default' => 'none'],
                'proposal_note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            ]);
        }

        // Barang usulan belum punya item_id dan kode master → kolom boleh kosong.
        $this->db->query('ALTER TABLE stock_request_lines MODIFY item_id BIGINT(20) UNSIGNED NULL');
        $this->db->query('ALTER TABLE stock_request_lines MODIFY item_code_snapshot VARCHAR(50) NULL');
    }

    public function down()
    {
        $this->forge->dropTable('stock_purchase_needs', true);
        foreach (['requested_name', 'requested_unit', 'requested_category', 'item_source', 'proposal_status', 'proposal_note'] as $col) {
            if ($this->db->fieldExists($col, 'stock_request_lines')) {
                $this->forge->dropColumn('stock_request_lines', $col);
            }
        }
    }
}
