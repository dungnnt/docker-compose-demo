# Code Review Report: Authentication Application Security & Quality Audit

**Review Date:** 2025-12-15
**Reviewer:** code-reviewer (a69bc44)
**Scope:** Full security and code quality audit

---

## Scope

**Files Reviewed:**
- Backend: 8 PHP files (Controllers, Services, Middleware, Models, Config)
- Frontend: 3 JavaScript files (stores, services, router)
- Infrastructure: docker-compose.yml, nginx.conf, Dockerfiles
- Database: init.sql schema

**Lines of Code:** ~500 LOC (backend), ~150 LOC (frontend)
**Review Focus:** Security vulnerabilities, authentication flow, Docker config, error handling

---

## Overall Assessment

Application demonstrates solid foundation with JWT/refresh token auth pattern. However, **CRITICAL security vulnerabilities identified** requiring immediate remediation before production deployment.

**Risk Level:** HIGH

---

## Critical Issues

### 1. **CSRF Token Vulnerability - Missing Protection**
**Severity:** CRITICAL
**Files:** `backend/public/index.php`, `backend/src/Controllers/AuthController.php`

**Issue:** No CSRF protection on state-changing endpoints (login, logout, refresh).

**Impact:** Attacker can forge authenticated requests if user visits malicious site while logged in.

**Fix Required:**
```php
// Add CSRF middleware
class CsrfMiddleware {
    public static function handle(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (empty($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
                http_response_code(403);
                echo json_encode(['error' => 'CSRF token validation failed']);
                exit;
            }
        }
    }

    public static function generateToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}
```

**Frontend Update:**
```javascript
// api.js - Add CSRF token to all requests
api.interceptors.request.use((config) => {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
  if (csrfToken && config.method !== 'get') {
    config.headers['X-CSRF-Token'] = csrfToken
  }
  return config
})
```

---

### 2. **Rate Limiting Missing - Brute Force Attack Vector**
**Severity:** CRITICAL
**Files:** `backend/src/Controllers/AuthController.php`

**Issue:** No rate limiting on `/api/auth/login` endpoint.

**Impact:** Attacker can perform unlimited password guessing attempts.

**Fix Required:**
```php
class RateLimiter {
    private PDO $db;
    private int $maxAttempts = 5;
    private int $lockoutDuration = 900; // 15 min

    public function checkLimit(string $identifier): bool {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) as attempts, MAX(attempted_at) as last_attempt
             FROM login_attempts
             WHERE identifier = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ? SECOND)'
        );
        $stmt->execute([$identifier, $this->lockoutDuration]);
        $result = $stmt->fetch();

        return $result['attempts'] < $this->maxAttempts;
    }

    public function recordAttempt(string $identifier): void {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (identifier, attempted_at) VALUES (?, NOW())'
        );
        $stmt->execute([$identifier]);
    }
}

// In AuthController::login(), add:
$identifier = hash('sha256', $email . $_SERVER['REMOTE_ADDR']);
if (!$rateLimiter->checkLimit($identifier)) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many attempts. Try again in 15 minutes.']);
    return;
}
$rateLimiter->recordAttempt($identifier);
```

**Database Migration:**
```sql
CREATE TABLE login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    identifier VARCHAR(64) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_identifier_time (identifier, attempted_at)
) ENGINE=InnoDB;
```

---

### 3. **Timing Attack Vulnerability in Login**
**Severity:** HIGH
**Files:** `backend/src/Controllers/AuthController.php:37-42`

**Issue:** User existence leakage via timing differences.

```php
// VULNERABLE CODE:
$user = $this->userModel->findByEmail($email);
if (!$user || !password_verify($password, $user['password'])) {
    // Timing differs if user doesn't exist vs wrong password
}
```

**Impact:** Attacker can enumerate valid emails by measuring response times.

**Fix Required:**
```php
public function login(): void
{
    // ... validation ...

    $user = $this->userModel->findByEmail($email);
    $dummyHash = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    // Always perform hash comparison (constant-time)
    $validPassword = password_verify(
        $password,
        $user['password'] ?? $dummyHash
    );

    if (!$user || !$validPassword) {
        // Add random delay (200-400ms) to prevent timing analysis
        usleep(random_int(200000, 400000));
        http_response_code(401);
        echo json_encode(['error' => 'Invalid credentials']);
        return;
    }

    // ... rest of login logic ...
}
```

