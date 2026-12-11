<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $leaveTypes = [
            [
                'code'                             => 'CT',
                'name'                             => 'Cuti Tahunan',
                'applicable_to'                    => 'BOTH',
                'min_tenure_months'                => 12,
                'max_duration_days'                => null,
                'deducts_annual_quota'             => 1,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 0,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CB',
                'name'                             => 'Cuti Besar',
                'applicable_to'                    => 'PNS',
                'min_tenure_months'                => 60,
                'max_duration_days'                => 90,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 1,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CS',
                'name'                             => 'Cuti Sakit',
                'applicable_to'                    => 'BOTH',
                'min_tenure_months'                => 0,
                'max_duration_days'                => 365,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CM',
                'name'                             => 'Cuti Melahirkan',
                'applicable_to'                    => 'BOTH',
                'min_tenure_months'                => 0,
                'max_duration_days'                => 90,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CAP',
                'name'                             => 'Cuti Karena Alasan Penting',
                'applicable_to'                    => 'BOTH',
                'min_tenure_months'                => 0,
                'max_duration_days'                => 30,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CLTN',
                'name'                             => 'Cuti di Luar Tanggungan Negara',
                'applicable_to'                    => 'PNS',
                'min_tenure_months'                => 60,
                'max_duration_days'                => null,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
            [
                'code'                             => 'CHJ',
                'name'                             => 'Cuti Ibadah Haji PPPK',
                'applicable_to'                    => 'PPPK',
                'min_tenure_months'                => 0,
                'max_duration_days'                => 45,
                'deducts_annual_quota'             => 0,
                'blocks_current_year_annual_leave' => 0,
                'requires_attachment'              => 1,
                'is_active'                        => 1,
            ],
        ];

        foreach ($leaveTypes as $item) {
            $existing = $this->db->table('leave_types')
                ->where('code', $item['code'])
                ->get()
                ->getRowArray();

            if (! $existing) {
                $item['created_at'] = $now;
                $item['updated_at'] = $now;
                $this->db->table('leave_types')->insert($item);
            } else {
                $item['updated_at'] = $now;
                $this->db->table('leave_types')
                    ->where('id', (int) $existing['id'])
                    ->update($item);
            }
        }
    }
}