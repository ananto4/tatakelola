<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');

// Updater: hanya admin yang sudah login (RoleFilter juga memeriksa sesi)
$routes->group('updater', ['filter' => 'role:admin'], static function ($routes) {
    $routes->get('/', 'UpdaterController::index');
    $routes->post('run', 'UpdaterController::run');
});

$routes->get('login', 'Auth::loginForm');
$routes->post('login', 'Auth::login');
$routes->post('logout', 'Auth::logout');

$routes->group('panel', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'Dashboard::index');

    $routes->group('pegawai', ['filter' => 'role:admin,hr_verifier'], static function ($routes) {
        $routes->get('/', 'EmployeeController::index');
        $routes->get('tambah', 'EmployeeController::create');
        $routes->post('simpan', 'EmployeeController::store');
        $routes->get('(:num)/edit', 'EmployeeController::edit/$1');
        $routes->post('(:num)/update', 'EmployeeController::update/$1');
        $routes->post('(:num)/hapus', 'EmployeeController::delete/$1');
    });

    $routes->group('users', ['filter' => 'role:admin'], static function ($routes) {
    $routes->get('/', 'UserController::index');
    $routes->get('tambah', 'UserController::create');
    $routes->post('simpan', 'UserController::store');
    $routes->get('(:num)/edit', 'UserController::edit/$1');
    $routes->post('(:num)/update', 'UserController::update/$1');
    $routes->post('(:num)/hapus', 'UserController::delete/$1');
});
$routes->group('cuti', static function ($routes) {
    $routes->get('/', 'LeaveController::index');
    $routes->get('ajukan', 'LeaveController::create');
    $routes->post('simpan', 'LeaveController::store');
    $routes->get('(:num)', 'LeaveController::show/$1');
    $routes->get('(:num)/word', 'LeaveController::wordForm/$1');
    $routes->post('(:num)/batal', 'LeaveController::cancel/$1');
    $routes->post('(:num)/penyesuaian', 'LeaveController::requestAdjustment/$1');
});
$routes->group('jenis-cuti', ['filter' => 'role:admin,hr_verifier'], static function ($routes) {
    $routes->get('/', 'LeaveTypeController::index');
    $routes->get('tambah', 'LeaveTypeController::create');
    $routes->post('simpan', 'LeaveTypeController::store');
    $routes->get('(:num)/edit', 'LeaveTypeController::edit/$1');
    $routes->post('(:num)/update', 'LeaveTypeController::update/$1');
    $routes->post('(:num)/hapus', 'LeaveTypeController::delete/$1');
});
$routes->group('persetujuan', ['filter' => 'role:approver,hr_verifier,admin'], static function ($routes) {
    $routes->get('/', 'ApprovalController::index');
    $routes->get('(:num)', 'ApprovalController::detail/$1');
    $routes->post('(:num)/keputusan', 'ApprovalController::decide/$1');
});
$routes->group('penyesuaian-cuti', ['filter' => 'role:admin,hr_verifier'], static function ($routes) {
    $routes->get('/', 'AdjustmentController::index');
    $routes->get('(:num)', 'AdjustmentController::detail/$1');
    $routes->post('(:num)/keputusan', 'AdjustmentController::decide/$1');
});
$routes->group('saldo-cuti', ['filter' => 'role:admin,hr_verifier'], static function ($routes) {
    $routes->get('/', 'AnnualLeaveBalanceController::index');
    $routes->get('tambah', 'AnnualLeaveBalanceController::create');
    $routes->post('simpan', 'AnnualLeaveBalanceController::store');
    $routes->post('inisialisasi', 'AnnualLeaveBalanceController::initializeYear');
    $routes->get('(:num)/edit', 'AnnualLeaveBalanceController::edit/$1');
    $routes->post('(:num)/update', 'AnnualLeaveBalanceController::update/$1');
    $routes->post('(:num)/hapus', 'AnnualLeaveBalanceController::delete/$1');
});
});