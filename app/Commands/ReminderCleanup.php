<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ReminderCleanup extends BaseCommand
{
 protected $group='App'; protected $name='reminder:cleanup'; protected $description='Hapus artefak probe pengingat sementara.';
 public function run(array $params)
 {
  $db=Database::connect();
  $n=$db->table('notifications')->where('type','reminder.custom')->delete();
  CLI::write('notifications deleted='.$n);
  $a=$db->table('audit_logs')->where('action','reminder.dispatch')->delete();
  CLI::write('audit deleted='.$a);
  $db->table('command_heartbeats')->whereIn('command',['reminder:dispatch','notifications:retry'])->delete();
  CLI::write('heartbeats deleted');
  $sd=$db->table('reminder_schedules')->whereIn('name',['Probe Due','CommandDue'])->delete();
  CLI::write('schedules deleted='.$sd);
 }
}