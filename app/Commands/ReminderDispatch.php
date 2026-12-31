<?php

namespace App\Commands;

use App\Libraries\BackupMonitorService;
use App\Libraries\CronHeartbeat;
use App\Libraries\ReminderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Dispatch due pengingat notifikasi custom terjadwal.
 *
 * Cron eksternal (cPanel Cron Jobs) wajib memanggil dengan --cron agar
 * heartbeat tercatat untuk deteksi cron. Contoh command langsung PHP CLI:
 *   php spark reminder:dispatch --cron
 *   php spark reminder:dispatch --dry-run --limit=50
 */
class ReminderDispatch extends BaseCommand
{
 protected $group='App';
 protected $name='reminder:dispatch';
 protected $description='Kirim due pengingat notifikasi custom terjadwal.';

 protected $options=[
  '--dry-run'=>'Hitung due saja tanpa kirim/log/audit.',
  '--limit'=>'Maksimum slot due diproses (0 semua).',
  '--cron'=>'Tandai panggilan dari cron agar heartbeat tercatat.',
 ];

 public function run(array $params)
 {
  $dryRun=self::optionBool($params,'dry-run');
  $limit=$this->optionInt($params,'limit',0);
  $isCron=self::optionBool($params,'cron');

  if ($isCron) {
   CronHeartbeat::touch('reminder:dispatch',60,true);
  }

  // Watchdog Monitor Backup (piggyback cron ini — tanpa entri cron baru):
  // cek job eksternal yang telat/belum lapor; cap notif 1x/24jam per job
  // ditangani service. Galat ditelan agar dispatch pengingat tidak ikut gagal.
  try {
   $wb=BackupMonitorService::watchdogCheck($dryRun);
   CLI::write('Watchdog backup  : '.$wb['checked'].' job dicek, '.$wb['notified'].' notif stale'.($dryRun?' (kandidat: '.$wb['candidates'].')':''));
  } catch (Throwable $e) {
   log_message('error','watchdog monitor backup gagal: '.$e->getMessage());
  }

  CLI::write('Memproses due pengingat custom (dry-run='.var_export($dryRun,true).', limit='.$limit.')...');

  try {
   $service=new ReminderService();
   $summary=$service->dispatchDue(null,$limit,$dryRun);
  } catch (Throwable $e) {
   CLI::error('Gagal menjalankan reminder:dispatch: '.$e->getMessage());
   log_message('error','reminder:dispatch gagal: '.$e->getMessage());
   return EXIT_ERROR;
  }

  CLI::write('Due             : '.$summary['due_slots']);
  CLI::write('Dikirim         : '.$summary['dispatched']);
  CLI::write('Duplikat        : '.$summary['duplicates']);
  CLI::write('Target invalid  : '.$summary['invalid_target_messages']);
  CLI::write('Penerima        : '.$summary['recipient_total']);
  CLI::write('Push sent       : '.$summary['sent_total']);
  CLI::write('Push failed     : '.$summary['failed_total']);
  CLI::write('Push skipped    : '.$summary['skipped_push_total']);
  CLI::write('Slot dilewati   : '.($summary['skipped_slots'] ?? 0).' (libur)');
  CLI::write('Penerima dilewati: '.($summary['skipped_recipients'] ?? 0).' (cuti/dinas luar)');
  CLI::write('Jadwal audit    : '.implode(',', array_map('strval',$summary['schedules_audited'])));
  return EXIT_SUCCESS;
 }

 private static function optionBool(array $params,string $key): bool
 {
  if (! array_key_exists($key,$params) && ! array_key_exists('--'.$key,$params)) return false;
  $raw=$params[$key] ?? $params['--'.$key] ?? true;
  if ($raw===true) return true;
  if ($raw===false) return false;
  return strtolower((string)$raw) !== 'false' && (string)$raw !== '';
 }
 private function optionInt(array $params,string $key,int $default): int
 {
  $raw=$params['--'.$key] ?? $params[$key] ?? null;
  if ($raw===null||$raw===''||$raw===true) return $default;
  $value=(int)$raw;
  return $value>0?$value:$default;
 }
}