#!/bin/bash
set -e

echo "🚀 Deploying TapCard..."

# Supervisor config
echo "📋 Installing supervisor config..."
sudo cp deploy/supervisor/tapcard.conf /etc/supervisor/conf.d/
sudo supervisorctl reread
sudo supervisorctl update

# Daily backup cron
echo "⏰ Setting up daily backup cron..."
CRON_CMD="0 12 * * * cd $(pwd) && php artisan tapcard:backup >> /var/log/tapcard-backup.log 2>&1"
(crontab -l 2>/dev/null | grep -v "tapcard:backup" || true; echo "$CRON_CMD") | crontab -

# Run migrations
echo "🗄️  Running migrations..."
php artisan migrate --force

echo "✅ Deployment complete!"
