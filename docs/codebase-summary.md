# Codebase Summary

## Directory Structure

```
auth-vue-php-mysql/
├── backend/                          # PHP REST API
│   ├── public/
│   │   └── index.php                # Front controller & main routing
│   ├── src/
│   │   ├── Config/
│   │   │   └── Database.php         # PDO singleton for DB connections
│   │   ├── Controllers/
│   │   │   ├── AuthController.php   # login, refresh, logout endpoints
│   │   │   └── UserController.php   # user profile endpoint (/me)
│   │   ├── Middleware/
│   │   │   ├── AuthMiddleware.php   # JWT Bearer token validation
│   │   │   └── CorsMiddleware.php   # CORS headers & origin validation
│   │   ├── Models/
│   │   │   ├── User.php             # User queries (findByEmail, findById)
│   │   │   └── RefreshToken.php     # Refresh token queries (CRUD)
│   │   └── Services/
│   │       └── JwtService.php       # JWT encode/decode, token generation
│   ├── vendor/                      # Composer dependencies (gitignored)
│   ├── Dockerfile                   # PHP 8.2-FPM Alpine image
│   └── composer.json               # PHP dependencies
│
├── frontend/                         # Vue 3 SPA
│   ├── src/
│   │   ├── composables/
│   │   │   └── useAuth.js           # Auth composable for components
│   │   ├── router/
│   │   │   └── index.js             # Vue Router config with route guards
│   │   ├── services/
│   │   │   ├── api.js               # Axios instance with interceptors
│   │   │   └── authService.js       # Auth API wrapper functions
│   │   ├── stores/
│   │   │   └── auth.js              # Pinia auth store (user, token state)
│   │   ├── views/
│   │   │   ├── LoginView.vue        # Login form component
│   │   │   └── DashboardView.vue    # Protected dashboard view
│   │   ├── App.vue                  # Root component
│   │   └── main.js                  # App initialization
│   ├── index.html                   # HTML entry point
│   ├── Dockerfile                   # Multi-stage Node/Nginx build
│   ├── package.json                 # Node dependencies
│   ├── vite.config.js               # Vite config with API proxy
│   └── wrangler.toml                # Cloudflare Pages config
│
├── docker/                           # Docker configuration
│   ├── mysql/
│   │   └── init.sql                 # Database schema & seed data
│   └── nginx/
│       ├── nginx.conf               # Full stack (SPA + API proxy)
│       ├── nginx-api.conf           # API-only config
│       └── nginx-ssl.conf           # SSL/TLS template
│
├── deploy/                           # Deployment scripts
│   ├── deploy.sh                    # Manual deployment script
│   ├── do-setup.sh                  # DigitalOcean initial setup
│   ├── ssl-init.sh                  # Let's Encrypt certificate setup
│   └── backup.sh                    # MySQL backup with retention
│
├── .github/
│   └── workflows/
│       └── deploy.yml               # GitHub Actions CI/CD pipeline
│
├── docker-compose.yml               # Full stack (all services)
├── docker-compose.backend.yml       # Backend only (frontend on Cloudflare)
├── docker-compose.dev.yml           # Development (MySQL only)
├── .env.example                     # Environment template
└── README.md                         # Project overview
```

---

## Key Files & Purposes

### Backend Core

#### `backend/public/index.php`
- **Purpose**: Front controller & request router
- **Responsibilities**:
  - Load autoloader and environment variables
  - Parse HTTP method and URI
  - Route to appropriate controller
  - Apply middleware (CORS, Auth)
  - Handle errors and 404s
- **Pattern**: Manual routing switch statement (no framework)

#### `backend/src/Config/Database.php`
- **Purpose**: Database connection management
- **Pattern**: Singleton pattern ensures single PDO instance
- **Features**:
  - Lazy connection (connects on first query)
  - Error handling for connection failures
  - Configured from environment variables

#### `backend/src/Services/JwtService.php`
- **Purpose**: JWT token encoding and generation
- **Key Methods**:
  - `encode()` - Create access token from user data
  - `decode()` - Parse and validate JWT
  - `generateRefreshToken()` - Create random refresh token
  - `hashRefreshToken()` - SHA256 hash for storage
- **Security**: Validates JWT_SECRET minimum length (32 chars)

#### `backend/src/Controllers/AuthController.php`
- **Purpose**: Authentication endpoints (login, refresh, logout)
- **login()**:
  - Validates email/password format
  - Finds user by email
  - Verifies password with timing-attack prevention
  - Issues access + refresh tokens
  - Sets httpOnly cookie with refresh token
- **refresh()**:
  - Validates refresh token from cookie
  - Implements token rotation (deletes old, creates new)
  - Issues new access token
- **logout()**:
  - Deletes all user refresh tokens
  - Clears refresh token cookie

#### `backend/src/Models/User.php`
- **Purpose**: User database operations
- **Methods**:
  - `findByEmail()` - Retrieve user by email
  - `findById()` - Retrieve user by ID
- **Notes**: No create/update methods (seeded in init.sql)

