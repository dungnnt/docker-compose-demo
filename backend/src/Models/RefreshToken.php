<?php

namespace App\Models;

use PDO;

class RefreshToken
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function create(int $userId, string $hashedToken, string $expiresAt): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO refresh_tokens (user_id, token, expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute([$userId, $hashedToken, $expiresAt]);
    }

    public function findValidToken(string $hashedToken): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT user_id FROM refresh_tokens WHERE token = ? AND expires_at > NOW()'
        );
        $stmt->execute([$hashedToken]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function deleteByUserId(int $userId): void
    {
        $stmt = $this->db->prepare('DELETE FROM refresh_tokens WHERE user_id = ?');
        $stmt->execute([$userId]);
    }

    public function deleteByToken(string $hashedToken): void
    {
        $stmt = $this->db->prepare('DELETE FROM refresh_tokens WHERE token = ?');
        $stmt->execute([$hashedToken]);
    }
}