---

### 4. **Weak JWT Secret in Production**
**Severity:** CRITICAL
**Files:** `docker-compose.yml:35`, `backend/.env.example:7`

**Issue:** Default JWT secret hardcoded in docker-compose.yml.

```yaml
# VULNERABLE:
JWT_SECRET: ${JWT_SECRET:-your-256-bit-secret-key-here-minimum-32-characters}
```

**Impact:** If fallback used in production, attacker can forge any JWT token.

**Fix Required:**
1. Remove fallback default from docker-compose.yml:
```yaml
JWT_SECRET: ${JWT_SECRET}  # No fallback - fail fast
```

2. Add validation in JwtService constructor:
```php
public function __construct()
{
    $this->secret = $_ENV['JWT_SECRET'] ?? '';

    if (strlen($this->secret) < 32) {
        throw new \RuntimeException(
            'JWT_SECRET must be at least 32 characters. Generate with: openssl rand -hex 32'
        );
    }

    $this->expiry = (int) $_ENV['JWT_EXPIRY'];
}
```

3. Update .env.example with generation instructions:
```env
# Generate with: openssl rand -hex 32
JWT_SECRET=
```

---

### 5. **Cookie Security - SameSite=Lax Insufficient**
**Severity:** HIGH
**Files:** `backend/src/Controllers/AuthController.php:55-61`

**Issue:** `SameSite=Lax` allows CSRF in certain scenarios (top-level GET redirects).

```php
// VULNERABLE:
setcookie('refresh_token', $refreshToken, [
    'samesite' => 'Lax'  // Insufficient
]);
```

**Impact:** CSRF possible via GET request that triggers state change.

**Fix Required:**
```php
setcookie('refresh_token', $refreshToken, [
    'expires' => time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY'],
    'path' => '/',
    'httpOnly' => true,
    'secure' => true,  // Always require HTTPS in production
    'samesite' => 'Strict'  // Stricter CSRF protection
]);
```

**Additional Check in AuthController:**
```php
// Reject insecure cookies in production
if ($_ENV['APP_ENV'] === 'production' && !isset($_SERVER['HTTPS'])) {
    throw new \RuntimeException('HTTPS required in production');
}
```

---

### 6. **SQL Injection Protection - Partial**
**Severity:** MEDIUM (Good foundation, minor gaps)
**Files:** `backend/src/Models/*.php`

**Positive:** All models use prepared statements correctly.

**Gap:** Missing input validation before DB layer.

**Enhancement Needed:**
```php
// In User model
public function findByEmail(string $email): ?array
{
    // Add email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new \InvalidArgumentException('Invalid email format');
    }

    if (strlen($email) > 255) {
        throw new \InvalidArgumentException('Email too long');
    }

    $stmt = $this->db->prepare('SELECT id, email, password FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $result = $stmt->fetch();
    return $result ?: null;
}
```

---

## High Priority Findings

### 7. **Missing Request Size Limits**
**Severity:** HIGH
**Files:** `backend/public/index.php`, `docker/nginx/nginx.conf`

**Issue:** No limits on request body size; DoS vector.

**Fix - nginx.conf:**
```nginx
server {
    client_max_body_size 1M;  # Add this
    client_body_timeout 10s;
    client_header_timeout 10s;

    # ... rest of config
}
```

**Fix - PHP validation:**
```php
// In index.php after CORS handling
$contentLength = $_SERVER['CONTENT_LENGTH'] ?? 0;
if ($contentLength > 1048576) { // 1MB
    http_response_code(413);
    echo json_encode(['error' => 'Request too large']);
    exit;
}
```

---

### 8. **Missing Security Headers**
**Severity:** HIGH
**Files:** `docker/nginx/nginx.conf:30-32`

**Issue:** Incomplete security headers; missing CSP, HSTS.

**Current:**
```nginx
add_header X-Frame-Options "SAMEORIGIN" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-XSS-Protection "1; mode=block" always;
```

