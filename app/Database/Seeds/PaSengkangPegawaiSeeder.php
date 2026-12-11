<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Data pegawai Pengadilan Agama Sengkang dari halaman absensi SIMTEPA
 * (share/data_pegawai/absen) per 2026-12-11 — 36 pegawai: nama+gelar, NIP,
 * jabatan, golongan.
 *
 * Cara menjalankan (setelah PaSengkangOrganizationSeeder):
 *     php spark db:seed PaSengkangPegawaiSeeder
 *
 * Aman dijalankan berulang: pegawai yang NIP-nya sudah ada DILEWATI
 * (tidak ditimpa), jabatan fungsional/pelaksana yang belum ada dibuat
 * otomatis. Seeder ini TIDAK membuat akun login (tabel users) — akun
 * dibuat menyusul per pegawai bila diperlukan.
 *
 * Catatan pengisian:
 *   - appointment_date diturunkan dari segmen TMT (YYYYMM) pada NIP;
 *     baris bertanda di kode sumber data dengan segmen tak wajar memakai
 *     1 Januari tahun tsb — koreksi lewat menu Pegawai bila perlu.
 *   - employment_type PPPK untuk golongan romawi (IX/, V/, I/), sisanya PNS.
 *   - system_role: Ketua = approver, Kasubbag Kepegawaian = hr_verifier.
 */
class PaSengkangPegawaiSeeder extends Seeder
{
    /** Jabatan baru yang dibuat bila belum ada: kode, nama, kode unit, kode jabatan atasan, eselon, urutan. */
    private array $newPositions = [
        ['ANALIS_PERKARA_PERADILAN', 'Analis Perkara Peradilan', 'KEPANITERAAN', 'PANITERA', 'JF', 15],
        ['DOKUMENTALIS_HUKUM', 'Dokumentalis Hukum', 'KEPANITERAAN_HUKUM', 'PANMUD_HUKUM', 'JF', 16],
        ['PENATA_LAYANAN_OPERASIONAL', 'Penata Layanan Operasional', 'KESEKRETARIATAN', 'SEKRETARIS', 'JF', 17],
        ['OPERATOR_LAYANAN_OPERASIONAL', 'Operator Layanan Operasional', 'KESEKRETARIATAN', 'SEKRETARIS', 'Pelaksana', 18],
        ['PENGELOLA_UMUM_OPERASIONAL', 'Pengelola Umum Operasional', 'KESEKRETARIATAN', 'SEKRETARIS', 'Pelaksana', 19],
        ['ARSIPARIS_TERAMPIL', 'Arsiparis Terampil', 'SUBBAG_UMUM_KEUANGAN', 'KASUBAG_UMUM_KEUANGAN', 'JF', 20],
    ];

