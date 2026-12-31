<?php helper('form'); ?>
<?php
$kalCss = FCPATH . '../public/assets/css/tatakelola.css';
$kalVer = is_file($kalCss) ? (string) filemtime($kalCss) : (string) time();
$activeMenu ??= 'dashboard';
$userName   ??= (string) (session()->get('user_name') ?? 'Pegawai');
$userRoles  ??= user_roles() ?: ['employee'];

$menuLink = static function (string $key, string $url, string $label) use ($activeMenu): string {
    $active = $activeMenu === $key;
    return '<a class="sidebar-link' . ($active ? ' active' : '') . '" href="' . esc($url) . '"' .
        ' data-menu-item data-menu-label="' . esc(mb_strtolower($label)) . '"' .
        ($active ? ' aria-current="page"' : '') . '>' .
        '<span class="nav-indicator" aria-hidden="true"></span>' .
        '<span>' . esc($label) . '</span></a>';
};

$hasActiveChild = static function (array $keys) use ($activeMenu): bool {
    return in_array($activeMenu, $keys, true);
};
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102b46">
    <title><?= esc($title ?? ('Panel — ' . app_name())) ?></title>
    <link rel="stylesheet" href="<?= base_url('assets/css/tatakelola.css') ?>?v=<?= esc($kalVer, 'attr') ?>">
    <style>
        /* Komponen khusus shell panel */
        .panel-sidebar { gap: .35rem; }
        .sidebar-brand { text-decoration: none; }
        .nav-indicator {
            width: 7px; height: 7px; flex: 0 0 7px;
            border-radius: 50%; background: currentColor; opacity: .55;
        }
        .sidebar-link.active .nav-indicator { opacity: 1; background: #a9caff; }

        /* Form pencarian menu */
        .sidebar-search {
            position: relative;
            margin: .35rem 0 .2rem;
        }
        .sidebar-search-input {
            width: 100%;
            box-sizing: border-box;
            padding: .55rem 2rem .55rem .75rem;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, .16);
            background: rgba(255, 255, 255, .07);
            color: inherit;
            font: inherit;
            font-size: .85rem;
            outline: none;
        }
        .sidebar-search-input::placeholder {
            color: rgba(255, 255, 255, .55);
        }
        .sidebar-search-input:focus {
            border-color: rgba(169, 202, 255, .75);
            background: rgba(255, 255, 255, .11);
        }
        .sidebar-search-clear {
            position: absolute;
            top: 50%;
            right: .45rem;
            transform: translateY(-50%);
            display: none;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            padding: 0;
            border: 0;
            border-radius: 6px;
            background: transparent;
            color: rgba(255, 255, 255, .7);
            font-size: .9rem;
            line-height: 1;
            cursor: pointer;
        }
        .sidebar-search-clear.is-visible {
            display: inline-flex;
        }
        .sidebar-search-clear:hover {
            background: rgba(255, 255, 255, .12);
            color: #fff;
        }
        .sidebar-search-empty {
            display: none;
            padding: .6rem .75rem;
            font-size: .82rem;
            opacity: .7;
        }

        /* Dropdown menu pada sidebar (on click) */
        .nav-dropdown { position: relative; }
        .nav-dropdown-toggle {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            background: transparent;
            border: 0;
            color: inherit;
            font: inherit;
            text-align: left;
            cursor: pointer;
            padding: .55rem .75rem;
            border-radius: 10px;
        }
        .nav-dropdown-toggle:hover,
        .nav-dropdown.is-open .nav-dropdown-toggle,
        .nav-dropdown.has-active .nav-dropdown-toggle {
            background: rgba(255, 255, 255, .08);
        }
        .nav-dropdown-caret {
            font-size: .72rem;
            opacity: .7;
            transition: transform .18s ease;
        }
        .nav-dropdown.is-open .nav-dropdown-caret {
            transform: rotate(180deg);
        }
        .nav-dropdown-panel {
            display: none;
            padding-top: .15rem;
            padding-left: .5rem;
        }
        .nav-dropdown.is-open .nav-dropdown-panel {
            display: block;
        }
        .is-hidden-by-search {
            display: none !important;
        }

        .panel-topbar { min-width: 0; }
        .topbar-heading { min-width: 0; }
        .topbar-heading strong {
            display: block; overflow: hidden; text-overflow: ellipsis;
            white-space: nowrap; font-size: 1rem; letter-spacing: -.02em;
        }
        .topbar-account {
            display: flex; align-items: center; justify-content: flex-end;
            gap: .65rem; min-width: 0;
        }
        .account-meta {
            display: flex; flex-direction: column; align-items: flex-end;
            min-width: 0; line-height: 1.3;
        }
        .account-name {
            max-width: 220px; overflow: hidden; text-overflow: ellipsis;
            white-space: nowrap; font-size: .88rem; font-weight: 700;
        }
        .account-roles {
            display: flex; flex-wrap: wrap; justify-content: flex-end;
            gap: .25rem; margin-top: .2rem;
        }
        .account-roles .badge { font-size: .64rem; padding: .16rem .45rem; }
        .account-avatar {
            width: 38px; height: 38px; flex: 0 0 38px;
            display: grid; place-items: center; border-radius: 12px;
            color: #155eef; background: #eaf1ff; font-weight: 800;
        }
        .logout-form { display: inline-flex; margin: 0; }
        .logout-button { min-height: 38px; }
        /* Lonceng notifikasi + badge jumlah belum dibaca (v1.0.25) */
        .notif-bell {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px; height: 38px; flex: 0 0 38px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: var(--bg-elevated);
            color: var(--text-primary);
            text-decoration: none;
            font-size: 1.05rem;
            line-height: 1;
        }
        .notif-bell:hover { background: var(--bg-subtle); }
        .notif-badge {
            position: absolute;
            top: -6px; right: -6px;
            min-width: 18px; height: 18px;
            padding: 0 4px;
            border-radius: 999px;
            background: #d92d20;
            color: #fff;
            font-size: .68rem;
            font-weight: 800;
            line-height: 18px;
            text-align: center;
        }
        .sidebar-notif-count {
            margin-left: auto;
            min-width: 20px; height: 20px;
            padding: 0 5px;
            border-radius: 999px;
            background: #d92d20;
            color: #fff;
            font-size: .72rem;
            font-weight: 800;
            line-height: 20px;
            text-align: center;
        }
        .sidebar-permit-count {
            margin-left: auto;
            min-width: 20px; height: 20px;
            padding: 0 5px;
            border-radius: 999px;
            background: #e8590c;
            color: #fff;
            font-size: .72rem;
            font-weight: 800;
            line-height: 20px;
            text-align: center;
        }
        .sidebar-cart-count {
            margin-left: auto;
            min-width: 20px; height: 20px;
            padding: 0 5px;
            border-radius: 999px;
            background: #0b5ed7;
            color: #fff;
            font-size: .72rem;
            font-weight: 800;
            line-height: 20px;
            text-align: center;
        }
        .sidebar-link > span.sidebar-permit-count:last-child { flex: 0 0 auto; }
        .sidebar-notif-count + .sidebar-permit-count { margin-left: .35rem; }
        .sidebar-link { display: flex; align-items: center; gap: .5rem; }
        .sidebar-link > span:last-child { flex: 1 1 auto; min-width: 0; }
        /* Tombol ☰ drawer: desktop selalu sembunyi (aturan di luar media
           query pun kalah oleh aturan ini karena style inline lebih akhir
           dari CSS eksternal); dibuka JS hanya pada lebar <=900px. */
        .mobile-nav-toggle { display: none; }
        @media (max-width: 900px) {
            .mobile-nav-toggle:not([hidden]) { display: inline-flex; }
        }
        @media (max-width: 600px) {
            .panel-topbar { align-items: center; }
            .topbar-heading strong { max-width: 38vw; font-size: .9rem; }
            .topbar-account { gap: .4rem; }
            .account-meta { display: none; }
            .account-avatar { width: 34px; height: 34px; flex-basis: 34px; }
            .logout-button { min-height: 44px; padding: .5rem .65rem; font-size: .78rem; }
        }
    </style>
