# Phase 2: Backend API

**Priority:** P0 | **Status:** Pending | **Est. Hours:** 4-6h

## Context Links

- [Main Plan](./plan.md)
- [Phase 1: Project Setup](./phase-01-project-setup.md)
- [PHP JWT Research](../reports/research-php-jwt-auth.md)

---

## Overview

Implement PHP REST API with JWT authentication. Four endpoints: login, refresh, logout, and user profile. Framework-free implementation using firebase/php-jwt.

---

## Key Insights

From research report:
- Access tokens: 15 min lifespan, stateless
- Refresh tokens: 7 days, stored hashed in DB, sent as httpOnly cookie
- Algorithm pinning: Always specify `['HS256']` in decode
- CORS: Whitelist origins, support credentials
- Password hashing: bcrypt with cost 12

---

## Requirements

### Functional
- POST `/api/auth/login` - Authenticate user, return access token
- POST `/api/auth/refresh` - Issue new access token using refresh cookie
- POST `/api/auth/logout` - Invalidate refresh token
- GET `/api/user/me` - Return authenticated user data

### Non-Functional
- Response time < 200ms
- Proper HTTP status codes
- JSON error messages
- CORS support for SPA

---

## Architecture

```
Request Flow:
┌──────────────┐     ┌─────────────┐     ┌────────────────┐     ┌─────────┐
│   Client     │────▶│   Nginx     │────▶│   PHP-FPM      │────▶│  MySQL  │
│  (Vue SPA)   │     │  (Proxy)    │     │  (index.php)   │     │   (DB)  │
└──────────────┘     └─────────────┘     └────────────────┘     └─────────┘
       ▲                                         │
       │                                         ▼
       │                              ┌────────────────────┐
       └──────────────────────────────│   Router           │
                                      │     ├─ CORS        │
                                      │     ├─ Auth MW     │
                                      │     └─ Controller  │
                                      └────────────────────┘
```

---

## Related Code Files

| File | Purpose |
|------|---------|
| `backend/public/index.php` | Entry point, router |
| `backend/src/Config/Database.php` | PDO connection |
| `backend/src/Controllers/AuthController.php` | Login, refresh, logout |
| `backend/src/Controllers/UserController.php` | Profile endpoint |
| `backend/src/Middleware/AuthMiddleware.php` | JWT validation |
| `backend/src/Middleware/CorsMiddleware.php` | CORS headers |
| `backend/src/Services/JwtService.php` | Token encode/decode |
| `backend/src/Models/User.php` | User queries |
| `backend/src/Models/RefreshToken.php` | Refresh token queries |

---

## Implementation Steps

### Step 1: Entry Point & Router

**backend/public/index.php:**
```php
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

// Database connection
$db = Database::getConnection();

// Route handling
header('Content-Type: application/json');

try {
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

        default:
            http_response_code(404);
            echo json_encode(['error' => 'Not Found']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
    error_log($e->getMessage());
}
```

### Step 2: Database Configuration

**backend/src/Config/Database.php:**
```php
<?php
namespace App\Config;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $connection = null;

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            try {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    $_ENV['DB_HOST'],
                    $_ENV['DB_PORT'],
                    $_ENV['DB_NAME']
                );
                self::$connection = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASSWORD'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]);
            } catch (PDOException $e) {
                throw new \RuntimeException('Database connection failed: ' . $e->getMessage());
            }
        }
        return self::$connection;
    }
}
```

### Step 3: JWT Service

**backend/src/Services/JwtService.php:**
```php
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
        $this->secret = $_ENV['JWT_SECRET'];
        $this->expiry = (int) $_ENV['JWT_EXPIRY'];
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
```

### Step 4: CORS Middleware

**backend/src/Middleware/CorsMiddleware.php:**
```php
<?php
namespace App\Middleware;

class CorsMiddleware
{
    public static function handle(): void
    {
        $allowedOrigins = explode(',', $_ENV['ALLOWED_ORIGINS'] ?? '');
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if (in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: $origin");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization');
            header('Access-Control-Max-Age: 3600');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
}
```

