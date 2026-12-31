<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');

// Wizard instalasi pertama: hanya hidup sebelum writable/installed.lock ada
// (InstallGateFilter menutup route ini setelah terpasang). Tanpa auth.
$routes->group('install', static function ($routes) {
    $routes->get('/', 'InstallController::index');
    $routes->get('form', 'InstallController::form');
    $routes->post('tes-db', 'InstallController::testDatabase');
    $routes->post('run', 'InstallController::run');
    $routes->get('finish', 'InstallController::finish');
    $routes->get('selesai', 'InstallController::done');
});

// Updater: hanya pemegang permission system.update (admin otomatis)
$routes->group('updater', ['filter' => 'permission:system.update'], static function ($routes) {
    $routes->get('/', 'UpdaterController::index');
    $routes->post('run', 'UpdaterController::run');
});

// Backup Database: hanya pemegang permission system.backup (admin otomatis).
// Route di luar grup panel agar URL pendek; semua aksi di controller.
$routes->group('panel/backup', ['filter' => 'permission:system.backup'], static function ($routes) {
    $routes->get('/', 'BackupController::index');
    $routes->post('buat', 'BackupController::create');
    $routes->post('retensi', 'BackupController::prune');
    $routes->get('(:segment)/unduh', 'BackupController::download/$1');
    $routes->post('(:segment)/restore', 'BackupController::restore/$1');
    $routes->post('(:segment)/hapus', 'BackupController::delete/$1');
});

$routes->get('login', 'Auth::loginForm');
$routes->post('login', 'Auth::login');
$routes->post('logout', 'Auth::logout');

// Logo satker: publik (tampil juga di halaman login), file dari writable/branding.
$routes->get('pengaturan/logo', 'InstitutionController::logo');

// Pratinjau kop image satker (Pengaturan): file dari writable/uploads/letterheads.
$routes->get('pengaturan/kop', 'InstitutionController::letterhead');

// Service worker FCM di scope root origin (publik, di-inject dari .env).
// Wajib tanpa auth agar browser bisa mendaftarkannya.
$routes->get('firebase-messaging-sw.js', 'NotificationController::firebaseWorker');

// Verifikasi publik Surat Izin Cuti via QR/token (tanpa login; setiap akses tercatat).
$routes->get('verify-leave/([a-f0-9-]{36})', 'LeaveVerifyController::verify/$1');

// Verifikasi publik Kartu Perawatan BMN via QR/token (tanpa login; setiap akses tercatat).
$routes->get('verify-bmn/([a-f0-9-]{36})', 'BmnVerifyController::verify/$1');

// Verifikasi publik Surat Izin Keluar Kantor via QR/token (tanpa login; setiap akses tercatat).
$routes->get('verify-exitpermit/([a-f0-9-]{36})', 'ExitPermitVerifyController::verify/$1');
$routes->get('verify-exitpermit', 'ExitPermitVerifyController::verify/');

// Form publik Buku Tamu via QR (tanpa login; hanya hidup saat sesi petugas aktif).
$routes->get('buku-tamu/form/([a-f0-9]{48})', 'GuestbookPublicController::form/$1');
$routes->post('buku-tamu/form/([a-f0-9]{48})', 'GuestbookPublicController::submit/$1');
$routes->get('buku-tamu/form/([a-f0-9]{48})/sukses', 'GuestbookPublicController::success/$1');
$routes->get('verify-bmn', 'BmnVerifyController::verify/');
$routes->get('verify-leave', 'LeaveVerifyController::verify/');

