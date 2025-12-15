#!/bin/bash
# MySQL Backup Script
set -e

APP_DIR="/opt/auth-app"
BACKUP_DIR="/opt/backups"
DATE=$(date +%Y%m%d_%H%M%S)

cd $APP_DIR

# Create backup directory
mkdir -p $BACKUP_DIR

# Load database password
DB_ROOT_PASS=$(cat secrets/db_root_password.txt 2>/dev/null || echo "rootpassword")

# Backup MySQL
echo "Backing up database..."
docker compose exec -T db mysqldump -u root -p"$DB_ROOT_PASS" auth_app > $BACKUP_DIR/db_$DATE.sql

# Compress backup
gzip $BACKUP_DIR/db_$DATE.sql

# Keep only last 7 days of backups
find $BACKUP_DIR -name "db_*.sql.gz" -mtime +7 -delete

echo "Backup complete: $BACKUP_DIR/db_$DATE.sql.gz"
ls -lh $BACKUP_DIR/db_$DATE.sql.gz