**Fix Required:**
```nginx
# Strict security headers
add_header X-Frame-Options "DENY" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-XSS-Protection "1; mode=block" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;

# HSTS (HTTPS only)
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains; preload" always;

# Content Security Policy
add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self' http://localhost:* https://localhost:*; frame-ancestors 'none'; base-uri 'self'; form-action 'self'" always;

# Permissions Policy
add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;
```

---

### 9. **Refresh Token Rotation Missing**
**Severity:** MEDIUM-HIGH
**Files:** `backend/src/Controllers/AuthController.php:72-108`

**Issue:** Refresh token not rotated on use; replay attack window.

**Current Flow:**
1. Use refresh token → Get new access token
2. Old refresh token still valid until expiry

**Fix Required:**
```php
public function refresh(): void
{
    $refreshToken = $_COOKIE['refresh_token'] ?? '';

    // ... existing validation ...

    $user = $this->userModel->findById($tokenData['user_id']);
    if (!$user) {
        http_response_code(401);
        echo json_encode(['error' => 'User not found']);
        return;
    }

    // ROTATE: Delete old token
    $this->refreshModel->deleteByToken($hashedToken);

    // Generate new access token
    $accessToken = $this->jwt->encode(['id' => $user['id'], 'email' => $user['email']]);

    // Generate NEW refresh token
    $newRefreshToken = $this->jwt->generateRefreshToken();
    $newHashedRefresh = $this->jwt->hashRefreshToken($newRefreshToken);
    $expiresAt = date('Y-m-d H:i:s', time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY']);
    $this->refreshModel->create($user['id'], $newHashedRefresh, $expiresAt);

    // Set new refresh token cookie
    setcookie('refresh_token', $newRefreshToken, [
        'expires' => time() + (int) $_ENV['REFRESH_TOKEN_EXPIRY'],
        'path' => '/',
        'httpOnly' => true,
        'secure' => true,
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
```

---

### 10. **Environment Variable Validation Missing**
**Severity:** MEDIUM
**Files:** `backend/src/Config/Database.php`, `backend/src/Services/JwtService.php`

**Issue:** No validation of required environment variables at startup.

**Fix - Create Config Validator:**
```php
<?php
namespace App\Config;

class EnvValidator
{
    private static array $required = [
        'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD',
        'JWT_SECRET', 'JWT_EXPIRY', 'REFRESH_TOKEN_EXPIRY',
        'ALLOWED_ORIGINS'
    ];

    public static function validate(): void
    {
        $missing = [];

        foreach (self::$required as $var) {
            if (empty($_ENV[$var])) {
                $missing[] = $var;
            }
        }

        if (!empty($missing)) {
            throw new \RuntimeException(
                'Missing required environment variables: ' . implode(', ', $missing)
            );
        }

        // Validate JWT secret strength
        if (strlen($_ENV['JWT_SECRET']) < 32) {
            throw new \RuntimeException('JWT_SECRET must be at least 32 characters');
        }

        // Validate ALLOWED_ORIGINS format
        $origins = array_map('trim', explode(',', $_ENV['ALLOWED_ORIGINS']));
        foreach ($origins as $origin) {
            if (!filter_var($origin, FILTER_VALIDATE_URL)) {
                throw new \RuntimeException("Invalid origin in ALLOWED_ORIGINS: $origin");
            }
        }
    }
}
```

**In index.php:**
```php
// After loading .env, before routing
EnvValidator::validate();
```

---

### 11. **Error Handling Exposes Stack Traces**
**Severity:** MEDIUM
**Files:** `backend/public/index.php:62-66`

**Issue:** Generic error message good, but stack trace might leak in error_log.

**Current:**
```php
catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
    error_log($e->getMessage());  // Should log full trace
}
```

**Fix:**
```php
catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);

    // Log full details securely
    error_log(sprintf(
        "[%s] %s: %s in %s:%d\nTrace: %s",
        date('Y-m-d H:i:s'),
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    ));

    // In production, send to monitoring service
    // if ($_ENV['APP_ENV'] === 'production') {
    //     Sentry::captureException($e);
    // }
}
```