</head>

<body>
    <div class="mobile-nav-backdrop" id="mobileNavBackdrop" aria-hidden="true"></div>
    <div class="panel-layout">
        <aside class="panel-sidebar" id="panelSidebar" aria-label="Navigasi aplikasi">
            <a class="sidebar-brand" href="<?= site_url('panel') ?>">
                <?php $logoUrl = institution_logo_url(); ?>
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= esc($logoUrl) ?>" alt="" style="width:38px; height:38px; object-fit:contain; border-radius:8px; background:#fff; padding:2px;" aria-hidden="true">
                <?php else: ?>
                    <span class="brand-mark" aria-hidden="true"><?= esc(app_short_name()) ?></span>
                <?php endif; ?>
                <span>
                    <span style="display:block; line-height:1.2;"><?= esc(app_name()) ?></span>
                    <small style="display:block; margin-top:.2rem; font-size:.68rem; font-weight:500; opacity:.65;"><?= esc(app_tagline()) ?></small>
                </span>
            </a>

            <form class="sidebar-search" role="search" onsubmit="return false;">
                <label class="sr-only" for="sidebarMenuSearch">Cari menu</label>
                <input
                    id="sidebarMenuSearch"
                    class="sidebar-search-input"
                    type="search"
                    placeholder="Cari menu..."
                    autocomplete="off"
                    spellcheck="false"
                >
                <button
                    type="button"
                    class="sidebar-search-clear"
                    id="sidebarMenuSearchClear"
                    aria-label="Hapus pencarian menu"
                    title="Hapus pencarian"
                >&times;</button>
            </form>

            <?php
            $mainKeys = ['dashboard', 'leaves', 'leaves_create', 'approvals', 'exit_permits', 'exit_permits_approvals', 'notifications', 'todos', 'profile'];
            $mainOpen = $hasActiveChild($mainKeys);
            $notifUnreadMenu = unread_notifications_count();
            $pendingApprovalsMenu = can('leave.approval.access') ? pending_approvals_count() : 0;
            $pendingExitMenu = can('exitpermit.approve') ? pending_exit_permits_count() : 0;
            $pendingSakipMenu = can('sakip.verify', 'sakip.manage') ? pending_sakip_count() : 0;
            $pendingGuestbookMenu = can('guestbook.manage', 'guestbook.view') ? pending_guestbook_count() : 0;
            $unissuedPermitsMenu = can('leave.permit.issue') ? unissued_permits_count() : 0;
            ?>
            <div class="nav-dropdown <?= $mainOpen ? 'is-open has-active' : '' ?>">
                <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $mainOpen ? 'true' : 'false' ?>">
                    <span class="sidebar-group" style="margin:0; padding:0;">Menu Utama</span>
                    <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                </button>
                <div class="nav-dropdown-panel">
                    <nav class="sidebar-nav" aria-label="Menu Utama">
                        <?= $menuLink('dashboard', site_url('panel'), 'Dashboard') ?>
                        <?= $menuLink('leaves', site_url('panel/cuti'), 'Pengajuan Cuti') ?>
                        <?= $menuLink('leaves_create', site_url('panel/cuti/ajukan'), 'Ajukan Cuti Baru') ?>
                        <?php if (can('leave.approval.access', 'leave.permit.issue')): ?>
                            <a class="sidebar-link<?= $activeMenu === 'approvals' ? ' active' : '' ?>"
                               href="<?= esc(site_url('panel/persetujuan')) ?>"
                               data-menu-item data-menu-label="persetujuan cuti"
                               <?= $activeMenu === 'approvals' ? 'aria-current="page"' : '' ?>>
                                <span class="nav-indicator" aria-hidden="true"></span>
                                <span>Persetujuan Cuti</span>
                                <?php if ($pendingApprovalsMenu > 0): ?>
                                    <span class="sidebar-notif-count" title="<?= (int) $pendingApprovalsMenu ?> pengajuan menunggu tindakan Anda" aria-label="<?= (int) $pendingApprovalsMenu ?> pengajuan menunggu tindakan Anda"><?= $pendingApprovalsMenu > 99 ? '99+' : (int) $pendingApprovalsMenu ?></span>
                                <?php endif; ?>
                                <?php if ($unissuedPermitsMenu > 0): ?>
                                    <span class="sidebar-permit-count" title="<?= (int) $unissuedPermitsMenu ?> cuti disetujui belum terbit surat izinnya" aria-label="<?= (int) $unissuedPermitsMenu ?> cuti disetujui belum terbit surat izinnya"><?= $unissuedPermitsMenu > 99 ? '99+' : (int) $unissuedPermitsMenu ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <?php if (can('exitpermit.request', 'exitpermit.approve', 'exitpermit.report')): ?>
                            <a class="sidebar-link<?= $activeMenu === 'exit_permits' ? ' active' : '' ?>"
                               href="<?= esc(site_url('panel/izin-keluar')) ?>"
                               data-menu-item data-menu-label="izin keluar kantor"
                               <?= $activeMenu === 'exit_permits' ? 'aria-current="page"' : '' ?>>
                                <span class="nav-indicator" aria-hidden="true"></span>
                                <span>Izin Keluar Kantor</span>
                                <?php if ($pendingExitMenu > 0): ?>
                                    <span class="sidebar-notif-count" title="<?= (int) $pendingExitMenu ?> izin keluar menunggu keputusan Anda" aria-label="<?= (int) $pendingExitMenu ?> izin keluar menunggu keputusan Anda"><?= $pendingExitMenu > 99 ? '99+' : (int) $pendingExitMenu ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <?php if (can('exitpermit.approve')): ?>
                            <a class="sidebar-link<?= $activeMenu === 'exit_permits_approvals' ? ' active' : '' ?>"
                               href="<?= esc(site_url('panel/izin-keluar/persetujuan')) ?>"
                               data-menu-item data-menu-label="persetujuan izin keluar"
                               <?= $activeMenu === 'exit_permits_approvals' ? 'aria-current="page"' : '' ?>>
                                <span class="nav-indicator" aria-hidden="true"></span>
                                <span>Persetujuan Izin Keluar</span>
                                <?php if ($pendingExitMenu > 0): ?>
                                    <span class="sidebar-notif-count" title="<?= (int) $pendingExitMenu ?> izin keluar menunggu keputusan Anda" aria-label="<?= (int) $pendingExitMenu ?> izin keluar menunggu keputusan Anda"><?= $pendingExitMenu > 99 ? '99+' : (int) $pendingExitMenu ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <a class="sidebar-link<?= $activeMenu === 'notifications' ? ' active' : '' ?>"
                           href="<?= esc(site_url('panel/notifikasi')) ?>"
                           data-menu-item data-menu-label="notifikasi"
                           <?= $activeMenu === 'notifications' ? 'aria-current="page"' : '' ?>>
                            <span class="nav-indicator" aria-hidden="true"></span>
                            <span>Notifikasi</span>
                            <?php if ($notifUnreadMenu > 0): ?>
                                <span class="sidebar-notif-count" aria-label="<?= (int) $notifUnreadMenu ?> belum dibaca"><?= $notifUnreadMenu > 99 ? '99+' : (int) $notifUnreadMenu ?></span>
                            <?php endif; ?>
                        </a>
                        <?= $menuLink('todos', site_url('panel/todos'), 'Tugas Saya') ?>
                        <?= $menuLink('profile', site_url('panel/profil'), 'Profil Saya') ?>
                    </nav>
                </div>
            </div>

            <?php if (can('sakip.manage', 'sakip.report', 'sakip.verify')): ?>
                <?php
                $sakipKeys = ['sakip', 'sakip_mine', 'sakip_verify', 'sakip_goals', 'sakip_indicators', 'sakip_agreements', 'sakip_periods', 'sakip_recap'];
                $sakipOpen = $hasActiveChild($sakipKeys);
                ?>
                <div class="nav-dropdown <?= $sakipOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $sakipOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">SAKIP</span>
                        <?php if ($pendingSakipMenu > 0): ?>
                            <span class="sidebar-notif-count" title="<?= (int) $pendingSakipMenu ?> capaian menunggu verifikasi Anda" aria-label="<?= (int) $pendingSakipMenu ?> capaian menunggu verifikasi Anda"><?= $pendingSakipMenu > 99 ? '99+' : (int) $pendingSakipMenu ?></span>
                        <?php endif; ?>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu SAKIP">
                            <a class="sidebar-link<?= $activeMenu === 'sakip' ? ' active' : '' ?>"
                               href="<?= esc(site_url('panel/sakip')) ?>"
                               data-menu-item data-menu-label="ringkasan sakip"
                               <?= $activeMenu === 'sakip' ? 'aria-current="page"' : '' ?>>
                                <span class="nav-indicator" aria-hidden="true"></span>
                                <span>Ringkasan SAKIP</span>
                            </a>
                            <?php if (can('sakip.report')): ?>
                                <?= $menuLink('sakip_mine', site_url('panel/sakip/capaian-saya'), 'Capaian Bulanan Saya') ?>
                            <?php endif; ?>
                            <?php if (can('sakip.verify', 'sakip.manage')): ?>
                                <a class="sidebar-link<?= $activeMenu === 'sakip_verify' ? ' active' : '' ?>"
                                   href="<?= esc(site_url('panel/sakip/verifikasi')) ?>"
                                   data-menu-item data-menu-label="verifikasi capaian sakip"
                                   <?= $activeMenu === 'sakip_verify' ? 'aria-current="page"' : '' ?>>
                                    <span class="nav-indicator" aria-hidden="true"></span>
                                    <span>Verifikasi SAKIP</span>
                                    <?php if ($pendingSakipMenu > 0): ?>
                                        <span class="sidebar-notif-count" title="<?= (int) $pendingSakipMenu ?> capaian menunggu verifikasi Anda" aria-label="<?= (int) $pendingSakipMenu ?> capaian menunggu verifikasi Anda"><?= $pendingSakipMenu > 99 ? '99+' : (int) $pendingSakipMenu ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                            <?php if (can('sakip.manage')): ?>
                                <?= $menuLink('sakip_goals', site_url('panel/sakip/sasaran'), 'Sasaran Strategis') ?>
                                <?= $menuLink('sakip_indicators', site_url('panel/sakip/iku'), 'Indikator Kinerja (IKU)') ?>
                                <?= $menuLink('sakip_agreements', site_url('panel/sakip/perjanjian-kerja'), 'Perjanjian Kinerja') ?>
                                <?= $menuLink('sakip_periods', site_url('panel/sakip/periode'), 'Periode Pengumpulan') ?>
                            <?php endif; ?>
                            <?php if (can('sakip.manage', 'sakip.verify')): ?>
                                <?= $menuLink('sakip_recap', site_url('panel/sakip/rekap'), 'Rekap SAKIP') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (can('bendahara.manage', 'bendahara.view')): ?>
                <?php
                $bendaharaKeys = ['bendahara', 'bendahara_saya', 'bendahara_types', 'bendahara_incomes', 'bendahara_loans', 'bendahara_recap'];
                $bendaharaOpen = $hasActiveChild($bendaharaKeys);
                ?>
                <div class="nav-dropdown <?= $bendaharaOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $bendaharaOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Bendahara</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Bendahara">
                            <?= $menuLink('bendahara_saya', site_url('panel/bendahara/saya'), 'Potongan Saya') ?>
                            <?php if (can('bendahara.manage')): ?>
                                <?= $menuLink('bendahara', site_url('panel/bendahara'), 'Ringkasan Bendahara') ?>
                                <?= $menuLink('bendahara_types', site_url('panel/bendahara/tipe-penghasilan'), 'Tipe Penghasilan') ?>
                                <?= $menuLink('bendahara_incomes', site_url('panel/bendahara/penghasilan'), 'Isian Penghasilan') ?>
                                <?= $menuLink('bendahara_loans', site_url('panel/bendahara/cicilan'), 'Cicilan & Pinjaman') ?>
                                <?= $menuLink('bendahara_recap', site_url('panel/bendahara/rekap'), 'Rekap Bulanan') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (can('wa.manage')): ?>
                <?php
                $waKeys = ['whatsapp'];
                $waOpen = $hasActiveChild($waKeys);
                ?>
                <div class="nav-dropdown <?= $waOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $waOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">WhatsApp</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu WhatsApp">
                            <?= $menuLink('whatsapp', site_url('panel/whatsapp'), 'Pengaturan WhatsApp') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('analisis.jabatan', 'beban_kerja')): ?>
                <?php
                $anjabKeys = ['anjab', 'abk'];
                $anjabOpen = $hasActiveChild($anjabKeys);
                ?>
                <div class="nav-dropdown <?= $anjabOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $anjabOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Anjab & ABK</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Anjab">
                            <?php if (can('analisis.jabatan')): ?>
                                <?= $menuLink('anjab', site_url('panel/anjab'), 'Analisis Jabatan') ?>
                            <?php endif; ?>
                            <?php if (can('beban_kerja')): ?>
                                <?= $menuLink('abk', site_url('panel/abk'), 'Analisis Beban Kerja') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('attendance.checkin', 'attendance.schedule.manage', 'attendance.session.manage', 'attendance.report.view')): ?>
                <?php
                $attKeys = ['attendance_mine', 'attendance_schedules', 'attendance_report'];
                $attOpen = $hasActiveChild($attKeys);
                ?>
                <div class="nav-dropdown <?= $attOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $attOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Absensi</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Absensi">
                            <?php if (can('attendance.checkin')): ?>
                                <?= $menuLink('attendance_mine', site_url('panel/absensi'), 'Absensi Saya') ?>
                            <?php endif; ?>

                            <?php if (can('attendance.schedule.manage')): ?>
                                <?= $menuLink('attendance_schedules', site_url('panel/absensi/jadwal'), 'Jadwal &amp; Sesi') ?>
                            <?php endif; ?>
                            <?php if (can('attendance.report.view')): ?>
                                <?= $menuLink('attendance_report', site_url('panel/absensi/rekap'), 'Rekap Absensi') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('guestbook.manage', 'guestbook.view')): ?>
                <?php
                $guestKeys = ['guestbook_queue', 'guestbook_all', 'guestbook_mine', 'guestbook_purposes', 'guestbook_settings'];
                $guestOpen = $hasActiveChild($guestKeys);
                ?>
                <div class="nav-dropdown <?= $guestOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $guestOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Buku Tamu</span>
                        <?php if ($pendingGuestbookMenu > 0): ?>
                            <span class="sidebar-notif-count" title="<?= (int) $pendingGuestbookMenu ?> kunjungan buku tamu menunggu tindakan Anda" aria-label="<?= (int) $pendingGuestbookMenu ?> kunjungan menunggu tindakan Anda"><?= $pendingGuestbookMenu > 99 ? '99+' : (int) $pendingGuestbookMenu ?></span>
                        <?php endif; ?>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Buku Tamu">
                            <?php if (can('guestbook.manage')): ?>
                                <a class="sidebar-link<?= $activeMenu === 'guestbook_queue' ? ' active' : '' ?>"
                                   href="<?= esc(site_url('panel/buku-tamu')) ?>"
                                   data-menu-item data-menu-label="antrean buku tamu"
                                   <?= $activeMenu === 'guestbook_queue' ? 'aria-current="page"' : '' ?>>
                                    <span class="nav-indicator" aria-hidden="true"></span>
                                    <span>Antrean &amp; Proses</span>
                                    <?php if ($pendingGuestbookMenu > 0): ?>
                                        <span class="sidebar-notif-count" title="<?= (int) $pendingGuestbookMenu ?> kunjungan menunggu tindakan Anda" aria-label="<?= (int) $pendingGuestbookMenu ?> kunjungan menunggu tindakan Anda"><?= $pendingGuestbookMenu > 99 ? '99+' : (int) $pendingGuestbookMenu ?></span>
                                    <?php endif; ?>
                                </a>
                                <?= $menuLink('guestbook_all', site_url('panel/buku-tamu/semua'), 'Semua Kunjungan') ?>
                                <?= $menuLink('guestbook_purposes', site_url('panel/buku-tamu/tujuan'), 'Tujuan Kunjungan') ?>
                                <?= $menuLink('guestbook_settings', site_url('panel/buku-tamu/pengaturan'), 'Titik GPS Kantor') ?>
                            <?php endif; ?>
                            <?php if (can('guestbook.view')): ?>
                                <?= $menuLink('guestbook_mine', site_url('panel/buku-tamu/kunjungan-saya'), 'Kunjungan Saya') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('employee.manage', 'organization.manage', 'delegation.manage', 'leave.type.manage', 'leave.holiday.manage', 'leave.balance.manage', 'leave.adjust.decide')): ?>
                <?php
                $empKeys = ['employees', 'leave_types', 'holidays', 'org', 'struktur', 'delegations', 'leave_balances', 'adjustments'];
                $empOpen = $hasActiveChild($empKeys);
                ?>
                <div class="nav-dropdown <?= $empOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $empOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Kepegawaian &amp; Cuti</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Kepegawaian dan Cuti">
                            <?php if (can('employee.manage')): ?>
                                <?= $menuLink('employees', site_url('panel/pegawai'), 'Data Pegawai') ?>
                            <?php endif; ?>
                            <?php if (can('leave.type.manage')): ?>
                                <?= $menuLink('leave_types', site_url('panel/jenis-cuti'), 'Jenis Cuti') ?>
                            <?php endif; ?>
                            <?php if (can('leave.holiday.manage')): ?>
                                <?= $menuLink('holidays', site_url('panel/hari-libur'), 'Hari Libur') ?>
                            <?php endif; ?>
                            <?php if (can('organization.manage')): ?>
                                <?= $menuLink('org', site_url('panel/organisasi'), 'Unit & Jabatan') ?>
                                <?= $menuLink('struktur', site_url('panel/organisasi/struktur'), 'Struktur Organisasi') ?>
                            <?php endif; ?>
                            <?php if (can('delegation.manage')): ?>
                                <?= $menuLink('delegations', site_url('panel/delegasi'), 'Plt / Plh & PPK') ?>
                            <?php endif; ?>
                            <?php if (can('leave.balance.manage')): ?>
                                <?= $menuLink('leave_balances', site_url('panel/saldo-cuti'), 'Saldo Cuti Tahunan') ?>
                            <?php endif; ?>
                            <?php if (can('leave.adjust.decide')): ?>
                                <?= $menuLink('adjustments', site_url('panel/penyesuaian-cuti'), 'Batal / Persingkat Cuti') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('bmn.manage')): ?>
                <?php
                $bmnKeys = ['bmn', 'bmn_rooms', 'bmn_sk'];
                $bmnOpen = $hasActiveChild($bmnKeys);
                ?>
                <div class="nav-dropdown <?= $bmnOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $bmnOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">BMN &amp; Perawatan</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu BMN dan Perawatan">
                            <?= $menuLink('bmn', site_url('panel/bmn'), 'Data BMN') ?>
                            <?= $menuLink('bmn_sk', site_url('panel/bmn/sk'), 'SK Pengguna BMN') ?>
                            <?= $menuLink('bmn_rooms', site_url('panel/bmn/ruangan'), 'Ruangan') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('travel.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['travel']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Surat Tugas &amp; SPPD</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Surat Tugas dan SPPD">
                            <?= $menuLink('travel', site_url('panel/surat-tugas-sppd'), 'Surat Tugas & SPPD') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('outgoing.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['outgoing']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Surat Keluar</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Surat Keluar">
                            <?= $menuLink('outgoing', site_url('panel/surat-keluar'), 'Surat Keluar') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('documents.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['documents', 'documents_templates']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Dokumen &amp; SK</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Dokumen dan SK">
                            <?= $menuLink('documents', site_url('panel/dokumen-sk'), 'Dokumen & SK') ?>
                            <?= $menuLink('documents_templates', site_url('panel/dokumen-sk/jenis'), 'Jenis Dokumen') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>


            <?php if (can('meeting.manage', 'meeting.view')): ?>
                <?php
                $meetingKeys = ['meetings', 'meeting_followups'];
                $meetingOpen = $hasActiveChild($meetingKeys);
                ?>
                <div class="nav-dropdown <?= $meetingOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $meetingOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Rapat</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Rapat">
                            <?= $menuLink('meetings', site_url('panel/rapat'), 'Rapat') ?>
                            <?= $menuLink('meeting_followups', site_url('panel/rapat/tindak-lanjut.csv'), 'Unduh Tindak Lanjut (CSV)') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('reminder.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['reminders']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Pengingat</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Pengingat">
                            <?= $menuLink('reminders', site_url('panel/pengingat'), 'Jadwal Pengingat') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('sop.view', 'sop.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['sops']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">SOP</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu SOP">
                            <?= $menuLink('sops', site_url('panel/sop'), 'Daftar SOP') ?>
                            <?php if (can('sop.manage')): ?>
                                <?= $menuLink('sops_create', site_url('panel/sop/tambah'), 'Tambah SOP') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('report.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['reports']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Pelaporan</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Pelaporan">
                            <?= $menuLink('reports', site_url('panel/laporan'), 'Register Laporan') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('renja.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['renja']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Perencanaan</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Perencanaan">
                            <?= $menuLink('renja', site_url('panel/renja'), 'Renja / RKA') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('tik.view', 'tik.manage', 'helpdesk.request', 'helpdesk.manage', 'backup.view', 'backup.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['tiks', 'helpdesk', 'monitor-backup']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">TIK</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu TIK">
                            <?php if (can('tik.view', 'tik.manage')): ?>
                                <?= $menuLink('tiks', site_url('panel/tik'), 'Aplikasi &amp; Infrastruktur TI') ?>
                                <?php if (can('tik.manage')): ?>
                                    <?= $menuLink('tiks_create', site_url('panel/tik/tambah'), 'Tambah Item TI') ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (can('helpdesk.request', 'helpdesk.manage')): ?>
                                <?= $menuLink('helpdesk', site_url('panel/helpdesk'), 'Helpdesk / Insiden TI') ?>
                            <?php endif; ?>
                            <?php if (can('helpdesk.manage')): ?>
                                <?= $menuLink('helpdesk_report', site_url('panel/helpdesk/laporan'), 'Laporan Helpdesk') ?>
                            <?php endif; ?>
                            <?php if (can('backup.view', 'backup.manage')): ?>
                                <?= $menuLink('monitor-backup', site_url('panel/monitor-backup'), 'Monitor Backup') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (can('stock.manage', 'stock.request')): ?>
                <?php
                $stockKeys = ['stock', 'stock_locations', 'stock_items', 'stock_requests', 'stock_catalog', 'stock_cart', 'stock_receipt_create', 'stock_needs', 'stock_opnames'];
                $stockOpen = $hasActiveChild($stockKeys);
                $stockCartMenu = function_exists('stock_cart_count') ? stock_cart_count() : 0;
                ?>
                <div class="nav-dropdown <?= $stockOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $stockOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Persediaan</span>
                        <?php if ($stockCartMenu > 0): ?>
                            <span class="sidebar-cart-count" title="<?= (int) $stockCartMenu ?> barang di keranjang Anda" aria-label="<?= (int) $stockCartMenu ?> barang di keranjang Anda"><?= $stockCartMenu > 99 ? '99+' : (int) $stockCartMenu ?></span>
                        <?php endif; ?>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Persediaan">
                            <?= $menuLink('stock', site_url('panel/persediaan'), 'Ringkasan Stok') ?>
                            <?= $menuLink('stock_catalog', site_url('panel/persediaan/katalog'), 'Katalog Barang') ?>
                            <a class="sidebar-link<?= $activeMenu === 'stock_cart' ? ' active' : '' ?>"
                               href="<?= esc(site_url('panel/persediaan/keranjang')) ?>"
                               data-menu-item data-menu-label="keranjang persediaan"
                               <?= $activeMenu === 'stock_cart' ? 'aria-current="page"' : '' ?>>
                                <span class="nav-indicator" aria-hidden="true"></span>
                                <span>Keranjang Saya</span>
                                <?php if ($stockCartMenu > 0): ?>
                                    <span class="sidebar-notif-count" title="<?= (int) $stockCartMenu ?> barang di keranjang" aria-label="<?= (int) $stockCartMenu ?> barang di keranjang"><?= $stockCartMenu > 99 ? '99+' : (int) $stockCartMenu ?></span>
                                <?php endif; ?>
                            </a>
                            <?= $menuLink('stock_requests', site_url('panel/persediaan/permintaan'), 'Permintaan (Bon)') ?>
                            <?php if (can('stock.manage')): ?>
                                <?= $menuLink('stock_locations', site_url('panel/persediaan/gudang'), 'Gudang') ?>
                                <?= $menuLink('stock_items', site_url('panel/persediaan/barang'), 'Jenis Barang') ?>
                                <?= $menuLink('stock_receipt_create', site_url('panel/persediaan/penerimaan/tambah'), 'Terima Barang') ?>
                                <?= $menuLink('stock_needs', site_url('panel/persediaan/usulan-belanja'), 'Usulan Pembelian') ?>
                                <?= $menuLink('stock_opnames', site_url('panel/persediaan/opname'), 'Stock Opname') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('number.manage')): ?>
                <div class="nav-dropdown <?= $hasActiveChild(['numbering']) ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="false">
                        <span class="sidebar-group" style="margin:0; padding:0;">Penomoran Dokumen</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Penomoran Dokumen">
                            <?= $menuLink('numbering', site_url('panel/penomoran'), 'Pola Penomoran') ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (can('user.manage', 'role.manage', 'audit.view', 'system.update', 'system.backup', 'institution.manage')): ?>
                <?php
                $sysKeys = ['users', 'roles', 'audit', 'updater', 'backup', 'institution', 'fcm_monitor'];
                $sysOpen = $hasActiveChild($sysKeys);
                ?>
                <div class="nav-dropdown <?= $sysOpen ? 'is-open has-active' : '' ?>">
                    <button class="nav-dropdown-toggle" type="button" aria-expanded="<?= $sysOpen ? 'true' : 'false' ?>">
                        <span class="sidebar-group" style="margin:0; padding:0;">Sistem</span>
                        <span class="nav-dropdown-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="nav-dropdown-panel">
                        <nav class="sidebar-nav" aria-label="Menu Sistem">
                            <?php if (can('user.manage')): ?>
                                <?= $menuLink('users', site_url('panel/users'), 'Akun Pengguna') ?>
                            <?php endif; ?>
                            <?php if (can('role.manage')): ?>
                                <?= $menuLink('roles', site_url('panel/peran'), 'Peran & Hak Akses') ?>
                            <?php endif; ?>
                            <?php if (can('audit.view')): ?>
                                <?= $menuLink('audit', site_url('panel/audit'), 'Log Audit') ?>
                            <?php endif; ?>
                            <?php if (can('system.update')): ?>
                                <?= $menuLink('updater', site_url('updater'), 'Pembaruan Sistem') ?>
                            <?php endif; ?>
                            <?php if (can('system.backup')): ?>
                                <?= $menuLink('backup', site_url('panel/backup'), 'Backup Database') ?>
                            <?php endif; ?>
                            <?php if (can('system.backup', 'user.manage')): ?>
                                <?= $menuLink('fcm_monitor', site_url('panel/system/fcm-monitor'), 'Monitor FCM') ?>
                            <?php endif; ?>
                            <?php if (can('institution.manage')): ?>
                                <?= $menuLink('institution', site_url('panel/pengaturan'), 'Pengaturan Satker') ?>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            <?php endif; ?>

            <div class="sidebar-search-empty" id="sidebarMenuSearchEmpty">
                Menu tidak ditemukan.
            </div>
        </aside>

        <header class="panel-topbar">
            <button class="mobile-nav-toggle" id="mobileNavToggle" type="button"
                    aria-controls="panelSidebar" aria-expanded="false"
                    aria-label="Buka menu navigasi" title="Menu" hidden>&#9776;</button>
            <div class="topbar-heading">
                <strong><?= esc($pageHeading ?? 'Dashboard') ?></strong>
            </div>

            <div class="topbar-account">
                <?php $notifUnreadTop = unread_notifications_count(); ?>
                <a class="notif-bell" href="<?= esc(site_url('panel/notifikasi')) ?>"
                   aria-label="Notifikasi<?= $notifUnreadTop > 0 ? ' (' . (int) $notifUnreadTop . ' belum dibaca)' : '' ?>"
                   title="Notifikasi">
                    <span aria-hidden="true">&#128276;</span>
                    <?php if ($notifUnreadTop > 0): ?>
                        <span class="notif-badge"><?= $notifUnreadTop > 99 ? '99+' : (int) $notifUnreadTop ?></span>
                    <?php endif; ?>
                </a>
                <div class="account-meta">
                    <a class="account-name" href="<?= esc(site_url('panel/profil')) ?>"
                       style="text-decoration:none; color:inherit;" title="Profil Saya"><?= esc($userName) ?></a>
                    <span class="account-roles" aria-label="Peran pengguna">
                        <?php foreach ($userRoles as $r): ?>
                            <span class="badge badge-primary"><?= esc(strtoupper((string) $r)) ?></span>
                        <?php endforeach; ?>
                    </span>
                </div>
                <a class="account-avatar" href="<?= esc(site_url('panel/profil')) ?>" title="Profil Saya"
                   style="text-decoration:none;">
                    <?= esc(mb_strtoupper(mb_substr(trim($userName) !== '' ? trim($userName) : 'P', 0, 1))) ?>
                </a>
                <form class="logout-form" method="post" action="<?= site_url('logout') ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline btn-sm logout-button" type="submit">Keluar</button>
                </form>
            </div>
        </header>

        <main class="panel-main" id="main-content" tabindex="-1">
            <?= $this->renderSection('content') ?>
        </main>
    </div>

    <script>
        (function () {
            const dropdowns = Array.from(document.querySelectorAll('.nav-dropdown'));
            const searchInput = document.getElementById('sidebarMenuSearch');
            const clearBtn = document.getElementById('sidebarMenuSearchClear');
            const emptyState = document.getElementById('sidebarMenuSearchEmpty');
            const menuItems = Array.from(document.querySelectorAll('[data-menu-item]'));

            function setDropdownState(dropdown, open) {
                dropdown.classList.toggle('is-open', open);
                const toggle = dropdown.querySelector('.nav-dropdown-toggle');
                if (toggle) {
                    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                }
            }

            dropdowns.forEach((dropdown) => {
                const toggle = dropdown.querySelector('.nav-dropdown-toggle');
                if (!toggle) return;
                toggle.addEventListener('click', () => {
                    const isOpen = dropdown.classList.contains('is-open');
                    setDropdownState(dropdown, !isOpen);
                });
            });

            function restoreInitialDropdowns() {
                dropdowns.forEach((dropdown) => {
                    dropdown.classList.remove('is-hidden-by-search');
                    const shouldBeOpen = dropdown.classList.contains('has-active');
                    setDropdownState(dropdown, shouldBeOpen);
                });
            }

            function filterMenus() {
                if (!searchInput) return;
                const query = searchInput.value.trim().toLowerCase();
                if (clearBtn) {
                    clearBtn.classList.toggle('is-visible', query.length > 0);
                }

                if (query === '') {
                    menuItems.forEach((item) => item.classList.remove('is-hidden-by-search'));
                    restoreInitialDropdowns();
                    if (emptyState) emptyState.style.display = 'none';
                    return;
                }

                let totalVisible = 0;

                menuItems.forEach((item) => {
                    const label = (item.getAttribute('data-menu-label') || item.textContent || '').toLowerCase();
                    const matched = label.includes(query);
                    item.classList.toggle('is-hidden-by-search', !matched);
                    if (matched) totalVisible++;
                });

                dropdowns.forEach((dropdown) => {
                    const groupTitle = (dropdown.querySelector('.sidebar-group')?.textContent || '').toLowerCase();
                    const groupMatches = groupTitle.includes(query);
                    const matchingItems = Array.from(dropdown.querySelectorAll('[data-menu-item]'))
                        .filter((el) => !el.classList.contains('is-hidden-by-search'));

                    if (groupMatches && matchingItems.length === 0) {
                        // Jika nama grup cocok, tampilkan semua item di grup tersebut
                        dropdown.querySelectorAll('[data-menu-item]').forEach((el) => {
                            el.classList.remove('is-hidden-by-search');
                            totalVisible++;
                        });
                        dropdown.classList.remove('is-hidden-by-search');
                        setDropdownState(dropdown, true);
                    } else if (matchingItems.length > 0) {
                        dropdown.classList.remove('is-hidden-by-search');
                        setDropdownState(dropdown, true);
                    } else {
                        dropdown.classList.add('is-hidden-by-search');
                        setDropdownState(dropdown, false);
                    }
                });

                if (emptyState) {
                    emptyState.style.display = totalVisible === 0 ? 'block' : 'none';
                }
            }

            if (searchInput) {
                searchInput.addEventListener('input', filterMenus);
                searchInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') {
                        searchInput.value = '';
                        filterMenus();
                        searchInput.blur();
                    }
                });
            }

            if (clearBtn && searchInput) {
                clearBtn.addEventListener('click', () => {
                    searchInput.value = '';
                    filterMenus();
                    searchInput.focus();
                });
            }
        })();
        /* Drawer navigasi mobile (v1.0.24): tombol ☰ hanya hidup pada
           lebar <=900px; dibuka/ditutup body.nav-open + sidebar.is-open.
           Hard guard lebar + listener resize menutup drawer bila layar
           melebar (rotasi/resize) agar state class tidak mengunci. */
        (function () {
            var toggle = document.getElementById('mobileNavToggle');
            var sidebar = document.getElementById('panelSidebar');
            var backdrop = document.getElementById('mobileNavBackdrop');
            if (!toggle || !sidebar) { return; }

            function isMobileNav() { return window.innerWidth <= 900; }

            function setOpen(open) {
                document.body.classList.toggle('nav-open', open);
                sidebar.classList.toggle('is-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
            }

            function isOpen() { return document.body.classList.contains('nav-open'); }

            toggle.addEventListener('click', function () { setOpen(!isOpen()); });
            if (backdrop) {
                backdrop.addEventListener('click', function () { setOpen(false); });
            }
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && isOpen()) { setOpen(false); }
            });
            sidebar.addEventListener('click', function (e) {
                if (e.target.closest('a.sidebar-link')) { setOpen(false); }
            });
            window.addEventListener('resize', function () {
                if (!isMobileNav() && isOpen()) { setOpen(false); }
            });

            function sync() {
                toggle.hidden = !isMobileNav();
                if (!isMobileNav() && isOpen()) { setOpen(false); }
            }
            sync();
            window.addEventListener('resize', sync);
        })();
        /* Label sel tabel untuk tampilan kartu di HP (CSS <=600px membaca
       atribut data-label dari <thead>). Baris hasil refresh AJAX
       (daftar peserta sesi) ikut terlabel lewat MutationObserver.
       Baris colspan (keadaan kosong) dilewati. */
    (function () {
        function labelTable(table) {
            var heads = table.querySelectorAll('thead th');
            if (!heads.length) { return; }
            var labels = [];
            heads.forEach(function (th) { labels.push(th.textContent.trim()); });
            table.querySelectorAll('tbody tr').forEach(function (row) {
                var cells = row.querySelectorAll(':scope > td');
                if (cells.length !== labels.length) { return; }
                cells.forEach(function (td, i) {
                    if (labels[i] && !td.hasAttribute('data-label')) {
                        td.setAttribute('data-label', labels[i]);
                    }
                });
            });
        }
        function labelAll(root) {
            (root || document).querySelectorAll('.data-table').forEach(labelTable);
        }
        labelAll(document);
        var observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (node) {
                    if (node.nodeType !== 1) { return; }
                    if (node.classList && node.classList.contains('data-table')) {
                        labelTable(node);
                    } else if (node.querySelectorAll) {
                        labelAll(node);
                    }
                });
            });
        });
        observer.observe(document.body, { childList: true, subtree: true });
    })();
