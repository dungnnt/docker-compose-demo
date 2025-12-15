<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;

class JwtService
{
    private string $secret;
    private int $expiry;

    public function __construct()
    {
        $this->secret = $_ENV['JWT_SECRET'] ?? '';

        // Validate JWT secret strength
        if (strlen($this->secret) < 32) {
            throw new \RuntimeException(
                'JWT_SECRET must be at least 32 characters. Generate with: openssl rand -hex 32'
            );
        }

        $this->expiry = (int) ($_ENV['JWT_EXPIRY'] ?? 900);
    }

    public function encode(array $userData): string
    {
        $issuedAt = time();
        $payload = [
            'iat' => $issuedAt,
            'exp' => $issuedAt + $this->expiry,
            'userId' => $userData['id'],
            'email' => $userData['email']
        ];

        return JWT::encode($payload, $this->secret, 'HS256');
    }

    public function decode(string $token): ?object
    {
        try {
            return JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (Exception $e) {
            return null;
        }
    }

    public function generateRefreshToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashRefreshToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
