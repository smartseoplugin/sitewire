#!/usr/bin/env bash
# End-to-end test: builds a throwaway WordPress (SQLite, PHP built-in server),
# installs Sitewire, then runs tests/e2e.py (OAuth sign-in + MCP calls).
#
# Needs: php, composer, python3, curl, unzip, rsync. Run "composer install" first.
# Usage: bash tests/run-e2e.sh            (code group off)
#        SITEWIRE_CODE=1 bash tests/run-e2e.sh   (also tests Run PHP code + sandbox)
#        SITEWIRE_CIMD=1 bash tests/run-e2e.sh   (switches on client metadata documents; ChatGPT check needs internet)
#        SITEWIRE_WPORG=1 bash tests/run-e2e.sh  (tests the content-only WordPress.org build)
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
plugin="$(dirname "$here")"
site="$here/.site"
port="${PORT:-8890}"
url="http://localhost:$port"
pass="e2e-$(date +%s)-pw"

rm -rf "$site"
mkdir -p "$site"
cd "$site"

curl -sSL -o wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
wp() { (cd "$site/wp" && php -d error_reporting=24575 "$site/wp-cli.phar" "$@"); }

mkdir wp
wp core download --quiet
curl -sSL -o sqlite.zip https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
unzip -q sqlite.zip -d wp/wp-content/plugins
sqlite_dir="$site/wp/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sqlite_dir#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$sqlite_dir/db.copy" > wp/wp-content/db.php

wp config create --dbname=wp --dbuser=x --dbpass=x --skip-check --quiet --extra-php <<'PHP'
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'wp.sqlite' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wp core install --url="$url" --title="Sitewire E2E" --admin_user=admin --admin_password="$pass" --admin_email=admin@example.test --skip-email --quiet
# WP-CLI can guess a wrong address from the folder; set it explicitly.
wp option update home "$url" --quiet
wp option update siteurl "$url" --quiet
wp rewrite structure '/%postname%/' --quiet

rsync -a --exclude tests/.site --exclude .git "$plugin/" wp/wp-content/plugins/sitewire/
if [ -n "${SITEWIRE_WPORG:-}" ]; then
	# Same files the WordPress.org build leaves out (bin/build-zip.sh --wporg).
	(cd wp/wp-content/plugins/sitewire/includes && rm -f class-sandbox.php class-path-guard.php \
		abilities/class-code-abilities.php abilities/class-file-abilities.php abilities/class-user-abilities.php abilities/class-option-abilities.php)
fi
wp plugin activate sitewire --quiet
if [ -n "${SITEWIRE_CODE:-}" ]; then
	wp option patch update sitewire_settings groups code 1 --quiet
fi
if [ -n "${SITEWIRE_CIMD:-}" ]; then
	wp option patch insert sitewire_settings allow_cimd 1 --quiet 2>/dev/null || wp option patch update sitewire_settings allow_cimd 1 --quiet
fi
SITEWIRE_APP_PASSWORD="$(wp user application-password create admin e2e --porcelain)"
export SITEWIRE_APP_PASSWORD

php -d error_reporting=24575 -S "localhost:$port" -t wp "$here/router.php" > server.log 2>&1 &
server=$!
trap 'kill $server 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
	curl -s -o /dev/null "$url/" && break
	sleep 0.5
done
curl -s -o /dev/null "$url/" # warm up

python3 -I "$here/e2e.py" "$url" admin "$pass"
