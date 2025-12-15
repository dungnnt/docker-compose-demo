# Docker Compose Production Setup: PHP + MySQL + Nginx

## Architecture Overview
Separate containers for Nginx (reverse proxy), PHP-FPM (application), and MySQL (database) communicating via Docker network. Multi-stage builds reduce image size and attack surface.

## 1. Multi-Stage Docker Builds

**Vue.js Build Stage:**
- Build Node artifacts (CSS/JS) in builder stage
- Copy static files to final Nginx stage
- Final image contains only compiled assets

**PHP Stage:**
- Install production dependencies via Composer
- Copy vendor/ and app code to runtime image
- Remove build tools (Node, dev packages)

```dockerfile
# Frontend stage
FROM node:18-alpine AS frontend
WORKDIR /app
COPY package.json .
RUN npm install && npm run build

# PHP stage
FROM php:8.2-fpm-alpine AS php
RUN docker-php-ext-install pdo pdo_mysql mysqli
COPY --chown=www-data:www-data . /var/www/html

# Nginx stage
FROM nginx:alpine
COPY --from=frontend /app/dist /usr/share/nginx/html
COPY nginx.conf /etc/nginx/conf.d/default.conf
```

## 2. Nginx Configuration for PHP-FPM & SPA Routing

```nginx
server {
    listen 80;
    root /usr/share/nginx/html;

    # SPA fallback: route unknown paths to index.html
    location / {
        try_files $uri $uri/ /index.html;
    }

    # API requests to PHP-FPM
    location ~ ^/api/ {
        try_files $uri =404;
        fastcgi_pass php:9000;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Static assets
    location ~* \.(jpg|jpeg|png|gif|ico|css|js|svg)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
}
```

## 3. MySQL Persistent Volumes & Health Checks

```yaml
services:
  db:
    image: mysql:8.0
    volumes:
      - mysql_data:/var/lib/mysql
      - ./init.sql:/docker-entrypoint-initdb.d/init.sql
    environment:
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/db_root_password
      MYSQL_DATABASE: app_db
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5
    restart: unless-stopped
    secrets:
      - db_root_password

volumes:
  mysql_data:
    driver: local
```

**Key:** `unless-stopped` restarts container on crash but respects manual stops.

## 4. Let's Encrypt with Certbot

```yaml
services:
  certbot:
    image: certbot/certbot
    volumes:
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    entrypoint: >-
      sh -c "while true; do certbot renew --webroot
      --webroot-path /var/www/certbot/ --quiet; sleep 12h; done"
    depends_on:
      - nginx

  nginx:
    # ... other config
    volumes:
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    ports:
      - "80:80"
      - "443:443"
```

**Nginx SSL config:**
```nginx
listen 443 ssl http2;
ssl_certificate /etc/letsencrypt/live/domain.com/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/domain.com/privkey.pem;
ssl_protocols TLSv1.2 TLSv1.3;
ssl_ciphers HIGH:!aNULL:!MD5;
```

## 5. Environment Variables & Secrets Management

**Use Docker secrets for sensitive data:**
```yaml
secrets:
  db_root_password:
    file: ./secrets/db_root_password.txt
  db_password:
    file: ./secrets/db_password.txt
  app_secret_key:
    file: ./secrets/app_secret_key.txt

services:
  db:
    secrets:
      - db_root_password
      - db_password
    environment:
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/db_root_password
      MYSQL_PASSWORD_FILE: /run/secrets/db_password
```

**Why secrets over env vars:**
- Secrets encrypted at rest
- Not leaked to child processes
- Mounted as temp filesystem (`/run/secrets/`)
- Follow principle of least privilege

## 6. Health Checks & Restart Policies

```yaml
services:
  php:
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost:9000/health"]
      interval: 30s
      timeout: 10s
      retries: 3
    restart: unless-stopped

  nginx:
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped
```

**Restart policies:**
- `no`: Never restart
- `unless-stopped`: Restart unless manually stopped
- `on-failure`: Restart on non-zero exit
- `always`: Always restart

## Complete docker-compose.yml Example

```yaml
version: '3.8'

services:
  db:
    image: mysql:8.0
    environment:
      MYSQL_DATABASE: ${DB_NAME}
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/db_root_password
    volumes:
      - mysql_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost"]
      interval: 10s
      timeout: 5s
      retries: 5
    restart: unless-stopped
    secrets:
      - db_root_password

  php:
    build:
      context: .
      dockerfile: Dockerfile
      target: php
    volumes:
      - ./app:/var/www/html
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped

  nginx:
    image: nginx:alpine
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./nginx.conf:/etc/nginx/conf.d/default.conf
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    depends_on:
      - php
    restart: unless-stopped

  certbot:
    image: certbot/certbot
    volumes:
      - ./certbot/conf:/etc/letsencrypt
      - ./certbot/www:/var/www/certbot
    entrypoint: >-
      sh -c "while true; do certbot renew --quiet; sleep 12h; done"
    depends_on:
      - nginx

secrets:
  db_root_password:
    file: ./secrets/db_root_password.txt

volumes:
  mysql_data:
```

## Deployment on DigitalOcean

1. Use Docker Machine or DigitalOcean App Platform
2. Store secrets in .env files (excluded from git)
3. Use DigitalOcean's managed databases for scale (replace container DB)
4. Mount volumes to persistent block storage
5. Use firewall to restrict port access (only 80/443)
6. Monitor with Docker events or external APM

## Key Takeaways

- **Separate containers**: Nginx handles concurrency, PHP-FPM processes logic, MySQL stores data
- **Multi-stage**: Reduces image bloat, security surface
- **Secrets**: Use Docker secrets for passwords, never env vars
- **Health checks**: Ensure dependencies ready before dependents start
- **SSL**: Certbot auto-renews in background; test on staging first
- **Volumes**: Named volumes for stateful data (MySQL, certificates)
- **Restart**: Use `unless-stopped` for production resilience

---

## Sources

- [DigitalOcean: Laravel + Nginx + MySQL with Docker Compose](https://www.digitalocean.com/community/tutorials/how-to-set-up-laravel-nginx-and-mysql-with-docker-compose-on-ubuntu-20-04)
- [Multi-Stage Builds for Laravel](https://laravel-news.com/multi-stage-docker-builds-for-laravel)
- [Nginx PHP-FPM Architecture](https://marc.it/dockerize-application-with-nginx-and-php8)
- [Let's Encrypt + Certbot Docker Setup](https://github.com/eugene-khyst/letsencrypt-docker-compose)
- [Docker Secrets vs Environment Variables](https://docs.docker.com/compose/use-secrets/)
- [Docker Health Checks Guide](https://last9.io/blog/docker-compose-health-checks/)
- [MySQL Health Check Best Practices](https://www.neomindlabs.com/blog/how-you-doin-the-quirks-of-checking-mysql-container-health)
- [Docker Restart Policies](https://itsfoss.gitlab.io/post/how-to-implement-docker-restart-policies-4-simple-restart-policies/)
