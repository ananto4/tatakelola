<?php

namespace App\Commands;

use App\Libraries\ReminderService;
use App\Libraries\ReminderTargets;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ReminderProbe extends BaseCommand
{
 protected $group='App'; protected $name='reminder:probe'; protected $description='Probe sementara modul pengingat. Hapus setelah verifikasi.';
 public function run(array $params)
 {
  $fail=0;
  $ok=function(string $label,bool $cond) use (&$fail){ CLI::write(($cond?'PASS ':'FAIL ').$label); if(!$cond)$fail++; };
  $t=new ReminderTargets();
  $ok('module allowlist anjab',$t::modulePath('anjab')==='panel/anjab');
  $ok('module allowlist invalid', $t::modulePath('xyz')===null);
  $ok('validate module valid',$t::validateTarget('module','anjab')===null);
  $ok('validate module invalid',$t::validateTarget('module','xyz')!==null);
  $ok('validate https valid',$t::validateTarget('link','https://example.com/x')===null);
  $ok('validate http rejected',$t::validateTarget('link','http://example.com')!==null);
  $ok('validate internal slash valid',$t::validateTarget('link','/panel/anjab')===null);
  $ok('validate javascript rejected',$t::validateTarget('link','javascript:alert(1)')!==null);
  $ok('validate traversal rejected',$t::validateTarget('link','/../../etc')!==null);
  $ok('resolve module path',$t::resolveTargetUrl('module','anjab')==='panel/anjab');
  $ok('resolve https url',$t::resolveTargetUrl('link','https://example.com/x')==='https://example.com/x');
  $ok('resolve internal ltrim slash',$t::resolveTargetUrl('link','/panel/anjab')==='panel/anjab');
  $ok('resolve invalid null',$t::resolveTargetUrl('link','ftp://x')===null);
  $ok('strip NIP label',$t::stripNip('NIP. 123456789012345678 hallo')==='[NIP] hallo');
  $ok('strip standalone 18 digit',$t::stripNip('NIPX 123456789012345678')==='NIPX [NIP]');
  $ok('validate encoded traversal rejected',$t::validateTarget('link','/%2e%2e/panel')!==null);
  $ok('validate backslash traversal rejected',$t::validateTarget('link','/..\\etc')!==null);
  $ok('validate https userinfo rejected',$t::validateTarget('link','https://user:pass@example.com/x')!==null);
  $ok('validate encoded javascript rejected',$t::validateTarget('link','/%6aavascript:alert(1)')!==null);
  $db=Database::connect();
  $appPast=(new \DateTimeImmutable('now',new \DateTimeZone(app_timezone())))->modify('-5 minutes')->format('H:i');
  $db->table('reminder_schedules')->insert(['name'=>'Probe Due','audience_type'=>'selected_pegawai','audience_ids'=>json_encode([]),'repeat_type'=>'daily','times'=>json_encode([$appPast]),'is_active'=>1,'created_by'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
  $schedId=(int)$db->insertID();
  $db->table('reminder_messages')->insert(['schedule_id'=>$schedId,'sequence'=>1,'title'=>'Probe Title NIP 123','body'=>'Probe body','target_type'=>'module','target_value'=>'anjab','times'=>json_encode([$appPast]),'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
  $msgId=(int)$db->insertID();
  $svc=new ReminderService();
  $slots=$svc->findDueSlots();
  CLI::write('due_slots='.count($slots));
  $ok('due slot found', count($slots)>=1);
  if(!empty($slots)){ $s=$slots[0]; $ok('due slot schedule',(int)$s['schedule_id']===$schedId); $ok('due slot message',(int)$s['message_id']===$msgId); $ok('due key format',strpos((string)$s['due_key'],'|')!==false); $ok('due title strip NIP',strpos((string)$s['title'],'123')===false); $ok('due url module',(string)$s['url']==='panel/anjab');}
  $dry=$svc->dispatchDue(null,0,true);
  $ok('dry run no log yet',(int)$db->table('reminder_send_logs')->where(['schedule_id'=>$schedId,'message_id'=>$msgId])->countAllResults()===0);
  $run1=$svc->dispatchDue();
  CLI::write('run1='.json_encode(array_diff_key($run1,['slots'=>1])));
  $ok('run dispatched',(int)$run1['dispatched']>=1);
  $logRows=$db->table('reminder_send_logs')->where(['schedule_id'=>$schedId,'message_id'=>$msgId])->get()->getResultArray();
  $ok('log one row per slot',count($logRows)>=1);
  $run2=$svc->dispatchDue();
  $ok('second run duplicate',(int)$run2['duplicates']>=1 && (int)$run2['dispatched']===0);
  try { $db->table('reminder_send_logs')->insert(['schedule_id'=>$schedId,'message_id'=>$msgId,'due_key'=>'probe-duplicate','status'=>'skipped','created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]); $ok('unique log insert ok','true'); } catch (\Throwable $e) { $ok('unique log insert ok',false); CLI::write($e->getMessage()); }
  try { $existing=$db->table('reminder_send_logs')->where(['schedule_id'=>$schedId,'message_id'=>$msgId])->orderBy('id','DESC')->get()->getRowArray(); if($existing){ $db->table('reminder_send_logs')->insert(['schedule_id'=>$schedId,'message_id'=>$msgId,'due_key'=>$existing['due_key'],'status'=>'skipped','created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]); $ok('unique composite blocked',false);} else $ok('unique composite blocked',false); } catch (\Throwable $e) { $ok('unique composite blocked',true); }
  $db->table('audit_logs')->where('action','reminder.dispatch')->where('target_type','reminder_schedule')->where('target_id',(string)$schedId)->delete();
  $db->table('reminder_send_logs')->where(['schedule_id'=>$schedId,'message_id'=>$msgId])->orWhere('due_key','probe-duplicate')->delete();
  $db->table('reminder_messages')->where('id',$msgId)->delete();
  $db->table('reminder_schedules')->where('id',$schedId)->delete();
  CLI::write($fail===0 ? 'PROBE OK' : 'PROBE FAIL '.$fail);
 }
}