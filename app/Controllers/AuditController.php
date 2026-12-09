<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use Config\Database;

class AuditController extends Controller
{
    private const PER_PAGE = 50;

    public function index()
    {
        helper(['url']);

        $action = trim((string) ($this->request->getGet('action') ?? ''));
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));

        $db      = Database::connect();
        $builder = $db->table('audit_logs');
        if ($action !== '') {
            $builder->like('action', $action, 'after');
        }

        $total = (int) $builder->countAllResults(false);
        $rows  = $builder->orderBy('id', 'DESC')
            ->limit(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get()
            ->getResultArray();

        return view('panel/audit/index', [
            'title'       => 'Log Audit — Tata Kelola',
            'pageHeading' => 'Log Audit',
            'activeMenu'  => 'audit',
            'rows'        => $rows,
            'action'      => $action,
            'page'        => $page,
            'pages'       => max(1, (int) ceil($total / self::PER_PAGE)),
            'total'       => $total,
        ]);
    }
}