$routes->group('panel', ['filter' => 'auth'], static function ($routes) {
    // BMN & Perawatan — tanpa approval; satu permission untuk CRUD + cetak.
    $routes->group('bmn', ['filter' => 'permission:bmn.manage'], static function ($routes) {
        $routes->get('/', 'BmnController::index');
        // SK Pengguna BMN — dokumen induk (1 SK banyak aset/BAST).
        $routes->get('sk', 'BmnController::skIndex');
        $routes->get('sk/tambah', 'BmnController::skCreate');
        $routes->post('sk/simpan', 'BmnController::skStore');
        $routes->get('sk/(:num)', 'BmnController::skShow/$1');
        $routes->get('sk/(:num)/word', 'BmnController::skWordBySk/$1');
        $routes->get('tambah', 'BmnController::create');
        $routes->post('simpan', 'BmnController::store');
        $routes->get('(:num)', 'BmnController::show/$1');
        $routes->get('(:num)/edit', 'BmnController::edit/$1');
        $routes->post('(:num)/update', 'BmnController::update/$1');
        $routes->post('(:num)/hapus', 'BmnController::delete/$1');
        $routes->get('(:num)/foto', 'BmnController::photo/$1');
        $routes->get('(:num)/kartu', 'BmnController::card/$1');
        $routes->get('(:num)/kartu/pdf', 'BmnController::cardPdf/$1');
        $routes->post('(:num)/perawatan/simpan', 'BmnController::storeMaintenance/$1');
        $routes->post('(:num)/perawatan/(:num)/hapus', 'BmnController::deleteMaintenance/$1/$2');
        $routes->post('(:num)/sk/simpan', 'BmnController::storeAssignment/$1');
        $routes->get('penugasan/(:num)/sk/word', 'BmnController::skWord/$1');
        $routes->post('penugasan/(:num)/bast-serah/simpan', 'BmnController::storeHandover/$1');
        $routes->get('penugasan/(:num)/bast-serah/word', 'BmnController::handoverWord/$1');
        $routes->post('penugasan/(:num)/bast-kembali/simpan', 'BmnController::storeReturn/$1');
        $routes->get('penugasan/(:num)/bast-kembali/word', 'BmnController::returnWord/$1');
        $routes->get('ruangan', 'BmnRoomController::index');
        $routes->get('ruangan/tambah', 'BmnRoomController::create');
        $routes->post('ruangan/simpan', 'BmnRoomController::store');
        $routes->get('ruangan/(:num)/edit', 'BmnRoomController::edit/$1');
        $routes->post('ruangan/(:num)/update', 'BmnRoomController::update/$1');
        $routes->post('ruangan/(:num)/hapus', 'BmnRoomController::delete/$1');
        // Template DOCX cetak Word (statis; tidak tertukar dengan (:num)
        // karena segmen pertama bukan angka).
        $routes->get('templates', 'BmnTemplateController::index');
        $routes->post('templates/unggah/(:alpha)', 'BmnTemplateController::upload/$1');
        $routes->post('templates/aktifkan/(:num)', 'BmnTemplateController::activate/$1');
        $routes->post('templates/nonaktif/(:alpha)', 'BmnTemplateController::deactivate/$1');
        $routes->get('templates/unduh/(:num)', 'BmnTemplateController::download/$1');
    });
    // Surat Tugas & SPPD — tanpa approval; satu permission untuk CRUD + cetak Word.
    $routes->group('surat-tugas-sppd', ['filter' => 'permission:travel.manage'], static function ($routes) {
        $routes->get('/', 'TravelController::index');
        $routes->get('tambah', 'TravelController::create');
        $routes->post('simpan', 'TravelController::store');
        $routes->get('(:num)', 'TravelController::show/$1');
        $routes->get('(:num)/edit', 'TravelController::edit/$1');
        $routes->post('(:num)/update', 'TravelController::update/$1');
        $routes->post('(:num)/hapus', 'TravelController::delete/$1');
        $routes->get('(:num)/word', 'TravelController::travelOrderWord/$1');
        $routes->post('(:num)/sppd/(:num)/simpan', 'TravelController::storeSppd/$1/$2');
        $routes->post('(:num)/sppd/(:num)/update', 'TravelController::updateSppd/$1/$2');
        $routes->post('(:num)/sppd/(:num)/hapus', 'TravelController::deleteSppd/$1/$2');
        $routes->get('(:num)/sppd/(:num)/word', 'TravelController::sppdWord/$1/$2');
        $routes->get('(:num)/sppd-semua/word', 'TravelController::sppdCombinedWord/$1');
        // Template DOCX cetak Word (statis; tidak tertukar dengan (:num)
        // karena segmen pertama bukan angka).
        $routes->get('templates', 'TravelTemplateController::index');
        $routes->post('templates/unggah/(:alpha)', 'TravelTemplateController::upload/$1');
        $routes->post('templates/aktifkan/(:num)', 'TravelTemplateController::activate/$1');
        $routes->post('templates/nonaktif/(:alpha)', 'TravelTemplateController::deactivate/$1');
        $routes->get('templates/unduh/(:num)', 'TravelTemplateController::download/$1');
    });
    // Renja/RKA — matriks rencana kerja tahunan; tanpa approval.
    $routes->group('renja', ['filter' => 'permission:renja.manage'], static function ($routes) {
        $routes->get('/', 'RenjaController::index');
        $routes->get('tambah', 'RenjaController::create');
        $routes->post('simpan', 'RenjaController::store');
        $routes->get('(:num)', 'RenjaController::show/$1');
        $routes->post('(:num)/kegiatan/simpan', 'RenjaController::storeActivity/$1');
        $routes->post('(:num)/kegiatan/(:num)/update', 'RenjaController::updateActivity/$1/$2');
        $routes->post('(:num)/kegiatan/(:num)/hapus', 'RenjaController::deleteActivity/$1/$2');
        $routes->post('(:num)/status', 'RenjaController::setStatus/$1');
        $routes->post('(:num)/hapus', 'RenjaController::delete/$1');
        $routes->get('(:num)/ekspor/excel', 'RenjaController::exportExcel/$1');
        $routes->get('(:num)/cetak/word', 'RenjaController::exportWord/$1');
        // Template DOCX cetak Word (statis; segmen pertama bukan angka).
        $routes->get('templates', 'RenjaTemplateController::index');
        $routes->post('templates/unggah/(:alpha)', 'RenjaTemplateController::upload/$1');
        $routes->post('templates/aktifkan/(:num)', 'RenjaTemplateController::activate/$1');
        $routes->post('templates/nonaktif/(:alpha)', 'RenjaTemplateController::deactivate/$1');
        $routes->get('templates/unduh/(:num)', 'RenjaTemplateController::download/$1');
    });
    // Daftar Aplikasi & Infrastruktur TI — inventaris tanpa approval; baca untuk
    // semua pegawai (tik.view), kelola khusus tik.manage (dicek ulang di controller).
    $routes->group('tik', ['filter' => 'permission:tik.view,tik.manage'], static function ($routes) {
        $routes->get('/', 'TikController::index');
        $routes->get('tambah', 'TikController::create');
        $routes->post('simpan', 'TikController::store');
        // Ekspor statis sebelum (:num)/edit agar tidak tertukar.
        $routes->get('ekspor/excel', 'TikController::exportExcel');
        $routes->get('(:num)/edit', 'TikController::edit/$1');
        $routes->post('(:num)/update', 'TikController::update/$1');
        $routes->post('(:num)/hapus', 'TikController::delete/$1');
    });
    // Helpdesk / Insiden TI — tanpa approval; pemohon (helpdesk.request) hanya
    // melihat tiketnya sendiri, Pengelola (helpdesk.manage) semua antrean +
    // status/PIC/resolusi. Otorisasi per-baris dicek ulang di controller.
    $routes->group('helpdesk', ['filter' => 'permission:helpdesk.request,helpdesk.manage'], static function ($routes) {
        $routes->get('/', 'HelpdeskController::index');
        $routes->get('tambah', 'HelpdeskController::create');
        $routes->post('simpan', 'HelpdeskController::store');
        // Laporan agregat (hanya helpdesk.manage — dicek ulang di controller).
        $routes->get('laporan', 'HelpdeskReportController::index');
        $routes->get('laporan/excel', 'HelpdeskReportController::exportExcel');
        $routes->post('(:num)/status', 'HelpdeskController::handle/$1');
        $routes->post('(:num)/komentar', 'HelpdeskController::comment/$1');
        $routes->post('(:num)/batal', 'HelpdeskController::cancel/$1');
        $routes->get('(:num)', 'HelpdeskController::show/$1');
    });

    // Monitor Backup — log hasil cron sinkronisasi eksternal + laporan
    // bulanan/triwulanan/tahunan. Filter OR: backup.view ATAU backup.manage;
    // aksi kelola job (POST job/simpan) dicek ulang di controller.
    $routes->group('monitor-backup', ['filter' => 'permission:backup.view,backup.manage'], static function ($routes) {
        $routes->get('/', 'MonitorBackupController::index');
        $routes->post('job/simpan', 'MonitorBackupController::saveJob');
        // Segmen literal sebelum placeholder (:num).
        $routes->get('laporan', 'MonitorBackupController::report');
        $routes->get('laporan/pdf', 'MonitorBackupController::reportPdf');
        $routes->get('(:num)', 'MonitorBackupController::show/$1');
    });
    // Penomoran Dokumen — fondasi pola/segmen/counter; tanpa approval.
    $routes->group('penomoran', ['filter' => 'permission:number.manage'], static function ($routes) {
        $routes->get('/', 'DocumentNumberController::index');
        $routes->get('tambah', 'DocumentNumberController::create');
        $routes->post('simpan', 'DocumentNumberController::store');
        $routes->get('(:num)', 'DocumentNumberController::show/$1');
        $routes->get('(:num)/edit', 'DocumentNumberController::edit/$1');
        $routes->post('(:num)/update', 'DocumentNumberController::update/$1');
        $routes->post('(:num)/hapus', 'DocumentNumberController::delete/$1');
        $routes->post('(:num)/segmen/simpan', 'DocumentNumberController::storeSegment/$1');
        $routes->post('(:num)/segmen/(:num)/hapus', 'DocumentNumberController::deleteSegment/$1/$2');
        $routes->get('(:num)/pratinjau', 'DocumentNumberController::preview/$1');
        $routes->post('(:num)/terbit-uji', 'DocumentNumberController::issueTest/$1');
    });
    // Surat Keluar — tanpa approval; nomor otomatis dari fondasi penomoran saat diterbitkan.
    $routes->group('surat-keluar', ['filter' => 'permission:outgoing.manage'], static function ($routes) {
        $routes->get('/', 'OutgoingLetterController::index');
        $routes->get('tambah', 'OutgoingLetterController::create');
        $routes->post('simpan', 'OutgoingLetterController::store');
        $routes->get('(:num)', 'OutgoingLetterController::show/$1');
        $routes->get('(:num)/edit', 'OutgoingLetterController::edit/$1');
        $routes->post('(:num)/update', 'OutgoingLetterController::update/$1');
        $routes->post('(:num)/terbitkan', 'OutgoingLetterController::issue/$1');
        $routes->post('(:num)/hapus', 'OutgoingLetterController::delete/$1');
        $routes->get('(:num)/word', 'OutgoingLetterController::word/$1');
    });
    // Dokumen & SK generik — tanpa approval; nomor manual atau otomatis dari pola.
    // Route statis (jenis...) didaftarkan SEBELUM wildcard (:num) agar tidak tertukar.
    $routes->group('dokumen-sk', ['filter' => 'permission:documents.manage'], static function ($routes) {
        $routes->get('/', 'GenericDocumentController::index');
        $routes->get('tambah', 'GenericDocumentController::create');
        $routes->post('simpan', 'GenericDocumentController::store');
        $routes->get('jenis', 'GenericDocumentController::templates');
        $routes->get('jenis/tambah', 'GenericDocumentController::createTemplate');
        $routes->post('jenis/simpan', 'GenericDocumentController::storeTemplate');
        $routes->get('jenis/(:num)/edit', 'GenericDocumentController::editTemplate/$1');
        $routes->post('jenis/(:num)/update', 'GenericDocumentController::updateTemplate/$1');
        $routes->post('jenis/(:num)/hapus', 'GenericDocumentController::deleteTemplate/$1');
        $routes->post('jenis/(:num)/template-docx', 'GenericDocumentController::uploadTemplateDocx/$1');
        $routes->post('jenis/(:num)/template-docx/nonaktifkan', 'GenericDocumentController::deactivateTemplateDocx/$1');
        $routes->get('jenis/template-versi/(:num)/unduh', 'GenericDocumentController::downloadTemplateDocx/$1');
        $routes->post('jenis/template-versi/(:num)/hapus', 'GenericDocumentController::deleteTemplateDocx/$1');
        $routes->get('(:num)', 'GenericDocumentController::show/$1');
        $routes->get('(:num)/edit', 'GenericDocumentController::edit/$1');
        $routes->post('(:num)/update', 'GenericDocumentController::update/$1');
        $routes->post('(:num)/terbitkan', 'GenericDocumentController::issue/$1');
        $routes->get('(:num)/gandakan', 'GenericDocumentController::duplicate/$1');
        $routes->post('(:num)/hapus', 'GenericDocumentController::delete/$1');
        $routes->get('(:num)/word', 'GenericDocumentController::word/$1');
    });
    // Rapat — tanpa approval; undangan + absensi per rapat + notulen.
    // Filter permission:meeting.manage,meeting.view (OR); aksi mengelola
    // dicek ulang di controller dengan can('meeting.manage').
    $routes->group('rapat', ['filter' => 'permission:meeting.manage,meeting.view'], static function ($routes) {
        $routes->get('/', 'MeetingController::index');
        $routes->get('tambah', 'MeetingController::create');
        $routes->post('simpan', 'MeetingController::store');
        $routes->get('tindak-lanjut.csv', 'MeetingController::followUpsCsv');
        $routes->get('(:num)', 'MeetingController::show/$1');
        $routes->get('(:num)/edit', 'MeetingController::edit/$1');
        $routes->post('(:num)/update', 'MeetingController::update/$1');
        $routes->post('(:num)/hapus', 'MeetingController::delete/$1');
        $routes->post('(:num)/terbitkan-undangan', 'MeetingController::issueInvitation/$1');
        $routes->post('(:num)/selesai', 'MeetingController::complete/$1');
        $routes->post('(:num)/batalkan', 'MeetingController::cancel/$1');
        $routes->post('(:num)/kehadiran', 'MeetingController::recordParticipantAttendance/$1');
        $routes->post('(:num)/notulen/simpan', 'MeetingController::storeMinutes/$1');
        $routes->post('(:num)/notulen/terbitkan', 'MeetingController::issueMinutes/$1');
        $routes->post('(:num)/tindak-lanjut/update', 'MeetingController::updateFollowUp/$1');
        $routes->post('(:num)/lampiran/simpan', 'MeetingController::storeAttachment/$1');
        $routes->get('(:num)/lampiran/(:num)', 'MeetingController::downloadAttachment/$1/$2');
        $routes->post('(:num)/lampiran/(:num)/hapus', 'MeetingController::deleteAttachment/$1/$2');
        $routes->get('(:num)/undangan/word', 'MeetingController::invitationWord/$1');
        $routes->get('(:num)/undangan/pdf', 'MeetingController::invitationPdf/$1');
        $routes->get('(:num)/notulen/word', 'MeetingController::minutesWord/$1');
        $routes->get('(:num)/notulen/pdf', 'MeetingController::minutesPdf/$1');
        $routes->get('(:num)/daftar-hadir/pdf', 'MeetingController::attendancePdf/$1');
        $routes->get('(:num)/daftar-hadir/word', 'MeetingController::attendanceWord/$1');
        $routes->get('(:num)/daftar-hadir/csv', 'MeetingController::attendanceCsv/$1');
    });
    // Pengingat — notifikasi custom terjadwal; satu permission reminder.manage
    // (tanpa approval). Dispatch dijalankan cron eksternal `php spark reminder:dispatch --cron`.
    $routes->group('pengingat', ['filter' => 'permission:reminder.manage'], static function ($routes) {
        $routes->get('/', 'ReminderController::index');
        $routes->get('tambah', 'ReminderController::create');
        $routes->post('simpan', 'ReminderController::store');
        $routes->get('(:num)', 'ReminderController::show/$1');
        $routes->get('(:num)/edit', 'ReminderController::edit/$1');
        $routes->post('(:num)/update', 'ReminderController::update/$1');
        $routes->post('(:num)/toggle', 'ReminderController::toggle/$1');
        $routes->post('(:num)/hapus', 'ReminderController::delete/$1');
        $routes->post('(:num)/pesan/simpan', 'ReminderController::storeMessage/$1');
        $routes->post('(:num)/pesan/(:num)/update', 'ReminderController::updateMessage/$1/$2');
        $routes->post('(:num)/pesan/(:num)/toggle', 'ReminderController::toggleMessage/$1/$2');
        $routes->post('(:num)/pesan/(:num)/hapus', 'ReminderController::deleteMessage/$1/$2');
    });
    // SOP — Standar Prosedur Operasional tanpa approval. Baca (sop.view) untuk
    // semua pegawai login; kelola (sop.manage) untuk pengelola. Nomor milik
    // rantai SOP: hanya root yang menyimpan nomor, revisi mewarisi nomor rantai.
    $routes->group('sop', ['filter' => 'permission:sop.view'], static function ($routes) {
        $routes->get('/', 'SopController::index');
        $routes->get('(:num)', 'SopController::show/$1');
        $routes->get('(:num)/cover/pdf', 'SopController::coverPdf/$1');
        $routes->get('(:num)/cover/word', 'SopController::coverWord/$1');
        $routes->get('(:num)/lampiran/(:num)/unduh', 'SopController::downloadAttachment/$1/$2');
    });
    $routes->group('sop', ['filter' => 'permission:sop.manage'], static function ($routes) {
        $routes->get('tambah', 'SopController::create');
        $routes->post('simpan', 'SopController::store');
        $routes->get('(:num)/edit', 'SopController::edit/$1');
        $routes->post('(:num)/update', 'SopController::update/$1');
        $routes->post('(:num)/terbit', 'SopController::issue/$1');
        $routes->post('(:num)/revisi', 'SopController::revise/$1');
        $routes->post('(:num)/arsip', 'SopController::archive/$1');
        $routes->post('(:num)/hapus', 'SopController::delete/$1');
        $routes->post('kategori/simpan', 'SopController::storeCategory');
        $routes->post('kategori/(:num)/toggle', 'SopController::toggleCategory/$1');
        $routes->post('(:num)/lampiran/simpan', 'SopController::storeAttachment/$1');
        $routes->post('(:num)/lampiran/(:num)/hapus', 'SopController::deleteAttachment/$1/$2');
    });
    // Daftar Tugas (ToDo) — scope personal: tugas sendiri + ditugaskan ke pemanggil.
    // Semua role punya todo.manage; otorisasi per-baris dicek di controller (created_by/assigned_to).
    $routes->group('todos', ['filter' => 'permission:todo.manage'], static function ($routes) {
        $routes->get('/', 'TodoController::index');
        $routes->get('tambah', 'TodoController::create');
        $routes->post('simpan', 'TodoController::store');
        $routes->get('(:num)/edit', 'TodoController::edit/$1');
        $routes->post('(:num)/update', 'TodoController::update/$1');
        $routes->post('(:num)/toggle', 'TodoController::toggle/$1');
        $routes->post('(:num)/hapus', 'TodoController::delete/$1');
    });
    // Pelaporan — register & tracking laporan wajib satker tanpa approval.
    // Status pelacakan belum_disusun → disusun → diserahkan; saat penyerahan
    // dapat dimajukan ke periode berikutnya (due_date maju sesuai periodisitas).
    $routes->group('laporan', ['filter' => 'permission:report.manage'], static function ($routes) {
        $routes->get('/', 'ReportController::index');
        $routes->get('tambah', 'ReportController::create');
        $routes->post('simpan', 'ReportController::store');
        $routes->get('(:num)', 'ReportController::show/$1');
        $routes->get('(:num)/edit', 'ReportController::edit/$1');
        $routes->post('(:num)/update', 'ReportController::update/$1');
        $routes->post('(:num)/status', 'ReportController::setStatus/$1');
        $routes->post('(:num)/hapus', 'ReportController::delete/$1');
        $routes->post('(:num)/berkas/simpan', 'ReportController::storeFile/$1');
        $routes->get('(:num)/berkas/(:num)/unduh', 'ReportController::downloadFile/$1/$2');
        $routes->post('(:num)/berkas/(:num)/hapus', 'ReportController::deleteFile/$1/$2');
    });
    // Persediaan — tanpa approval berjenjang; route grup permission:stock.manage,stock.request (OR).
    // Aksi mengelola/penerimaan/reservasi/pengeluaran dicek ulang di controller dengan can('stock.manage').
    $routes->group('persediaan', ['filter' => 'permission:stock.manage,stock.request'], static function ($routes) {
        // Master & stok (pengelola)
        $routes->get('/', 'StockController::index');
        $routes->get('gudang', 'StockController::locations');
        $routes->get('gudang/tambah', 'StockController::createLocation');
        $routes->post('gudang/simpan', 'StockController::storeLocation');
        $routes->get('gudang/(:num)/edit', 'StockController::editLocation/$1');
        $routes->post('gudang/(:num)/update', 'StockController::updateLocation/$1');
        $routes->get('barang', 'StockController::items');
        $routes->get('barang/tambah', 'StockController::createItem');
        $routes->post('barang/simpan', 'StockController::storeItem');
        $routes->get('barang/(:num)/edit', 'StockController::editItem/$1');
        $routes->post('barang/(:num)/update', 'StockController::updateItem/$1');
        $routes->get('barang/(:num)/kartu-stok', 'StockController::stockCard/$1');
        $routes->get('barang/(:num)/kartu-stok.csv', 'StockController::stockCardCsv/$1');
        // Penerimaan
        $routes->get('penerimaan/tambah', 'StockController::createReceipt');
        $routes->post('penerimaan/simpan', 'StockController::storeReceipt');
        $routes->get('penerimaan/(:num)', 'StockController::showReceipt/$1');
        // Katalog & keranjang (belanja online): keranjang = draft bon milik pegawai.
        $routes->get('katalog', 'StockController::catalog');
        $routes->get('keranjang', 'StockController::cart');
        $routes->post('keranjang/tambah', 'StockController::cartAdd');
        $routes->post('keranjang/ubah', 'StockController::cartUpdate');
        $routes->post('keranjang/hapus-bar', 'StockController::cartRemoveLine');
        $routes->post('keranjang/kosongkan', 'StockController::cartClear');
        $routes->post('keranjang/checkout', 'StockController::cartCheckout');
        // Permintaan (bon)
        $routes->get('permintaan', 'StockController::requests');
        $routes->get('permintaan/tambah', 'StockController::createRequest');
        $routes->post('permintaan/simpan', 'StockController::storeRequest');
        $routes->get('permintaan/(:num)', 'StockController::showRequest/$1');
        $routes->get('permintaan/(:num)/edit', 'StockController::editRequest/$1');
        $routes->post('permintaan/(:num)/update', 'StockController::updateRequest/$1');
        $routes->post('permintaan/(:num)/ajukan', 'StockController::submitRequest/$1');
        $routes->post('permintaan/(:num)/verifikasi', 'StockController::verifyRequest/$1');
        $routes->post('permintaan/(:num)/siapkan', 'StockController::prepareRequest/$1');
        $routes->post('permintaan/(:num)/keluarkan', 'StockController::issueRequest/$1');
        $routes->post('permintaan/(:num)/kembalikan', 'StockController::returnRequest/$1');
        $routes->post('permintaan/(:num)/tolak', 'StockController::rejectRequest/$1');
        $routes->post('permintaan/(:num)/batalkan', 'StockController::cancelRequest/$1');
        // Keputusan barang usulan (belum ada di master) pada baris bon: petakan/buat baru/tolak.
        $routes->post('permintaan/(:num)/usulan/(:num)', 'StockController::resolveProposal/$1/$2');
        // Usulan pembelian (kekurangan stok, stok minimum, barang baru) untuk pengadaan berikutnya.
        $routes->get('usulan-belanja', 'StockController::purchaseNeeds');
        $routes->get('usulan-belanja.csv', 'StockController::purchaseNeedsCsv');
        $routes->post('usulan-belanja/tambah', 'StockController::storePurchaseNeed');
        $routes->post('usulan-belanja/tandai', 'StockController::markPurchaseNeeds');
        $routes->post('usulan-belanja/(:num)/batal', 'StockController::cancelPurchaseNeed/$1');
        // Cetak bon
        $routes->get('permintaan/(:num)/bon/pdf', 'StockController::bonPdf/$1');
        $routes->get('permintaan/(:num)/bon/word', 'StockController::bonWord/$1');
        $routes->get('permintaan/(:num)/tanda-terima/pdf', 'StockController::receiptPdf/$1');
        $routes->get('permintaan/(:num)/tanda-terima/word', 'StockController::receiptWord/$1');
        // Opname & disposal
        $routes->get('opname', 'StockController::opnames');
        $routes->get('opname/tambah', 'StockController::createOpname');
        $routes->post('opname/simpan', 'StockController::storeOpname');
        $routes->get('opname/(:num)', 'StockController::showOpname/$1');
        $routes->post('opname/(:num)/posting', 'StockController::postOpname/$1');
        $routes->get('penghapusan/tambah', 'StockController::createDisposal');
        $routes->post('penghapusan/simpan', 'StockController::storeDisposal');
        $routes->get('persediaan.csv', 'StockController::inventoryCsv');
        // Contoh data ringkas (1 gudang, 20 barang, 2 penerimaan) — khusus stock.manage, dicek ulang di controller.
        $routes->post('contoh/buat', 'StockController::createSampleData');
        $routes->post('contoh/hapus', 'StockController::deleteSampleData');
    });
    // Izin Keluar Kantor — versi rencana (tanpa actual keluar/kembali).
    // Filter permission:exitpermit.request,exitpermit.approve,exitpermit.report (OR);
    // kepemilikan/putusan/pantau dicek ulang di controller.
    $routes->group('izin-keluar', ['filter' => 'permission:exitpermit.request,exitpermit.approve,exitpermit.report'], static function ($routes) {
        $routes->get('/', 'ExitPermitController::index');
        // Antrean persetujuan atasan (khusus pending_supervisor yang bisa
        // diputus pengguna). Route literal harus sebelum (:num).
        $routes->get('persetujuan', 'ExitPermitController::approvals');
        $routes->get('pantau', 'ExitPermitController::monitor');
        $routes->get('rekap.csv', 'ExitPermitController::reportCsv');
        $routes->get('tambah', 'ExitPermitController::create');
        $routes->post('simpan', 'ExitPermitController::store');
        $routes->get('(:num)', 'ExitPermitController::show/$1');
        $routes->get('(:num)/edit', 'ExitPermitController::edit/$1');
        $routes->post('(:num)/update', 'ExitPermitController::update/$1');
        $routes->post('(:num)/ajukan', 'ExitPermitController::submit/$1');
        $routes->post('(:num)/putusan', 'ExitPermitController::decide/$1');
        $routes->post('(:num)/batal', 'ExitPermitController::cancel/$1');
        $routes->post('(:num)/hapus', 'ExitPermitController::destroy/$1');
        $routes->get('(:num)/surat/pdf', 'ExitPermitController::permitPdf/$1');
        $routes->get('(:num)/surat/word', 'ExitPermitController::permitWord/$1');
    });
    $routes->get('/', 'Dashboard::index');
    // Feed events kalender Dashboard (hari libur + rapat; sumber terbuka).
    $routes->get('dashboard/kalender/events', 'Dashboard::calendarEvents');

    // SAKIP — Pengumpulan Capaian Kinerja Bulanan.
    // Filter permission:sakip.manage,sakip.report,sakip.verify (OR);
    // kepemilikan PIC/verifikator dicek ulang di controller.
    // Route literal (sasaran/iku/perjanjian-kerja/periode/capaian-saya/
    // verifikasi/rekap) didaftarkan sebelum wildcard (:num) bila perlu.
    $routes->group('sakip', ['filter' => 'permission:sakip.manage,sakip.report,sakip.verify'], static function ($routes) {
        $routes->get('/', 'SakipController::index');
        // Master (khusus sakip.manage, dicek ulang di controller)
        $routes->get('sasaran', 'SakipController::goals');
        $routes->post('sasaran/simpan', 'SakipController::storeGoal');
        $routes->post('sasaran/(:num)/update', 'SakipController::updateGoal/$1');
        $routes->post('sasaran/(:num)/hapus', 'SakipController::deleteGoal/$1');
        $routes->get('iku', 'SakipController::indicators');
        $routes->post('iku/simpan', 'SakipController::storeIndicator');
        $routes->post('iku/(:num)/update', 'SakipController::updateIndicator/$1');
        $routes->post('iku/(:num)/hapus', 'SakipController::deleteIndicator/$1');
        $routes->get('perjanjian-kerja', 'SakipController::agreements');
        $routes->post('perjanjian-kerja/simpan', 'SakipController::storeAgreement');
        $routes->get('perjanjian-kerja/(:num)', 'SakipController::showAgreement/$1');
        $routes->post('perjanjian-kerja/(:num)/target/simpan', 'SakipController::addTarget/$1');
        $routes->post('perjanjian-kerja/(:num)/target/(:num)/update', 'SakipController::updateTarget/$1/$2');
        $routes->post('perjanjian-kerja/(:num)/target/(:num)/hapus', 'SakipController::deleteTarget/$1/$2');
        $routes->post('perjanjian-kerja/(:num)/aktifkan', 'SakipController::activateAgreement/$1');
        $routes->post('perjanjian-kerja/(:num)/tutup', 'SakipController::closeAgreement/$1');
        $routes->post('perjanjian-kerja/(:num)/revisi', 'SakipController::reviseAgreement/$1');
        // Template cetak dokumen SAKIP (daftar IKU + target PK) — pola BMN/Travel.
        $routes->get('templates', 'SakipTemplateController::index');
        $routes->post('templates/unggah/(:segment)', 'SakipTemplateController::upload/$1');
        $routes->post('templates/aktifkan/(:num)', 'SakipTemplateController::activate/$1');
        $routes->post('templates/nonaktif/(:segment)', 'SakipTemplateController::deactivate/$1');
        $routes->get('templates/unduh/(:num)', 'SakipTemplateController::download/$1');
        // Cetak dokumen IKU + target PK (Word & PDF).
        $routes->get('perjanjian-kerja/(:num)/cetak/word', 'SakipController::cetakIkuWord/$1');
        $routes->get('perjanjian-kerja/(:num)/cetak/pdf', 'SakipController::cetakIkuPdf/$1');
        $routes->get('periode', 'SakipController::periods');
        $routes->post('periode/simpan', 'SakipController::storePeriod');
        $routes->post('periode/(:num)/toggle', 'SakipController::togglePeriod/$1');
        $routes->post('periode/(:num)/hapus', 'SakipController::deletePeriod/$1');
        // Pengisian PIC
        $routes->get('capaian-saya', 'SakipController::myAchievements');
        $routes->post('capaian-saya/simpan', 'SakipController::storeAchievement');
        $routes->get('capaian/(:num)', 'SakipController::showAchievement/$1');
        $routes->post('capaian/(:num)/ajukan', 'SakipController::submitAchievement/$1');
        $routes->post('capaian/(:num)/batal', 'SakipController::cancelAchievement/$1');
        $routes->post('capaian/(:num)/bukti/simpan', 'SakipController::storeEvidence/$1');
        $routes->get('capaian/(:num)/bukti/(:num)', 'SakipController::downloadEvidence/$1/$2');
        $routes->post('capaian/(:num)/bukti/(:num)/hapus', 'SakipController::deleteEvidence/$1/$2');
        // Verifikasi per IKU
        $routes->get('verifikasi', 'SakipController::verificationQueue');
        $routes->post('capaian/(:num)/verifikasi', 'SakipController::verifyAchievement/$1');
        // Rekap (CSV memakai query ?year=&quarter=)
        $routes->get('rekap', 'SakipController::recap');
        $routes->get('rekap.csv', 'SakipController::recapCsv');
    });

    // Potongan Bendahara — penghasilan & cicilan/pinjaman pegawai.
    // Filter permission:bendahara.manage,bendahara.view (OR); halaman
    // "saya" & aksi.manage dicek ulang kepemilikan/wewenang di controller.
    $routes->group('bendahara', ['filter' => 'permission:bendahara.manage,bendahara.view'], static function ($routes) {
        $routes->get('/', 'BendaharaController::index');
        $routes->get('saya', 'BendaharaController::saya');
        // Katalog tipe penghasilan custom + isian bulanan (bendahara.manage).
        $routes->get('tipe-penghasilan', 'BendaharaController::incomeTypes');
        $routes->post('tipe-penghasilan/simpan', 'BendaharaController::storeIncomeType');
        $routes->post('tipe-penghasilan/(:num)/update', 'BendaharaController::updateIncomeType/$1');
        $routes->post('tipe-penghasilan/(:num)/toggle', 'BendaharaController::toggleIncomeType/$1');
        $routes->post('tipe-penghasilan/(:num)/hapus', 'BendaharaController::deleteIncomeType/$1');
        $routes->get('penghasilan', 'BendaharaController::incomes');
        $routes->post('penghasilan/simpan', 'BendaharaController::storeIncomes');
        $routes->post('penghasilan/salin', 'BendaharaController::copyIncomes');
        // Pinjaman & angsuran (literal 'buat' sebelum wildcard (:num)).
        $routes->get('cicilan', 'BendaharaController::loans');
        $routes->get('cicilan/buat', 'BendaharaController::loanForm');
        $routes->post('cicilan/simpan', 'BendaharaController::storeLoan');
        $routes->get('cicilan/(:num)', 'BendaharaController::loanShow/$1');
        $routes->post('cicilan/(:num)/lunasi', 'BendaharaController::payOffLoan/$1');
        $routes->post('cicilan/(:num)/hapus', 'BendaharaController::deleteLoan/$1');
        $routes->post('angsuran/(:num)/potong', 'BendaharaController::markDeducted/$1');
        $routes->post('angsuran/(:num)/tangguh', 'BendaharaController::postponeInstallment/$1');
        $routes->post('angsuran/(:num)/batal-tangguh', 'BendaharaController::undoPostpone/$1');
        // Rekap bulanan (penghasilan − angsuran jatuh tempo = net).
        $routes->get('rekap', 'BendaharaController::recap');
        $routes->post('rekap/potong-semua', 'BendaharaController::recapDeductAll');
    });

    // Pengaturan Integrasi WhatsApp — admin saja (wa.manage): toggle master,
    // URL API kustom, provider, nomor uji, riwayat push keluar, dan aturan
    // jawaban otomatis kustom (exact-match; dicocokkan webhook chat di luar
    // percakapan/state machine & intent bawaan).
    $routes->group('whatsapp', ['filter' => 'permission:wa.manage'], static function ($routes) {
        $routes->get('/', 'WaSettingController::index');
        $routes->post('simpan', 'WaSettingController::update');
        $routes->post('uji', 'WaSettingController::test');
        $routes->post('auto-reply/simpan', 'WaSettingController::autoReplySave');
        $routes->post('auto-reply/toggle/(:num)', 'WaSettingController::autoReplyToggle/$1');
        $routes->post('auto-reply/hapus/(:num)', 'WaSettingController::autoReplyDelete/$1');
        $routes->post('auto-reply/uji/(:num)', 'WaSettingController::autoReplyTest/$1');
        // Menu kustom (nomor 5+) — CRUD item menu dinamis
        $routes->post('menu/simpan', 'WaSettingController::menuSave');
        $routes->post('menu/toggle/(:num)', 'WaSettingController::menuToggle/$1');
        $routes->post('menu/hapus/(:num)', 'WaSettingController::menuDelete/$1');
    });

    // Buku Tamu — petugas (guestbook.manage) + pegawai (guestbook.view).
    // Antrean/proses/aktivasi/QR/tujuan/pengaturan khusus petugas
    // (dicek ulang di controller); konfirmasi khusus pegawai yang ditemui.
    $routes->group('buku-tamu', ['filter' => 'permission:guestbook.manage,guestbook.view'], static function ($routes) {
        $routes->get('/', 'GuestbookController::index');
        $routes->get('tambah', 'GuestbookController::create');
        $routes->post('simpan', 'GuestbookController::store');
        $routes->get('semua', 'GuestbookController::visitsAll');
        $routes->get('kunjungan-saya', 'GuestbookController::myVisits');
        $routes->post('(:num)/konfirmasi', 'GuestbookController::confirm/$1');
        $routes->get('(:num)/proses', 'GuestbookController::processForm/$1');
        $routes->post('(:num)/proses', 'GuestbookController::process/$1');
        $routes->post('(:num)/masuk', 'GuestbookController::checkIn/$1');
        $routes->post('(:num)/keluar', 'GuestbookController::checkOut/$1');
        $routes->post('aktifkan', 'GuestbookController::activate');
        $routes->post('nonaktifkan', 'GuestbookController::deactivate');
        $routes->get('qr-html', 'GuestbookController::qrPrint');
        $routes->get('tujuan', 'GuestbookController::purposes');
        $routes->post('tujuan/simpan', 'GuestbookController::purposeStore');
        $routes->post('tujuan/(:num)/toggle', 'GuestbookController::purposeToggle/$1');
        $routes->get('pengaturan', 'GuestbookController::settingsForm');
        $routes->post('pengaturan/simpan', 'GuestbookController::settingsSave');
    });

    // Kepegawaian
    $routes->group('pegawai', ['filter' => 'permission:employee.manage'], static function ($routes) {
        $routes->get('/', 'EmployeeController::index');
        $routes->get('tambah', 'EmployeeController::create');
        $routes->post('simpan', 'EmployeeController::store');
        $routes->get('(:num)/edit', 'EmployeeController::edit/$1');
        $routes->post('(:num)/update', 'EmployeeController::update/$1');
        $routes->post('(:num)/hapus', 'EmployeeController::delete/$1');
        // Impor pegawai dari API SIMTEPA (URL dari Pengaturan; route tetap
        // di grup employee.manage agar tidak bisa dipanggil role lain).
        $routes->post('impor-api', 'EmployeeController::importFromApi');
    });

    // Monitor Status FCM — dashboard kesehatan push notification (admin/system.backup)
    $routes->group('system/fcm-monitor', ['filter' => 'permission:system.backup,user.manage'], static function ($routes) {
        $routes->get('/', 'FcmMonitorController::index');
        $routes->post('retry', 'FcmMonitorController::retry');
    });

    // Sistem
    $routes->group('users', ['filter' => 'permission:user.manage'], static function ($routes) {
        $routes->get('/', 'UserController::index');
        $routes->get('tambah', 'UserController::create');
        $routes->post('simpan', 'UserController::store');
        $routes->get('(:num)/edit', 'UserController::edit/$1');
        $routes->post('(:num)/update', 'UserController::update/$1');
        $routes->post('(:num)/hapus', 'UserController::delete/$1');
        $routes->post('(:num)/uji-fcm', 'UserController::testFcm/$1');
        $routes->post('(:num)/uji-fcm-cron', 'UserController::testFcmCron/$1');
    });

    // Organisasi: unit kerja & jabatan
    $routes->group('organisasi', ['filter' => 'permission:organization.manage'], static function ($routes) {
        $routes->get('/', 'WorkUnitController::index');
        $routes->get('unit/tambah', 'WorkUnitController::create');
        $routes->post('unit/simpan', 'WorkUnitController::store');
        $routes->get('unit/(:num)/edit', 'WorkUnitController::edit/$1');
        $routes->post('unit/(:num)/update', 'WorkUnitController::update/$1');
        $routes->post('unit/(:num)/hapus', 'WorkUnitController::delete/$1');

        $routes->get('jabatan', 'PositionController::index');
        $routes->get('jabatan/tambah', 'PositionController::create');
        $routes->post('jabatan/simpan', 'PositionController::store');
        $routes->get('jabatan/(:num)/edit', 'PositionController::edit/$1');
        $routes->post('jabatan/(:num)/update', 'PositionController::update/$1');
        $routes->post('jabatan/(:num)/hapus', 'PositionController::delete/$1');
        $routes->get('struktur', 'StrukturController::index');
    });

    // Plt / Plh & delegasi wewenang
    $routes->group('delegasi', ['filter' => 'permission:delegation.manage'], static function ($routes) {
        $routes->get('/', 'DelegationController::index');
        $routes->get('tambah', 'DelegationController::create');
        $routes->post('simpan', 'DelegationController::store');
        $routes->get('(:num)/edit', 'DelegationController::edit/$1');
        $routes->post('(:num)/update', 'DelegationController::update/$1');
        $routes->post('(:num)/nonaktifkan', 'DelegationController::deactivate/$1');
        $routes->post('(:num)/hapus', 'DelegationController::delete/$1');
    });

    $routes->group('peran', ['filter' => 'permission:role.manage'], static function ($routes) {
        $routes->get('/', 'RoleController::index');
        $routes->get('tambah', 'RoleController::create');
        $routes->post('simpan', 'RoleController::store');
        $routes->get('(:num)/edit', 'RoleController::edit/$1');
        $routes->post('(:num)/update', 'RoleController::update/$1');
        $routes->post('(:num)/hapus', 'RoleController::delete/$1');
    });

    $routes->group('audit', ['filter' => 'permission:audit.view'], static function ($routes) {
        $routes->get('/', 'AuditController::index');
    });

    // Cuti
    $routes->group('cuti', ['filter' => 'permission:leave.request,leave.view.all,leave.permit.issue'], static function ($routes) {
        $routes->get('/', 'LeaveController::index');
        $routes->get('ajukan', 'LeaveController::create');
        $routes->post('simpan', 'LeaveController::store');
        $routes->get('(:num)', 'LeaveController::show/$1');
        $routes->get('(:num)/word', 'LeaveController::wordForm/$1');
        $routes->get('(:num)/surat', 'LeavePermitController::show/$1');
        $routes->post('(:num)/surat/terbitkan', 'LeavePermitController::issue/$1');
        $routes->get('(:num)/surat/pdf', 'LeavePermitController::pdf/$1');
        $routes->post('(:num)/batal', 'LeaveController::cancel/$1');
        $routes->post('(:num)/penyesuaian', 'LeaveController::requestAdjustment/$1');
    });

    $routes->group('jenis-cuti', ['filter' => 'permission:leave.type.manage'], static function ($routes) {
        $routes->get('/', 'LeaveTypeController::index');
        $routes->get('tambah', 'LeaveTypeController::create');
        $routes->post('simpan', 'LeaveTypeController::store');
        $routes->get('(:num)/edit', 'LeaveTypeController::edit/$1');
        $routes->post('(:num)/update', 'LeaveTypeController::update/$1');
        $routes->post('(:num)/hapus', 'LeaveTypeController::delete/$1');
    });

    $routes->group('hari-libur', ['filter' => 'permission:leave.holiday.manage'], static function ($routes) {
        $routes->get('/', 'HolidayController::index');
        $routes->get('tambah', 'HolidayController::create');
        $routes->post('simpan', 'HolidayController::store');
        $routes->get('impor', 'HolidayController::importForm');
        $routes->post('impor/simpan', 'HolidayController::importStore');
        $routes->get('(:num)/edit', 'HolidayController::edit/$1');
        $routes->post('(:num)/update', 'HolidayController::update/$1');
        $routes->post('(:num)/hapus', 'HolidayController::delete/$1');
    });

    $routes->group('persetujuan', ['filter' => 'permission:leave.approval.access,leave.permit.issue'], static function ($routes) {
        $routes->get('/', 'ApprovalController::index');
        $routes->get('(:num)', 'ApprovalController::detail/$1');
        $routes->post('(:num)/keputusan', 'ApprovalController::decide/$1');
    });

    $routes->group('penyesuaian-cuti', ['filter' => 'permission:leave.adjust.decide'], static function ($routes) {
        $routes->get('/', 'AdjustmentController::index');
        $routes->get('(:num)', 'AdjustmentController::detail/$1');
        $routes->post('(:num)/keputusan', 'AdjustmentController::decide/$1');
    });

    $routes->group('saldo-cuti', ['filter' => 'permission:leave.balance.manage'], static function ($routes) {
        $routes->get('/', 'AnnualLeaveBalanceController::index');
        $routes->get('tambah', 'AnnualLeaveBalanceController::create');
        $routes->post('simpan', 'AnnualLeaveBalanceController::store');
        $routes->post('inisialisasi', 'AnnualLeaveBalanceController::initializeYear');
        $routes->get('(:num)/edit', 'AnnualLeaveBalanceController::edit/$1');
        $routes->post('(:num)/update', 'AnnualLeaveBalanceController::update/$1');
        $routes->post('(:num)/hapus', 'AnnualLeaveBalanceController::delete/$1');
    });

    // Absensi — pegawai: absensi saya, scan QR, check-in/out
    $routes->group('absensi', ['filter' => 'permission:attendance.checkin'], static function ($routes) {
        $routes->get('/', 'AttendanceController::index');
        $routes->get('pindai/(:num)', 'AttendanceController::pindai/$1');
        $routes->get('scan/(:num)/(:segment)', 'AttendanceController::scan/$1/$2');
        $routes->post('masuk/(:num)', 'AttendanceController::checkin/$1');
        $routes->post('keluar/(:num)', 'AttendanceController::checkout/$1');
    });

    // Absensi — admin/PJ: jadwal, sesi, rekap
    $routes->group('absensi/jadwal', ['filter' => 'permission:attendance.schedule.manage'], static function ($routes) {
        $routes->get('/', 'AttendanceAdminController::schedules');
        $routes->get('tambah', 'AttendanceAdminController::scheduleCreate');
        $routes->post('simpan', 'AttendanceAdminController::scheduleStore');
        $routes->get('(:num)/edit', 'AttendanceAdminController::scheduleEdit/$1');
        $routes->post('(:num)/update', 'AttendanceAdminController::scheduleUpdate/$1');
        $routes->post('(:num)/hapus', 'AttendanceAdminController::scheduleDelete/$1');
    });

    $routes->group('absensi/sesi', ['filter' => 'permission:attendance.session.manage,attendance.schedule.manage'], static function ($routes) {
        $routes->get('(:num)', 'AttendanceAdminController::sessionShow/$1');
        $routes->post('(:num)/buka', 'AttendanceAdminController::sessionOpen/$1');
        $routes->post('(:num)/tutup', 'AttendanceAdminController::sessionClose/$1');
        $routes->post('(:num)/qr', 'AttendanceAdminController::sessionQr/$1');
        $routes->get('(:num)/peserta', 'AttendanceAdminController::sessionParticipants/$1');
        $routes->post('(:num)/manual', 'AttendanceAdminController::sessionManual/$1');
    });

    $routes->group('absensi/rekap', ['filter' => 'permission:attendance.report.view'], static function ($routes) {
        $routes->get('/', 'AttendanceAdminController::report');
        $routes->get('export', 'AttendanceAdminController::exportCsv');
        $routes->get('pdf', 'AttendanceAdminController::exportPdf');
    });

    // Pengaturan Satker & Aplikasi — hanya admin (permission ini tidak diberikan ke role lain secara default).
    $routes->group('pengaturan', ['filter' => 'permission:institution.manage'], static function ($routes) {
        $routes->get('/', 'InstitutionController::index');
        $routes->post('simpan', 'InstitutionController::update');
    });

    // Token CSRF aktif (JSON) — dipakai skrip layout untuk menyegarkan input
    // tersembunyi setelah token berotasi (POST AJAX) atau halaman dipulihkan
    // dari bfcache. Auth-only (grup panel sudah berfilter auth).
    $routes->get('csrf-token', 'NotificationController::csrfToken');

    // Inbox notifikasi pengguna yang login (semua role yang login; data per user).
    $routes->group('notifikasi', static function ($routes) {
        $routes->get('/', 'NotificationController::index');
        $routes->post('baca/(:num)', 'NotificationController::read/$1');
        $routes->get('(:num)/baca', 'NotificationController::read/$1');
        $routes->post('baca-semua', 'NotificationController::readAll');
        $routes->get('csrf-token', 'NotificationController::csrfToken');
        $routes->post('fcm-daftar', 'NotificationController::registerFcmDevice');
        $routes->post('fcm-hapus', 'NotificationController::unregisterFcmDevice');
        $routes->post('fcm-perangkat/(:num)/hapus', 'NotificationController::deleteDevice/$1');
    });

    // Profil pengguna yang login (data milik sendiri; termasuk status FCM & ganti sandi).
    $routes->group('profil', static function ($routes) {
        $routes->get('/', 'ProfileController::index');
        $routes->post('ganti-sandi', 'ProfileController::changePassword');
        $routes->post('uji-fcm', 'ProfileController::testFcm');
    });
    
     $routes->group('anjab', ['filter' => 'permission:analisis.jabatan'], static function ($routes) {
        $routes->get('/', 'JobAnalysisController::index');
    $routes->post('buat', 'JobAnalysisController::store');
    // Transfer antar-satker: rute literal sebelum wildcard (:num)
    $routes->get('(:num)/ekspor/paket', 'AnjabTransferController::exportPackage/$1');
    $routes->get('(:num)/ekspor/excel', 'AnjabTransferController::exportExcel/$1');
    $routes->get('(:num)/word', 'JobAnalysisController::reportWord/$1');
    $routes->get('(:num)/pdf', 'JobAnalysisController::reportPdf/$1');
    $routes->post('impor/paket', 'AnjabTransferController::importPackage');
    $routes->post('impor/excel', 'AnjabTransferController::importExcel');
    $routes->get('(:num)', 'JobAnalysisController::show/$1');
    $routes->get('(:num)/edit', 'JobAnalysisController::edit/$1');
    $routes->post('(:num)/update', 'JobAnalysisController::update/$1');
    $routes->post('(:num)/status', 'JobAnalysisController::transition/$1');
    $routes->post('(:num)/versi-baru', 'JobAnalysisController::newVersion/$1');
    $routes->post('(:num)/hapus', 'JobAnalysisController::delete/$1');
    });

    // ABK — Analisis Beban Kerja: periode per unit kerja berbasis anjab
    // Disahkan. Route literal (posisi...) sebelum wildcard (:num).
    $routes->group('abk', ['filter' => 'permission:beban_kerja'], static function ($routes) {
        $routes->get('/', 'WorkloadController::index');
        $routes->post('simpan', 'WorkloadController::store');
        $routes->get('posisi/(:num)', 'WorkloadController::position/$1');
        $routes->post('posisi/(:num)/update', 'WorkloadController::updatePosition/$1');
        $routes->get('(:num)', 'WorkloadController::show/$1');
        $routes->get('(:num)/word', 'WorkloadController::reportWord/$1');
        $routes->get('(:num)/pdf', 'WorkloadController::reportPdf/$1');
        $routes->post('(:num)/status', 'WorkloadController::transition/$1');
        $routes->post('(:num)/posisi', 'WorkloadController::addPosition/$1');
        $routes->post('(:num)/posisi/(:num)/hapus', 'WorkloadController::removePosition/$1/$2');
        $routes->post('(:num)/hitung', 'WorkloadController::calculateAll/$1');
        $routes->post('(:num)/hapus', 'WorkloadController::delete/$1');
    });
});

