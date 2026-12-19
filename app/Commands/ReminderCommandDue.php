<?php
namespace App\Commands;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
class ReminderCommandDue extends BaseCommand
{
 protected $group='App'; protected $name='reminder:commanddue'; protected $description='Temporary seed due schedule for command test. Delete after verification.';
 public function run(array $params)
 {
  $db=Database::connect();
  $appPast=(new \DateTimeImmutable('now',new \DateTimeZone(app_timezone())))->modify('-5 minutes')->format('H:i');
  $db->table('reminder_schedules')->insert(['name'=>'CommandDue','audience_type'=>'all_pegawai','audience_ids'=>null,'repeat_type'=>'daily','times'=>json_encode([$appPast]),'is_active'=>1,'created_by'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
  $schedId=(int)$db->insertID();
  $db->table('reminder_messages')->insert(['schedule_id'=>$schedId,'sequence'=>1,'title'=>'CommandDue','body'=>'CommandDue body','target_type'=>'module','target_value'=>'anjab','times'=>json_encode([$appPast]),'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
  CLI::write('schedule='.$schedId);
 }
}