#### `backend/src/Models/RefreshToken.php`
- **Purpose**: Refresh token persistence and rotation
- **Methods**:
  - `create()` - Insert new refresh token
  - `findValidToken()` - Find non-expired token
  - `deleteByToken()` - Token rotation (delete single)
  - `deleteByUserId()` - Logout (delete all user tokens)

#### `backend/src/Middleware/AuthMiddleware.php`
- **Purpose**: JWT Bearer token validation
- **Process**:
  - Extract token from Authorization header
  - Validate token format and signature
  - Store decoded payload in `$_REQUEST['auth']`
  - Return 401 if invalid

#### `backend/src/Middleware/CorsMiddleware.php`
- **Purpose**: Cross-Origin Resource Sharing configuration
- **Features**:
  - Whitelist-based origin validation
  - Handles preflight OPTIONS requests
  - Allows credentials in cross-origin requests

### Frontend Core

#### `frontend/src/main.js`
- **Purpose**: Application initialization
- **Responsibilities**:
  - Create Vue app instance
  - Install Pinia store
  - Install Vue Router
  - Mount to DOM

#### `frontend/src/stores/auth.js`
- **Purpose**: Pinia store for authentication state
- **State**:
  - `user` - Current user object
  - `accessToken` - JWT access token
  - `loading` - Request loading state
  - `error` - Error message
  - `_initialized` - Silent refresh flag
- **Actions**:
  - `login()` - Call login endpoint
  - `logout()` - Clear local state and call logout
  - `refreshToken()` - Refresh access token
  - `setToken()` / `setUser()` - Manual state setters

#### `frontend/src/router/index.js`
- **Purpose**: Client-side routing and navigation guards
- **Routes**:
  - `/` - Redirect to login
  - `/login` - LoginView (guest only)
  - `/dashboard` - DashboardView (requires auth)
- **Guards**:
  - Silent refresh on first load if refresh token exists
  - Redirect unauthenticated users to login
  - Redirect authenticated users away from login
  - Lazy-load route components with dynamic imports

#### `frontend/src/services/api.js`
- **Purpose**: Axios HTTP client with authentication interceptors
- **Request Interceptor**:
  - Attaches `Authorization: Bearer {token}` header
- **Response Interceptor**:
  - Catches 401 responses
  - Automatically refreshes token (once per request)
  - Retries original request with new token
  - Avoids retry loop on refresh endpoint itself

#### `frontend/src/services/authService.js`
- **Purpose**: API wrapper for auth endpoints
- **Methods**:
  - `login()` - POST /api/auth/login
  - `refresh()` - POST /api/auth/refresh
  - `logout()` - POST /api/auth/logout
  - `getUser()` - GET /api/user/me

#### `frontend/src/composables/useAuth.js`
- **Purpose**: Reusable auth logic for components
- **Returns**: Store reference and helper functions
- **Usage**: `const { user, isAuthenticated } = useAuth()`

#### `frontend/src/views/LoginView.vue`
- **Purpose**: User login form
- **Features**:
  - Email/password input fields
  - Form validation (required fields)
  - Loading state during request
  - Error message display
  - Redirect to dashboard on success

#### `frontend/src/views/DashboardView.vue`
- **Purpose**: Protected user dashboard
- **Features**:
  - Display current user info
  - Logout button
  - Only accessible to authenticated users

---

## Data Flow Diagrams

### Login Flow
```
User Browser          Frontend          Backend API        Database
   |                     |                   |                 |
   |--[Submit Login]---> |                   |                 |
   |                     |--[POST /login]--> |                 |
   |                     |                   |--[Query User]-> |
   |                     |                   |<-[User Data]--- |
   |                     |                   |                 |
   |                     |<-[Token + User]-- |                 |
   |                     |   [Set Cookie]    |                 |
   |<-[Redirect]--------- |                   |                 |
   |  [Store Token]      |                   |                 |
```

### Token Refresh Flow
```
User Browser          Frontend          Backend API        Database
   |                     |                   |                 |
   |--[Request]-------> |                   |                 |
   |                     |--[Bearer Token]-> |                 |
   |                     |<-[401 Expired]-   |                 |
   |                     |--[Cookie]-------> |                 |
   |                     |--[POST /refresh]> |                 |
   |                     |                   |--[Query Token]> |
   |                     |                   |<-[Token OK]----- |
   |                     |                   |--[Delete Old]->  |
   |                     |                   |--[Create New]->  |
   |                     |<-[New Token]------ |                 |
   |                     |   [Set Cookie]    |                 |
   |                     |--[Retry Request]> |                 |
   |<-[200 Success]----- |                   |                 |
```

### Logout Flow
```
User Browser          Frontend          Backend API        Database
   |                     |                   |                 |
   |--[Logout Click]---> |                   |                 |
   |                     |--[POST /logout]-> |                 |
   |                     |  [Bearer Token]   |--[Delete]------> |
   |                     |                   |                 |
   |                     |<-[200 OK]---------|                 |
   |<-[Redirect Login]--- |                 |                 |
   |  [Clear State]      |                   |                 |
   |  [Clear Cookie]     |                   |                 |
```

---

## Data Model

### Database Schema