</script>
<script>
    /* Sinkronisasi token CSRF untuk form POST biasa.
       Config\Security memakai strategi cookie + regenerate=true: setiap POST
       sukses (termasuk POST AJAX seperti pendaftaran perangkat FCM) merotasi
       token, sedangkan input tersembunyi di halaman masih memegang token lama
       -> POST form berikutnya ditolak 403 "The action you requested is not
       allowed.". Hook fetch di bawah menyalin X-CSRF-TOKEN dari setiap respons
       ke SEMUA input csrf di halaman; pageshow() menyegarkan token saat halaman
       dibuka kembali dari bfcache (tombol Back). */
    (function () {
        var INPUT_SELECTOR = 'input[name="csrf_test_name"]';
        var TOKEN_URL = '<?= site_url('panel/csrf-token') ?>';

        function setCsrfToken(token) {
            if (!token || typeof token !== 'string') { return; }
            var inputs = document.querySelectorAll(INPUT_SELECTOR);
            for (var i = 0; i < inputs.length; i++) {
                if (inputs[i].value !== token) { inputs[i].value = token; }
            }
        }
        window.appSetCsrfToken = setCsrfToken;

        if (window.fetch) {
            var nativeFetch = window.fetch;
            window.fetch = function () {
                return nativeFetch.apply(this, arguments).then(function (res) {
                    try {
                        var fresh = res.headers.get('X-CSRF-TOKEN');
                        if (fresh) { setCsrfToken(fresh); }
                    } catch (e) { /* abaikan */ }
                    return res;
                });
            };
        }

        window.addEventListener('pageshow', function (ev) {
            if (!ev.persisted || !window.fetch) { return; }
            window.fetch(TOKEN_URL, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (j && j.ok) { setCsrfToken(j.token); }
            }).catch(function () { /* abaikan */ });
        });
    })();
</script>
</body>
</html>