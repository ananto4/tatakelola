<?php
$activeMenu ??= 'dashboard';
$userName   ??= (string) (session()->get('user_name') ?? 'Pegawai');
$userRole   ??= (string) (session()->get('user_role') ?? 'employee');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? 'Panel — Tata Kelola') ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>">
</head>
<body>

<div class="panel-layout">
    <aside class="panel-sidebar">
        <a class="sidebar-brand" href="<?= site_url('panel') ?>">
            <span class="brand-mark">TK</span>
            <span>Tata Kelola</span>
        </a>

        <div class="sidebar-group">Menu Utama</div>
        <nav class="sidebar-nav" aria-label="Menu Utama">
            <a class="sidebar-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="<?= site_url('panel') ?>">
                Dashboard
            </a>
            <a class="sidebar-link <?= $activeMenu === 'leaves' ? 'active' : '' ?>" href="<?= site_url('panel/cuti') ?>">
                Pengajuan Cuti
            </a>
            <a class="sidebar-link <?= $activeMenu === 'leaves_create' ? 'active' : '' ?>" href="<?= site_url('panel/cuti/ajukan') ?>">
                Ajukan Cuti Baru
            </a>
            <?php if (in_array($userRole, ['approver', 'hr_verifier', 'admin'], true)): ?>
                <a class="sidebar-link <?= $activeMenu === 'approvals' ? 'active' : '' ?>" href="<?= site_url('panel/persetujuan') ?>">
                    Persetujuan Cuti
                </a>
            <?php endif; ?>
        </nav>

        <?php if (in_array($userRole, ['hr_verifier', 'admin'], true)): ?>
            <div class="sidebar-group">Kepegawaian &amp; Cuti</div>
            <nav class="sidebar-nav" aria-label="Menu Kepegawaian dan Cuti">
                <a class="sidebar-link <?= $activeMenu === 'employees' ? 'active' : '' ?>" href="<?= site_url('panel/pegawai') ?>">
                    Data Pegawai
                </a>
                <a class="sidebar-link <?= $activeMenu === 'leave_types' ? 'active' : '' ?>" href="<?= site_url('panel/jenis-cuti') ?>">
                    Jenis Cuti
                </a>
                <a class="sidebar-link <?= $activeMenu === 'org' ? 'active' : '' ?>" href="<?= site_url('panel/organisasi') ?>">
                    Unit &amp; Jabatan
                </a>
                <a class="sidebar-link <?= $activeMenu === 'delegations' ? 'active' : '' ?>" href="<?= site_url('panel/delegasi') ?>">
                    Plt / Plh &amp; PPK
                </a>
            </nav>
        <?php endif; ?>

        <?php if ($userRole === 'admin'): ?>
            <div class="sidebar-group">Sistem</div>
            <nav class="sidebar-nav" aria-label="Menu Sistem">
                <a class="sidebar-link <?= $activeMenu === 'users' ? 'active' : '' ?>" href="<?= site_url('panel/users') ?>">
                    Akun Pengguna
                </a>
                <a class="sidebar-link <?= $activeMenu === 'updater' ? 'active' : '' ?>" href="<?= site_url('updater') ?>">
                    Pembaruan Sistem
                </a>
            </nav>
        <?php endif; ?>
    </aside>

    <header class="panel-topbar">
        <div>
            <strong><?= esc($pageHeading ?? 'Dashboard') ?></strong>
        </div>
        <div class="flex gap-2" style="align-items: center;">
            <span class="badge badge-primary"><?= esc(strtoupper($userRole)) ?></span>
            <span style="font-size: 0.9rem; font-weight: 600;"><?= esc($userName) ?></span>
            <a class="btn btn-outline btn-sm" href="<?= site_url('logout') ?>">Keluar</a>
        </div>
    </header>

    <main class="panel-main">
        <?= $this->renderSection('content') ?>
    </main>
</div>

</body>
</html>