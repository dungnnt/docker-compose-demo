# Phase 5: Deployment

**Priority:** P1 | **Status:** Pending | **Est. Hours:** 2-3h

## Context Links

- [Main Plan](./plan.md)
- [Phase 4: Docker Configs](./phase-04-docker-configs.md)
- [Docker Research](../reports/research-docker-production.md)

---

## Overview

Deploy authentication application to production:
1. **Full Stack:** DigitalOcean Droplet with Docker
2. **Hybrid:** Backend on DigitalOcean + Frontend on Cloudflare Pages

---

## Key Insights

- DigitalOcean Droplet: $6/mo (1GB RAM, 25GB SSD) sufficient for small apps
- Cloudflare Pages: Free tier, global CDN, auto-deploys from Git
- Use DO firewall to restrict ports
- Monitor resource usage with DO metrics

---

## Requirements

### DigitalOcean Full Stack
- Droplet with Docker pre-installed
- Domain configured with DNS
- SSL certificate via Let's Encrypt
- Firewall allowing 80/443 only

### Hybrid (Cloudflare Pages)
- DigitalOcean Droplet for backend API
- Cloudflare Pages for Vue SPA
- CORS configured for Pages domain
- API subdomain with SSL

---

## Architecture

### Full Stack on DigitalOcean
```
┌─────────────────────────────────────────────────────────────┐
│                    DigitalOcean Droplet                     │
│  ┌──────────────────────────────────────────────────────┐   │
│  │                Docker Environment                     │   │
│  │  ┌────────┐  ┌────────┐  ┌────────┐  ┌────────┐     │   │
│  │  │ Nginx  │──│  PHP   │──│ MySQL  │  │Certbot │     │   │
│  │  │ :443   │  │ :9000  │  │ :3306  │  │        │     │   │
│  │  └────────┘  └────────┘  └────────┘  └────────┘     │   │
│  └──────────────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────────────┘
         ▲
         │ HTTPS
         │
    [Users] ──── example.com
```

### Hybrid (Backend DO + Frontend CF Pages)
```
┌────────────────────┐         ┌────────────────────┐
│  Cloudflare Pages  │         │   DigitalOcean     │
│  ┌──────────────┐  │  HTTPS  │  ┌──────────────┐  │
│  │   Vue SPA    │──┼─────────┼─▶│  PHP API     │  │
│  │              │  │         │  │  + MySQL     │  │
│  └──────────────┘  │         │  └──────────────┘  │
│   app.example.com  │         │  api.example.com   │
└────────────────────┘         └────────────────────┘
```

---

## Related Code Files

| File | Purpose |
|------|---------|
| `deploy/do-setup.sh` | DigitalOcean initial setup |
| `deploy/deploy.sh` | Deployment script |
| `frontend/wrangler.toml` | Cloudflare Pages config (optional) |
| `.github/workflows/deploy.yml` | CI/CD pipeline |

---

## Implementation Steps

### Step 1: DigitalOcean Droplet Setup

**Create Droplet:**
1. Choose Docker image from Marketplace
2. Select $6/mo plan (1GB RAM)
3. Choose datacenter region closest to users
4. Add SSH key for secure access
5. Enable backups (optional, +20%)

**Initial Setup Script (deploy/do-setup.sh):**
```bash
#!/bin/bash
set -e

# Update system
apt update && apt upgrade -y

# Install Docker Compose v2
apt install docker-compose-plugin -y

# Create app directory
mkdir -p /opt/auth-app
cd /opt/auth-app

# Create secrets directory
mkdir -p secrets
chmod 700 secrets

# Generate JWT secret
openssl rand -base64 64 | tr -d '\n' > secrets/jwt_secret.txt

# Prompt for passwords
read -sp "Enter MySQL root password: " ROOT_PASS
echo "$ROOT_PASS" > secrets/db_root_password.txt

read -sp "Enter MySQL app password: " APP_PASS
echo "$APP_PASS" > secrets/db_password.txt

chmod 600 secrets/*.txt

echo "Setup complete. Clone your repo and run deploy.sh"
```

### Step 2: Configure Firewall

