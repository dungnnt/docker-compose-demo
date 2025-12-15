#!/bin/bash
# DigitalOcean Droplet Initial Setup Script
set -e

echo "=== Auth App - DigitalOcean Setup ==="

# Update system
echo "Updating system..."
apt update && apt upgrade -y

# Install Docker Compose v2 if not present
if ! docker compose version &> /dev/null; then
    echo "Installing Docker Compose plugin..."
    apt install docker-compose-plugin -y
fi

# Create app directory
APP_DIR="/opt/auth-app"
mkdir -p $APP_DIR
cd $APP_DIR

# Create secrets directory
mkdir -p secrets
chmod 700 secrets

# Generate JWT secret
echo "Generating JWT secret..."
openssl rand -base64 64 | tr -d '\n' > secrets/jwt_secret.txt

# Prompt for passwords
echo ""
read -sp "Enter MySQL root password: " ROOT_PASS
echo ""
echo "$ROOT_PASS" > secrets/db_root_password.txt

read -sp "Enter MySQL app password: " APP_PASS
echo ""
echo "$APP_PASS" > secrets/db_password.txt

chmod 600 secrets/*.txt

# Create certbot directories
mkdir -p certbot/conf certbot/www

echo ""
echo "=== Setup Complete ==="
echo ""
echo "Next steps:"
echo "1. Clone your repository: git clone <repo-url> ."
echo "2. Copy .env.example to .env and configure"
echo "3. Run: docker compose up -d"
echo "4. Initialize SSL: ./deploy/ssl-init.sh"
