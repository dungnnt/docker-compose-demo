# Phase 1: Project Setup

**Priority:** P0 | **Status:** Pending | **Est. Hours:** 2-3h

## Context Links

- [Main Plan](./plan.md)
- [Docker Research](../reports/research-docker-production.md)

---

## Overview

Initialize project structure, install dependencies, configure development environment. Establishes foundation for backend API and frontend SPA.

---

## Key Insights

- Keep backend and frontend in separate directories for independent Docker builds
- Use Composer for PHP dependencies, npm for Vue
- Environment variables for configuration (never commit secrets)
- Docker Compose for local development mirrors production setup

---

## Requirements

### Functional
- Project directory structure supports two deployment modes
- Backend can run independently of frontend
- Frontend can run independently with API URL configuration

### Non-Functional
- Development hot-reload for both frontend and backend
- Consistent coding standards (ESLint, PHP-CS-Fixer)

---

## Architecture

```
auth-vue-php-mysql/
├── backend/
│   ├── public/
│   │   └── index.php          # Entry point
│   ├── src/
│   │   ├── Config/
│   │   │   └── Database.php
│   │   ├── Controllers/
│   │   │   └── AuthController.php
│   │   ├── Middleware/
│   │   │   └── AuthMiddleware.php
│   │   ├── Models/
│   │   │   └── User.php
│   │   └── Services/
│   │       └── JwtService.php
│   ├── composer.json
│   ├── .env.example
│   └── Dockerfile
├── frontend/
│   ├── src/
│   │   ├── components/
│   │   ├── composables/
│   │   │   └── useAuth.js
│   │   ├── router/
│   │   │   └── index.js
│   │   ├── services/
│   │   │   └── api.js
│   │   ├── stores/
│   │   │   └── auth.js
│   │   ├── views/
│   │   │   ├── LoginView.vue
│   │   │   └── DashboardView.vue
│   │   ├── App.vue
│   │   └── main.js
│   ├── package.json
│   ├── vite.config.js
│   ├── .env.example
│   └── Dockerfile
├── docker/
│   ├── nginx/
│   │   ├── nginx.conf
│   │   └── nginx-ssl.conf
│   └── mysql/
│       └── init.sql
├── docker-compose.yml          # Full stack
├── docker-compose.backend.yml  # Backend only
├── .gitignore
└── README.md
```

---

## Related Code Files

| File | Purpose |
|------|---------|
| `backend/composer.json` | PHP dependencies (firebase/php-jwt) |
| `backend/.env.example` | Backend environment template |
| `frontend/package.json` | Vue dependencies |
| `frontend/.env.example` | Frontend environment template |
| `docker/mysql/init.sql` | Database schema |

---

## Implementation Steps

### Step 1: Create Directory Structure

```bash
mkdir -p backend/public backend/src/{Config,Controllers,Middleware,Models,Services}
mkdir -p frontend/src/{components,composables,router,services,stores,views}
mkdir -p docker/{nginx,mysql}
```

### Step 2: Initialize Backend (PHP)

**backend/composer.json:**
```json
{
  "name": "auth-app/backend",
  "require": {
    "php": ">=8.2",
    "firebase/php-jwt": "^6.10",
    "vlucas/phpdotenv": "^5.6"
  },
  "autoload": {
    "psr-4": {
      "App\\": "src/"
    }
  }
}
```

**backend/.env.example:**
```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=auth_app
DB_USER=app_user
DB_PASSWORD=change_me

JWT_SECRET=your-256-bit-secret-key-here
JWT_EXPIRY=900
REFRESH_TOKEN_EXPIRY=604800

ALLOWED_ORIGINS=http://localhost:5173,http://localhost:3000
```

### Step 3: Initialize Frontend (Vue 3)

```bash
cd frontend
npm create vite@latest . -- --template vue
npm install pinia vue-router axios
npm install -D eslint @vitejs/plugin-vue
```

**frontend/.env.example:**
```env
VITE_API_URL=http://localhost:8080/api
```

### Step 4: Database Schema

**docker/mysql/init.sql:**
```sql
CREATE DATABASE IF NOT EXISTS auth_app;
USE auth_app;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE refresh_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token),
    INDEX idx_user_id (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed user for testing (password: "password123")
INSERT INTO users (email, password) VALUES
('test@example.com', '$2y$12$LQv3c1yqBWVHxkd0LHAkCOYz6TtxMQJqhN8/X4bQ8qYqHzq8qY6C.');
```

### Step 5: Git Configuration

**.gitignore:**
```
# Dependencies
backend/vendor/
frontend/node_modules/

# Environment
.env
*.env.local

# Build
frontend/dist/

# IDE
.idea/
.vscode/

# Docker
docker/mysql/data/

# Secrets
secrets/
*.pem
```

### Step 6: Install Dependencies

```bash
# Backend
cd backend && composer install

# Frontend
cd frontend && npm install
```

---

## Success Criteria

- [ ] Directory structure created as specified
- [ ] `composer install` completes without errors
- [ ] `npm install` completes without errors
- [ ] `.env.example` files present for both backend and frontend
- [ ] Database schema ready in `init.sql`
- [ ] Git ignores sensitive files

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| PHP version mismatch | Medium | High | Specify PHP 8.2+ in composer.json |
| Node version mismatch | Low | Medium | Add .nvmrc file |
| Missing dependencies | Low | Medium | Lock files (composer.lock, package-lock.json) |

---

## Security Considerations

- Never commit `.env` files
- Use `.env.example` as template
- Store JWT_SECRET with minimum 256-bit entropy
- Database password should be strong and unique
- Seed user only for development (remove in production)

---

## Next Phase

After completing project setup, proceed to [Phase 2: Backend API](./phase-02-backend-api.md)
