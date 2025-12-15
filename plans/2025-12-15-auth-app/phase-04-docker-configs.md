# Phase 4: Docker Configurations

**Priority:** P1 | **Status:** Pending | **Est. Hours:** 2-3h

## Context Links

- [Main Plan](./plan.md)
- [Phase 3: Frontend](./phase-03-frontend.md)
- [Docker Research](../reports/research-docker-production.md)

---

## Overview

Create two Docker Compose configurations:
1. **Full Stack:** Vue + PHP + MySQL + Nginx (DigitalOcean)
2. **Backend Only:** PHP + MySQL + Nginx (for Cloudflare Pages frontend)

---

## Key Insights

From research report:
- Multi-stage builds reduce image size
- Use Docker secrets for sensitive data
- Health checks ensure service readiness
- Named volumes for persistent data
- Certbot for SSL auto-renewal

---

## Requirements

### Full Stack Configuration
- Nginx serves Vue SPA and proxies API requests
- PHP-FPM handles backend logic
- MySQL stores user data
- Certbot manages SSL certificates
- All services in single Docker network

### Backend Only Configuration
- Nginx proxies API requests only
- CORS configured for Cloudflare Pages domain
- No frontend build/serving
- SSL for API domain

---

## Architecture

### Full Stack
```
┌─────────────────────────────────────────────────────────────┐
│                     Docker Network                          │
│  ┌─────────┐    ┌─────────┐    ┌─────────┐    ┌─────────┐  │
│  │ Certbot │    │  Nginx  │    │   PHP   │    │  MySQL  │  │
│  │         │    │  :80    │────│  :9000  │────│  :3306  │  │
│  │         │────│  :443   │    │         │    │         │  │
│  └─────────┘    └─────────┘    └─────────┘    └─────────┘  │
│       │              │                             │        │
│       │         ┌────┴────┐                   ┌────┴────┐   │
│       │         │  Vue    │                   │  Data   │   │
│       └─────────│  Dist   │                   │  Volume │   │
│                 └─────────┘                   └─────────┘   │
└─────────────────────────────────────────────────────────────┘
```

### Backend Only
```
┌─────────────────────────────────────────────────────────────┐
│                     Docker Network                          │
│  ┌─────────┐    ┌─────────┐    ┌─────────┐    ┌─────────┐  │
│  │ Certbot │    │  Nginx  │    │   PHP   │    │  MySQL  │  │
│  │         │────│  :443   │────│  :9000  │────│  :3306  │  │
│  └─────────┘    └─────────┘    └─────────┘    └─────────┘  │
└─────────────────────────────────────────────────────────────┘
           ▲
           │ HTTPS (API only)
           │
┌──────────┴──────────┐
│  Cloudflare Pages   │
│  (Vue SPA)          │
└─────────────────────┘
```

---

## Related Code Files

| File | Purpose |
|------|---------|
| `docker-compose.yml` | Full stack configuration |
| `docker-compose.backend.yml` | Backend only configuration |
| `backend/Dockerfile` | PHP-FPM image |
| `frontend/Dockerfile` | Vue build image |
| `docker/nginx/nginx.conf` | Full stack Nginx config |
| `docker/nginx/nginx-api.conf` | Backend only Nginx config |
| `docker/nginx/nginx-ssl.conf` | SSL configuration snippet |

---

## Implementation Steps

### Step 1: Backend Dockerfile

**backend/Dockerfile:**
```dockerfile
FROM php:8.2-fpm-alpine

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy composer files first (cache layer)
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts

# Copy application code
COPY --chown=www-data:www-data . .

# Set permissions
RUN chown -R www-data:www-data /var/www/html

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
```

### Step 2: Frontend Dockerfile

**frontend/Dockerfile:**
```dockerfile
# Build stage
FROM node:20-alpine AS builder

WORKDIR /app

# Copy package files
COPY package.json package-lock.json ./
RUN npm ci

# Copy source and build
COPY . .
RUN npm run build

# Production stage (for full-stack deployment)
FROM nginx:alpine AS production

COPY --from=builder /app/dist /usr/share/nginx/html
COPY nginx.conf /etc/nginx/conf.d/default.conf

EXPOSE 80

CMD ["nginx", "-g", "daemon off;"]
```

### Step 3: Nginx Configuration (Full Stack)