---

### 12. **Password Policy Missing**
**Severity:** MEDIUM
**Files:** User registration not implemented, but needed

**Issue:** No enforcement of password complexity requirements.

**Fix - Create Validation Service:**
```php
<?php
namespace App\Services;

class PasswordValidator
{
    private int $minLength = 10;
    private int $minStrength = 3;

    public function validate(string $password): array
    {
        $errors = [];

        if (strlen($password) < $this->minLength) {
            $errors[] = "Password must be at least {$this->minLength} characters";
        }

        $strength = 0;
        if (preg_match('/[a-z]/', $password)) $strength++;
        if (preg_match('/[A-Z]/', $password)) $strength++;
        if (preg_match('/[0-9]/', $password)) $strength++;
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $strength++;

        if ($strength < $this->minStrength) {
            $errors[] = 'Password must contain uppercase, lowercase, and numbers';
        }

        // Check against common passwords
        if ($this->isCommonPassword($password)) {
            $errors[] = 'Password is too common. Choose a stronger password.';
        }

        return $errors;
    }

    private function isCommonPassword(string $password): bool
    {
        $common = ['password', 'password123', '12345678', 'qwerty', 'admin'];
        return in_array(strtolower($password), $common, true);
    }
}
```

---

### 13. **Token Expiry Too Short Without Sliding Window**
**Severity:** LOW-MEDIUM
**Files:** `backend/.env.example:8`

**Issue:** 15min access token with manual refresh; poor UX.

**Current:** JWT_EXPIRY=900 (15 minutes)

**Recommendation:** Implement sliding window refresh in frontend:

```javascript
// api.js - Auto-refresh before expiration
import { jwtDecode } from 'jwt-decode'

let refreshTimer = null

const scheduleTokenRefresh = (accessToken) => {
  if (refreshTimer) clearTimeout(refreshTimer)

  try {
    const decoded = jwtDecode(accessToken)
    const expiresIn = decoded.exp * 1000 - Date.now()
    const refreshAt = expiresIn - 60000 // Refresh 1 min before expiry

    if (refreshAt > 0) {
      refreshTimer = setTimeout(() => {
        const store = useAuthStore()
        store.refreshToken()
      }, refreshAt)
    }
  } catch (err) {
    console.error('Token decode failed:', err)
  }
}

// In response interceptor
api.interceptors.response.use(
  (response) => {
    if (response.data?.access_token) {
      scheduleTokenRefresh(response.data.access_token)
    }
    return response
  },
  async (error) => {
    // ... existing error handling
  }
)
```

---

## Medium Priority Improvements

### 14. **CORS Configuration Too Permissive**
**Severity:** MEDIUM
**Files:** `backend/src/Middleware/CorsMiddleware.php:9-17`

**Issue:** Trusts ALLOWED_ORIGINS without wildcard protection.

**Enhancement:**
```php
public static function handle(): void
{
    $allowedOriginsStr = $_ENV['ALLOWED_ORIGINS'] ?? '';

    // Reject wildcard in production
    if ($_ENV['APP_ENV'] === 'production' && strpos($allowedOriginsStr, '*') !== false) {
        throw new \RuntimeException('Wildcard origins not allowed in production');
    }

    $allowedOrigins = array_map('trim', explode(',', $allowedOriginsStr));
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    // Strict validation
    if (in_array($origin, $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
        header('Access-Control-Max-Age: 3600');
    } else if (!empty($origin)) {
        // Log rejected origins for debugging
        error_log("Rejected CORS origin: $origin");
    }

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);  // Use 204 instead of 200
        exit;
    }
}
```

---

### 15. **Database Connection Pooling Missing**
**Severity:** LOW-MEDIUM
**Files:** `backend/src/Config/Database.php:12-32`

**Issue:** Singleton pattern creates single connection; potential bottleneck.

**Current:** Static connection shared across requests.

**Not Critical:** PHP-FPM handles per-request isolation, but worth noting.

**Future Enhancement:** Consider persistent connections:
```php
self::$connection = new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASSWORD'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_PERSISTENT => true  // Enable persistent connections
]);
```