**DigitalOcean Cloud Firewall rules:**
```
Inbound:
- SSH (22) from your IP only
- HTTP (80) from anywhere (for redirect)
- HTTPS (443) from anywhere

Outbound:
- All traffic (for updates, etc.)
```

### Step 3: DNS Configuration

**For Full Stack (example.com):**
```
A     @       -> Droplet IP
A     www     -> Droplet IP
```

**For Hybrid:**
```
A     api     -> Droplet IP
CNAME app     -> your-project.pages.dev
```

### Step 4: Deployment Script

**deploy/deploy.sh:**
```bash
#!/bin/bash
set -e

APP_DIR="/opt/auth-app"
REPO_URL="git@github.com:username/auth-vue-php-mysql.git"
BRANCH="main"

echo "=== Deploying auth-app ==="

cd $APP_DIR

# Pull latest code
if [ -d ".git" ]; then
    git fetch origin
    git reset --hard origin/$BRANCH
else
    git clone -b $BRANCH $REPO_URL .
fi

# Copy environment file
if [ ! -f ".env" ]; then
    cp .env.example .env
    echo "Created .env - please configure it"
    exit 1
fi

# Build and deploy
docker compose pull
docker compose build --no-cache
docker compose down
docker compose up -d

# Wait for services
echo "Waiting for services to start..."
sleep 10

# Health check
if curl -sf http://localhost/api/auth/login > /dev/null 2>&1; then
    echo "Deployment successful!"
else
    echo "Warning: Health check failed"
    docker compose logs --tail=50
fi

# Cleanup old images
docker image prune -f

echo "=== Deployment complete ==="
```

### Step 5: SSL Certificate Setup

**First-time SSL setup:**
```bash
# 1. Start nginx without SSL first
docker compose up -d nginx

# 2. Obtain certificate
docker compose run --rm certbot certonly \
    --webroot \
    --webroot-path=/var/www/certbot \
    --email your@email.com \
    --agree-tos \
    --no-eff-email \
    -d example.com \
    -d www.example.com

# 3. Update nginx config to enable SSL
# 4. Restart nginx
docker compose restart nginx
```

**Nginx SSL config (update docker/nginx/nginx.conf):**
```nginx
server {
    listen 80;
    server_name example.com www.example.com;

    location /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl http2;
    server_name example.com www.example.com;

    ssl_certificate /etc/letsencrypt/live/example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/example.com/privkey.pem;

    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    # ... rest of config
}
```

### Step 6: Cloudflare Pages Deployment (Hybrid)

**1. Connect Repository:**
- Go to Cloudflare Dashboard > Pages
- Create project > Connect to Git
- Select repository

**2. Build Configuration:**
```
Framework preset: Vue
Build command: npm run build
Build output directory: dist
Root directory: frontend
```

**3. Environment Variables:**
```
VITE_API_URL=https://api.example.com
```

**4. Custom Domain:**
- Add custom domain: app.example.com
- Cloudflare auto-provisions SSL

### Step 7: CI/CD Pipeline (Optional)

**.github/workflows/deploy.yml:**
```yaml
name: Deploy

on:
  push:
    branches: [main]

jobs:
  deploy-backend:
    runs-on: ubuntu-latest
    steps:
      - name: Deploy to DigitalOcean
        uses: appleboy/ssh-action@v1.0.0
        with:
          host: ${{ secrets.DO_HOST }}
          username: root
          key: ${{ secrets.DO_SSH_KEY }}
          script: |
            cd /opt/auth-app
            ./deploy/deploy.sh

  deploy-frontend:
    runs-on: ubuntu-latest
    # Cloudflare Pages auto-deploys on push
    # This job is for notification only
    steps:
      - run: echo "Frontend deploys automatically via Cloudflare Pages"
```

### Step 8: Production Environment Variables

**.env (production):**
```env
# Database
DB_NAME=auth_app
DB_USER=app_user

# JWT
JWT_EXPIRY=900
REFRESH_TOKEN_EXPIRY=604800

# CORS - Full stack
ALLOWED_ORIGINS=https://example.com,https://www.example.com

# CORS - Hybrid (backend only)
# ALLOWED_ORIGINS=https://app.example.com

# Domain
DOMAIN=example.com
```

