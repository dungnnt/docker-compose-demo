#!/bin/bash
# Deployment Script for Auth App
set -e

APP_DIR="/opt/auth-app"
BRANCH="${1:-main}"

echo "=== Deploying auth-app (branch: $BRANCH) ==="

cd $APP_DIR

# Pull latest code
if [ -d ".git" ]; then
    echo "Pulling latest changes..."
    git fetch origin
    git reset --hard origin/$BRANCH
else
    echo "Error: Not a git repository. Clone the repo first."
    exit 1
fi

# Check environment file
if [ ! -f ".env" ]; then
    echo "Creating .env from .env.example..."
    cp .env.example .env
    echo "Please configure .env file and run this script again."
    exit 1
fi

# Build and deploy
echo "Building Docker images..."
docker compose build --no-cache

echo "Stopping old containers..."
docker compose down

echo "Starting new containers..."
docker compose up -d

# Wait for services
echo "Waiting for services to start..."
sleep 15

# Health check
echo "Running health check..."
if curl -sf http://localhost/api/health > /dev/null 2>&1; then
    echo "Health check passed!"
else
    echo "Warning: Health check failed. Checking logs..."
    docker compose logs --tail=30
fi

# Cleanup old images
echo "Cleaning up old images..."
docker image prune -f

echo ""
echo "=== Deployment Complete ==="
docker compose ps
