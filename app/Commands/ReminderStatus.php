<?php

namespace App\Commands;

use App\Libraries\CronHeartbeat;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Status deteksi cron lewat heartbeat command terjadwal.
 */
class ReminderStatus extends BaseCommand
{
 protected $group='App';
 protected $name='reminder:status';
 protected $description='Status heartbeat cron command pengingat/retry push.';
 protected $options=['--all'=>'Tampilkan semua heartbeat termasuk command tak dikenal.'];

 public function run(array $params)
 {
  $all=isset($params['--all']);
  $rows=$all ? CronHeartbeat::allStatus() : CronHeartbeat::allKnownStatus();
  foreach ($rows as $row) {
   $age=$row['age_seconds']===null ? 'belum pernah' : $row['age_seconds'].' detik';
   $state=$row['stale'] ? 'STALE' : 'OK';
   CLI::write(str_pad((string)$row['command'],30).' | '.str_pad($age,16).' | '.str_pad($state,6).' | harapan '.$row['expected_interval_seconds'].'s | '.($row['note'] ?? ''));
  }
  $staleCount=count(array_filter($rows,static fn($r)=>$r['stale']));
  CLI::write('');
  CLI::write($staleCount===0 ? 'Deteksi cron: semua heartbeat OK.' : 'Deteksi cron: '.$staleCount.' heartbeat stale/belum pernah — cron kemungkinan belum di-set/berjalan.');
  return EXIT_SUCCESS;
 }
}