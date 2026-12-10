<?php helper('form'); ?>
<?php
$activeMenu ??= 'dashboard';
$userName   ??= (string) (session()->get('user_name') ?? 'Pegawai');
$userRoles  ??= user_roles() ?: ['employee'];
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
                <?php if (can('leave.approval.access')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'approvals' ? 'active' : '' ?>" href="<?= site_url('panel/persetujuan') ?>">
                        Persetujuan Cuti
                    </a>
                <?php endif; ?>
            </nav>

            <?php if (can('employee.manage', 'organization.manage', 'leave.type.manage', 'leave.balance.manage', 'leave.adjust.decide')): ?>
                <div class="sidebar-group">Kepegawaian &amp; Cuti</div>
                <nav class="sidebar-nav" aria-label="Menu Kepegawaian dan Cuti">
                    <?php if (can('employee.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'employees' ? 'active' : '' ?>" href="<?= site_url('panel/pegawai') ?>">
                        Data Pegawai
                    </a>
                    <?php endif; ?>
                    <?php if (can('leave.type.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'leave_types' ? 'active' : '' ?>" href="<?= site_url('panel/jenis-cuti') ?>">
                        Jenis Cuti
                    </a>
                    <?php endif; ?>
                    <?php if (can('organization.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'org' ? 'active' : '' ?>" href="<?= site_url('panel/organisasi') ?>">
                        Unit &amp; Jabatan
                    </a>
                    <?php endif; ?>
                    <?php if (can('employee.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'delegations' ? 'active' : '' ?>" href="<?= site_url('panel/delegasi') ?>">
                        Plt / Plh &amp; PPK
                    </a>
                    <?php endif; ?>
                    <?php if (can('leave.balance.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'leave_balances' ? 'active' : '' ?>" href="<?= site_url('panel/saldo-cuti') ?>">
                        Saldo Cuti Tahunan
                    </a>
                    <?php endif; ?>
                    <?php if (can('leave.adjust.decide')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'adjustments' ? 'active' : '' ?>" href="<?= site_url('panel/penyesuaian-cuti') ?>">
                        Batal / Persingkat Cuti
                    </a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>

            <?php if (can('user.manage', 'role.manage', 'audit.view', 'system.update')): ?>
                <div class="sidebar-group">Sistem</div>
                <nav class="sidebar-nav" aria-label="Menu Sistem">
                    <?php if (can('user.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'users' ? 'active' : '' ?>" href="<?= site_url('panel/users') ?>">
                        Akun Pengguna
                    </a>
                    <?php endif; ?>
                    <?php if (can('role.manage')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'roles' ? 'active' : '' ?>" href="<?= site_url('panel/peran') ?>">
                        Peran &amp; Hak Akses
                    </a>
                    <?php endif; ?>
                    <?php if (can('audit.view')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'audit' ? 'active' : '' ?>" href="<?= site_url('panel/audit') ?>">
                        Log Audit
                    </a>
                    <?php endif; ?>
                    <?php if (can('system.update')): ?>
                    <a class="sidebar-link <?= $activeMenu === 'updater' ? 'active' : '' ?>" href="<?= site_url('updater') ?>">
                        Pembaruan Sistem
                    </a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </aside>

        <header class="panel-topbar">
            <div>
                <strong><?= esc($pageHeading ?? 'Dashboard') ?></strong>
            </div>
            <div class="flex gap-2" style="align-items: center;">
                <?php foreach ($userRoles as $r): ?>
                    <span class="badge badge-primary"><?= esc(strtoupper((string) $r)) ?></span>
                <?php endforeach; ?>
                <span style="font-size: 0.9rem; font-weight: 600;"><?= esc($userName) ?></span>
                <form method="post" action="<?= site_url('logout') ?>" style="display: inline; margin: 0;">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm" type="submit">Keluar</button>
                </form>
            </div>
        </header>

        <main class="panel-main">
            <?= $this->renderSection('content') ?>
        </main>
    </div>

</body>

</html>