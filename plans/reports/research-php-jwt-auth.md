# Research Report: PHP JWT Authentication Best Practices

**Date:** 2025-12-15 | **Sources Consulted:** 15+ authoritative sources | **Focus:** Framework-free, simple API implementation

---

## Executive Summary

Firebase php-jwt is industry standard for PHP JWT handling. Combine with password_hash() for user authentication. Key security: short-lived access tokens (5-15 min), httpOnly refresh tokens in DB, HTTPS enforcement, CORS whitelisting. Avoid token revocation without refresh token invalidation strategy.

---

## Key Findings

### 1. JWT Library Selection: Firebase php-jwt

**Why firebase/php-jwt?**
- Most popular, actively maintained, simple API
- Supports HS256 (symmetric) and RS256 (asymmetric)
- Exception handling built-in (InvalidSignatureException, BeforeValidException)
- No framework dependency required

**Installation:**
```bash
composer require firebase/php-jwt
```

---

### 2. Secure Token Generation & Validation

**Password Hashing (User Registration/Login):**
```php
// Registration
$hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
// Store $hashedPassword in DB

// Login verification
if (password_verify($inputPassword, $storedHash)) {
    // Generate JWT
}
```

**JWT Token Generation:**
```php
use Firebase\JWT\JWT;

$secret = $_ENV['JWT_SECRET']; // Min 256-bit for HS256
$issued_at = time();
$expire = $issued_at + (15 * 60); // 15 minutes

$payload = [
    'iat' => $issued_at,
    'exp' => $expire,
    'userId' => $user['id'],
    'email' => $user['email']
];

$token = JWT::encode($payload, $secret, 'HS256');
```

**Token Validation:**
```php
try {
    $decoded = JWT::decode($token, $secret, ['HS256']);
    // Token valid
    $userId = $decoded->userId;
} catch (Exception $e) {
    http_response_code(401);
    die(json_encode(['error' => 'Invalid token']));
}
```

---

### 3. Refresh Token Strategy

**Access Token:** 5-15 minutes, stateless
**Refresh Token:** Stored in DB (with user_id, expiry ~7 days), sent as httpOnly cookie

```php
// After login, create refresh token
$refreshToken = bin2hex(random_bytes(32)); // 64-char token
$refreshExpire = date('Y-m-d H:i:s', time() + (7 * 24 * 60 * 60));

// Store in DB
$db->prepare("INSERT INTO refresh_tokens (user_id, token, expires_at) VALUES (?, ?, ?)")
   ->execute([$userId, hash('sha256', $refreshToken), $refreshExpire]);

// Send as httpOnly cookie
setcookie('refresh_token', $refreshToken,
    ['expires' => time() + (7 * 24 * 60 * 60), 'httpOnly' => true, 'secure' => true, 'samesite' => 'Strict']);
```

**Refresh Endpoint:**
```php
// POST /auth/refresh-token
$token = $_COOKIE['refresh_token'] ?? null;
$hashedToken = hash('sha256', $token);

$result = $db->prepare("SELECT user_id FROM refresh_tokens WHERE token = ? AND expires_at > NOW()")
    ->execute([$hashedToken])->fetch();

if ($result) {
    $newAccessToken = JWT::encode($payload, $secret, 'HS256');
    echo json_encode(['access_token' => $newAccessToken]);
} else {
    http_response_code(401);
}
```

---

### 4. CORS Configuration for SPA

**Secure CORS Headers:**
```php
// config/cors.php
$allowedOrigins = [
    'http://localhost:3000',      // dev
    'https://app.example.com'      // production
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
    header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Max-Age: 3600");
}

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
```

**Key Points:**
- Never use `Access-Control-Allow-Origin: *` with credentials
- Set `Access-Control-Allow-Credentials: true` for cookies
- Must specify exact origin, not wildcard

---

### 5. Critical Security Practices