    /** @var array<int, array<string, string|null>> */
    private array $employees = [
        ['nip' => '197407181999032002', 'full_name' => 'Irmawati', 'front_title' => null, 'back_title' => 'S.Ag., S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'KETUA', 'rank_grade' => 'Pembina Utama Muda (IV/c)', 'appointment_date' => '1999-03-01', 'system_role' => 'approver'],
        ['nip' => '198002082009041002', 'full_name' => 'Kaharuddin', 'front_title' => null, 'back_title' => 'S.Kom., S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'SEKRETARIS', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2009-04-01', 'system_role' => 'employee'],
        ['nip' => '199005182012121004', 'full_name' => 'Muhammad Ridwan', 'front_title' => null, 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'PANITERA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '196212291991032004', 'full_name' => 'Rudianah Halim', 'front_title' => 'Dra.', 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1991-03-01', 'system_role' => 'employee'],
        ['nip' => '196312311989031046', 'full_name' => 'Rusli M', 'front_title' => 'Drs.', 'back_title' => 'M.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1989-03-01', 'system_role' => 'employee'],
        ['nip' => '196512311992031065', 'full_name' => 'Abd. Pakih', 'front_title' => 'Drs.', 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1992-03-01', 'system_role' => 'employee'],
        ['nip' => '196806051994031005', 'full_name' => 'Andi Zainuddin', 'front_title' => 'Drs', 'back_title' => null, 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198412302009042010', 'full_name' => 'Hilmah Ismail', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2009-04-01', 'system_role' => 'employee'],
        ['nip' => '198210112009041003', 'full_name' => 'Muhamad Nawir', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_HUKUM', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2009-04-01', 'system_role' => 'employee'],
        ['nip' => '197407271994031004', 'full_name' => 'Haryadi', 'front_title' => null, 'back_title' => 'SH', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_PERMOHONAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198606232012121003', 'full_name' => 'Tomi Pramana Putra', 'front_title' => null, 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_GUGATAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '197005122006041001', 'full_name' => 'Marzuki Mekka', 'front_title' => null, 'back_title' => 'S.Ag., S.H., M.A.P.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_UMUM_KEUANGAN', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2006-04-01', 'system_role' => 'employee'],
        ['nip' => '198612102006041001', 'full_name' => 'Ananto Widagdo', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_PTIP', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2006-04-01', 'system_role' => 'employee'],
        ['nip' => '197805242014082001', 'full_name' => 'Khayrul Bariyyah', 'front_title' => null, 'back_title' => 'S.Ag.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_KEPEGAWAIAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2014-08-01', 'system_role' => 'hr_verifier'],
        ['nip' => '198004152012121001', 'full_name' => 'Sarifuddin', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'PANITERA_PENGGANTI', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '197408152014081001', 'full_name' => 'Hasbullah', 'front_title' => null, 'back_title' => 'S.H.M.H', 'employment_type' => 'PNS', 'position_code' => 'PANITERA_PENGGANTI', 'rank_grade' => 'Penata (III/c)', 'appointment_date' => '2014-08-01', 'system_role' => 'employee'],
        ['nip' => '197012021994031003', 'full_name' => 'Gusti Hasan', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198105012005011006', 'full_name' => 'Muhammad Ilham', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2005-01-01', 'system_role' => 'employee'],
        ['nip' => '197609112014082001', 'full_name' => 'Suharniati', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata (III/c)', 'appointment_date' => '2014-08-01', 'system_role' => 'employee'],
        ['nip' => '198301082009122003', 'full_name' => 'Ekawati H', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2009-12-01', 'system_role' => 'employee'],
        ['nip' => '199511292020121006', 'full_name' => 'Andi Muhammad Dirham Dewantara', 'front_title' => null, 'back_title' => 'S.Kom', 'employment_type' => 'PNS', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2020-12-01', 'system_role' => 'employee'],
        ['nip' => '199904072024052002', 'full_name' => 'Apriani Novita', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2024-05-01', 'system_role' => 'employee'],
        ['nip' => '200001172024052002', 'full_name' => 'Sitti Aisyah Achmad', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2024-05-01', 'system_role' => 'employee'],
        ['nip' => '199602112025061006', 'full_name' => 'Husran', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '199309012022032008', 'full_name' => 'Nuratifa', 'front_title' => null, 'back_title' => 'S.Tr.A.B.', 'employment_type' => 'PNS', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2022-03-01', 'system_role' => 'employee'],
        ['nip' => '199807202020122001', 'full_name' => 'Pertiwi Saraswati', 'front_title' => null, 'back_title' => 'A.Md.A.B.', 'employment_type' => 'PNS', 'position_code' => 'ARSIPARIS_TERAMPIL', 'rank_grade' => 'Pengatur Tingkat I (II/d)', 'appointment_date' => '2020-12-01', 'system_role' => 'employee'],
        ['nip' => '199603082025062011', 'full_name' => 'Sarah Nurul Lathifah Masbah', 'front_title' => null, 'back_title' => 'A.Md.', 'employment_type' => 'PNS', 'position_code' => 'DOKUMENTALIS_HUKUM', 'rank_grade' => 'Pengatur (II/c)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '200005202025062021', 'full_name' => 'Nurul Fadilah', 'front_title' => null, 'back_title' => 'A.Md.A.B.', 'employment_type' => 'PNS', 'position_code' => 'DOKUMENTALIS_HUKUM', 'rank_grade' => 'Pengatur (II/c)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '197802252025211011', 'full_name' => 'Prawansyah', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '198504052025211057', 'full_name' => 'Muhammad Aknis', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '198712102025211055', 'full_name' => 'Misbahuddin', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '199009012025212058', 'full_name' => 'Amirah Husein', 'front_title' => null, 'back_title' => 'S.Sy.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '199611102025211046', 'full_name' => 'Abdul Faiz', 'front_title' => null, 'back_title' => 'S.Kom.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197412042025211010', 'full_name' => 'Anto', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'OPERATOR_LAYANAN_OPERASIONAL', 'rank_grade' => 'V (V/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197512172025211017', 'full_name' => 'Wahidin', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'OPERATOR_LAYANAN_OPERASIONAL', 'rank_grade' => 'V (V/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197312312025211101', 'full_name' => 'Martang', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'PENGELOLA_UMUM_OPERASIONAL', 'rank_grade' => 'I (I/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
    ];

    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();

        $addedPos = $this->ensurePositions($now);
        [$addedEmp, $skippedEmp] = $this->ensureEmployees($now);

        $this->db->transComplete();

        $msg = "Pegawai PA Sengkang: {$addedEmp} ditambahkan, {$skippedEmp} sudah ada (dilewati), {$addedPos} jabatan baru dibuat.";
        if (is_cli()) {
            CLI::write($msg, 'green');
        } else {
            log_message('info', $msg);
        }
    }

    private function ensurePositions(string $now): int
    {
        $unitIds = [];
        foreach ($this->db->table('work_units')->select('id, code')->get()->getResultArray() as $u) {
            $unitIds[$u['code']] = (int) $u['id'];
        }
        $posIds = [];
        foreach ($this->db->table('positions')->select('id, code')->get()->getResultArray() as $p) {
            $posIds[$p['code']] = (int) $p['id'];
        }

        $added = 0;
        foreach ($this->newPositions as [$code, $name, $unitCode, $parentCode, $echelon, $order]) {
            if (isset($posIds[$code]) || ! isset($unitIds[$unitCode])) {
                continue;
            }
            $this->db->table('positions')->insert([
                'parent_position_id'          => $posIds[$parentCode] ?? null,
                'work_unit_id'                => $unitIds[$unitCode],
                'code'                        => $code,
                'name'                        => $name,
                'echelon_level'               => $echelon,
                'is_unit_head'                => 0,
                'is_delegated_leave_approver' => 0,
                'display_order'               => $order,
                'is_active'                   => 1,
                'created_at'                  => $now,
                'updated_at'                  => $now,
            ]);
            $posIds[$code] = (int) $this->db->insertID();
            $added++;
        }

        return $added;
    }

    /** @return array{0:int,1:int} [ditambahkan, dilewati] */
    private function ensureEmployees(string $now): array
    {
        $posIds = [];
        foreach ($this->db->table('positions')->select('id, code')->get()->getResultArray() as $p) {
            $posIds[$p['code']] = (int) $p['id'];
        }

        $added = 0;
        $skipped = 0;
        foreach ($this->employees as $emp) {
            $exists = $this->db->table('employees')->where('nip', $emp['nip'])->countAllResults() > 0;
            if ($exists) {
                $skipped++;
                continue;
            }

            $this->db->table('employees')->insert([
                'nip'               => $emp['nip'],
                'full_name'         => $emp['full_name'],
                'front_title'       => $emp['front_title'],
                'back_title'        => $emp['back_title'],
                'employment_type'   => $emp['employment_type'],
                'position_id'       => $posIds[$emp['position_code']] ?? null,
                'rank_grade'        => $emp['rank_grade'],
                'appointment_date'  => $emp['appointment_date'],
                'contract_end_date' => null,
                'photo_path'        => null,
                'system_role'       => $emp['system_role'],
                'is_active'         => 1,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $added++;
        }

        return [$added, $skipped];
    }
}
