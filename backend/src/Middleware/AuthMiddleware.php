<?php

namespace App\Middleware;

use App\Services\JwtService;

class AuthMiddleware
{
    public static function handle(): void
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            http_response_code(401);
            echo json_encode(['error' => 'Missing authorization header']);
            exit;
        }

        $token = $matches[1];
        $jwtService = new JwtService();
        $decoded = $jwtService->decode($token);

        if (!$decoded) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid or expired token']);
            exit;
        }

        // Store decoded payload for controllers
        $_REQUEST['auth'] = $decoded;
    }
}
