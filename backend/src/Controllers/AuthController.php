<?php

namespace App\Controllers;

use PDO;
use App\Models\User;
use App\Models\RefreshToken;
use App\Services\JwtService;

class AuthController
{
    private PDO $db;
    private JwtService $jwt;
    private User $userModel;
    private RefreshToken $refreshModel;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->jwt = new JwtService();
        $this->userModel = new User($db);
        $this->refreshModel = new RefreshToken($db);
    }

    public function login(): void
    {
        $input = json_decode(file_get_contents('php://input'), true);
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password required']);
            return;
        }

        // Validate email format
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email format']);
            return;
        }

        $user = $this->userModel->findByEmail($email);

        // Timing attack prevention: always verify password even if user not found
        $dummyHash = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $validPassword = password_verify($password, $user['password'] ?? $dummyHash);

        if (!$user || !$validPassword) {
            // Add random delay to prevent timing analysis
            usleep(random_int(100000, 300000));
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials']);
            return;
        }

        // Generate access token
        $accessToken = $this->jwt->encode(['id' => $user['id'], 'email' => $user['email']]);

        // Generate and store refresh token
        $refreshToken = $this->jwt->generateRefreshToken();
        $hashedRefresh = $this->jwt->hashRefreshToken($refreshToken);
        $expiresAt = date('Y-m-d H:i:s', time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY']);
        $this->refreshModel->create($user['id'], $hashedRefresh, $expiresAt);

        // Set refresh token as httpOnly cookie
        $isSecure = isset($_SERVER['HTTPS']) || ($_ENV['APP_ENV'] ?? '') === 'production';
        setcookie('refresh_token', $refreshToken, [
            'expires' => time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY'],
            'path' => '/',
            'httpOnly' => true,
            'secure' => $isSecure,
            'samesite' => 'Strict'
        ]);

        echo json_encode([
            'access_token' => $accessToken,
            'user' => [
                'id' => $user['id'],
                'email' => $user['email']
            ]
        ]);
    }

    public function refresh(): void
    {
        $refreshToken = $_COOKIE['refresh_token'] ?? '';

        if (empty($refreshToken)) {
            http_response_code(401);
            echo json_encode(['error' => 'No refresh token']);
            return;
        }

        $hashedToken = $this->jwt->hashRefreshToken($refreshToken);
        $tokenData = $this->refreshModel->findValidToken($hashedToken);

        if (!$tokenData) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid or expired refresh token']);
            return;
        }

        $user = $this->userModel->findById($tokenData['user_id']);
        if (!$user) {
            http_response_code(401);
            echo json_encode(['error' => 'User not found']);
            return;
        }

        // Token rotation: delete old token
        $this->refreshModel->deleteByToken($hashedToken);

        // Generate new access token
        $accessToken = $this->jwt->encode(['id' => $user['id'], 'email' => $user['email']]);

        // Generate new refresh token (rotation)
        $newRefreshToken = $this->jwt->generateRefreshToken();
        $newHashedRefresh = $this->jwt->hashRefreshToken($newRefreshToken);
        $expiresAt = date('Y-m-d H:i:s', time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY']);
        $this->refreshModel->create($user['id'], $newHashedRefresh, $expiresAt);

        // Set new refresh token cookie
        $isSecure = isset($_SERVER['HTTPS']) || ($_ENV['APP_ENV'] ?? '') === 'production';
        setcookie('refresh_token', $newRefreshToken, [
            'expires' => time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY'],
            'path' => '/',
            'httpOnly' => true,
            'secure' => $isSecure,
            'samesite' => 'Strict'
        ]);

        echo json_encode([
            'access_token' => $accessToken,
            'user' => [
                'id' => $user['id'],
                'email' => $user['email']
            ]
        ]);
    }

    public function logout(): void
    {
        $userId = $_REQUEST['auth']->userId ?? null;

        if ($userId) {
            $this->refreshModel->deleteByUserId($userId);
        }

        // Clear refresh token cookie
        $isSecure = isset($_SERVER['HTTPS']) || ($_ENV['APP_ENV'] ?? '') === 'production';
        setcookie('refresh_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httpOnly' => true,
            'secure' => $isSecure,
            'samesite' => 'Strict'
        ]);

        echo json_encode(['message' => 'Logged out successfully']);
    }
}
