<?= $this->extend('layouts/panel') ?>

<?= $this->section('content') ?>

<?php if (empty($orgTree)): ?>
    <div class="alert alert-warning" role="alert">
        Tidak ada jabatan aktif yang tersedia.
    </div>
<?php else: ?>

<style>
    .org-card-wrap { --org-line:#b8c2cc; --org-gap:24px; }
    .org-toolbar { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-bottom:.9rem; }
    .org-toolbar input[type=search] {
        flex:1 1 220px; max-width:320px; padding:.45rem .7rem;
        border:1px solid #cbd5e1; border-radius:8px; font-size:.9rem;
    }
    .org-toolbar button {
        padding:.42rem .8rem; border:1px solid #cbd5e1; background:#fff;
        border-radius:8px; cursor:pointer; font-size:.85rem;
    }
    .org-toolbar button:hover { background:#f1f5f9; }
    .org-meta { margin-left:auto; font-size:.8rem; color:#64748b; }

    .org-viewport { overflow:auto; padding:1.25rem .5rem 2.5rem; border:1px solid #e2e8f0; border-radius:12px; background:#f8fafc; }
    .org-scale { transform-origin: top center; transition: transform .15s ease; width:max-content; min-width:100%; margin:0 auto; }

    .org-tree ul { display:flex; justify-content:center; margin:0; padding:var(--org-gap) 0 0; position:relative; }
    .org-tree > ul { padding-top:0; }
    .org-tree li { list-style:none; position:relative; display:flex; flex-direction:column; align-items:center; padding:var(--org-gap) 10px 0; }

    .org-tree li::before, .org-tree li::after {
        content:''; position:absolute; top:0; right:50%; width:50%; height:var(--org-gap);
        border-top:2px solid var(--org-line);
    }
    .org-tree li::after { right:auto; left:50%; border-left:2px solid var(--org-line); }
    .org-tree li:only-child { padding-top:0; }
    .org-tree li:only-child::before, .org-tree li:only-child::after { display:none; }
    .org-tree li:first-child::before, .org-tree li:last-child::after { border:0 none; }
    .org-tree li:last-child::before { border-right:2px solid var(--org-line); border-radius:0 8px 0 0; }
    .org-tree li:first-child::after { border-radius:8px 0 0 0; }

    .org-tree ul ul::before {
        content:''; position:absolute; top:0; left:50%; height:var(--org-gap);
        border-left:2px solid var(--org-line);
    }

    .org-tree > ul > li { padding-top:0; }
    .org-tree > ul > li::before, .org-tree > ul > li::after { display:none; }

    /* kartu node */
    .org-node {
        position:relative; min-width:190px; max-width:250px; padding:.7rem .9rem .8rem;
        background:#fff; border:1px solid #e2e8f0; border-top:4px solid var(--lvl,#3b82f6);
        border-radius:10px; box-shadow:0 1px 3px rgba(15,23,42,.08);
        text-align:center; transition:box-shadow .15s, transform .15s;
    }
    .org-node:hover { box-shadow:0 6px 16px rgba(15,23,42,.14); transform:translateY(-2px); }
    .org-node .pos  { font-weight:700; font-size:.82rem; line-height:1.25; color:#0f172a; text-transform:uppercase; letter-spacing:.02em; word-break:break-word; }
    .org-node .code { margin-top:.15rem; font-size:.7rem; color:#64748b; letter-spacing:.03em; }
    .org-node.match { outline:3px solid #f59e0b; background:#fffbeb; }
    .org-node.dim   { opacity:.35; }

    /* daftar pegawai */
    .org-emps { margin-top:.6rem; padding-top:.55rem; border-top:1px dashed #e2e8f0; display:flex; flex-direction:column; gap:.5rem; }
    .org-emp  { display:flex; align-items:center; gap:.55rem; text-align:left; }
    .org-avatar {
        flex:0 0 34px; width:34px; height:34px; border-radius:50%; object-fit:cover;
        background:var(--lvl,#3b82f6); color:#fff; font-size:.75rem; font-weight:700;
        display:flex; align-items:center; justify-content:center; overflow:hidden;
    }
    .org-avatar img { width:100%; height:100%; object-fit:cover; display:block; }
    .org-emp-name { font-size:.8rem; font-weight:600; line-height:1.25; color:#1e293b; word-break:break-word; }
    .org-emp-sub  { font-size:.68rem; color:#64748b; }
    .org-vacant   { margin-top:.6rem; padding-top:.5rem; border-top:1px dashed #e2e8f0; font-size:.75rem; font-style:italic; color:#94a3b8; }

    .lvl-0 { --lvl:#1d4ed8; } .lvl-1 { --lvl:#0891b2; } .lvl-2 { --lvl:#059669; }
    .lvl-3 { --lvl:#d97706; } .lvl-4 { --lvl:#9333ea; } .lvl-5 { --lvl:#db2777; }

    .org-toggle {
        position:absolute; left:50%; bottom:-11px; transform:translateX(-50%);
        min-width:22px; height:22px; padding:0 6px; border-radius:11px;
        border:1px solid #cbd5e1; background:#fff; color:#334155;
        font-size:.7rem; line-height:20px; cursor:pointer; z-index:2;
    }
    .org-toggle:hover { background:#e2e8f0; }
    li.collapsed > ul { display:none; }
    li.collapsed > .org-node .org-toggle::before { content:'+ '; }
</style>

<section class="card org-card-wrap" style="margin-bottom:1.25rem;" aria-label="Struktur organisasi">
    <h3 style="margin:0 0 .9rem; font-size:1.05rem;">Struktur Organisasi</h3>

    <div class="org-toolbar">
        <input type="search" id="orgSearch" placeholder="Cari jabatan atau nama pegawai..." aria-label="Cari jabatan atau pegawai">
        <button type="button" id="orgExpand">Buka semua</button>
        <button type="button" id="orgCollapse">Tutup semua</button>
        <button type="button" id="orgZoomOut" aria-label="Perkecil">−</button>
        <button type="button" id="orgZoomReset">100%</button>
        <button type="button" id="orgZoomIn" aria-label="Perbesar">+</button>
        <span class="org-meta"><?= (int) $totalNodes ?> jabatan · <?= (int) $totalEmployee ?> pegawai</span>
    </div>

    <div class="org-viewport">
        <div class="org-scale" id="orgScale">
            <div class="org-tree" id="orgTree">
                <?php
                $initials = static function (string $name): string {
                    $words = preg_split('/\s+/', trim($name)) ?: [];
                    $out   = '';
                    foreach (array_slice($words, 0, 2) as $w) {
                        $out .= mb_strtoupper(mb_substr($w, 0, 1));
                    }
                    return $out !== '' ? $out : '?';
                };

                $render = static function (array $nodes, int $depth) use (&$render, $initials): void {
                    echo '<ul>';
                    foreach ($nodes as $n) {
                        $count = count($n['children']);

                        // teks pencarian: nama jabatan + semua nama pegawai + NIP
                        $search = $n['name'];
                        foreach ($n['employees'] as $e) {
                            $search .= ' ' . $e['name'] . ' ' . $e['nip'];
                        }

                        echo '<li>';
                        echo '<div class="org-node lvl-' . min($depth, 5) . '" data-name="' . esc(mb_strtolower($search), 'attr') . '">';
                        echo '<div class="pos">' . esc($n['name']) . '</div>';
                        if ($n['code'] !== '') {
                            echo '<div class="code">' . esc($n['code']) . '</div>';
                        }

                        if (! empty($n['employees'])) {
                            echo '<div class="org-emps">';
                            foreach ($n['employees'] as $e) {
                                echo '<div class="org-emp">';
                                echo '<div class="org-avatar">';
                                if ($e['photo'] !== '') {
                                    echo '<img src="' . esc(base_url($e['photo']), 'attr') . '" alt="" loading="lazy" '
                                       . 'onerror="this.remove()">'
                                       . '<span style="position:absolute">' . '</span>';
                                }
                                echo esc($initials($e['raw']));
                                echo '</div>';
                                echo '<div>';
                                echo '<div class="org-emp-name">' . esc($e['name']) . '</div>';
                                $sub = trim($e['type'] . ($e['nip'] !== '' ? ' · ' . $e['nip'] : ''), ' ·');
                                if ($sub !== '') {
                                    echo '<div class="org-emp-sub">' . esc($sub) . '</div>';
                                }
                                echo '</div></div>';
                            }
                            echo '</div>';
                        } else {
                            echo '<div class="org-vacant">Kosong</div>';
                        }

                        if ($count > 0) {
                            echo '<button type="button" class="org-toggle" aria-label="Buka/tutup bawahan" title="' . $count . ' bawahan langsung">' . $count . '</button>';
                        }
                        echo '</div>';

                        if ($count > 0) {
                            $render($n['children'], $depth + 1);
                        }
                        echo '</li>';
                    }
                    echo '</ul>';
                };
                $render($orgTree, 0);
                ?>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var tree    = document.getElementById('orgTree');
    var scaleEl = document.getElementById('orgScale');
    var scale   = 1;

    tree.addEventListener('click', function (e) {
        var btn = e.target.closest('.org-toggle');
        if (!btn) return;
        btn.closest('li').classList.toggle('collapsed');
    });

    document.getElementById('orgExpand').addEventListener('click', function () {
        tree.querySelectorAll('li.collapsed').forEach(function (li) { li.classList.remove('collapsed'); });
    });
    document.getElementById('orgCollapse').addEventListener('click', function () {
        tree.querySelectorAll('li').forEach(function (li) {
            var isRoot = li.parentElement.parentElement === tree;
            if (!isRoot && li.querySelector(':scope > ul')) {
                li.classList.add('collapsed');
            }
        });
    });

    function applyScale() {
        scale = Math.max(0.4, Math.min(1.6, scale));
        scaleEl.style.transform = 'scale(' + scale + ')';
        document.getElementById('orgZoomReset').textContent = Math.round(scale * 100) + '%';
    }
    document.getElementById('orgZoomIn').addEventListener('click', function () { scale += 0.1; applyScale(); });
    document.getElementById('orgZoomOut').addEventListener('click', function () { scale -= 0.1; applyScale(); });
    document.getElementById('orgZoomReset').addEventListener('click', function () { scale = 1; applyScale(); });

    document.getElementById('orgSearch').addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        var nodes = tree.querySelectorAll('.org-node');

        nodes.forEach(function (n) { n.classList.remove('match', 'dim'); });
        if (q === '') return;

        var first = null;
        nodes.forEach(function (n) {
            if (n.dataset.name.indexOf(q) !== -1) {
                n.classList.add('match');
                if (!first) first = n;
                var p = n.closest('li');
                while (p) {
                    p.classList.remove('collapsed');
                    p = p.parentElement.closest('li');
                }
            } else {
                n.classList.add('dim');
            }
        });
        if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
    });
})();
</script>

<?php endif; ?>

<?= $this->endSection() ?>