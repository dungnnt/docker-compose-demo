# Auth App - Vue 3 + PHP JWT Authentication

A production-ready authentication system with Vue 3 frontend and PHP backend using JWT tokens.

## Features

- **JWT Authentication** with access tokens (15 min) and refresh tokens (7 days)
- **Token Rotation** - Refresh tokens are rotated on each use for enhanced security
- **Secure Cookie Storage** - Refresh tokens stored as httpOnly, Secure, SameSite=Strict cookies
- **Vue 3** with Composition API, Pinia state management, Vue Router
- **Pure PHP Backend** - No framework, lightweight and fast
- **Docker Ready** - Production-ready Docker Compose configurations
- **Two Deployment Options**:
  - Full stack on single server (DigitalOcean)
  - Backend-only with frontend on Cloudflare Pages

## Tech Stack

| Component | Technology |
|-----------|------------|
| Frontend | Vue 3, Vite, Pinia, Vue Router, Axios |
| Backend | PHP 8.2, firebase/php-jwt |
| Database | MySQL 8.0 |
| Web Server | Nginx |
| Container | Docker, Docker Compose |

## Project Structure

```
auth-vue-php-mysql/
├── backend/
│   ├── public/index.php          # Entry point & routing
│   ├── src/
│   │   ├── Config/Database.php   # PDO connection
│   │   ├── Controllers/          # Auth, User controllers
│   │   ├── Middleware/           # CORS, Auth middleware
│   │   ├── Models/               # User, RefreshToken models
│   │   └── Services/JwtService.php
│   ├── Dockerfile
│   └── composer.json
├── frontend/
│   ├── src/
│   │   ├── composables/          # useAuth composable
│   │   ├── router/               # Vue Router with guards
│   │   ├── services/             # API & auth services
│   │   ├── stores/               # Pinia auth store
│   │   └── views/                # Login, Dashboard views
│   ├── Dockerfile
│   └── package.json
├── docker/
│   ├── mysql/init.sql            # DB schema
│   └── nginx/                    # Nginx configs
├── deploy/                       # Deployment scripts
├── docker-compose.yml            # Full stack
├── docker-compose.backend.yml    # Backend only (Cloudflare Pages)
└── docker-compose.dev.yml        # Development
```

## Quick Start

### Prerequisites

- Docker & Docker Compose
- Node.js 18+ (for local frontend development)
- PHP 8.2+ with Composer (for local backend development)

### Development Setup

1. **Clone and configure environment**:
   ```bash
   cp .env.example .env
   ```

2. **Generate a secure JWT secret** (minimum 32 characters):
   ```bash
   openssl rand -hex 32
   ```
   Add this to your `.env` file as `JWT_SECRET`.

3. **Start the development database**:
   ```bash
   docker-compose -f docker-compose.dev.yml up -d
   ```

4. **Install backend dependencies**:
   ```bash
   cd backend && composer install
   ```

5. **Install frontend dependencies**:
   ```bash
   cd frontend && npm install
   ```

6. **Run frontend dev server**:
   ```bash
   cd frontend && npm run dev
   ```

7. **Run backend** (requires PHP built-in server or local nginx):
   ```bash
   cd backend && php -S localhost:8080 -t public
   ```

### Production Deployment

#### Option 1: Full Stack (Single Server)

```bash
# Build and start all services
docker-compose build
docker-compose up -d
```

#### Option 2: Backend Only (Frontend on Cloudflare Pages)

```bash
# Build and start backend services only
docker-compose -f docker-compose.backend.yml build
docker-compose -f docker-compose.backend.yml up -d
```

For Cloudflare Pages frontend:
1. Connect your repo to Cloudflare Pages
2. Set build command: `npm run build`
3. Set output directory: `dist`
4. Set `VITE_API_URL` environment variable to your backend URL

## API Endpoints

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST | `/api/login` | User login | No |
| POST | `/api/refresh` | Refresh access token | Cookie |
| POST | `/api/logout` | User logout | Yes |
| GET | `/api/me` | Get current user | Yes |

### Login Request

```bash
curl -X POST http://localhost/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"user@example.com","password":"password123"}'
```

### Response

```json
{
  "access_token": "eyJ...",
  "user": {
    "id": 1,
    "email": "user@example.com"
  }
}
```

## Environment Variables

| Variable | Description | Default |
|----------|-------------|---------|
| `DB_HOST` | MySQL host | `mysql` |
| `DB_NAME` | Database name | `auth_db` |
| `DB_USER` | Database user | `auth_user` |
| `DB_PASSWORD` | Database password | - |
| `JWT_SECRET` | JWT signing secret (min 32 chars) | - |
| `JWT_EXPIRY` | Access token expiry (seconds) | `900` |
| `REFRESH_TOKEN_EXPIRY` | Refresh token expiry (seconds) | `604800` |
| `CORS_ORIGIN` | Allowed CORS origin | `http://localhost:5173` |
| `APP_ENV` | Environment (development/production) | `development` |
| `VITE_API_URL` | Backend API URL (frontend) | `/api` |

## Security Features

- **Timing Attack Prevention**: Constant-time password verification
- **Token Rotation**: Refresh tokens rotated on each use
- **Secure Cookies**: httpOnly, Secure, SameSite=Strict
- **JWT Secret Validation**: Minimum 32 character requirement
- **Password Hashing**: bcrypt with cost factor 12
- **Security Headers**: X-Frame-Options, X-Content-Type-Options, etc.
- **Request Limits**: Body size and timeout limits

## SSL Setup (Production)

1. **Update domain in configs**:
   ```bash
   # Edit docker/nginx/nginx-ssl.conf
   # Replace yourdomain.com with your actual domain
   ```

2. **Initialize SSL certificate**:
   ```bash
   ./deploy/ssl-init.sh
   ```

3. **Auto-renewal** is handled by certbot container.

## Default Test User

The database is initialized with a test user:
- Email: `user@example.com`
- Password: `password123`

**Important**: Delete this user in production!

## Docker Commands

```bash
# Development
docker-compose -f docker-compose.dev.yml up -d    # Start dev database
docker-compose -f docker-compose.dev.yml down     # Stop dev database

# Production
docker-compose build                               # Build images
docker-compose up -d                               # Start services
docker-compose down                                # Stop services
docker-compose logs -f                             # View logs

# Utilities
docker exec -it auth-php sh                        # PHP container shell
docker exec -it auth-mysql mysql -u root -p        # MySQL client
```

## Cloudflare Pages Deployment

1. Fork/push this repo to GitHub
2. In Cloudflare Dashboard > Pages > Create Project
3. Connect to your repository
4. Configure build:
   - **Root directory**: `frontend`
   - **Build command**: `npm run build`
   - **Output directory**: `dist`
5. Add environment variable:
   - `VITE_API_URL`: Your backend API URL (e.g., `https://api.yourdomain.com`)

## License

MIT