**docker/nginx/nginx.conf:**
```nginx
server {
    listen 80;
    server_name _;

    root /usr/share/nginx/html;
    index index.html;

    # SPA routing - serve index.html for unknown routes
    location / {
        try_files $uri $uri/ /index.html;
    }

    # API proxy to PHP-FPM
    location /api/ {
        proxy_pass http://php:9000;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass php:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME /var/www/html/public/index.php;
        include fastcgi_params;

        # CORS headers (handled by PHP, but backup)
        add_header Access-Control-Allow-Credentials true always;
    }

    # Static assets caching
    location ~* \.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
}
```

### Step 4: Nginx Configuration (Backend Only)

**docker/nginx/nginx-api.conf:**
```nginx
server {
    listen 80;
    server_name api.example.com;

    root /var/www/html/public;
    index index.php;

    # API routes
    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ \.php$ {
        fastcgi_pass php:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Security headers
    add_header X-Frame-Options "DENY" always;
    add_header X-Content-Type-Options "nosniff" always;
}
```

### Step 5: SSL Configuration

**docker/nginx/nginx-ssl.conf:**
```nginx
# SSL configuration snippet - include in main server block
listen 443 ssl http2;

ssl_certificate /etc/letsencrypt/live/DOMAIN/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/DOMAIN/privkey.pem;

ssl_protocols TLSv1.2 TLSv1.3;
ssl_ciphers ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384:ECDHE-RSA-AES256-GCM-SHA384;
ssl_prefer_server_ciphers off;

ssl_session_timeout 1d;
ssl_session_cache shared:SSL:50m;
ssl_stapling on;
ssl_stapling_verify on;

# Redirect HTTP to HTTPS
server {
    listen 80;
    server_name DOMAIN;
    return 301 https://$server_name$request_uri;
}
```

### Step 6: Full Stack Docker Compose

**docker-compose.yml:**
```yaml
version: '3.8'

services:
  db:
    image: mysql:8.0
    container_name: auth-mysql
    environment:
      MYSQL_DATABASE: ${DB_NAME:-auth_app}
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/db_root_password
      MYSQL_USER: ${DB_USER:-app_user}
      MYSQL_PASSWORD_FILE: /run/secrets/db_password
    volumes:
      - mysql_data:/var/lib/mysql
      - ./docker/mysql/init.sql:/docker-entrypoint-initdb.d/init.sql:ro
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5
    restart: unless-stopped
    secrets:
      - db_root_password
      - db_password
    networks:
      - auth-network

  php:
    build:
      context: ./backend
      dockerfile: Dockerfile
    container_name: auth-php
    environment:
      DB_HOST: db
      DB_PORT: 3306
      DB_NAME: ${DB_NAME:-auth_app}
      DB_USER: ${DB_USER:-app_user}
      DB_PASSWORD_FILE: /run/secrets/db_password
      JWT_SECRET_FILE: /run/secrets/jwt_secret
      JWT_EXPIRY: ${JWT_EXPIRY:-900}
      REFRESH_TOKEN_EXPIRY: ${REFRESH_TOKEN_EXPIRY:-604800}
      ALLOWED_ORIGINS: ${ALLOWED_ORIGINS:-http://localhost:5173}
    volumes:
      - ./backend:/var/www/html
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped
    secrets:
      - db_password
      - jwt_secret
    networks:
      - auth-network

  frontend:
    build:
      context: ./frontend
      dockerfile: Dockerfile
    container_name: auth-frontend
    restart: unless-stopped
    networks:
      - auth-network

  nginx:
    image: nginx:alpine
    container_name: auth-nginx
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx/nginx.conf:/etc/nginx/conf.d/default.conf:ro
      - ./certbot/conf:/etc/letsencrypt:ro
      - ./certbot/www:/var/www/certbot:ro
    depends_on:
      - php
      - frontend
    restart: unless-stopped
    networks:
      - auth-network

  certbot:
    image: certbot/certbot
    container_name: auth-certbot
    volumes:
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    entrypoint: "/bin/sh -c 'trap exit TERM; while :; do certbot renew --quiet; sleep 12h & wait $${!}; done;'"
    depends_on:
      - nginx
    networks:
      - auth-network

secrets:
  db_root_password:
    file: ./secrets/db_root_password.txt
  db_password:
    file: ./secrets/db_password.txt
  jwt_secret:
    file: ./secrets/jwt_secret.txt

volumes:
  mysql_data:
    driver: local

networks:
  auth-network:
    driver: bridge
```

### Step 7: Backend Only Docker Compose

