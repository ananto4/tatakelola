<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Struktur organisasi Pengadilan Agama Sengkang (unit kerja & jabatan).
 *
 * Dasar: susunan kepaniteraan dan kesekretariatan pengadilan tingkat pertama menurut
 * Peraturan Mahkamah Agung Nomor 7 Tahun 2015 (Panitera, tiga Panitera Muda, Panitera Pengganti,
 * Jurusita; Sekretaris dan tiga Kepala Subbagian), ditambah pimpinan dan hakim.
 *
 * Cara menjalankan (terpisah dari DatabaseSeeder agar tidak memengaruhi instansi lain):
 *     php spark db:seed PaSengkangOrganizationSeeder
 *
 * Aman dijalankan berulang: unit/jabatan yang kodenya sudah ada DILEWATI (tidak ditimpa),
 * sehingga perubahan yang sudah Anda lakukan lewat menu Unit & Jabatan tidak hilang.
 *
 * Yang perlu Anda sesuaikan setelah seeding (lihat SK / struktur resmi):
 *   - Eselon pada Panitera, Sekretaris, Panitera Muda, dan Kepala Subbagian (sengaja dikosongkan).
 *   - Jabatan Pelaksana (staf) per subbagian dan Panitera Pengganti/Jurusita sesuai kebutuhan.
 *   - Penanda "menerima delegasi PyB" (semua 0 secara bawaan).
 */
class PaSengkangOrganizationSeeder extends Seeder
{
    /** Isi bila ingin kelas pengadilan tampil pada nama (mis. 'I B'); kosong = tanpa kelas. */
    private const KELAS = '';

    public function run()
    {
        $now   = date('Y-m-d H:i:s');
        $nama  = 'Pengadilan Agama Sengkang' . (self::KELAS !== '' ? ' Kelas ' . self::KELAS : '');

        // kode => [nama, kode induk]
        $units = [
            'PA_SENGKANG'              => [$nama, null],
            'KEPANITERAAN'             => ['Kepaniteraan', 'PA_SENGKANG'],
            'KEPANITERAAN_PERMOHONAN'  => ['Kepaniteraan Muda Permohonan', 'KEPANITERAAN'],
            'KEPANITERAAN_GUGATAN'     => ['Kepaniteraan Muda Gugatan', 'KEPANITERAAN'],
            'KEPANITERAAN_HUKUM'       => ['Kepaniteraan Muda Hukum', 'KEPANITERAAN'],
            'KESEKRETARIATAN'          => ['Kesekretariatan', 'PA_SENGKANG'],
            'SUBBAG_PTIP'              => ['Subbagian Perencanaan, Teknologi Informasi, dan Pelaporan', 'KESEKRETARIATAN'],
            'SUBBAG_KEPEGAWAIAN'       => ['Subbagian Kepegawaian, Organisasi, dan Tata Laksana', 'KESEKRETARIATAN'],
            'SUBBAG_UMUM_KEUANGAN'     => ['Subbagian Umum dan Keuangan', 'KESEKRETARIATAN'],
        ];

        // kode => [nama, kode unit, kode jabatan atasan, pimpinan unit?, eselon/jenjang, urutan]
        // Atasan = jabatan yang menjadi atasan langsung pada alur persetujuan cuti.
        $positions = [
            'KETUA'                 => ['Ketua', 'PA_SENGKANG', null, 1, 'JF', 1],
            'WAKIL_KETUA'           => ['Wakil Ketua', 'PA_SENGKANG', 'KETUA', 0, 'JF', 2],
            'HAKIM'                 => ['Hakim', 'PA_SENGKANG', 'KETUA', 0, 'JF', 3],

            'PANITERA'              => ['Panitera', 'KEPANITERAAN', 'KETUA', 1, null, 4],
            'PANMUD_PERMOHONAN'     => ['Panitera Muda Permohonan', 'KEPANITERAAN_PERMOHONAN', 'PANITERA', 1, null, 5],
            'PANMUD_GUGATAN'        => ['Panitera Muda Gugatan', 'KEPANITERAAN_GUGATAN', 'PANITERA', 1, null, 6],
            'PANMUD_HUKUM'          => ['Panitera Muda Hukum', 'KEPANITERAAN_HUKUM', 'PANITERA', 1, null, 7],
            'PANITERA_PENGGANTI'    => ['Panitera Pengganti', 'KEPANITERAAN', 'PANITERA', 0, 'JF', 8],
            'JURUSITA'              => ['Jurusita', 'KEPANITERAAN', 'PANITERA', 0, 'JF', 9],
            'JURUSITA_PENGGANTI'    => ['Jurusita Pengganti', 'KEPANITERAAN', 'PANITERA', 0, 'JF', 10],

            'SEKRETARIS'            => ['Sekretaris', 'KESEKRETARIATAN', 'KETUA', 1, null, 11],
            'KASUBAG_PTIP'          => ['Kepala Subbagian Perencanaan, Teknologi Informasi, dan Pelaporan', 'SUBBAG_PTIP', 'SEKRETARIS', 1, null, 12],
            'KASUBAG_KEPEGAWAIAN'   => ['Kepala Subbagian Kepegawaian, Organisasi, dan Tata Laksana', 'SUBBAG_KEPEGAWAIAN', 'SEKRETARIS', 1, null, 13],
            'KASUBAG_UMUM_KEUANGAN' => ['Kepala Subbagian Umum dan Keuangan', 'SUBBAG_UMUM_KEUANGAN', 'SEKRETARIS', 1, null, 14],
        ];

        $unitIds = [];
        $posIds  = [];
        $added   = ['unit' => 0, 'jabatan' => 0];
        $skipped = [];

        $this->db->transStart();

        foreach ($units as $code => [$name, $parentCode]) {
            $row = $this->db->table('work_units')->where('code', $code)->get()->getRowArray();
            if ($row) {
                $unitIds[$code] = (int) $row['id'];
                $skipped[]      = "unit {$code}";

                continue;
            }

            $this->db->table('work_units')->insert([
                'parent_work_unit_id' => $parentCode !== null ? $unitIds[$parentCode] : null,
                'code'                => $code,
                'name'                => $name,
                'is_active'           => 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $unitIds[$code] = (int) $this->db->insertID();
            $added['unit']++;
        }

        foreach ($positions as $code => [$name, $unitCode, $parentCode, $isHead, $echelon, $order]) {
            $row = $this->db->table('positions')->where('code', $code)->get()->getRowArray();
            if ($row) {
                $posIds[$code] = (int) $row['id'];
                $skipped[]     = "jabatan {$code}";

                continue;
            }

            $this->db->table('positions')->insert([
                'parent_position_id'          => $parentCode !== null ? $posIds[$parentCode] : null,
                'work_unit_id'                => $unitIds[$unitCode],
                'code'                        => $code,
                'name'                        => $name,
                'echelon_level'               => $echelon,
                'is_unit_head'                => $isHead,
                'is_delegated_leave_approver' => 0,
                'display_order'               => $order,
                'orgchart_template'           => null,
                'orgchart_tags'               => null,
                'is_active'                   => 1,
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
            $posIds[$code] = (int) $this->db->insertID();
            $added['jabatan']++;
        }

        $this->db->transComplete();

        $msg = "Organisasi {$nama}: {$added['unit']} unit dan {$added['jabatan']} jabatan ditambahkan"
            . ($skipped !== [] ? ', ' . count($skipped) . ' sudah ada (dilewati).' : '.');

        if (is_cli()) {
            CLI::write($msg, 'green');
        } else {
            log_message('info', $msg);
        }
    }
}