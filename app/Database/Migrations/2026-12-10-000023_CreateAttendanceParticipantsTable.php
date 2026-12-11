<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAttendanceParticipantsTable extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('attendance_participants')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'session_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            // Snapshot agar rekap tidak berubah bila pegawai dipindahtugaskan/di-nonaktifkan.
            'snapshot_full_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],
            'snapshot_nip' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'created_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['session_id', 'employee_id'], 'uq_att_participant_session_emp');
        $this->forge->addForeignKey('session_id', 'attendance_sessions', 'id', 'CASCADE', 'CASCADE', 'fk_att_part_session');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT', 'fk_att_part_employee');
        $this->forge->createTable('attendance_participants');
    }

    public function down()
    {
        $this->forge->dropTable('attendance_participants', true);
    }
}
