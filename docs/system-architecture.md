# System Architecture

## High-Level Architecture

### Overview
The auth-vue-php-mysql system is a distributed JWT authentication system with a stateless PHP REST API backend and a Vue 3 single-page application frontend. The architecture prioritizes security, scalability, and simplicity.

### Key Architectural Principles
1. **Stateless Backend**: No server-side sessions; all state in JWT tokens
2. **Separation of Concerns**: Clear boundaries between frontend and backend
3. **Security-First**: Implements industry-standard security practices
4. **Horizontal Scalability**: Multiple backend instances can serve behind a load balancer
5. **Flexibility**: Supports multiple deployment topologies

---

## System Diagram

```
┌─────────────────────────────────────────────────────────────────────┐
│                          CLIENT TIER                                │
│  ┌────────────────────────────────────────────────────────────────┐ │
│  │  Web Browser                                                   │ │
│  │  ┌──────────────────────────────────────────────────────────┐ │ │
│  │  │ Vue 3 SPA (LoginView, DashboardView)                    │ │ │
│  │  │                                                          │ │ │
│  │  │ - Pinia Store (user, accessToken)                      │ │ │
│  │  │ - Vue Router (route guards)                             │ │ │
│  │  │ - Axios Client (with interceptors)                     │ │ │
│  │  └──────────────────────────────────────────────────────────┘ │ │
│  │  Local Storage:                                                │ │
│  │  - accessToken (in memory only)                               │ │
│  │  Cookie:                                                       │ │
│  │  - refresh_token (httpOnly, Secure, SameSite=Strict)          │ │
│  └────────────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────────┘
                           ↕ HTTPS/HTTP ↕
┌─────────────────────────────────────────────────────────────────────┐
│                     NETWORK TIER (Nginx)                            │
│  ┌────────────────────────────────────────────────────────────────┐ │
│  │ Nginx Reverse Proxy & Load Balancer                          │ │
│  │  - Port 80/443 (HTTP/HTTPS)                                   │ │
│  │  - Static asset serving (SPA dist/)                           │ │
│  │  - API request routing to PHP backend                         │ │
│  │  - SSL/TLS termination                                        │ │
│  │  - Security headers (HSTS, X-Frame-Options, etc.)             │ │
│  │  - GZIP compression                                           │ │
│  └────────────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────────┘
        ↕ HTTP (internal)   ↕              ↕ HTTP (internal) ↕
┌──────────────────────────────────────────────────────────────────────┐
│                      API TIER (PHP-FPM)                             │
│                                                                     │
│  ┌────────────────┐   ┌────────────────┐   ┌─────────────────┐    │
│  │ AuthController │   │ UserController │   │ JwtService      │    │
│  │                │   │                │   │                 │    │
│  │ - login()      │   │ - me()         │   │ - encode()      │    │
│  │ - refresh()    │   │                │   │ - decode()      │    │
│  │ - logout()     │   │                │   │ - generate*()   │    │
│  └────────────────┘   └────────────────┘   │ - hash*()       │    │
│                                            └─────────────────┘    │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ Middleware Layer                                             │  │
│  │  - CORS Middleware: Validate origin, preflight OPTIONS      │  │
│  │  - Auth Middleware: Bearer token validation & extraction    │  │
│  │  - Error Handling: Exception to HTTP response conversion    │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ Data Access Layer (Models)                                   │  │
│  │  - User: findByEmail(), findById()                           │  │
│  │  - RefreshToken: create(), findValid(), delete()            │  │
│  └──────────────────────────────────────────────────────────────┘  │
└──────────────────────────────────────────────────────────────────────┘
              ↕ PDO prepared statements ↕
┌──────────────────────────────────────────────────────────────────────┐
│                    DATA TIER (MySQL)                                 │
│  ┌────────────────────────────────────────────────────────────────┐ │
│  │ MySQL 8.0 Database (auth_db)                                 │ │
│  │                                                               │ │
│  │ Tables:                                                       │ │
│  │  - users (id, email, password, timestamps)                   │ │
│  │  - refresh_tokens (id, user_id, token, expires_at)           │ │
│  │                                                               │ │
│  │ Indexes:                                                      │ │
│  │  - users(email) - Fast user lookups                          │ │
│  │  - refresh_tokens(token) - Fast token validation             │ │
│  │  - refresh_tokens(user_id) - Fast user token cleanup         │ │
│  │  - refresh_tokens(expires_at) - Token expiry queries         │ │
│  └────────────────────────────────────────────────────────────────┘ │
└──────────────────────────────────────────────────────────────────────┘
```

