# Project Overview & Product Development Requirements

## Project Summary

**Project Name**: JWT Authentication System with Vue 3 + PHP + MySQL
**Version**: 1.0.0
**Status**: Production-Ready
**Last Updated**: 2025-12-15

### Project Purpose

Provide a modern, secure, and production-ready authentication system that combines a Vue 3 single-page application frontend with a pure PHP REST API backend, using JWT tokens and MySQL database for persistent storage. The system prioritizes developer simplicity and security best practices.

### Key Objectives

1. Deliver a complete authentication solution without heavy frameworks
2. Implement industry-standard security practices (token rotation, timing-attack prevention)
3. Support flexible deployment (single-server or distributed frontend/backend)
4. Maintain code clarity and ease of understanding for maintainability
5. Provide a foundation for building feature-rich applications

---

## Tech Stack

### Frontend
- **Vue 3.4.0** - Modern progressive JavaScript framework
- **Vite 5.0.0** - Next-generation frontend tooling
- **Pinia 2.1.7** - State management store
- **Vue Router 4.2.5** - Client-side routing
- **Axios 1.6.0** - HTTP client with interceptors

### Backend
- **PHP 8.2+** - Server-side language (pure, no framework)
- **firebase/php-jwt 6.10** - JWT encoding/decoding
- **vlucas/phpdotenv 5.6** - Environment variable management
- **PDO** - Database abstraction layer

### Infrastructure
- **MySQL 8.0** - Relational database
- **Nginx** - Web server & reverse proxy
- **Docker & Docker Compose** - Containerization
- **Let's Encrypt/Certbot** - SSL/TLS certificates

---

## Feature Overview

### Authentication Features

#### JWT Token System
- **Access Tokens**: Short-lived (default 15 minutes), stored in memory
- **Refresh Tokens**: Long-lived (default 7 days), stored as secure httpOnly cookies
- **Token Rotation**: Refresh tokens are replaced on each use for enhanced security
- **Stateless Design**: No server-side session storage required

#### Security Features
- **Timing Attack Prevention**: Constant-time password verification using random delays
- **Password Hashing**: bcrypt with cost factor 12
- **Secure Cookies**: httpOnly, Secure, SameSite=Strict flags
- **JWT Secret Validation**: Minimum 32-character requirement
- **CORS Protection**: Whitelist-based cross-origin request handling
- **Security Headers**: X-Frame-Options, X-Content-Type-Options, Strict-Transport-Security

#### Session Management
- **Silent Token Refresh**: Automatic token refresh on app load if valid refresh token exists
- **Automatic Retry**: Failed requests retry once after token refresh
- **Graceful Logout**: Clears all server-side refresh tokens and browser cookies

### API Endpoints

| Method | Endpoint | Purpose | Auth | Response |
|--------|----------|---------|------|----------|
| POST | `/api/auth/login` | User login | None | access_token, user |
| POST | `/api/auth/refresh` | Refresh access token | Cookie (refresh_token) | access_token, user |
| POST | `/api/auth/logout` | User logout | Bearer token | message |
| GET | `/api/user/me` | Get current user | Bearer token | user data |
| GET | `/api/health` | Health check | None | status |

### Deployment Options

#### Option 1: Full Stack (Single Server)
- All services on one server (database, backend, frontend, nginx)
- Recommended for: Small deployments, testing, development
- Infrastructure: Single VPS (e.g., DigitalOcean Droplet)
- Cost: Lower infrastructure cost

#### Option 2: Distributed (Frontend on Cloudflare Pages)
- Backend: Docker containers on traditional hosting
- Frontend: Deployed to Cloudflare Pages edge network
- Recommended for: Global audience, high availability requirements
- Cost: Potentially higher but better performance

---

## User Stories & Requirements

### Story 1: User Login
**As a** user
**I want to** log in with email and password
**So that** I can access protected features

