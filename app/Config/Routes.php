<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');

// Updater: hanya pemegang permission system.update (admin otomatis)
$routes->group('updater', ['filter' => 'permission:system.update'], static function ($routes) {
    $routes->get('/', 'UpdaterController::index');
    $routes->post('run', 'UpdaterController::run');
});

$routes->get('login', 'Auth::loginForm');
$routes->post('login', 'Auth::login');
$routes->post('logout', 'Auth::logout');

$routes->group('panel', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'Dashboard::index');

    // Kepegawaian
    $routes->group('pegawai', ['filter' => 'permission:employee.manage'], static function ($routes) {
        $routes->get('/', 'EmployeeController::index');
        $routes->get('tambah', 'EmployeeController::create');
        $routes->post('simpan', 'EmployeeController::store');
        $routes->get('(:num)/edit', 'EmployeeController::edit/$1');
        $routes->post('(:num)/update', 'EmployeeController::update/$1');
        $routes->post('(:num)/hapus', 'EmployeeController::delete/$1');
    });

    // Sistem
    $routes->group('users', ['filter' => 'permission:user.manage'], static function ($routes) {
        $routes->get('/', 'UserController::index');
        $routes->get('tambah', 'UserController::create');
        $routes->post('simpan', 'UserController::store');
        $routes->get('(:num)/edit', 'UserController::edit/$1');
        $routes->post('(:num)/update', 'UserController::update/$1');
        $routes->post('(:num)/hapus', 'UserController::delete/$1');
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
    $routes->group('cuti', ['filter' => 'permission:leave.request,leave.view.all'], static function ($routes) {
        $routes->get('/', 'LeaveController::index');
        $routes->get('ajukan', 'LeaveController::create');
        $routes->post('simpan', 'LeaveController::store');
        $routes->get('(:num)', 'LeaveController::show/$1');
        $routes->get('(:num)/word', 'LeaveController::wordForm/$1');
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

    $routes->group('persetujuan', ['filter' => 'permission:leave.approval.access'], static function ($routes) {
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
});