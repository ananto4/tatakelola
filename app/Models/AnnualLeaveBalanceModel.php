<?php

namespace App\Models;

use CodeIgniter\Model;

class AnnualLeaveBalanceModel extends Model
{
    protected $table            = 'annual_leave_balances';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employee_id',
        'leave_year',
        'current_year_quota',
        'previous_year_remaining',
        'two_years_ago_remaining',
        'is_prev_year_postponed',
        'is_two_years_ago_postponed',
        'used_current_year',
        'used_previous_year',
        'used_two_years_ago',
        'max_annual_usage_cap',
    ];

    protected array $casts = [
        'id'                         => 'integer',
        'employee_id'                => 'integer',
        'leave_year'                 => 'integer',
        'current_year_quota'         => 'integer',
        'previous_year_remaining'    => 'integer',
        'two_years_ago_remaining'    => 'integer',
        'is_prev_year_postponed'     => 'boolean',
        'is_two_years_ago_postponed' => 'boolean',
        'used_current_year'          => 'integer',
        'used_previous_year'         => 'integer',
        'used_two_years_ago'         => 'integer',
        'max_annual_usage_cap'       => 'integer',
    ];

    public function getAvailableDays(array $balance): int
    {
        $n2 = max(0, (int) $balance['two_years_ago_remaining'] - (int) $balance['used_two_years_ago']);
        $n1 = max(0, (int) $balance['previous_year_remaining'] - (int) $balance['used_previous_year']);
        $n  = max(0, (int) $balance['current_year_quota'] - (int) $balance['used_current_year']);

        $totalUsed = (int) $balance['used_two_years_ago']
            + (int) $balance['used_previous_year']
            + (int) $balance['used_current_year'];

        $remainingCap = max(0, (int) $balance['max_annual_usage_cap'] - $totalUsed);

        return min($n2 + $n1 + $n, $remainingCap);
    }
}