---

## Component Architecture

### Frontend Architecture

#### Layers

```
UI Layer (Views)
├── LoginView.vue              [User-facing login form]
└── DashboardView.vue          [User-facing dashboard]
                ↓
Routing Layer (Router)
├── Route Guards               [Auth checks]
└── Silent Refresh Logic       [Token refresh on mount]
                ↓
State Management (Pinia Store)
├── State: user, accessToken, loading, error
├── Getters: isAuthenticated
└── Actions: login, logout, refreshToken
                ↓
Services Layer (API Communication)
├── api.js                     [Axios instance + interceptors]
├── authService.js             [Auth API wrapper]
└── Other services             [Feature-specific APIs]
                ↓
HTTP Client (Axios)
├── Request Interceptors       [Add Bearer token]
└── Response Interceptors      [Handle 401, refresh, retry]
```

#### Data Flow (Component Interaction)

```
LoginView.vue (component)
    ↓ calls
useAuth() (composable)
    ↓ uses
useAuthStore() (Pinia)
    ↓ dispatches
authStore.login()
    ↓ calls
authService.login()
    ↓ makes
api.post('/auth/login') [with interceptor]
    ↓ HTTP request
Backend API
    ↓ HTTP response
api interceptor
    ↓ updates
authStore.accessToken = token
authStore.user = user
    ↓ navigates
router.push('/dashboard')
    ↓ renders
DashboardView.vue
```

### Backend Architecture

#### Layers

```
Request Entry (index.php)
├── Load environment (.env)
├── Initialize CORS
└── Route dispatcher
              ↓
Middleware Layer
├── CORS Middleware            [Validate origin, preflight]
└── Auth Middleware            [Validate Bearer token]
              ↓
Controller Layer
├── AuthController             [login, refresh, logout]
└── UserController             [user profile]
              ↓
Service Layer
├── JwtService                 [Token encoding/decoding]
└── Business Logic             [Domain-specific)
              ↓
Model Layer (Data Access)
├── User Model                 [User queries]
└── RefreshToken Model         [Token queries]
              ↓
Database Layer
├── PDO Connection             [Database adapter]
└── Prepared Statements        [SQL execution]
              ↓
MySQL Database
```

#### Request Processing Flow

```
HTTP Request arrives at index.php
    ↓
$method = $_SERVER['REQUEST_METHOD']
$uri = parse_url($_SERVER['REQUEST_URI'])
    ↓
CorsMiddleware::handle()
    • Check origin against whitelist
    • Return 403 if not allowed
    • Set CORS headers
    ↓
switch($method, $uri)
    ↓
Case: POST /api/auth/login
    ↓
Create AuthController($db)
    ↓
$controller->login()
    • Parse JSON input
    • Validate email/password
    • Find user by email
    • Verify password (timing-safe)
    • Generate JWT token
    • Generate refresh token
    • Create refresh_token DB record
    • Set httpOnly cookie
    ↓
echo json_encode(['access_token' => $token, 'user' => $user])
```

---

## Authentication Flow

### Login Sequence

```
User                          Frontend              Backend               Database
  │                              │                     │                      │
  │─── Enter email/password ────> │                     │                      │
  │                              │                     │                      │
  │                              │── POST /login ────> │                      │
  │                              │   {email, password}  │                      │
  │                              │                     │─ Query user ────────> │
  │                              │                     │                      │
  │                              │                     │<─ user data ─────────│
  │                              │                     │                      │
  │                              │                     │ password_verify()    │
  │                              │                     │ (timing-safe)        │
  │                              │                     │                      │
  │                              │                     │─ Generate JWT ──────> (in memory)
  │                              │                     │ Generate refresh ──-> insert into
  │                              │                     │   (32 bytes)            refresh_tokens
  │                              │<─ {token, user} ─── │                      │
  │                              │   Set-Cookie: ...   │                      │
  │<─── Login successful ────────│                     │                      │
  │      Store token in memory   │                     │                      │
  │      Browser sets cookie     │                     │                      │
  │                              │                     │                      │
```

