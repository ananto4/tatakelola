<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');
$routes->get('updater', 'UpdaterController::index');
$routes->post('updater/run', 'UpdaterController::run');