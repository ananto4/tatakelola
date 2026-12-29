<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Opsi B — SK Pengguna BMN sebagai dokumen induk (header) dengan banyak
 * aset (baris bmn_assignments) sehingga 1 SK dapat melahirkan banyak BAST.
 *
 * - Tabel baru `bmn_sk`: nomor SK unik + tanggal + pengguna (snapshot) +
 *   penandatangan (snapshot) + catatan. Nomor SK terkunci di sini.
 * - `bmn_assignments.sk_id` menunjuk SK induk (per aset: snapshot aset,
 *   BAST penyerahan & BAST pengembalian tetap per aset).
 * - Unique index lama `bmn_assignments.sk_number` dilepas (diganti index
 *   biasa) karena satu nomor SK kini dipakai beberapa baris aset.
 * - Data lama di-backfill: setiap sk_number lama menjadi satu baris bmn_sk.
 */
class CreateBmnSkTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('bmn_sk')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'sk_number' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'comment'    => 'Nomor SK pengguna (manual, unik, terkunci)',
                ],
                'sk_date' => [
                    'type' => 'DATE',
                ],
                'user_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'Pengguna BMN (employees.id)',
                ],
                'user_full_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'user_nip'       => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'user_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'user_work_unit_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sk_signatory_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'PPK penandatangan SK (employees.id)',
                ],
                'sk_signatory_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sk_signatory_nip'  => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'sk_signatory_position_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'notes' => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at' => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('sk_number', 'uniq_bmn_sk_number');
            $this->forge->addKey('user_employee_id', false, false, 'idx_bmn_sk_user');
            $this->forge->addForeignKey('user_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_sk_user');
            $this->forge->addForeignKey('sk_signatory_employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_bmn_sk_signatory');
            $this->forge->createTable('bmn_sk');
        }

        if ($this->db->tableExists('bmn_assignments') && ! $this->db->fieldExists('sk_id', 'bmn_assignments')) {
            $this->forge->addColumn('bmn_assignments', [
                'sk_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'SK induk (bmn_sk.id) — 1 SK banyak aset',
                ],
            ]);
            $this->db->query('ALTER TABLE bmn_assignments ADD KEY idx_bmn_assign_sk (sk_id)');
            $this->db->query('ALTER TABLE bmn_assignments ADD CONSTRAINT fk_bmn_assign_sk FOREIGN KEY (sk_id) REFERENCES bmn_sk(id) ON DELETE SET NULL ON UPDATE CASCADE');
        }

        // Lepas unique index sk_number lama; ganti index biasa untuk pencarian.
        $uniq = $this->db->query("SHOW INDEX FROM bmn_assignments WHERE Key_name = 'sk_number' AND Non_unique = 0")->getResultArray();
        if ($uniq !== []) {
            $this->db->query('ALTER TABLE bmn_assignments DROP INDEX sk_number');
            $this->db->query('ALTER TABLE bmn_assignments ADD KEY idx_bmn_assign_sk_number (sk_number)');
        }

        // Backfill data lama: setiap nomor SK lama menjadi satu baris bmn_sk.
        $this->db->query('SET @bmn_sk_exists = (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = \'bmn_sk\')');
        $exists = (int) ($this->db->query('SELECT @bmn_sk_exists AS c')->getRow()->c ?? 0);
        if ($exists > 0) {
            $rows = $this->db->query(
                "SELECT * FROM bmn_assignments WHERE sk_id IS NULL AND sk_number IS NOT NULL AND sk_number <> '' ORDER BY id ASC"
            )->getResultArray();

            $seen = [];
            foreach ($rows as $r) {
                $num = (string) $r['sk_number'];
                if (! isset($seen[$num])) {
                    $this->db->table('bmn_sk')->insert([
                        'sk_number'                  => $num,
                        'sk_date'                    => (string) ($r['sk_date'] ?? '') !== '' ? $r['sk_date'] : date('Y-m-d'),
                        'user_employee_id'           => $r['user_employee_id'] ?? null,
                        'user_full_name'             => (string) ($r['user_full_name'] ?? ''),
                        'user_nip'                   => $r['user_nip'] ?? null,
                        'user_position_name'         => $r['user_position_name'] ?? null,
                        'user_work_unit_name'        => $r['user_work_unit_name'] ?? null,
                        'sk_signatory_employee_id'   => $r['sk_signatory_employee_id'] ?? null,
                        'sk_signatory_name'          => $r['sk_signatory_name'] ?? null,
                        'sk_signatory_nip'           => $r['sk_signatory_nip'] ?? null,
                        'sk_signatory_position_name' => $r['sk_signatory_position_name'] ?? null,
                        'notes'                      => $r['notes'] ?? null,
                        'created_at'                 => $r['created_at'] ?? date('Y-m-d H:i:s'),
                        'updated_at'                 => $r['updated_at'] ?? date('Y-m-d H:i:s'),
                    ]);
                    $seen[$num] = (int) $this->db->insertID();
                }

                $this->db->table('bmn_assignments')
                    ->where('id', $r['id'])
                    ->update(['sk_id' => $seen[$num]]);
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('bmn_assignments') && $this->db->fieldExists('sk_id', 'bmn_assignments')) {
            $fk = $this->db->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bmn_assignments' AND CONSTRAINT_NAME = 'fk_bmn_assign_sk'")->getResultArray();
            if ($fk !== []) {
                $this->db->query('ALTER TABLE bmn_assignments DROP FOREIGN KEY fk_bmn_assign_sk');
            }
            $idx = $this->db->query("SHOW INDEX FROM bmn_assignments WHERE Key_name = 'idx_bmn_assign_sk'")->getResultArray();
            if ($idx !== []) {
                $this->db->query('ALTER TABLE bmn_assignments DROP INDEX idx_bmn_assign_sk');
            }
            $this->forge->dropColumn('bmn_assignments', 'sk_id');
        }

        // Kembalikan unique index sk_number hanya bila tidak ada duplikat.
        $dup = (int) ($this->db->query("SELECT COUNT(*) AS c FROM (SELECT sk_number FROM bmn_assignments WHERE sk_number IS NOT NULL GROUP BY sk_number HAVING COUNT(*) > 1) x")->getRow()->c ?? 0);
        if ($dup === 0) {
            $has = $this->db->query("SHOW INDEX FROM bmn_assignments WHERE Key_name = 'idx_bmn_assign_sk_number'")->getResultArray();
            if ($has !== []) {
                $this->db->query('ALTER TABLE bmn_assignments DROP INDEX idx_bmn_assign_sk_number');
                $this->db->query('ALTER TABLE bmn_assignments ADD UNIQUE KEY sk_number (sk_number)');
            }
        }

        if ($this->db->tableExists('bmn_sk')) {
            $this->forge->dropTable('bmn_sk', true);
        }
    }
}