**Acceptance Criteria:**
- Valid email/password combination returns access token and user info
- Invalid credentials return 401 error
- Password field is not logged or exposed in errors
- Login request completes within 2 seconds
- Error messages don't reveal whether email exists

**Security Requirements:**
- Passwords hashed with bcrypt (cost 12)
- Timing-attack resistant verification
- Invalid credentials delayed by 100-300ms randomly

### Story 2: Session Persistence
**As a** user
**I want to** remain logged in across page refreshes
**So that** I don't need to log in repeatedly

**Acceptance Criteria:**
- Session persists after page refresh
- Silent token refresh happens automatically
- No user-visible loading states during silent refresh
- Failed refresh redirects to login page
- Only valid refresh tokens are accepted

**Technical Requirements:**
- Refresh token stored in httpOnly cookie
- Cannot be accessed by JavaScript (prevents XSS theft)
- SameSite=Strict prevents CSRF attacks
- Secure flag ensures HTTPS-only transmission

### Story 3: Token Refresh
**As a** system
**I want to** rotate refresh tokens on each use
**So that** compromised tokens have limited usefulness

**Acceptance Criteria:**
- Old refresh token becomes invalid after use
- New refresh token issued and returned in cookie
- Concurrent refresh attempts handled gracefully
- Expired tokens rejected immediately

### Story 4: Logout
**As a** user
**I want to** log out of the application
**So that** others cannot access my account on shared devices

**Acceptance Criteria:**
- All refresh tokens deleted from database
- Refresh token cookie cleared
- Access token cleared from application state
- Cannot use old refresh token after logout
- Redirect to login page after logout

---

## Non-Functional Requirements

### Security Requirements

| Requirement | Specification | Rationale |
|------------|---------------|-----------|
| Password Strength | No client-side validation, server enforces minimum 8 chars | Prevent weak passwords |
| Token Expiry | Access: 900s, Refresh: 604800s | Balance security and UX |
| JWT Secret Size | Minimum 32 characters | Prevent brute-force attacks |
| HTTPS | Required in production | Encrypt token transmission |
| Cookie Flags | httpOnly, Secure, SameSite=Strict | Prevent XSS/CSRF/theft |
| Password Hashing | bcrypt cost 12 | Slow hashing resists brute-force |
| Rate Limiting | Implement per IP/user | Prevent brute-force attacks |
| CORS | Whitelist-based origin validation | Prevent unauthorized cross-origin requests |

### Performance Requirements

| Requirement | Target | Notes |
|------------|--------|-------|
| Login Response Time | < 500ms | For valid credentials |
| Token Refresh | < 200ms | Should be transparent |
| Health Check | < 50ms | Lightweight database ping |
| Concurrent Users | 100+ | Horizontal scaling via containers |
| Database Query | < 50ms | With proper indexing |

### Availability Requirements

