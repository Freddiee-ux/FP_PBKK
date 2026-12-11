<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

// Auth
$routes->post('register', 'AuthController::register');
$routes->get('login', 'AuthController::loginForm');
$routes->post('login', 'AuthController::login');
$routes->post('logout', 'AuthController::logout');
$routes->get('me', 'AuthController::me', ['filter' => 'auth']);

// Admin (Super Admin only)
$routes->group('admin', ['filter' => ['auth', 'role:SUPER_ADMIN']], static function (RouteCollection $routes) {
    $routes->get('merchants', 'Admin\MerchantController::index');
    $routes->post('merchants', 'Admin\MerchantController::create');
    $routes->get('merchants/(:num)', 'Admin\MerchantController::show/$1');
    $routes->post('merchants/(:num)/archive', 'Admin\MerchantController::archive/$1');

    $routes->get('users', 'Admin\UserController::index');
    $routes->post('users/(:num)/activate', 'Admin\UserController::activate/$1');
    $routes->post('users/(:num)/deactivate', 'Admin\UserController::deactivate/$1');
});

// Merchant only
$routes->group('merchant', ['filter' => ['auth', 'role:MERCHANT', 'merchant']], static function (RouteCollection $routes) {
    $routes->get('profile', 'Merchant\ProfileController::show');
    $routes->put('profile', 'Merchant\ProfileController::update');
    $routes->put('hours', 'Merchant\ProfileController::updateHours');
    $routes->post('open', 'Merchant\ProfileController::setOpen');

    $routes->get('staff', 'Merchant\StaffController::index');
    $routes->post('staff', 'Merchant\StaffController::create');
    $routes->delete('staff/(:num)', 'Merchant\StaffController::delete/$1');

    $routes->get('menus', 'Merchant\MenuController::index');
    $routes->post('menus', 'Merchant\MenuController::create');
    $routes->get('menus/(:num)', 'Merchant\MenuController::show/$1');
    $routes->put('menus/(:num)', 'Merchant\MenuController::update/$1');
    $routes->post('menus/(:num)/archive', 'Merchant\MenuController::archive/$1');
    $routes->delete('menus/(:num)', 'Merchant\MenuController::archive/$1');
});

// Merchant + Staff
$routes->group('merchant', ['filter' => ['auth', 'role:MERCHANT,STAFF', 'merchant']], static function (RouteCollection $routes) {
    $routes->get('inventory', 'Merchant\InventoryController::index');
    $routes->put('inventory/(:num)', 'Merchant\InventoryController::update/$1');
});
