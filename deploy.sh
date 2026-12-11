#!/usr/bin/env bash
# Update production from GitHub: ./deploy.sh
# Frontend assets are built locally (npm run build) and committed in public/build.
set -euo pipefail

cd "$(dirname "$0")"

PHP="${PHP:-/usr/local/bin/ea-php83}"
[ -x "$PHP" ] || PHP=php

"$PHP" artisan down --retry=15 || true
# Always bring the site back up, even if a step below fails.
trap '"$PHP" artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force
"$PHP" artisan optimize
# A scheduled run cut off by the update leaves its overlap lock, which would skip that task for up to 10 minutes.
"$PHP" artisan schedule:clear-cache

echo "Deploy tamam: $(git log -1 --format='%h %s')"