### Token Refresh Sequence

```
User                          Frontend              Backend               Database
  │                              │                     │                      │
  │ (Page reload / new request) │                     │                      │
  │                              │─ Silent refresh ──> │                      │
  │                              │ (Cookie with token) │                      │
  │                              │                     │─ Hash token ────────>
  │                              │                     │ Find in DB ────────> │
  │                              │                     │                      │
  │                              │                     │<─ Token data ───────│
  │                              │                     │                      │
  │                              │                     │ Delete old token ──> │
  │                              │                     │ Generate new token -> │
  │                              │<─ {new_token, ...}─ │ Set new cookie       │
  │                              │   Set-Cookie: ...   │                      │
  │ (User sees no loading bar)   │                     │                      │
  │                              │ Store new token     │                      │
  │                              │                     │                      │
```

### Logout Sequence

```
User                          Frontend              Backend               Database
  │                              │                     │                      │
  │─── Click logout button ────> │                     │                      │
  │                              │── POST /logout ───> │                      │
  │                              │   {Bearer token}    │                      │
  │                              │                     │─ Delete by user ───> │
  │                              │                     │ (all tokens)         │
  │                              │<─ 200 OK ──────────│                      │
  │                              │ Clear-Cookie: ...   │                      │
  │<─── Redirect to login ───────│                     │                      │
  │                              │ Clear token         │                      │
  │                              │ Clear user state    │                      │
```

---

## Security Architecture

### Token Security

#### JWT Access Token
```
┌─────────────────────────────────────────────────────────┐
│  Header                                                 │
│  { "alg": "HS256", "typ": "JWT" }                       │
│                                                         │
│  Payload                                                │
│  {                                                      │
│    "iat": 1702569900,         ← Issued at              │
│    "exp": 1702570800,         ← Expires (15 min)       │
│    "userId": 1,                ← User ID               │
│    "email": "user@example.com" ← User email            │
│  }                                                      │
│                                                         │
│  Signature                                              │
│  HMACSHA256(                                            │
│    base64(header) + "." + base64(payload),             │
│    JWT_SECRET  (min 32 chars)                          │
│  )                                                      │
│                                                         │
│  Storage: Memory (frontend) → Authorization header     │
│  Lifetime: 15 minutes (900 seconds)                    │
│  Validation: Signature verified on backend             │
└─────────────────────────────────────────────────────────┘
```

#### Refresh Token
```
┌─────────────────────────────────────────────────────────┐
│  Actual Token (frontend/cookie)                         │
│  32 bytes of random data → base16 encoded               │
│  64 hexadecimal characters                              │
│                                                         │
│  Stored in DB as:                                       │
│  SHA256 hash of actual token                            │
│  (one-way hash, cannot reverse to get original)         │
│                                                         │
│  Storage: httpOnly, Secure, SameSite=Strict cookie     │
│  Lifetime: 7 days (604800 seconds)                      │
│  Rotation: New token on each use (old token deleted)   │
│  Protection:                                            │
│    - httpOnly: JavaScript cannot access (no XSS theft) │
│    - Secure: HTTPS only (no MITM)                      │
│    - SameSite=Strict: Browser-enforced CSRF protection │
└─────────────────────────────────────────────────────────┘
```

### Security Headers

```
┌─────────────────────────────────────────────────────────┐
│  Response Headers (Nginx)                              │
├─────────────────────────────────────────────────────────┤
│  Strict-Transport-Security: max-age=31536000           │
│    → Force HTTPS for 1 year                            │
│                                                         │
│  X-Content-Type-Options: nosniff                        │
│    → Prevent MIME type sniffing                         │
│                                                         │
│  X-Frame-Options: DENY                                  │
│    → Prevent clickjacking (no frame embedding)          │
│                                                         │
│  Content-Security-Policy: default-src 'self'           │
│    → Only allow same-origin resources                   │
│                                                         │
│  X-XSS-Protection: 1; mode=block                        │
│    → Enable browser XSS filter                          │
│                                                         │
│  Access-Control-Allow-Origin: {whitelist}              │
│  Access-Control-Allow-Credentials: true                │
│    → CORS configuration with credentials               │
└─────────────────────────────────────────────────────────┘
```

