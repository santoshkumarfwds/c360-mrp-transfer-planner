<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// The React app (frontend/, built to public/app) is the main front end.
// The server-rendered pages (/planner, /transfers, /docs/*) stay available.
$routes->get('/', static fn () => redirect()->to(base_url('app/')));

// Sign in
$routes->group('', ['filter' => 'guest'], static function (RouteCollection $routes) {
    $routes->get('login', 'Auth::login', ['as' => 'login']);
    $routes->post('login', 'Auth::attempt');
    $routes->get('auth/microsoft', 'Auth::microsoft');
});
$routes->get('logout', 'Auth::logout', ['as' => 'logout']);

// Pages
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('planner', 'Planner::index', ['as' => 'planner']);
    $routes->get('transfers', 'Transfers::index', ['as' => 'transfers']);
    $routes->get('docs/brief', 'Docs::brief');
    $routes->get('docs/api', 'Docs::api');
    $routes->get('docs/notes', 'Docs::notes');
    $routes->post('demo/reset', 'Demo::reset');
});

// API token (JWT) for non-browser clients
$routes->post('api/auth/login', 'Api\AuthToken::login');

// JSON API: session cookie + CSRF header, or Authorization: Bearer <jwt>
$routes->group('api/mrp', ['namespace' => 'App\Controllers\Api', 'filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('weeks', 'Weeks::index');
    $routes->get('gaps', 'Gaps::index');
    $routes->post('suggestions', 'Suggestions::create', ['filter' => 'role:planner,admin']);
    $routes->get('transfers', 'Transfers::index');
    $routes->post('transfers', 'Transfers::create', ['filter' => 'role:planner,admin']);
    $routes->post('transfers/(:num)/approve', 'Transfers::approve/$1');
    $routes->post('transfers/(:num)/reject', 'Transfers::reject/$1');
    $routes->get('transfers/(:num)/audit', 'Transfers::audit/$1');
});
