<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use Config\Database;

/**
 * Struktur organisasi (pohon jabatan) - tampilan Hierarchical / Tree,
 * lengkap dengan pegawai yang menduduki tiap jabatan.
 * Dibatasi permission organization.manage (filter pada rute).
 */
class StrukturController extends Controller
{
    public function index()
    {
        helper(['url']);

        $db = Database::connect();

        $positions = $db->table('positions')
            ->where('is_active', 1)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $employees = $db->table('employees')
            ->select('id, nip, full_name, front_title, back_title, employment_type, photo_path, position_id')
            ->where('is_active', 1)
            ->where('position_id IS NOT NULL', null, false)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();

        return view('panel/organization/struktur', [
            'title'         => 'Struktur Organisasi — Tata Kelola',
            'pageHeading'   => 'Struktur Organisasi',
            'activeMenu'    => 'struktur',
            'orgTree'       => $this->buildTree($positions, $this->groupEmployees($employees)),
            'totalNodes'    => count($positions),
            'totalEmployee' => count($employees),
        ]);
    }

    /**
     * Kelompokkan pegawai per position_id.
     *
     * @param list<array<string,mixed>> $employees
     * @return array<int,list<array<string,mixed>>>
     */
    private function groupEmployees(array $employees): array
    {
        $map = [];

        foreach ($employees as $e) {
            $pid = (int) $e['position_id'];

            $name = trim(($e['front_title'] ?? '') . ' ' . ($e['full_name'] ?? ''));
            if (! empty($e['back_title'])) {
                $name .= ', ' . $e['back_title'];
            }

            $map[$pid][] = [
                'name'  => $name,
                'raw'   => (string) ($e['full_name'] ?? ''),
                'nip'   => (string) ($e['nip'] ?? ''),
                'type'  => (string) ($e['employment_type'] ?? ''),
                'photo' => (string) ($e['photo_path'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * Ubah baris posisi menjadi daftar root bersarang (boleh lebih dari satu root).
     *
     * @param list<array<string,mixed>>        $rows
     * @param array<int,list<array<string,mixed>>> $employeesByPosition
     * @return list<array<string,mixed>>
     */
    private function buildTree(array $rows, array $employeesByPosition): array
    {
        // Tahap 1: indeks semua node + catat induknya.
        $nodes    = [];
        $parentOf = [];

        foreach ($rows as $r) {
            $id = (int) ($r['id'] ?? 0);
            if ($id === 0) {
                continue;
            }

            $nodes[$id] = [
                'id'        => $id,
                'name'      => (string) ($r['name'] ?? ''),
                'code'      => (string) ($r['code'] ?? ''), // opsional
                'employees' => $employeesByPosition[$id] ?? [],
            ];

            $pid           = ! empty($r['parent_position_id']) ? (int) $r['parent_position_id'] : null;
            $parentOf[$id] = ($pid === $id) ? null : $pid;
        }

        // Tahap 2: peta anak + root.
        $childrenMap = [];
        $roots       = [];

        foreach ($nodes as $id => $_) {
            $pid = $parentOf[$id];
            if ($pid !== null && isset($nodes[$pid])) {
                $childrenMap[$pid][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        // Tahap 3: bangun pohon rekursif dengan perlindungan siklus.
        $visited = [];

        $build = function (int $id) use (&$build, &$nodes, &$childrenMap, &$visited): array {
            $visited[$id] = true;
            $node = $nodes[$id];
            $node['children'] = [];

            foreach ($childrenMap[$id] ?? [] as $cid) {
                if (! isset($visited[$cid])) {
                    $node['children'][] = $build($cid);
                }
            }

            return $node;
        };

        $tree = [];
        foreach ($roots as $id) {
            $tree[] = $build($id);
        }
        foreach ($nodes as $id => $_) {
            if (! isset($visited[$id])) {
                $tree[] = $build($id);
            }
        }

        return $tree;
    }
}