// --------------------------------------------------------------------
// API WhatsApp bot (whatsapp-client-2) — identifikasi + menu + cek data.
// Auth: Bearer Token via filter 'waauth' (bukan session/CSRF browser).
// Token diatur di .env: wa.api.token. Stateless: 1 pesan = 1 request.
// --------------------------------------------------------------------
$routes->group('api/v1/wa', ['filter' => 'waauth'], static function ($routes) {
    $routes->post('message', 'Api\Wa\WaApiController::message');
});

// --------------------------------------------------------------------
// API Monitor Backup — laporan hasil cron sinkronisasi data dari server
// lain (mis. sync-sipp.sh di VPS). Auth: Bearer Token via filter
// 'backupauth' (bukan session/CSRF browser). Token diatur di .env:
// backup.api.token. Job auto-register dari field `job`; idempoten per
// eksekusi via client_run_key (retry cron aman). 1 report = 1 request.
// --------------------------------------------------------------------
$routes->group('api/v1/backup', ['filter' => 'backupauth'], static function ($routes) {
    $routes->post('report', 'Api\Backup\BackupApiController::report');
    $routes->get('status', 'Api\Backup\BackupApiController::status');
});

// --------------------------------------------------------------------
// API Internal untuk Hermes Agent (jaringan internal Docker)
// Auth: Bearer Token via filter 'agentauth' (bukan session/CSRF browser).
// Token diatur di .env: agent.api.token.
// Agent dapat membuat draft & menghitung; verifikasi/pengesahan tetap
// wewenang manusia melalui panel.
// --------------------------------------------------------------------
$routes->group('api/v1/agent', ['filter' => 'agentauth'], static function ($routes) {
    // Health check koneksi Hermes <-> CI4
    $routes->get('ping', static function () {
        return service('response')->setJSON([
            'status' => 'ok',
            'agent'  => 'hermes',
            'time'   => date('c'),
        ]);
    });

    // Analisis Jabatan (Anjab)
    $routes->group('anjab', static function ($routes) {
        $routes->get('/', 'Api\Agent\JobAnalysisApiController::index');
        $routes->post('/', 'Api\Agent\JobAnalysisApiController::store');
        $routes->get('(:num)', 'Api\Agent\JobAnalysisApiController::show/$1');
        $routes->post('(:num)/update', 'Api\Agent\JobAnalysisApiController::update/$1');
        $routes->post('(:num)/status', 'Api\Agent\JobAnalysisApiController::transition/$1');
    });

    // Analisis Beban Kerja (ABK)
    $routes->group('abk', static function ($routes) {
        $routes->get('periode', 'Api\Agent\WorkloadApiController::periods');
        $routes->post('periode', 'Api\Agent\WorkloadApiController::storePeriod');
        $routes->get('periode/(:num)', 'Api\Agent\WorkloadApiController::showPeriod/$1');
        $routes->post('periode/(:num)/posisi', 'Api\Agent\WorkloadApiController::addPosition/$1');
        $routes->post('periode/(:num)/hitung', 'Api\Agent\WorkloadApiController::calculate/$1');
        $routes->post('periode/(:num)/status', 'Api\Agent\WorkloadApiController::transition/$1');
        $routes->get('posisi/(:num)', 'Api\Agent\WorkloadApiController::positionDetail/$1');
    });
});