---

### 16. **Missing Database Cleanup Job**
**Severity:** LOW
**Files:** `backend/src/Models/RefreshToken.php`

**Issue:** Expired tokens never deleted from database.

**Fix - Create cleanup script:**
```php
<?php
// backend/bin/cleanup-tokens.php

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

$db = App\Config\Database::getConnection();

$stmt = $db->prepare('DELETE FROM refresh_tokens WHERE expires_at < NOW()');
$deleted = $stmt->execute();
$count = $stmt->rowCount();

echo "Deleted $count expired refresh tokens\n";
```

**Add to docker-compose.yml:**
```yaml
services:
  token-cleanup:
    build:
      context: ./backend
    command: sh -c "while true; do php bin/cleanup-tokens.php; sleep 3600; done"
    depends_on:
      - db
    profiles:
      - production
```

---

### 17. **Docker Security Hardening**
**Severity:** MEDIUM
**Files:** `backend/Dockerfile`, `frontend/Dockerfile`

**Backend Dockerfile Issues:**
```dockerfile
# ISSUE: Runs as www-data (good), but could be more restrictive
USER www-data

# IMPROVEMENT: Add security options
FROM php:8.2-fpm-alpine

# Add security labels
LABEL security.app="auth-backend" \
      security.version="1.0"

# Install security updates
RUN apk update && apk upgrade

# ... existing code ...

# Drop all capabilities except required
USER www-data
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
  CMD php -r "if(opcache_get_status()===false)exit(1);"

EXPOSE 9000
CMD ["php-fpm"]
```

**Docker Compose Improvements:**
```yaml
services:
  php:
    # ... existing config ...
    security_opt:
      - no-new-privileges:true
    cap_drop:
      - ALL
    cap_add:
      - NET_BIND_SERVICE
    read_only: true
    tmpfs:
      - /tmp
      - /var/run
```

---

### 18. **Nginx Configuration Missing Production Optimizations**
**Severity:** LOW
**Files:** `docker/nginx/nginx.conf`

**Enhancements:**
```nginx
server {
    listen 80;
    server_name _;

    # Add connection limits
    limit_conn_zone $binary_remote_addr zone=conn_limit:10m;
    limit_req_zone $binary_remote_addr zone=req_limit:10m rate=10r/s;

    limit_conn conn_limit 10;
    limit_req zone=req_limit burst=20 nodelay;

    # Add timeout configurations
    keepalive_timeout 65;
    send_timeout 10s;

    # Gzip compression
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_types text/plain text/css text/xml text/javascript application/javascript application/json;

    # Hide nginx version
    server_tokens off;

    # ... rest of config
}
```

---

### 19. **Frontend XSS Protection Gaps**
**Severity:** LOW-MEDIUM
**Files:** `frontend/src/stores/auth.js`, `frontend/src/views/*.vue`

**Issue:** Vue auto-escapes templates, but raw HTML insertion possible.

**Preventive Measure:**
```javascript
// In auth store
const setUser = (userData) => {
  // Sanitize user data before storage
  user.value = {
    id: parseInt(userData.id, 10),
    email: String(userData.email).trim(),
    // Never trust server data for HTML rendering
  }
}
```

**Vue Template Rule:**
```vue
<!-- SAFE: Vue auto-escapes -->
<div>{{ user.email }}</div>

<!-- DANGEROUS: Avoid v-html with user data -->
<!-- <div v-html="user.bio"></div> -->

<!-- IF NEEDED: Sanitize first -->
<div v-html="sanitizedBio"></div>
```

**Install DOMPurify if needed:**
```bash
npm install dompurify
```

---

### 20. **Missing API Versioning**
**Severity:** LOW
**Files:** `backend/public/index.php:31-61`

**Issue:** Routes hardcoded without version namespace.

**Current:** `/api/auth/login`
**Better:** `/api/v1/auth/login`

**Benefits:** Easier deprecation, backward compatibility.

**Quick Fix:**
```php
// In index.php routing
switch (true) {
    case $method === 'POST' && $uri === '/api/v1/auth/login':
        $controller = new AuthController($db);
        $controller->login();
        break;

    // ... other v1 routes ...

    default:
        http_response_code(404);
        echo json_encode(['error' => 'Not Found', 'version': 'v1']);
}
```

