#!/bin/bash
# SSL Certificate Initialization Script
set -e

# Load domain from .env
if [ -f ".env" ]; then
    source .env
fi

if [ -z "$DOMAIN" ]; then
    echo "Error: DOMAIN not set in .env"
    echo "Add: DOMAIN=yourdomain.com"
    exit 1
fi

echo "=== Initializing SSL for $DOMAIN ==="

# Make sure nginx is running
docker compose up -d nginx

# Wait for nginx
sleep 5

# Get certificate
echo "Obtaining SSL certificate..."
docker compose run --rm certbot certonly \
    --webroot \
    --webroot-path=/var/www/certbot \
    --email admin@$DOMAIN \
    --agree-tos \
    --no-eff-email \
    -d $DOMAIN

echo ""
echo "=== SSL Certificate Obtained ==="
echo ""
echo "Next steps:"
echo "1. Update docker/nginx/nginx.conf with SSL configuration"
echo "2. Replace DOMAIN with $DOMAIN in nginx-ssl.conf"
echo "3. Restart nginx: docker compose restart nginx"