### Step 9: Monitoring & Logging

**Basic monitoring:**
```bash
# View logs
docker compose logs -f

# Resource usage
docker stats

# Disk usage
df -h

# Check certificates
certbot certificates
```

**DigitalOcean monitoring:**
- Enable Droplet Metrics (free)
- Set up alerts for CPU/Memory/Disk

### Step 10: Backup Strategy

**MySQL backup script (deploy/backup.sh):**
```bash
#!/bin/bash
BACKUP_DIR="/opt/backups"
DATE=$(date +%Y%m%d_%H%M%S)

mkdir -p $BACKUP_DIR

# Backup MySQL
docker compose exec -T db mysqldump -u root -p$(cat secrets/db_root_password.txt) auth_app > $BACKUP_DIR/db_$DATE.sql

# Compress
gzip $BACKUP_DIR/db_$DATE.sql

# Keep only last 7 days
find $BACKUP_DIR -name "db_*.sql.gz" -mtime +7 -delete

echo "Backup complete: db_$DATE.sql.gz"
```

**Add to crontab:**
```bash
# Daily backup at 2 AM
0 2 * * * /opt/auth-app/deploy/backup.sh >> /var/log/backup.log 2>&1
```

---

## Deployment Checklist

### Pre-Deployment
- [ ] Domain DNS configured
- [ ] SSH keys added to Droplet
- [ ] Secrets files created
- [ ] Environment variables set
- [ ] Firewall rules configured

### Deployment
- [ ] Clone repository to server
- [ ] Configure .env file
- [ ] Build Docker images
- [ ] Start containers
- [ ] Obtain SSL certificate
- [ ] Enable SSL in Nginx

### Post-Deployment
- [ ] Verify all services running
- [ ] Test login functionality
- [ ] Check SSL certificate valid
- [ ] Set up monitoring alerts
- [ ] Configure backup schedule
- [ ] Document server access

---

## Success Criteria

- [ ] Application accessible via HTTPS
- [ ] Login/logout works end-to-end
- [ ] SSL certificate auto-renews
- [ ] Services restart after Droplet reboot
- [ ] Backups run daily
- [ ] Monitoring alerts configured

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Server compromise | Low | Critical | SSH keys, firewall, updates |
| Data loss | Low | Critical | Daily backups, volume persistence |
| SSL expiry | Low | High | Certbot auto-renewal |
| DDoS attack | Medium | High | Cloudflare proxy (optional) |
| Resource exhaustion | Medium | Medium | Monitoring alerts |

---

## Security Considerations

- SSH key authentication only (disable password)
- Firewall blocks all except 80/443
- Regular security updates
- Secrets in files, not environment
- Database not exposed publicly
- HTTPS enforced everywhere
- Keep Docker images updated

---

## Cost Estimation

### Full Stack (DigitalOcean)
| Item | Monthly Cost |
|------|--------------|
| Droplet (1GB) | $6 |
| Backups (20%) | $1.20 |
| Domain (annual/12) | ~$1 |
| **Total** | **~$8/mo** |

### Hybrid (DO + Cloudflare)
| Item | Monthly Cost |
|------|--------------|
| Droplet (1GB) | $6 |
| Backups (20%) | $1.20 |
| Cloudflare Pages | Free |
| Domain (annual/12) | ~$1 |
| **Total** | **~$8/mo** |

---

## Troubleshooting

### Container won't start
```bash
docker compose logs <service>
docker compose ps
```

### SSL certificate issues
```bash
certbot certificates
docker compose logs certbot
```

### Database connection failed
```bash
docker compose exec php ping db
docker compose exec db mysql -u root -p
```

### Out of disk space
```bash
docker system prune -a
df -h
```

---

## Next Steps After Deployment

1. Monitor application for 24-48 hours
2. Set up error logging/alerting
3. Document runbook for common issues
4. Plan for scaling if needed
5. Consider adding registration feature

---

**Plan Complete** - Return to [Main Plan](./plan.md)
