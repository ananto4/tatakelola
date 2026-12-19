<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * ToDo — delegasi multi-pegawai.
 *
 * Mengganti kolom tunggal todos.assigned_to_employee_id dengan child table
 * `todo_assignees` (satu tugas bisa ditugaskan ke lebih dari 1 pegawai),
 * mengikuti pola meeting_participants. Data lama dimigrasikan dulu, lalu
 * kolom lama di-drop.
 */
class CreateTodoAssigneesTable extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('todo_assignees')) {
            $this->forge->addField([
                'id'          => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'todo_id'     => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'employee_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
                'created_at'  => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'  => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['todo_id', 'employee_id'], 'uq_todo_assignees_todo_employee');
            $this->forge->addKey('employee_id', false, false, 'idx_todo_assignees_employee');
            $this->forge->addForeignKey('todo_id', 'todos', 'id', 'CASCADE', 'CASCADE', 'fk_todo_assignees_todo');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE', 'fk_todo_assignees_employee');
            $this->forge->createTable('todo_assignees', true);

            // Migrasi data lama: penugasan tunggal → child table.
            $rows = $this->db->table('todos')
                ->select('id, assigned_to_employee_id')
                ->where('assigned_to_employee_id IS NOT NULL', null, false)
                ->get()->getResultArray();
            $now = date('Y-m-d H:i:s');
            foreach ($rows as $row) {
                $this->db->table('todo_assignees')->insert([
                    'todo_id'     => (int) $row['id'],
                    'employee_id' => (int) $row['assigned_to_employee_id'],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }

        // Drop kolom + index + FK lama (aman: data sudah dimigrasikan).
        if ($this->db->fieldExists('assigned_to_employee_id', 'todos')) {
            $this->forge->dropForeignKey('todos', 'fk_todos_assigned_to');
            $this->forge->dropKey('todos', 'idx_todos_assigned_to');
            $this->forge->dropColumn('todos', 'assigned_to_employee_id');
        }
    }

    public function down()
    {
        // Rollback: kembalikan kolom tunggal (penugasan pertama per tugas).
        if (! $this->db->fieldExists('assigned_to_employee_id', 'todos')) {
            $this->db->query('ALTER TABLE `todos` ADD COLUMN `assigned_to_employee_id` BIGINT UNSIGNED NULL AFTER `priority`');
            $this->db->query('ALTER TABLE `todos` ADD KEY `idx_todos_assigned_to` (`assigned_to_employee_id`)');
            $this->db->query('ALTER TABLE `todos` ADD CONSTRAINT `fk_todos_assigned_to` FOREIGN KEY (`assigned_to_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL ON UPDATE SET NULL');
        }

        if ($this->db->tableExists('todo_assignees')) {
            $rows = $this->db->table('todo_assignees')
                ->select('todo_id, MIN(id) AS first_id')
                ->groupBy('todo_id')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $first = $this->db->table('todo_assignees')->where('id', (int) $row['first_id'])->get()->getRowArray();
                if ($first) {
                    $this->db->table('todos')->where('id', (int) $row['todo_id'])->update(['assigned_to_employee_id' => (int) $first['employee_id']]);
                }
            }
            $this->forge->dropTable('todo_assignees', true);
        }
    }
}