---

## Low Priority Suggestions

### 21. **Logging Strategy Missing**
**Files:** All backend files

**Enhancement:** Structured logging with severity levels.

```php
// Create Logger service
class Logger {
    public static function info(string $message, array $context = []): void {
        error_log(json_encode(['level' => 'info', 'message' => $message, 'context' => $context]));
    }

    public static function warning(string $message, array $context = []): void {
        error_log(json_encode(['level' => 'warning', 'message' => $message, 'context' => $context]));
    }

    public static function error(string $message, array $context = []): void {
        error_log(json_encode(['level' => 'error', 'message' => $message, 'context' => $context]));
    }
}

// Usage in AuthController
Logger::info('User login attempt', ['email' => $email, 'ip' => $_SERVER['REMOTE_ADDR']]);
```

---

### 22. **Health Check Endpoint Too Simple**
**Files:** `backend/public/index.php:54-56`

**Current:**
```php
case $uri === '/api/health':
    echo json_encode(['status' => 'ok']);
    break;
```

**Enhanced:**
```php
case $uri === '/api/health':
    $health = [
        'status' => 'ok',
        'timestamp' => time(),
        'checks' => []
    ];

    try {
        $db->query('SELECT 1');
        $health['checks']['database'] = 'ok';
    } catch (Exception $e) {
        $health['checks']['database'] = 'failed';
        $health['status'] = 'degraded';
    }

    http_response_code($health['status'] === 'ok' ? 200 : 503);
    echo json_encode($health);
    break;
```

---

### 23. **Frontend Error Messages Leak Implementation Details**
**Files:** `frontend/src/stores/auth.js:26`

**Issue:**
```javascript
error.value = err.response?.data?.error || 'Login failed'
```

**Better:**
```javascript
// Map server errors to user-friendly messages
const errorMessages = {
  'Invalid credentials': 'Email or password is incorrect',
  'Too many attempts': 'Too many login attempts. Please try again later.',
  'No refresh token': 'Session expired. Please log in again.',
}

error.value = errorMessages[err.response?.data?.error] || 'An error occurred. Please try again.'
```

---

### 24. **Missing TypeScript in Frontend**
**Files:** All frontend JavaScript files

**Recommendation:** Migrate to TypeScript for type safety.

**Benefits:**
- Catch bugs at compile-time
- Better IDE support
- Type-safe API contracts

**Migration Path:**
```typescript
// auth.ts
interface User {
  id: number
  email: string
  created_at?: string
}

interface LoginResponse {
  access_token: string
  user: User
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const accessToken = ref<string | null>(null)
  // ... rest with types
})
```

---

### 25. **Docker Compose Secrets Management**
**Files:** `docker-compose.yml:35`

**Current:** Environment variables passed directly.

**Better:** Use Docker secrets (production):
```yaml
services:
  php:
    secrets:
      - db_password
      - jwt_secret
    environment:
      DB_PASSWORD_FILE: /run/secrets/db_password
      JWT_SECRET_FILE: /run/secrets/jwt_secret

secrets:
  db_password:
    file: ./secrets/db_password.txt
  jwt_secret:
    file: ./secrets/jwt_secret.txt
```

---

## Positive Observations

**Well-Executed Patterns:**

1. **Prepared Statements:** All SQL queries use parameterized queries - excellent SQL injection prevention.

2. **Password Hashing:** Uses bcrypt with appropriate cost factor (12) - industry standard.

3. **JWT Implementation:** Firebase JWT library properly used with HS256 algorithm.

4. **Refresh Token Pattern:** Dual-token strategy (access + refresh) correctly implemented.

5. **HttpOnly Cookies:** Refresh tokens stored securely, inaccessible to JavaScript.

6. **Docker Multi-Stage Builds:** Frontend Dockerfile uses builder pattern for smaller images.

7. **PDO Configuration:** Proper settings (ERRMODE_EXCEPTION, no emulated prepares).

8. **Vue Router Guards:** Authentication checks before route navigation.

