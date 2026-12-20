<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tambah kolom timestamp (created_at/updated_at) pada renja_matrices agar
 * konsisten dengan RenjaMatrixModel::$useTimestamps = true. Migrasi 000077
 * sempat membuat tabel tanpa kolom ini — perbaiki di sini supaya audit
 * waktu pembuatan/perubahan matriks tercatat.
 */
class AddRenjaMatrixTimestamps extends Migration
{
    public function up(): void
    {
        if ($this->db->fieldExists('created_at', 'renja_matrices')) {
            return;
        }
        $this->forge->addColumn('renja_matrices', [
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
    }

    public function down(): void
    {
        if (! $this->db->fieldExists('created_at', 'renja_matrices')) {
            return;
        }
        $this->forge->dropColumn('renja_matrices', ['created_at', 'updated_at']);
    }
}
