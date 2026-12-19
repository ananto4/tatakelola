<?php

namespace App\Libraries;

use Config\Database;

/**
 * Deteksi cron/scheduler eksternal lewat heartbeat.
 *
 * Command cron wajib memanggil touch() di awal tiap tick, sebelum filter
 * due/dry-run. Cron berjalan tiap menit -> heartbeat baru tiap menit walau
 * tidak ada due. Stale > expected+grace menandakan cron belum berjalan,
 * salah command, pause, atau mati — bukan hanya "jadwal tidak due".
 *
 * Eksak apakah cron sudah di-set sebelum tick pertama tidak bisa dibaca
 * dari aplikasi tanpa kredensial panel/crontab; baseline manual sekali
 * (php spark reminder:dispatch --dry-run --cron) membuat heartbeat pertama.
 */
class CronHeartbeat
{
 public const DEFAULT_GRACE_SECONDS = 120;

 public static function touch(string $command, int $expectedIntervalSeconds = 60, bool $isCron = false): void
 {
     if (! $isCron) {
         return;
     }
     $db=Database::connect();
  $existing=$db->table('command_heartbeats')->where('command',$command)->get()->getRowArray();
  $now=date('Y-m-d H:i:s');
  if ($existing) {
   $db->table('command_heartbeats')->where('command',$command)->update([
    'last_run_at'=>$now,
    'expected_interval_seconds'=>$expectedIntervalSeconds,
    'updated_at'=>$now,
   ]);
  } else {
   $db->table('command_heartbeats')->insert([
    'command'=>$command,
    'last_run_at'=>$now,
    'expected_interval_seconds'=>$expectedIntervalSeconds,
    'updated_at'=>$now,
   ]);
  }
 }

 public static function status(string $command): ?array
 {
  $db=Database::connect();
  $row=$db->table('command_heartbeats')->where('command',$command)->get()->getRowArray();
  if (! $row) return null;
  return self::enrich($row);
 }

 /** @return list<array> */
 public static function allStatus(): array
 {
  $db=Database::connect();
  $rows=$db->table('command_heartbeats')->orderBy('command','ASC')->get()->getResultArray();
  $out=[];
  foreach ($rows as $row) $out[]=self::enrich($row);
  return $out;
 }

 /** @return list<array{command:string,expected_interval_seconds:int,note:string}> */
 public static function knownCommands(): array
 {
  return [
   ['command'=>'reminder:dispatch','expected_interval_seconds'=>60,'note'=>'Pengingat custom terjadwal'],
   ['command'=>'notifications:retry','expected_interval_seconds'=>60,'note'=>'Ulang push FCM pending/gagal'],
  ];
 }

 public static function allKnownStatus(): array
 {
  $db=Database::connect();
  $out=[];
  foreach (self::knownCommands() as $known) {
   $row=$db->table('command_heartbeats')->where('command',$known['command'])->get()->getRowArray();
   if (! $row) {
    $out[]=[
     'command'=>$known['command'],
     'expected_interval_seconds'=>$known['expected_interval_seconds'],
     'last_run_at'=>null,
     'age_seconds'=>null,
     'stale'=>true,
     'known'=>true,
     'note'=>$known['note'].' — belum pernah heartbeat cron; pastikan cron job command memakai --cron atau jalankan baseline php spark reminder:dispatch --dry-run --cron sekali.',
    ];
   } else {
    $enriched=self::enrich($row);
    $enriched['known']=true;
    $enriched['note']=$known['note'];
    $out[]=$enriched;
   }
  }
  return $out;
 }

 /** @param array<string,mixed> $row */
 private static function enrich(array $row): array
 {
  $expected=(int)($row['expected_interval_seconds'] ?? 60);
  $last=$row['last_run_at'] ?? null;
  $age=null;
  if (is_string($last) && $last !== '') {
   $lastTs=strtotime($last);
   if ($lastTs !== false) $age=max(0,time()-$lastTs);
  }
  $grace=self::DEFAULT_GRACE_SECONDS;
  $stale=$age === null ? true : $age > ($expected + $grace);
  return [
   'command'=>$row['command'] ?? '',
   'expected_interval_seconds'=>$expected,
   'last_run_at'=>$last,
   'age_seconds'=>$age,
   'stale'=>$stale,
   'known'=>false,
   'note'=>null,
  ];
 }
}