### Password Security

```
┌─────────────────────────────────────────────────────────┐
│  Hashing Algorithm                                      │
│  bcrypt with cost factor 12                             │
│                                                         │
│  Hash Format                                            │
│  $2y$12${salt}${encrypted_password}                     │
│                                                         │
│  Features                                               │
│  - Slow (2^12 iterations) → resistant to brute force   │
│  - Salted → each hash is unique                         │
│  - Adaptive → cost can be increased as hardware improves│
│                                                         │
│  Verification Security                                  │
│  password_verify() implementation:                      │
│    1. Always hash input (even if user not found)       │
│    2. Compare using constant-time comparison            │
│    3. Delay response by random 100-300ms               │
│       if credentials invalid                            │
│    → Prevents timing attacks                            │
└─────────────────────────────────────────────────────────┘
```

### Input Validation

```
┌─────────────────────────────────────────────────────────┐
│  Login Endpoint Security                                │
├─────────────────────────────────────────────────────────┤
│  1. Required Fields Check                               │
│     if (empty($email) || empty($password))             │
│       → 400 Bad Request                                 │
│                                                         │
│  2. Format Validation                                   │
│     filter_var($email, FILTER_VALIDATE_EMAIL)          │
│       → 400 if invalid format                           │
│                                                         │
│  3. SQL Injection Prevention                            │
│     Prepared statements with parameterized queries      │
│       → No string concatenation with user input         │
│                                                         │
│  4. Timing Attack Prevention                            │
│     password_verify() on dummy hash if user not found   │
│       → Same time whether user exists or password wrong │
│                                                         │
│  5. Rate Limiting (Future)                              │
│     Could be added per IP / per email                   │
│       → Prevent brute force attacks                     │
└─────────────────────────────────────────────────────────┘
```

---

## Deployment Architectures

### Deployment Option 1: Full Stack (Single Server)

```
┌─────────────────────────────────────┐
│  DigitalOcean Droplet (or equivalent) │
│                                      │
│  ┌──────────────────────────────────┐│
│  │  Docker Engine                   ││
│  │                                  ││
│  │  ┌────────────────────────────┐ ││
│  │  │  Nginx Container           │ ││
│  │  │  - Port 80/443             │ ││
│  │  │  - Static + API proxy      │ ││
│  │  └────────────────────────────┘ ││
│  │           ↓           ↓           │
│  │  ┌──────────────┐  ┌──────────┐ ││
│  │  │ PHP-FPM      │  │ MySQL    │ ││
│  │  │ Container    │  │ Container│ ││
│  │  │ (Backend)    │  │ (Database│ ││
│  │  │ :9000        │  │ :3306    │ ││
│  │  └──────────────┘  └──────────┘ ││
│  │           ↓                      ││
│  │  ┌──────────────────────────────┐││
│  │  │ Frontend Build Output        │││
│  │  │ (Static dist/ files)         │││
│  │  │ (Served by Nginx)            │││
│  │  └──────────────────────────────┘││
│  │                                  ││
│  └──────────────────────────────────┘│
│                                      │
│  Data Persistence                    │
│  - /var/lib/mysql (volume mount)     │
│  - Named volumes via docker-compose  │
│                                      │
└─────────────────────────────────────┘

Deployment Command:
$ docker-compose up -d
```

**Pros**:
- Simple deployment
- All services together
- Lower infrastructure cost
- Single domain/certificate

**Cons**:
- Single point of failure
- Frontend and backend coupled
- Scaling limited to single server

---

### Deployment Option 2: Distributed (Backend + Cloudflare Pages Frontend)

