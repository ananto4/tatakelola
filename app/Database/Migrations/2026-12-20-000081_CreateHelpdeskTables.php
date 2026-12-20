<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Helpdesk / Insiden TI — tanpa approval berjenjang.
 *
 * - helpdesk_tickets: satu tiket aduan/permintaan TIK dari pegawai. Nomor
 *   tiket HK-{tahun}-{urut4} dibuat internal per tahun (unik, terkunci);
 *   kategori & prioritas dropdown kurasi model; status terbuka → diproses →
 *   selesai → ditutup (transisi bebas oleh pengelola) atau dibatalkan oleh
 *   pemohon selama masih terbuka. PIC penanganan opsional sampai ditugaskan.
 * - helpdesk_updates: thread diskusi privat per tiket (pemohon + Pengelola);
 *   author_user_id + snapshot nama agar riwayat tetap terbaca bila akun hilang.
 */
class CreateHelpdeskTables extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('helpdesk_tickets')) {
            $this->forge->addField([
                'id'                   => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'ticket_number'        => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'comment'    => 'HK-{tahun}-{urut4}; unik & terkunci setelah dibuat',
                ],
                'category'             => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'comment'    => 'Slug kurasi: perangkat_lunak/perangkat_keras/jaringan/akses/data/lainnya',
                ],
                'title'                => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                ],
                'description'          => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'priority'             => [
                    'type'     => 'ENUM',
                    'constraint' => ['rendah', 'sedang', 'tinggi'],
                    'default'  => 'sedang',
                ],
                'status'               => [
                    'type'     => 'ENUM',
                    'constraint' => ['terbuka', 'diproses', 'selesai', 'ditutup', 'dibatalkan'],
                    'default'  => 'terbuka',
                ],
                'assigned_employee_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'PIC penanganan (pegawai aktif; NULL = belum ditugaskan)',
                ],
                'resolution'           => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'comment' => 'Catatan resolusi saat selesai/ditutup',
                ],
                'created_by'           => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'users.id pemohon',
                ],
                'updated_by'           => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'created_at'           => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'           => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('ticket_number');
            $this->forge->addKey('status', false, false, 'idx_helpdesk_status');
            $this->forge->addKey('priority', false, false, 'idx_helpdesk_priority');
            $this->forge->addKey('category', false, false, 'idx_helpdesk_category');
            $this->forge->addKey('assigned_employee_id', false, false, 'idx_helpdesk_assigned');
            $this->forge->addKey('created_by', false, false, 'idx_helpdesk_created_by');
            $this->forge->addForeignKey('assigned_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_helpdesk_assigned');
            $this->forge->createTable('helpdesk_tickets', true);
        }

        if (! $this->db->tableExists('helpdesk_updates')) {
            $this->forge->addField([
                'id'             => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'ticket_id'      => [
                    'type' => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                ],
                'author_user_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'author_name'    => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                    'comment'    => 'Snapshot nama penulis',
                ],
                'message'        => [
                    'type' => 'TEXT',
                    'null' => false,
                ],
                'created_at'     => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'     => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('ticket_id', false, false, 'idx_helpdesk_updates_ticket');
            $this->forge->addForeignKey('ticket_id', 'helpdesk_tickets', 'id', 'CASCADE', 'CASCADE', 'fk_helpdesk_updates_ticket');
            $this->forge->createTable('helpdesk_updates', true);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('helpdesk_updates')) {
            $this->forge->dropForeignKey('helpdesk_updates', 'fk_helpdesk_updates_ticket');
            $this->forge->dropTable('helpdesk_updates', true);
        }
        if ($this->db->tableExists('helpdesk_tickets')) {
            $this->forge->dropForeignKey('helpdesk_tickets', 'fk_helpdesk_assigned');
            $this->forge->dropTable('helpdesk_tickets', true);
        }
    }
}