#### users
```sql
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,          -- bcrypt hash
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email)
);
```

#### refresh_tokens
```sql
CREATE TABLE refresh_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) NOT NULL,              -- SHA256 hash of actual token
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),                 -- Fast lookup
    INDEX idx_user_id (user_id),             -- Fast cleanup on logout
    INDEX idx_expires (expires_at),          -- Fast expiry detection
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
```

### State Models

#### AuthStore (Pinia)
```javascript
{
  user: {
    id: number,
    email: string
  } | null,
  accessToken: string | null,
  loading: boolean,
  error: string | null,
  _initialized: boolean
}
```

#### JWT Payload
```javascript
{
  iat: number,              // Issued at timestamp
  exp: number,              // Expiration timestamp
  userId: number,           // User ID
  email: string             // User email
}
```

---

## Dependencies

### Backend Dependencies (Composer)

| Package | Version | Purpose |
|---------|---------|---------|
| firebase/php-jwt | ^6.10 | JWT encoding/decoding |
| vlucas/phpdotenv | ^5.6 | Load environment variables |
| php | >=8.2 | Language requirement |

### Frontend Dependencies (npm)

| Package | Version | Purpose |
|---------|---------|---------|
| vue | ^3.4.0 | UI framework |
| pinia | ^2.1.7 | State management |
| vue-router | ^4.2.5 | Client-side routing |
| axios | ^1.6.0 | HTTP client |

### Frontend Dev Dependencies

| Package | Version | Purpose |
|---------|---------|---------|
| vite | ^5.0.0 | Build tool & dev server |
| @vitejs/plugin-vue | ^5.0.0 | Vite Vue 3 support |

### Docker Images

| Service | Image | Purpose |
|---------|-------|---------|
| Database | mysql:8.0 | MySQL database |
| Backend | PHP 8.2-FPM Alpine | PHP runtime |
| Frontend | Node:18 + Nginx Alpine | Build & serve |
| Web | nginx:alpine | Reverse proxy |
| SSL | certbot/certbot | Certificate management |

---

## Code Organization Patterns

### Backend Architecture

**Layered Pattern**:
- **Controllers**: Handle HTTP requests/responses
- **Services**: Business logic (JWT, token generation)
- **Models**: Database queries and records
- **Middleware**: Cross-cutting concerns (CORS, Auth)
- **Config**: Infrastructure (Database, Environment)

**Routing**: Manual switch statement (no framework)
**Dependency Injection**: Constructor injection for PDO
**Error Handling**: Try-catch with HTTP status codes

### Frontend Architecture

**Composition Pattern**:
- **Stores**: Centralized state (Pinia)
- **Composables**: Reusable component logic
- **Services**: API communication layer
- **Views**: Page components
- **Router**: Navigation and guards

**State Management**: Pinia with composition API
**HTTP Client**: Axios with interceptors
**Component Format**: Single-file components (.vue)

---

## API Routes

| Method | Path | Controller | Middleware | Purpose |
|--------|------|-----------|------------|---------|
| POST | /api/auth/login | AuthController::login | CORS | Authenticate user |
| POST | /api/auth/refresh | AuthController::refresh | CORS | Refresh token |
| POST | /api/auth/logout | AuthController::logout | CORS, Auth | Logout |
| GET | /api/user/me | UserController::me | CORS, Auth | Get current user |
| GET | /api/health | - | CORS | Health check |

---

## Configuration Files

### Environment Variables (.env)

**Database**:
- DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD

**JWT**:
- JWT_SECRET (min 32 chars)
- JWT_EXPIRY (default 900 seconds)
- REFRESH_TOKEN_EXPIRY (default 604800 seconds)

**API**:
- CORS_ORIGIN, ALLOWED_ORIGINS
- APP_ENV (development/production)

**Frontend**:
- VITE_API_URL (proxy path or API domain)

### Docker Compose Files

- **docker-compose.yml**: Production setup (MySQL, PHP, Frontend, Nginx, Certbot)
- **docker-compose.backend.yml**: API-only deployment
- **docker-compose.dev.yml**: Development database only

### Nginx Configs

- **nginx.conf**: Full stack with SPA routing and API proxy
- **nginx-api.conf**: API reverse proxy only
- **nginx-ssl.conf**: SSL/TLS certificate template

---

## External Services & APIs

### Third-Party Services

None currently. The application is self-contained with only local services.

### Certificate Authority

- **Let's Encrypt**: Automated HTTPS certificates (optional, production only)

---

## Performance Considerations

### Frontend Optimizations
- Route-based code splitting with dynamic imports
- Lazy loading of components
- Axios request/response interceptors avoid re-renders
- Token refresh happens silently without UI blocking

### Backend Optimizations
- PDO connection pooling via Docker environment
- Database indexes on frequently queried columns (email, token, user_id, expires_at)
- JWT validation cached in memory during request
- Token rotation avoids stale tokens in database

### Database Optimizations
- Indexed columns for fast lookups
- FOREIGN KEY CASCADE for cleanup
- Partitioning by expires_at for token expiry queries
- Connection pooling via php-fpm

