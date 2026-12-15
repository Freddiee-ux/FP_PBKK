<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// CORS preflight catch-all
$routes->options('(:any)', static fn () => service('response')->setStatusCode(204));

// Public catalog
// A browser opening / gets the landing page (SpaLandingFilter); API clients get the catalog JSON.
$routes->get('/', 'CatalogController::index', ['filter' => 'spa-landing']);
$routes->get('tenants/(:segment)', 'CatalogController::show/$1');

// Auth
$routes->post('register', 'AuthController::register');
$routes->get('login', 'AuthController::loginForm');
$routes->post('login', 'AuthController::login');
$routes->post('logout', 'AuthController::logout');
$routes->get('me', 'AuthController::me', ['filter' => 'auth']);

// Payment webhook (CSRF excluded in Config\Filters)
$routes->post('webhooks/payment', 'WebhookController::payment');
$routes->post('webhooks/xendit', 'WebhookController::xendit');

// Customer
$routes->group('', ['filter' => ['auth', 'role:CUSTOMER']], static function (RouteCollection $routes) {
    $routes->get('cart', 'CartController::index');
    $routes->post('cart', 'CartController::add');
    $routes->patch('cart/(:num)', 'CartController::update/$1');
    $routes->delete('cart/(:num)', 'CartController::remove/$1');
    $routes->delete('cart', 'CartController::clear');

    $routes->post('checkout', 'CheckoutController::checkout');
    $routes->post('pay/(:segment)/simulate', 'PaymentController::simulate/$1');
    $routes->post('pay/(:segment)/sync', 'PaymentController::sync/$1');

    $routes->get('orders', 'Customer\OrderController::index');
    $routes->get('orders/(:segment)', 'Customer\OrderController::show/$1');
    $routes->get('orders/(:segment)/qr.svg', 'Customer\OrderController::qrSvg/$1');
    $routes->post('orders/(:segment)/cancel', 'Customer\OrderController::cancel/$1');
    $routes->post('orders/(:segment)/payments', 'Customer\OrderController::newPaymentAttempt/$1');
});

// Admin (Super Admin only)
$routes->group('admin', ['filter' => ['auth', 'role:SUPER_ADMIN']], static function (RouteCollection $routes) {
    $routes->get('merchants', 'Admin\MerchantController::index');
    $routes->post('merchants', 'Admin\MerchantController::create');
    $routes->get('merchants/(:num)', 'Admin\MerchantController::show/$1');
    $routes->post('merchants/(:num)/archive', 'Admin\MerchantController::archive/$1');

    $routes->get('users', 'Admin\UserController::index');
    $routes->post('users/(:num)/activate', 'Admin\UserController::activate/$1');
    $routes->post('users/(:num)/deactivate', 'Admin\UserController::deactivate/$1');

    $routes->get('refunds', 'Admin\RefundController::index');
    $routes->post('refunds/(:num)/process', 'Admin\RefundController::process/$1');
    $routes->post('refunds/(:num)/fail', 'Admin\RefundController::markFailed/$1');
    $routes->post('refunds/(:num)/retry', 'Admin\RefundController::retry/$1');

    $routes->get('categories', 'Admin\CategoryController::index');
    $routes->post('categories', 'Admin\CategoryController::create');
    $routes->put('categories/(:num)', 'Admin\CategoryController::update/$1');
    $routes->delete('categories/(:num)', 'Admin\CategoryController::delete/$1');

    $routes->get('settings', 'Admin\SettingController::index');
    $routes->put('settings', 'Admin\SettingController::update');

    $routes->get('audit-logs', 'Admin\AuditLogController::index');

    $routes->get('dashboard', 'Admin\DashboardController::index');
    $routes->get('reports/(:segment)', 'Admin\ReportController::show/$1');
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

    $routes->get('dashboard', 'Merchant\DashboardController::index');
    $routes->get('reports/(:segment)', 'Merchant\ReportController::show/$1');
});

// Merchant + Staff
$routes->group('', ['filter' => ['auth', 'role:MERCHANT,STAFF', 'merchant']], static function (RouteCollection $routes) {
    $routes->get('merchant/inventory', 'Merchant\InventoryController::index');
    $routes->put('merchant/inventory/(:num)', 'Merchant\InventoryController::update/$1');

    $routes->get('kitchen/board', 'Kitchen\BoardController::index');
    $routes->post('kitchen/orders/(:num)/start', 'Kitchen\BoardController::start/$1');
    $routes->post('kitchen/orders/(:num)/ready', 'Kitchen\BoardController::ready/$1');
    $routes->post('kitchen/orders/(:num)/reject', 'Kitchen\BoardController::reject/$1');

    $routes->get('cashier/pending', 'Kitchen\CashierController::pending');
    $routes->post('cashier/orders/(:num)/confirm', 'Kitchen\CashierController::confirm/$1');

    $routes->post('pickup/redeem', 'Kitchen\PickupController::redeem');

    $routes->get('merchant/refunds', 'Merchant\RefundController::index');
    $routes->post('merchant/refunds/(:num)/process', 'Merchant\RefundController::process/$1');
    $routes->post('merchant/refunds/(:num)/fail', 'Merchant\RefundController::markFailed/$1');
    $routes->post('merchant/refunds/(:num)/retry', 'Merchant\RefundController::retry/$1');
});

// Browser front-end: page navigations to any other GET path get public/app.html.
// Keep this last. Non-HTML requests to unknown paths still end in 404.
$routes->get('(:any)', 'SpaController::app');
