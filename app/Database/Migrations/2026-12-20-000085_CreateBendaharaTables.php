<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul Potongan Bendahara — penghasilan & cicilan/pinjaman pegawai.
 * Tanpa approval berjenjang (bendahara berwenang penuh).
 *
 * - bendahara_income_types: katalog sumber penghasilan CUSTOM (gaji, uang
 *   makan, tunjangan kinerja, + tambahan bebas bendahara); tanpa seeder.
 * - bendahara_employee_incomes: isian penghasilan per pegawai per bulan
 *   (unik employee+type+tahun+bulan); kosong tidak menghapus baris lama.
 * - bendahara_loans: pinjaman/kredit per pegawai — nomor CK-{tahun}-{urut4}
 *   internal per tahun pembuatan (unik, terkunci); kreditur teks bebas + jenis
 *   kurasi (koperasi/bank/lainnya); jumlah cicilan custom; angsuran per baris
 *   otomatis = pokok / jumlah (sisa pembulatan di cicilan awal); status
 *   aktif → lunas (bisa lewat pelunasan lebih awal).
 * - bendahara_loan_installments: jadwal N baris saat pinjaman dibuat
 *   (jatuh tempo = bulan mulai + i - 1); status jatuh_tempo → terpotong /
 *   ditangguh (alasan wajib, geser jatuh tempo) / dilunasi (pelunasan).
 */
class CreateBendaharaTables extends Migration
{
    public function up()
    {
        // 1. Katalog tipe penghasilan (custom per satker).
        if (! $this->db->tableExists('bendahara_income_types')) {
            $this->forge->addField([
                'id'          => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'name'        => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'comment'    => 'Nama sumber penghasilan (unik): Gaji, Uang Makan, Tunjangan Kinerja, dll.',
                ],
                'is_active'   => [
                    'type'    => 'TINYINT',
                    'constraint' => 1,
                    'default' => 1,
                ],
                'sort_order'  => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'notes'       => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'created_at'  => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'  => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('name');
            $this->forge->createTable('bendahara_income_types');
        }

        // 2. Isian penghasilan per pegawai per bulan.
        if (! $this->db->tableExists('bendahara_employee_incomes')) {
            $this->forge->addField([
                'id'             => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'employee_id'    => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'income_type_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'period_year'    => ['type' => 'SMALLINT'],
                'period_month'   => ['type' => 'TINYINT'],
                'amount'         => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'comment'    => 'Jumlah penghasilan bulan itu (Rupiah)',
                ],
                'note'           => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'created_at'     => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'     => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['employee_id', 'income_type_id', 'period_year', 'period_month'], 'uq_income_per_periode');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE', 'fk_bendahara_incomes_employee');
            $this->forge->addForeignKey('income_type_id', 'bendahara_income_types', 'id', 'CASCADE', 'CASCADE', 'fk_bendahara_incomes_type');
            $this->forge->createTable('bendahara_employee_incomes');
        }

        // 3. Pinjaman / kredit per pegawai.
        if (! $this->db->tableExists('bendahara_loans')) {
            $this->forge->addField([
                'id'                 => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'loan_number'        => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'comment'    => 'CK-{tahun}-{urut4}; unik & terkunci setelah dibuat',
                ],
                'employee_id'        => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'creditor_type'      => [
                    'type'       => 'ENUM',
                    'constraint' => ['koperasi', 'bank', 'lainnya'],
                    'default'    => 'lainnya',
                ],
                'creditor_name'      => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'comment'    => 'Nama kreditur bebas: KOPKOP, Bank Mandiri, dsb.',
                ],
                'purpose'            => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'principal'          => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'comment'    => 'Pokok pinjaman',
                ],
                'installment_count'  => [
                    'type'    => 'INT',
                    'comment' => 'Jumlah cicilan (custom, >= 1)',
                ],
                'installment_amount' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'comment'    => 'Angsuran per bulan = pokok / jumlah (sisa di cicilan awal)',
                ],
                'start_year'         => ['type' => 'SMALLINT'],
                'start_month'        => ['type' => 'TINYINT'],
                'status'             => [
                    'type'    => 'ENUM',
                    'constraint' => ['aktif', 'lunas'],
                    'default' => 'aktif',
                ],
                'paid_off_at'        => ['type' => 'DATETIME', 'null' => true],
                'notes'              => ['type' => 'TEXT', 'null' => true],
                'created_by'         => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'comment'    => 'users.id pembuat (snapshot nama di audit)',
                ],
                'created_at'         => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'         => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('loan_number');
            $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE', 'fk_bendahara_loans_employee');
            $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE', 'fk_bendahara_loans_creator');
            $this->forge->createTable('bendahara_loans');
        }

        // 4. Jadwal angsuran per pinjaman.
        if (! $this->db->tableExists('bendahara_loan_installments')) {
            $this->forge->addField([
                'id'                => [
                    'type'           => 'BIGINT',
                    'constraint'     => 20,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'loan_id'           => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                ],
                'installment_number' => [
                    'type'    => 'INT',
                    'comment' => 'Urutan ke-1..N',
                ],
                'due_year'          => ['type' => 'SMALLINT'],
                'due_month'         => ['type' => 'TINYINT'],
                'amount'            => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                ],
                'status'            => [
                    'type'    => 'ENUM',
                    'constraint' => ['jatuh_tempo', 'terpotong', 'ditangguh', 'dilunasi'],
                    'default' => 'jatuh_tempo',
                ],
                'postpone_reason'   => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'comment'    => 'Alasan penangguhan (wajib saat ditangguh)',
                ],
                'postponed_at'      => ['type' => 'DATETIME', 'null' => true],
                'deducted_year'     => ['type' => 'SMALLINT', 'null' => true],
                'deducted_month'    => ['type' => 'TINYINT', 'null' => true],
                'deducted_at'       => ['type' => 'DATETIME', 'null' => true],
                'created_at'        => ['type' => 'TIMESTAMP', 'null' => true],
                'updated_at'        => ['type' => 'TIMESTAMP', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['loan_id', 'installment_number'], 'uq_installment_per_loan');
            $this->forge->addForeignKey('loan_id', 'bendahara_loans', 'id', 'CASCADE', 'CASCADE', 'fk_bendahara_installments_loan');
            $this->forge->createTable('bendahara_loan_installments');
        }
    }

    public function down()
    {
        foreach (['bendahara_loan_installments', 'bendahara_loans', 'bendahara_employee_incomes', 'bendahara_income_types'] as $table) {
            if ($this->db->tableExists($table)) {
                $this->forge->dropTable($table, true);
            }
        }
    }
}