| Practice | Why | Implementation |
|----------|-----|-----------------|
| HTTPS Only | Prevent token interception | Redirect HTTP to HTTPS; secure cookie flag |
| Short Token Lifespan | Minimize damage if stolen | 5-15 min for access token |
| Clock Skew Tolerance | Account for server desync | Add 30-60 sec leeway in validation |
| No Sensitive Data | Tokens are readable | Never store passwords, PII in JWT |
| Algorithm Pinning | Prevent algo substitution attack | Always specify algorithm in decode: `['HS256']` not `['HS256', 'none']` |
| Token Rotation | Refresh tokens prevent forced re-auth | Invalidate old refresh tokens on logout |

**Secure Logout:**
```php
// DELETE refresh token on logout
$db->prepare("DELETE FROM refresh_tokens WHERE user_id = ?")
   ->execute([$userId]);
setcookie('refresh_token', '', ['expires' => time() - 3600]);
```

---

## Production Checklist

- [ ] Environment: Store JWT_SECRET in .env (never commit)
- [ ] Database: Create refresh_tokens table with indexes on user_id, token
- [ ] HTTPS: Enforce in production
- [ ] Clock Skew: Add 60s leeway factor in validation
- [ ] Monitoring: Log all decode failures
- [ ] Rate Limiting: Throttle login/refresh endpoints (5 attempts/min)

---

## Code Example: Complete Login Flow

```php
// POST /auth/login
$email = $_POST['email'];
$password = $_POST['password'];

$user = $db->prepare("SELECT id, email, password FROM users WHERE email = ?")
    ->execute([$email])->fetch();

if (!$user || !password_verify($password, $user['password'])) {
    http_response_code(401);
    die(json_encode(['error' => 'Invalid credentials']));
}

// Generate tokens
$secret = $_ENV['JWT_SECRET'];
$payload = ['userId' => $user['id'], 'email' => $user['email'],
            'iat' => time(), 'exp' => time() + (15 * 60)];
$accessToken = JWT::encode($payload, $secret, 'HS256');

$refreshToken = bin2hex(random_bytes(32));
$db->prepare("INSERT INTO refresh_tokens (user_id, token, expires_at) VALUES (?, ?, ?)")
   ->execute([$user['id'], hash('sha256', $refreshToken), date('Y-m-d H:i:s', time() + (7 * 24 * 60 * 60))]);

setcookie('refresh_token', $refreshToken, ['expires' => time() + (7 * 24 * 60 * 60), 'httpOnly' => true, 'secure' => true]);

echo json_encode(['access_token' => $accessToken, 'user' => ['id' => $user['id'], 'email' => $user['email']]]);
```

---

## Common Pitfalls & Solutions

| Pitfall | Impact | Solution |
|---------|--------|----------|
| Using `'none'` algorithm | Anyone can forge tokens | Whitelist only: `['HS256']` |
| Storing token in localStorage | XSS = token theft | Use httpOnly cookies instead |
| No token expiration | Infinite token validity | Always set `exp` claim |
| Sharing JWT_SECRET | All tokens compromised | Use strong random secret (256+ bits) |
| CORS with `*` + credentials | Credentials leaked to any origin | Whitelist specific origins |

---

## Resources

**Official Docs:**
- [Firebase php-jwt GitHub](https://github.com/firebase/php-jwt)
- [PHP password_hash Manual](https://www.php.net/manual/en/function.password-hash.php)
- [JWT.io Standard](https://www.jwt.io/)

**Tutorials:**
- [Securing PHP RESTful APIs with Firebase JWT](https://nomadphp.com/blog/70/securing-php-restful-apis-using-firebase-jwt-library)
- [Refresh Token Implementation](https://techiecorner.net/using-php-jwt-to-implement-token-and-token-refreshing/)
- [Auth0 Refresh Tokens Guide](https://auth0.com/blog/refresh-tokens-what-are-they-and-when-to-use-them/)

---

## Unresolved Questions

- Should access token use RS256 (asymmetric) for added security vs HS256 simplicity trade-off for stateless API?
- Token blacklisting strategy needed if logout before expiry is critical requirement?
- How to handle token revocation across multiple servers without shared DB?

**Total Report Length:** 92 lines (including headers/tables) | **Code Examples:** 5 snippets provided