```
┌─────────────────────────────────────┐
│  GitHub Repository                  │
│  (Vue 3 + PHP code)                 │
│                                     │
│  ┌─────────────────────────────────┐│
│  │  GitHub Actions Workflow        ││
│  │  (On push to main)              ││
│  │                                 ││
│  │  1. Build Frontend              ││
│  │  2. Deploy to Cloudflare Pages  ││
│  │  3. Build & Push Docker images  ││
│  └─────────────────────────────────┘│
└─────────────────────────────────────┘
         ↓                      ↓
    ┌─────────────────┐   ┌──────────────────────┐
    │ Cloudflare      │   │ Traditional Hosting  │
    │ Pages (Global)  │   │ (DigitalOcean/AWS)   │
    │                 │   │                      │
    │ ┌─────────────┐ │   │ ┌──────────────────┐ │
    │ │ dist/       │ │   │ │ Docker Engine    │ │
    │ │ (SPA assets)│ │   │ │                  │ │
    │ │             │ │   │ │ ┌──────────────┐ │ │
    │ │ Hosted at   │ │   │ │ │ Nginx        │ │ │
    │ │ Edge (CDN)  │ │   │ │ │ :80/:443     │ │ │
    │ │             │ │   │ │ └──────────────┘ │ │
    │ │ VITE_API_URL│───────→     ↓            │ │
    │ │ https://api │   │ ┌──────────────────┐ │ │
    │ │ .domain.com │   │ │ PHP-FPM          │ │ │
    │ └─────────────┘ │   │ │ :9000           │ │ │
    │                 │   │ │ (Backend)       │ │ │
    │ (Cloudflare     │   │ └──────────────────┘ │ │
    │  Workers for    │   │         ↓            │ │
    │  WAF, Analytics)│   │ ┌──────────────────┐ │ │
    │                 │   │ │ MySQL            │ │ │
    │                 │   │ │ :3306           │ │ │
    │                 │   │ │ (Database)      │ │ │
    │                 │   │ └──────────────────┘ │ │
    │                 │   │                      │ │
    └─────────────────┘   └──────────────────────┘

Browser Request Flow:
  user.domain.com
    ↓
  Cloudflare (CDN)
    ↓
  SPA (dist files)
    ↓ (API calls)
  api.domain.com
    ↓
  Nginx (backend server)
    ↓
  PHP-FPM (API)
    ↓
  MySQL (database)
```

**Pros**:
- Global CDN for frontend (faster load times)
- Frontend and backend independent
- Better scalability
- Free SSL via Cloudflare
- No need to manage frontend server
- Cloudflare security (DDoS protection, WAF)

**Cons**:
- More services to manage
- Requires two domains/DNS setup
- Environment variable management across services
- Slightly more complex deployment

---

## Scaling Considerations

### Horizontal Scaling (Multiple Backend Instances)

```
                    ┌─────────────────┐
                    │  Load Balancer  │
                    │ (Nginx/HAProxy) │
                    └────────┬────────┘
                             │
            ┌────────────────┼────────────────┐
            ↓                ↓                ↓
      ┌──────────┐     ┌──────────┐    ┌──────────┐
      │ PHP-FPM  │     │ PHP-FPM  │    │ PHP-FPM  │
      │ Instance │     │ Instance │    │ Instance │
      └────┬─────┘     └────┬─────┘    └────┬─────┘
           │                │               │
           └────────────────┼───────────────┘
                            ↓
                      ┌──────────────┐
                      │ MySQL Server │
                      │ (Shared DB)  │
                      └──────────────┘
```

**Requirements for Scaling**:
1. Stateless backend (already achieved with JWT)
2. Shared database (MySQL handles connections)
3. Load balancer configuration
4. Database connection pooling
5. Logging aggregation (ELK stack or equivalent)

### Vertical Scaling (Larger Single Server)

```
Increase resources:
  - RAM: More concurrent connections
  - CPU cores: Faster PHP execution
  - Storage: Database growth
  - Network: Higher throughput
```

### Database Scaling

```
Phase 1: Single MySQL Server
├─ Connection pooling
├─ Proper indexing
└─ Query optimization

Phase 2: MySQL Replication (Read Replicas)
├─ Master: Writes (auth endpoints)
└─ Replicas: Reads (user lookups)

Phase 3: Database Clustering
├─ MySQL Cluster
├─ Galera Cluster
└─ Multi-region replication
```

---

## Monitoring & Observability

### Key Metrics to Monitor