| Requirement | Target |
|------------|--------|
| Uptime | 99.5% (30 min/month downtime) |
| Database Recovery | < 5 minutes |
| Certificate Renewal | Automated (Let's Encrypt) |
| Service Restart | < 30 seconds |

### Scalability Requirements

- **Horizontal Scaling**: Stateless design allows multiple backend instances
- **Database**: MySQL with connection pooling
- **Frontend**: Static assets serve from Cloudflare CDN or Nginx caching
- **Load Balancing**: Ready for deployment behind load balancer

### Compatibility Requirements

| Component | Requirement |
|-----------|-------------|
| Browsers | Modern ES2020+ support (Chrome, Firefox, Safari, Edge) |
| PHP | 8.2 or higher |
| MySQL | 8.0 or higher |
| Node.js | 18+ (for frontend development) |
| Docker | 20.10+ or higher |

---

## Data Models

### User Model
```
users table:
- id (INT) - Primary key, auto-increment
- email (VARCHAR 255) - Unique, indexed
- password (VARCHAR 255) - bcrypt hash
- created_at (TIMESTAMP) - Auto-set on creation
- updated_at (TIMESTAMP) - Auto-updated on changes
```

### Refresh Token Model
```
refresh_tokens table:
- id (INT) - Primary key, auto-increment
- user_id (INT) - Foreign key to users
- token (VARCHAR 64) - SHA256 hash of actual token
- expires_at (DATETIME) - Token expiration time
- created_at (TIMESTAMP) - Creation timestamp
```

### JWT Payload
```json
{
  "iat": 1234567890,           // Issued at
  "exp": 1234568790,           // Expiration (15 min from iat)
  "userId": 1,                 // User ID from database
  "email": "user@example.com"  // User email
}
```

---

## Configuration Management

### Environment Variables

**Backend (.env)**:
```
DB_HOST=mysql
DB_PORT=3306
DB_NAME=auth_db
DB_USER=auth_user
DB_PASSWORD=apppassword
JWT_SECRET=<min 32 chars, generate: openssl rand -hex 32>
JWT_EXPIRY=900
REFRESH_TOKEN_EXPIRY=604800
ALLOWED_ORIGINS=http://localhost:5173,http://localhost
APP_ENV=development|production
```

**Frontend (.env)**:
```
VITE_API_URL=/api          # Development (same-origin proxy)
VITE_API_URL=https://api.yourdomain.com  # Production
```

---

## Success Metrics

### Functional Metrics
- All 5 API endpoints operational and tested
- 100% successful login/logout flow completion
- Token refresh works without user interaction
- Expired tokens properly rejected

### Security Metrics
- Zero successful brute-force attacks
- Zero JWT validation errors in production
- All requests use HTTPS in production
- No sensitive data in logs

### Performance Metrics
- Login response: < 500ms (95th percentile)
- Token refresh: < 200ms (95th percentile)
- Dashboard load: < 1 second (95th percentile)
- Database queries: < 50ms (95th percentile)

### Reliability Metrics
- 99.5% uptime across all services
- Zero unplanned downtime (except scheduled maintenance)
- All external service dependencies monitored
- Automated backups running successfully

---

## Risks & Mitigation

| Risk | Probability | Impact | Mitigation |
|------|-------------|--------|-----------|
| Database compromise | Low | High | Encrypted passwords, separate credentials |
| JWT secret exposure | Low | Critical | Min 32 chars, environment variables, rotate in incidents |
| Token replay attacks | Medium | Medium | Token rotation, short expiry, secure cookies |
| XSS vulnerabilities | Medium | High | httpOnly cookies, Vue auto-escaping, CSP headers |
| CORS misconfiguration | Medium | Medium | Whitelist origins, reject mismatches |
| Rate limiting bypass | Low | Medium | Implement IP-based and user-based limits |

---

## Development Workflow

### Local Development
1. Copy `.env.example` to `.env`
2. Generate JWT secret: `openssl rand -hex 32`
3. Start dev database: `docker-compose -f docker-compose.dev.yml up -d`
4. Install dependencies: `cd backend && composer install`, `cd frontend && npm install`
5. Run servers: Backend (`php -S localhost:8080 -t public`), Frontend (`npm run dev`)

### Testing Checklist
- [ ] Login with valid credentials
- [ ] Login with invalid credentials (should fail)
- [ ] Refresh token silently on page reload
- [ ] Logout and verify token is cleared
- [ ] Access protected routes without authentication (should redirect)
- [ ] Make request with expired token (should refresh automatically)
- [ ] Verify security headers in responses
- [ ] Test CORS with mismatched origin

### Deployment Checklist
- [ ] Update `.env` with production values
- [ ] Generate new JWT_SECRET for production
- [ ] Update CORS_ORIGIN to production domain
- [ ] Delete default test user from database
- [ ] Run database migrations/backups
- [ ] Enable SSL/TLS with Let's Encrypt
- [ ] Set APP_ENV=production
- [ ] Verify all environment variables loaded
- [ ] Test login/logout flow in production
- [ ] Monitor error logs and metrics

