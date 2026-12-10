<?php

namespace App\Libraries;

/**
 * Utilitas pohon (hierarki) untuk unit kerja dan jabatan.
 */
class OrgTree
{
    /**
     * Meratakan baris berinduk (id, parent) menjadi urutan pohon dengan kedalaman.
     * Aman terhadap data siklik (node yang sudah dikunjungi dilewati; node yatim ditaruh di akar).
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>> baris asli + kunci 'depth'
     */
    public static function flatten(array $rows, string $parentKey): array
    {
        $byId     = [];
        $children = [];
        foreach ($rows as $r) {
            $byId[(int) $r['id']] = $r;
        }
        foreach ($rows as $r) {
            $p = $r[$parentKey] !== null ? (int) $r[$parentKey] : 0;
            if ($p === 0 || ! isset($byId[$p]) || $p === (int) $r['id']) {
                $p = 0;
            }
            $children[$p][] = (int) $r['id'];
        }

        $out     = [];
        $visited = [];
        $walk    = static function (int $parent, int $depth) use (&$walk, &$out, &$visited, $children, $byId): void {
            foreach ($children[$parent] ?? [] as $id) {
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $out[]        = $byId[$id] + ['depth' => $depth];
                $walk($id, $depth + 1);
            }
        };
        $walk(0, 0);

        // Node yang hanya terjangkau lewat siklus: tampilkan di akar agar tidak hilang
        foreach ($byId as $id => $row) {
            if (! isset($visited[$id])) {
                $visited[$id] = true;
                $out[]        = $row + ['depth' => 0];
                $walk($id, 1);
            }
        }

        return $out;
    }

    /**
     * Seluruh keturunan sebuah node (tanpa node itu sendiri).
     *
     * @param array<int,int|null> $parentById id => id induk
     * @return list<int>
     */
    public static function descendants(array $parentById, int $rootId): array
    {
        $found = [];
        $queue = [$rootId];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($parentById as $id => $parent) {
                if ($parent === $current && ! in_array($id, $found, true) && $id !== $rootId) {
                    $found[] = $id;
                    $queue[] = $id;
                }
            }
        }

        return $found;
    }
}