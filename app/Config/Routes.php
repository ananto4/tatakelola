<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');
$routes->get('updater', 'UpdaterController::index');
$routes->post('updater/run', 'UpdaterController::run');

$routes->get('login', 'Auth::loginForm');
$routes->post('login', 'Auth::login');
$routes->get('logout', 'Auth::logout');

$routes->group('panel', ['filter' => 'auth'], static function ($routes) {
    $routes->get('/', 'Dashboard::index');
});

// Proteksi rute updater agar hanya admin / hr_verifier yang dapat memasang pembaruan
$routes->group('updater', ['filter' => 'auth:admin,hr_verifier'], static function ($routes) {
    // daftarkan rute updater Anda di sini
});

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
    $routes->post('(:num)/batal', 'LeaveController::cancel/$1');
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
});
