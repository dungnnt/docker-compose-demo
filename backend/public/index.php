<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use App\Middleware\CorsMiddleware;
use App\Middleware\AuthMiddleware;

// Load environment
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

// Handle CORS
CorsMiddleware::handle();

// Parse request
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = rtrim($uri, '/');

// Set JSON content type
header('Content-Type: application/json');

try {
    // Database connection
    $db = Database::getConnection();

    // Route handling
    switch (true) {
        case $method === 'POST' && $uri === '/api/auth/login':
            $controller = new AuthController($db);
            $controller->login();
            break;

        case $method === 'POST' && $uri === '/api/auth/refresh':
            $controller = new AuthController($db);
            $controller->refresh();
            break;

        case $method === 'POST' && $uri === '/api/auth/logout':
            AuthMiddleware::handle();
            $controller = new AuthController($db);
            $controller->logout();
            break;

        case $method === 'GET' && $uri === '/api/user/me':
            AuthMiddleware::handle();
            $controller = new UserController($db);
            $controller->me();
            break;

        case $uri === '/api/health':
            echo json_encode(['status' => 'ok']);
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Not Found']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
    error_log($e->getMessage());
}