### Step 5: Auth Middleware

**backend/src/Middleware/AuthMiddleware.php:**
```php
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
```

### Step 6: User Model

**backend/src/Models/User.php:**
```php
<?php
namespace App\Models;

use PDO;

class User
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT id, email, password FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, email, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }
}
```

### Step 7: Refresh Token Model

**backend/src/Models/RefreshToken.php:**
```php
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
```

### Step 8: Auth Controller

**backend/src/Controllers/AuthController.php:**
```php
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
        $email = $input['email'] ?? '';
        $password = $input['password'] ?? '';

        if (empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password required']);
            return;
        }

        $user = $this->userModel->findByEmail($email);

        if (!$user || !password_verify($password, $user['password'])) {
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
        setcookie('refresh_token', $refreshToken, [
            'expires' => time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY'],
            'path' => '/',
            'httpOnly' => true,
            'secure' => isset($_SERVER['HTTPS']),
            'samesite' => 'Lax'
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

        // Generate new access token
        $accessToken = $this->jwt->encode(['id' => $user['id'], 'email' => $user['email']]);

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
        setcookie('refresh_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httpOnly' => true,
            'secure' => isset($_SERVER['HTTPS']),
            'samesite' => 'Lax'
        ]);

        echo json_encode(['message' => 'Logged out successfully']);
    }
}
```

### Step 9: User Controller

**backend/src/Controllers/UserController.php:**
```php
<?php
namespace App\Controllers;

use PDO;
use App\Models\User;

class UserController
{
    private User $userModel;

    public function __construct(PDO $db)
    {
        $this->userModel = new User($db);
    }

    public function me(): void
    {
        $userId = $_REQUEST['auth']->userId ?? null;

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Not authenticated']);
            return;
        }

        $user = $this->userModel->findById($userId);

        if (!$user) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
            return;
        }

        echo json_encode(['user' => $user]);
    }
}
```

---

## API Reference

### POST /api/auth/login

**Request:**
```json
{
  "email": "test@example.com",
  "password": "password123"
}
```

**Response (200):**
```json
{
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
  "user": { "id": 1, "email": "test@example.com" }
}
```

**Response (401):**
```json
{ "error": "Invalid credentials" }
```

### POST /api/auth/refresh

**Request:** Cookie `refresh_token` required

**Response (200):**
```json
{
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
  "user": { "id": 1, "email": "test@example.com" }
}
```

### POST /api/auth/logout

**Request:** Header `Authorization: Bearer <token>` required

**Response (200):**
```json
{ "message": "Logged out successfully" }
```

### GET /api/user/me

**Request:** Header `Authorization: Bearer <token>` required

**Response (200):**
```json
{
  "user": {
    "id": 1,
    "email": "test@example.com",
    "created_at": "2025-12-15 10:00:00"
  }
}
```

---

## Success Criteria

- [ ] Login returns valid JWT access token
- [ ] Login sets httpOnly refresh token cookie
- [ ] Refresh endpoint issues new access token
- [ ] Logout invalidates refresh token in DB
- [ ] Protected endpoint rejects invalid/expired tokens
- [ ] CORS allows configured origins with credentials

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| SQL injection | Low | Critical | PDO prepared statements |
| JWT forgery | Low | Critical | Algorithm pinning, strong secret |
| Token theft | Medium | High | Short expiry, httpOnly cookies |
| Timing attacks | Low | Medium | Use password_verify() |

---

## Security Considerations

- JWT secret minimum 256 bits
- Bcrypt cost factor 12
- Hash refresh tokens before storage
- Never log passwords or tokens
- Validate all input
- Use prepared statements exclusively
- Set secure cookie flag in production

---

## Next Phase

After completing backend API, proceed to [Phase 3: Frontend](./phase-03-frontend.md)