9. **Axios Interceptors:** Token refresh logic cleanly implemented.

10. **Database Schema:** Foreign key constraints and indexes properly defined.

---

## Recommended Actions (Priority Order)

### Immediate (Before Any Deployment)

1. **Add CSRF protection** (Critical #1)
2. **Implement rate limiting** (Critical #2)
3. **Fix timing attack in login** (Critical #3)
4. **Generate strong JWT_SECRET** (Critical #4)
5. **Change SameSite to Strict** (Critical #5)

### Within 1 Week

6. **Add missing security headers** (High #8)
7. **Implement refresh token rotation** (High #9)
8. **Add environment variable validation** (High #10)
9. **Implement rate limiting** (Critical #2 - includes DB migration)
10. **Add request size limits** (High #7)

### Within 1 Month

11. **Enhance error handling** (Medium #11)
12. **Add password validation** (Medium #12)
13. **Implement sliding token refresh** (Medium #13)
14. **Harden CORS configuration** (Medium #14)
15. **Add database cleanup job** (Medium #16)
16. **Docker security hardening** (Medium #17)

### Future Improvements

17. **Add API versioning** (Low #20)
18. **Implement structured logging** (Low #21)
19. **Enhance health check** (Low #22)
20. **Migrate frontend to TypeScript** (Low #24)

---

## Security Checklist

**Before Production:**

- [ ] CSRF protection enabled on all POST endpoints
- [ ] Rate limiting active on `/auth/login` and `/auth/refresh`
- [ ] JWT_SECRET generated (min 32 chars) and secured
- [ ] All cookies use `Secure=true` and `SameSite=Strict`
- [ ] HTTPS enforced (redirect HTTP → HTTPS)
- [ ] Security headers configured (CSP, HSTS, etc.)
- [ ] Refresh token rotation implemented
- [ ] Input validation on all user inputs
- [ ] Error messages don't leak sensitive info
- [ ] Environment variables validated at startup
- [ ] Database backups configured
- [ ] Monitoring/alerting setup (failed logins, errors)
- [ ] Secrets stored in Docker secrets (not env vars)
- [ ] `.env` files not committed to git
- [ ] Production logging configured
- [ ] Token cleanup cron job running

---

## Metrics

**Security Score:** 6.5/10

**Breakdown:**
- Authentication Implementation: 8/10 (solid foundation)
- Authorization: 7/10 (JWT validation correct)
- Input Validation: 7/10 (prepared statements good, input checks needed)
- CSRF Protection: 0/10 (missing)
- Rate Limiting: 0/10 (missing)
- Security Headers: 4/10 (partial)
- Secrets Management: 5/10 (needs improvement)

**Code Quality Score:** 7.5/10

**Breakdown:**
- Code Organization: 8/10 (clean separation of concerns)
- Error Handling: 6/10 (needs enhancement)
- Type Safety: 7/10 (PHP typed, frontend untyped)
- Documentation: 5/10 (minimal comments)
- Testing: N/A (no tests found)

---

## Files Requiring Immediate Changes

**Critical Files:**
1. `backend/src/Controllers/AuthController.php` - CSRF, rate limiting, timing attack
2. `backend/src/Middleware/CsrfMiddleware.php` - **CREATE NEW**
3. `backend/src/Services/RateLimiter.php` - **CREATE NEW**
4. `backend/src/Services/JwtService.php` - Secret validation
5. `docker/nginx/nginx.conf` - Security headers
6. `docker-compose.yml` - Remove default secrets
7. `frontend/src/services/api.js` - CSRF token handling

---

## Unresolved Questions

1. Is user registration endpoint implemented elsewhere? (Not found in review)
2. What is production deployment target? (Affects HTTPS/SSL configuration)
3. Are there any existing tests? (None found in repository)
4. Is email verification required for new accounts?
5. Should implement 2FA/MFA in future roadmap?
6. What is expected user scale? (Affects rate limiting thresholds)
7. Are there plans for password reset functionality?
8. Should implement session management UI (view active sessions, revoke)?

---

**Review Completed:** 2025-12-15
**Next Review Recommended:** After critical fixes implemented
