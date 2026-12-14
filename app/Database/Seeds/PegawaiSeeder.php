<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;

/**
 * Data pegawai contoh dengan nama acak (fiktif) — 36 pegawai.
 *
 * Struktur jabatan, golongan, jenis kepegawaian, dan tanggal pengangkatan
 * mengikuti susunan tipikal pengadilan tingkat pertama (Ketua, Hakim,
 * Panitera, Panitera Muda, Panitera Pengganti, Jurusita, Sekretaris,
 * Kepala Subbagian, serta jabatan fungsional/pelaksana pendukung), tetapi
 * seluruh nama, gelar, dan NIP adalah data sintetis acak — BUKAN pegawai
 * nyata. Unit kerja dan jabatan generik dibuat oleh seeder ini sendiri
 * (idempoten, dilewati bila sudah ada), sehingga seeder ini mandiri dan
 * tidak bergantung pada seeder organisasi lain. Dipakai untuk
 * pengembangan/demo dan pengujian alur.
 *
 * Cara menjalankan:
 *     php spark db:seed PegawaiSeeder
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
class PegawaiSeeder extends Seeder
{
    /** Unit generik yang dibuat bila belum ada: kode => [nama, kode induk]. */
    private array $orgUnits = [
        'SATKER'                   => ['Satuan Kerja', null],
        'KEPANITERAAN'             => ['Kepaniteraan', 'SATKER'],
        'KEPANITERAAN_PERMOHONAN'  => ['Kepaniteraan Muda Permohonan', 'KEPANITERAAN'],
        'KEPANITERAAN_GUGATAN'     => ['Kepaniteraan Muda Gugatan', 'KEPANITERAAN'],
        'KEPANITERAAN_HUKUM'       => ['Kepaniteraan Muda Hukum', 'KEPANITERAAN'],
        'KESEKRETARIATAN'          => ['Kesekretariatan', 'SATKER'],
        'SUBBAG_PTIP'              => ['Subbagian Perencanaan, Teknologi Informasi, dan Pelaporan', 'KESEKRETARIATAN'],
        'SUBBAG_KEPEGAWAIAN'       => ['Subbagian Kepegawaian, Organisasi, dan Tata Laksana', 'KESEKRETARIATAN'],
        'SUBBAG_UMUM_KEUANGAN'     => ['Subbagian Umum dan Keuangan', 'KESEKRETARIATAN'],
    ];

    /** Jabatan generik yang dibuat bila belum ada: kode => [nama, kode unit, kode atasan, pimpinan unit?, eselon, urutan]. */
    private array $orgPositions = [
        'KETUA'                 => ['Ketua', 'SATKER', null, 1, 'JF', 1],
        'WAKIL_KETUA'           => ['Wakil Ketua', 'SATKER', 'KETUA', 0, 'JF', 2],
        'HAKIM'                 => ['Hakim', 'SATKER', 'KETUA', 0, 'JF', 3],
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
        ['nip' => '197203151998032001', 'full_name' => 'Siti Rahmawati', 'front_title' => null, 'back_title' => 'S.Ag., S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'KETUA', 'rank_grade' => 'Pembina Utama Muda (IV/c)', 'appointment_date' => '1998-03-01', 'system_role' => 'approver'],
        ['nip' => '198105122009021002', 'full_name' => 'Dedi Suprianto', 'front_title' => null, 'back_title' => 'S.Kom., S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'SEKRETARIS', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2009-02-01', 'system_role' => 'employee'],
        ['nip' => '199001201212121003', 'full_name' => 'Fitri Handayani', 'front_title' => null, 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'PANITERA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '196502281991032004', 'full_name' => 'Hj. Nurhayati', 'front_title' => 'Dra.', 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1991-03-01', 'system_role' => 'employee'],
        ['nip' => '196804151989031046', 'full_name' => 'Bambang Sutrisno', 'front_title' => 'Drs.', 'back_title' => 'M.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1989-03-01', 'system_role' => 'employee'],
        ['nip' => '196911231992031065', 'full_name' => 'Rudi Hartono', 'front_title' => 'Drs.', 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1992-03-01', 'system_role' => 'employee'],
        ['nip' => '197007081994031005', 'full_name' => 'Agus Salim', 'front_title' => 'Drs.', 'back_title' => null, 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina Utama Madya (IV/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198506172009042010', 'full_name' => 'Lilis Suryani', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'HAKIM', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2009-04-01', 'system_role' => 'employee'],
        ['nip' => '198211112009041003', 'full_name' => 'Yusuf Arifin', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_HUKUM', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2009-04-01', 'system_role' => 'employee'],
        ['nip' => '197509241994031004', 'full_name' => 'Sri Wahyuni', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_PERMOHONAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198703052012121003', 'full_name' => 'Eko Prasetyo', 'front_title' => null, 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'PANMUD_GUGATAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '197111082006041001', 'full_name' => 'Herman Wijaya', 'front_title' => null, 'back_title' => 'S.Ag., S.H., M.A.P.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_UMUM_KEUANGAN', 'rank_grade' => 'Pembina (IV/a)', 'appointment_date' => '2006-04-01', 'system_role' => 'employee'],
        ['nip' => '198009142006041001', 'full_name' => 'Dewi Lestari', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_PTIP', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2006-04-01', 'system_role' => 'employee'],
        ['nip' => '197905202014082001', 'full_name' => 'Wati Puspita', 'front_title' => null, 'back_title' => 'S.Ag.', 'employment_type' => 'PNS', 'position_code' => 'KASUBAG_KEPEGAWAIAN', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2014-08-01', 'system_role' => 'hr_verifier'],
        ['nip' => '198302182012121001', 'full_name' => 'Fajar Ramadhan', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'PANITERA_PENGGANTI', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2012-12-01', 'system_role' => 'employee'],
        ['nip' => '197610032014081001', 'full_name' => 'Hasan Basri', 'front_title' => null, 'back_title' => 'S.H., M.H.', 'employment_type' => 'PNS', 'position_code' => 'PANITERA_PENGGANTI', 'rank_grade' => 'Penata (III/c)', 'appointment_date' => '2014-08-01', 'system_role' => 'employee'],
        ['nip' => '197209271994031003', 'full_name' => 'Joko Santoso', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '1994-03-01', 'system_role' => 'employee'],
        ['nip' => '198108192005011006', 'full_name' => 'Rina Marlina', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Tingkat I (III/d)', 'appointment_date' => '2005-01-01', 'system_role' => 'employee'],
        ['nip' => '197708142014082001', 'full_name' => 'Supriyadi', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata (III/c)', 'appointment_date' => '2014-08-01', 'system_role' => 'employee'],
        ['nip' => '198404182009122003', 'full_name' => 'Tuti Alawiyah', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PNS', 'position_code' => 'JURUSITA', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2009-12-01', 'system_role' => 'employee'],
        ['nip' => '199511292020121006', 'full_name' => 'Rizky Pratama', 'front_title' => null, 'back_title' => 'S.Kom.', 'employment_type' => 'PNS', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2020-12-01', 'system_role' => 'employee'],
        ['nip' => '199904072024052002', 'full_name' => 'Maya Kusuma', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2024-05-01', 'system_role' => 'employee'],
        ['nip' => '200001172024052002', 'full_name' => 'Nadia Safitri', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2024-05-01', 'system_role' => 'employee'],
        ['nip' => '199602112025061006', 'full_name' => 'Ilham Akbar', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PNS', 'position_code' => 'ANALIS_PERKARA_PERADILAN', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '199309012022032008', 'full_name' => 'Dian Permata', 'front_title' => null, 'back_title' => 'S.Tr.A.B.', 'employment_type' => 'PNS', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'Penata Muda (III/a)', 'appointment_date' => '2022-03-01', 'system_role' => 'employee'],
        ['nip' => '199807202020122001', 'full_name' => 'Wulan Dari', 'front_title' => null, 'back_title' => 'A.Md.A.B.', 'employment_type' => 'PNS', 'position_code' => 'ARSIPARIS_TERAMPIL', 'rank_grade' => 'Pengatur Tingkat I (II/d)', 'appointment_date' => '2020-12-01', 'system_role' => 'employee'],
        ['nip' => '199603082025062011', 'full_name' => 'Alya Rahmadani', 'front_title' => null, 'back_title' => 'A.Md.', 'employment_type' => 'PNS', 'position_code' => 'DOKUMENTALIS_HUKUM', 'rank_grade' => 'Pengatur (II/c)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '200005202025062021', 'full_name' => 'Putri Ayu Lestari', 'front_title' => null, 'back_title' => 'A.Md.A.B.', 'employment_type' => 'PNS', 'position_code' => 'DOKUMENTALIS_HUKUM', 'rank_grade' => 'Pengatur (II/c)', 'appointment_date' => '2025-06-01', 'system_role' => 'employee'],
        ['nip' => '197802252025211011', 'full_name' => 'Bagus Wijayanto', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '198504052025211057', 'full_name' => 'Rudi Hermawan', 'front_title' => null, 'back_title' => 'S.H.I.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '198712102025211055', 'full_name' => 'Umar Farouk', 'front_title' => null, 'back_title' => 'S.H.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '199009012025212058', 'full_name' => 'Zahra Ananda', 'front_title' => null, 'back_title' => 'S.Sy.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '199611102025211046', 'full_name' => 'Fikri Hidayat', 'front_title' => null, 'back_title' => 'S.Kom.', 'employment_type' => 'PPPK', 'position_code' => 'PENATA_LAYANAN_OPERASIONAL', 'rank_grade' => 'IX (IX/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197412042025211010', 'full_name' => 'Dedi Kurniawan', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'OPERATOR_LAYANAN_OPERASIONAL', 'rank_grade' => 'V (V/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197512172025211017', 'full_name' => 'Slamet Riyadi', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'OPERATOR_LAYANAN_OPERASIONAL', 'rank_grade' => 'V (V/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
        ['nip' => '197312312025211101', 'full_name' => 'Kardi Samiun', 'front_title' => null, 'back_title' => null, 'employment_type' => 'PPPK', 'position_code' => 'PENGELOLA_UMUM_OPERASIONAL', 'rank_grade' => 'I (I/)', 'appointment_date' => '2025-01-01', 'system_role' => 'employee'],
    ];

    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();

        [$addedUnit, $addedOrgPos] = $this->ensureOrganization($now);
        $addedPos = $this->ensurePositions($now);
        [$addedEmp, $skippedEmp] = $this->ensureEmployees($now);

        $this->db->transComplete();

        $msg = "Pegawai contoh (nama acak): {$addedEmp} ditambahkan, {$skippedEmp} sudah ada (dilewati), {$addedUnit} unit, " . ($addedOrgPos + $addedPos) . ' jabatan baru dibuat.';
        if (is_cli()) {
            CLI::write($msg, 'green');
        } else {
            log_message('info', $msg);
        }
    }

    /** @return array{0:int,1:int} [unit baru, jabatan generik baru] */
    private function ensureOrganization(string $now): array
    {
        $unitIds = [];
        $addedUnit = 0;
        foreach ($this->orgUnits as $code => [$name, $parentCode]) {
            $row = $this->db->table('work_units')->where('code', $code)->get()->getRowArray();
            if ($row) {
                $unitIds[$code] = (int) $row['id'];
                continue;
            }
            $this->db->table('work_units')->insert([
                'parent_work_unit_id' => $parentCode !== null ? ($unitIds[$parentCode] ?? null) : null,
                'code'                => $code,
                'name'                => $name,
                'is_active'           => 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $unitIds[$code] = (int) $this->db->insertID();
            $addedUnit++;
        }

        $posIds = [];
        foreach ($this->db->table('positions')->select('id, code')->get()->getResultArray() as $p) {
            $posIds[$p['code']] = (int) $p['id'];
        }

        $addedPos = 0;
        foreach ($this->orgPositions as $code => [$name, $unitCode, $parentCode, $isHead, $echelon, $order]) {
            if (isset($posIds[$code]) || ! isset($unitIds[$unitCode])) {
                continue;
            }
            $this->db->table('positions')->insert([
                'parent_position_id'          => $parentCode !== null ? ($posIds[$parentCode] ?? null) : null,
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
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $posIds[$code] = (int) $this->db->insertID();
            $addedPos++;
        }

        return [$addedUnit, $addedPos];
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
