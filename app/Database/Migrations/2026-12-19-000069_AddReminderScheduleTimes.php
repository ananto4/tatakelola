<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReminderScheduleTimes extends Migration
{
 public function up()
 {
  if (! $this->db->fieldExists('times','reminder_schedules')) {
   $this->forge->addColumn('reminder_schedules',[
    'times' => ['type'=>'JSON','null'=>true,'comment'=>'Jam peringatan header; child kosong times warisi header.'],
   ]);
  }
 }
 public function down()
 {
  if ($this->db->fieldExists('times','reminder_schedules')) $this->forge->dropColumn('reminder_schedules','times');
 }
}