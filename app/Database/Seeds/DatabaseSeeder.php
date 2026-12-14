<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // Sengaja TIDAK membuat akun login bawaan: akun admin production
        // hanya berasal dari wizard instalasi (InstallSeeder). UserSeeder
        // dan PegawaiSeeder telah dihapus dari proyek.
        $this->call('LeaveTypeSeeder');
        $this->call('OrganisasiSeeder');
    }
}