**docker-compose.backend.yml:**
```yaml
version: '3.8'

services:
  db:
    image: mysql:8.0
    container_name: auth-mysql
    environment:
      MYSQL_DATABASE: ${DB_NAME:-auth_app}
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/db_root_password
      MYSQL_USER: ${DB_USER:-app_user}
      MYSQL_PASSWORD_FILE: /run/secrets/db_password
    volumes:
      - mysql_data:/var/lib/mysql
      - ./docker/mysql/init.sql:/docker-entrypoint-initdb.d/init.sql:ro
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5
    restart: unless-stopped
    secrets:
      - db_root_password
      - db_password
    networks:
      - auth-network

  php:
    build:
      context: ./backend
      dockerfile: Dockerfile
    container_name: auth-php
    environment:
      DB_HOST: db
      DB_PORT: 3306
      DB_NAME: ${DB_NAME:-auth_app}
      DB_USER: ${DB_USER:-app_user}
      DB_PASSWORD_FILE: /run/secrets/db_password
      JWT_SECRET_FILE: /run/secrets/jwt_secret
      JWT_EXPIRY: ${JWT_EXPIRY:-900}
      REFRESH_TOKEN_EXPIRY: ${REFRESH_TOKEN_EXPIRY:-604800}
      ALLOWED_ORIGINS: ${ALLOWED_ORIGINS:-https://your-app.pages.dev}
    volumes:
      - ./backend:/var/www/html
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped
    secrets:
      - db_password
      - jwt_secret
    networks:
      - auth-network

  nginx:
    image: nginx:alpine
    container_name: auth-nginx
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx/nginx-api.conf:/etc/nginx/conf.d/default.conf:ro
      - ./backend/public:/var/www/html/public:ro
      - ./certbot/conf:/etc/letsencrypt:ro
      - ./certbot/www:/var/www/certbot:ro
    depends_on:
      - php
    restart: unless-stopped
    networks:
      - auth-network

  certbot:
    image: certbot/certbot
    container_name: auth-certbot
    volumes:
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    entrypoint: "/bin/sh -c 'trap exit TERM; while :; do certbot renew --quiet; sleep 12h & wait $${!}; done;'"
    depends_on:
      - nginx
    networks:
      - auth-network

secrets:
  db_root_password:
    file: ./secrets/db_root_password.txt
  db_password:
    file: ./secrets/db_password.txt
  jwt_secret:
    file: ./secrets/jwt_secret.txt

volumes:
  mysql_data:
    driver: local

networks:
  auth-network:
    driver: bridge
```

### Step 8: Environment Files

**.env.example:**
```env
# Database
DB_NAME=auth_app
DB_USER=app_user

# JWT
JWT_EXPIRY=900
REFRESH_TOKEN_EXPIRY=604800

# CORS (comma-separated origins)
ALLOWED_ORIGINS=http://localhost:5173,https://your-app.pages.dev

# Domain (for SSL)
DOMAIN=example.com
```

### Step 9: Secrets Setup

**Setup script (run once):**
```bash
mkdir -p secrets
echo "your-root-password" > secrets/db_root_password.txt
echo "your-app-password" > secrets/db_password.txt
openssl rand -base64 64 | tr -d '\n' > secrets/jwt_secret.txt
chmod 600 secrets/*.txt
```

### Step 10: Development Commands

**Makefile:**
```makefile
.PHONY: up down logs build dev

# Full stack
up:
	docker compose up -d

down:
	docker compose down

logs:
	docker compose logs -f

build:
	docker compose build --no-cache

# Backend only
up-backend:
	docker compose -f docker-compose.backend.yml up -d

down-backend:
	docker compose -f docker-compose.backend.yml down

# Development
dev:
	docker compose up -d db php
	cd frontend && npm run dev

# SSL initialization (run once)
ssl-init:
	docker compose run --rm certbot certonly --webroot \
		--webroot-path=/var/www/certbot \
		--email your@email.com \
		--agree-tos \
		--no-eff-email \
		-d $(DOMAIN)
```

---

## Success Criteria

- [ ] `docker compose up` starts all services
- [ ] Health checks pass for all services
- [ ] Frontend accessible at http://localhost
- [ ] API accessible at http://localhost/api
- [ ] Backend-only config works with external frontend
- [ ] SSL certificate obtained and auto-renews
- [ ] Data persists across container restarts

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Secret exposure | Low | Critical | Docker secrets, not env vars |
| Data loss | Low | High | Named volumes, backup strategy |
| SSL expiry | Low | Medium | Certbot auto-renewal |
| Container crash | Medium | Medium | Health checks, restart policy |

---

## Security Considerations

- Use Docker secrets for all sensitive data
- Never commit secrets directory
- Restrict MySQL port to internal network only
- Use read-only mounts where possible
- Keep base images updated
- Run containers as non-root where possible

---

## Next Phase

After completing Docker configs, proceed to [Phase 5: Deployment](./phase-05-deployment.md)