```
Application Metrics:
  - Login success rate (%)
  - Login response time (ms) - target: <500ms
  - Token refresh success rate (%)
  - Logout success rate (%)
  - JWT validation errors
  - Invalid token rejections

Infrastructure Metrics:
  - CPU usage (%)
  - Memory usage (%)
  - Disk I/O (ops/sec)
  - Network throughput (MB/s)
  - Docker container status

Database Metrics:
  - Query execution time (ms)
  - Slow query log
  - Connection pool utilization (%)
  - Lock wait times
  - Replication lag (if applicable)

Security Metrics:
  - CORS rejections
  - Failed authentication attempts
  - Invalid token patterns
  - Rate limit violations
  - SSL certificate expiry
```

### Logging Strategy

```
Frontend Logs:
  - Error events (console.error)
  - Authentication events
  - API request failures
  - Performance metrics
  → Sent to backend logging service

Backend Logs:
  - Login attempts (success/failure)
  - Token generation/refresh
  - Database queries (slow queries)
  - Error stack traces
  - Security events (CORS rejection, invalid tokens)
  → File-based or centralized logging

Log Levels:
  ERROR: Security issues, failures
  WARN: Slow operations, edge cases
  INFO: Normal operations (login, refresh)
  DEBUG: Detailed debugging (in development)
```

---

## Disaster Recovery

### Backup Strategy

```
Database Backups:
  - Frequency: Daily (or multiple times/day)
  - Retention: 7+ days
  - Location: Separate storage (S3, separate server)
  - Testing: Weekly restore verification
  - Automated: Via backup.sh script

Configuration Backups:
  - .env file (encrypted, not in git)
  - SSL certificates (from Let's Encrypt)
  - Nginx configs (version controlled)
  - Docker Compose files (version controlled)

Recovery Procedures:
  1. Database failure → Restore from latest backup
  2. Server failure → Rebuild container, restore database
  3. Certificate failure → Re-issue from Let's Encrypt
  4. Complete failure → Redeploy entire stack
```

### High Availability

```
Option 1: Database Replication
├─ Master-Slave MySQL
├─ Automatic failover
└─ Read scaling via slaves

Option 2: Multiple Backend Instances
├─ Behind load balancer
├─ Stateless design allows easy scaling
└─ Horizontal scaling

Option 3: Multi-Region
├─ Primary region (active)
├─ Secondary region (standby)
├─ Database replication across regions
└─ DNS failover
```

---

## Technology Decision Rationale

### Why Pure PHP (No Framework)?

**Chosen**: Pure PHP with manual routing

**Rationale**:
- Simplicity: 1000s of lines vs 100k+ with framework
- Performance: Minimal overhead, direct control
- Learning: Educational value for understanding HTTP/REST
- Dependencies: Only 2 external packages (JWT, dotenv)

**Trade-offs**:
- Scaling routing manually (acceptable for current scope)
- No built-in features (acceptable, only need auth)
- More boilerplate (acceptable for education/clarity)

### Why Vue 3 + Pinia (No Next.js/Nuxt)?

**Chosen**: Vue 3 with Vite + Pinia

**Rationale**:
- Vue simplicity: Easier to learn than React
- Pinia: Simpler than Redux/Context API
- Vite: Fast development experience
- Independence: Frontend doesn't rely on backend MVC

**Trade-offs**:
- No built-in SSR (not needed for this auth system)
- No file-based routing (manual routing is fine)
- More client-side rendering (acceptable)

### Why JWT (No Session-Based Auth)?

**Chosen**: JWT tokens + refresh tokens

**Rationale**:
- Stateless: No session storage needed
- Scalable: Works with multiple backend instances
- Flexible: Can be used across multiple domains
- Modern: Industry standard for APIs

**Trade-offs**:
- Token size in storage (minimal impact)
- Cannot instantly revoke token (7-day expiry acceptable)
- More complex refresh logic (well worth it)

### Why MySQL (No NoSQL)?

**Chosen**: MySQL 8.0

**Rationale**:
- Relational: Users and tokens have clear relationship
- ACID compliance: Transaction safety for token rotation
- Mature: Proven, well-understood
- Simpler: No need for document flexibility

**Trade-offs**:
- Not optimized for high-scale unstructured data (not needed)
- RBAC complexity (not needed for current scope)

