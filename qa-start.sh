#!/bin/sh
set -eu
export APP_URL="$RENDER_EXTERNAL_URL"
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=sqlite DB_DATABASE=/tmp/ssk-isolated-1228.sqlite
export SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array
export SESSION_SECURE_COOKIE=true APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
test ! -e "$DB_DATABASE"
touch "$DB_DATABASE"
php qa-bootstrap.php
unset QA_PASSWORD
chown www-data:www-data "$DB_DATABASE"
sed -ri "s/80/${PORT:-10000}/g" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf
exec apache2-foreground
