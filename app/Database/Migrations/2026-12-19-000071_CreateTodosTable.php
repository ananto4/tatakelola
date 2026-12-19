<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Daftar Tugas (ToDo).
 *
 * Satu tabel `todos`: tugas personal + delegasi opsional.
 * - created_by: user pemilik (scope index/kalender).
 * - assigned_to_employee_id: nullable — null = tugas sendiri, terisi = ditugaskan.
 * - due_date/due_time: opsional — tugas bertenggat tampil di Kalender Kerja.
 * - priority: low/medium/high (default medium).
 * - is_done + done_at: status sederhana belum/selesai.
 */
class CreateTodosTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('todos')) {
            $this->forge->addField([
                'id'                       => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'title'                    => ['type' => 'VARCHAR', 'constraint' => 255],
                'notes'                    => ['type' => 'TEXT', 'null' => true],
                'due_date'                 => ['type' => 'DATE', 'null' => true],
                'due_time'                 => ['type' => 'TIME', 'null' => true],
                'priority'                 => ['type' => 'ENUM', 'constraint' => ['low', 'medium', 'high'], 'default' => 'medium'],
                'assigned_to_employee_id'  => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'created_by'               => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'is_done'                  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'done_at'                  => ['type' => 'TIMESTAMP', 'null' => true],
                'created_at'               => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'               => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('created_by', false, false, 'idx_todos_created_by');
            $this->forge->addKey('assigned_to_employee_id', false, false, 'idx_todos_assigned_to');
            $this->forge->addKey('due_date', false, false, 'idx_todos_due_date');
            $this->forge->addKey('is_done', false, false, 'idx_todos_is_done');
            $this->forge->addForeignKey('assigned_to_employee_id', 'employees', 'id', 'SET NULL', 'SET NULL', 'fk_todos_assigned_to');
            $this->forge->createTable('todos', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('todos', true);
    }
}
