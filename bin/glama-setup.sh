#!/usr/bin/env bash
# For MCP directories that run servers in a container (for example Glama):
# sets up a throwaway WordPress (SQLite, no MySQL) with Sitewire active, and
# installs a "sitewire-mcp" command that serves Sitewire's tools over stdio.
#
# Needs: php (with sqlite3, mbstring, xml, curl, zip), curl, unzip.
#
#   bash bin/glama-setup.sh
#   sitewire-mcp            # MCP over stdio (every ability as its own tool)
#
# Change where things go with SITEWIRE_WP_DIR (default /opt/wordpress) and
# SITEWIRE_BIN_DIR (default /usr/local/bin). This is only for directory
# listings and local tests; real sites install the plugin ZIP instead.
set -euo pipefail

plugin="$(cd "$(dirname "$0")/.." && pwd)"
wp_dir="${SITEWIRE_WP_DIR:-/opt/wordpress}"
bin_dir="${SITEWIRE_BIN_DIR:-/usr/local/bin}"
mkdir -p "$wp_dir" "$bin_dir"

# The MCP Adapter library (vendor/) is not in git: install it.
if [ ! -f "$plugin/vendor/autoload_packages.php" ]; then
	composer_phar="$(mktemp -d)/composer.phar"
	curl -sSL -o "$composer_phar" https://getcomposer.org/download/latest-stable/composer.phar
	(cd "$plugin" && php "$composer_phar" install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)
fi

curl -sSL -o "$bin_dir/wp" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
chmod +x "$bin_dir/wp"
wp() { php -d display_errors=stderr "$bin_dir/wp" --allow-root --path="$wp_dir" "$@"; }

wp core download --quiet
tmp_zip="$(mktemp -d)/sqlite.zip"
curl -sSL -o "$tmp_zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
unzip -q -o "$tmp_zip" -d "$wp_dir/wp-content/plugins"
sqlite_dir="$wp_dir/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sqlite_dir#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$sqlite_dir/db.copy" > "$wp_dir/wp-content/db.php"

wp config create --dbname=wp --dbuser=x --dbpass=x --skip-check --quiet --extra-php <<'PHP'
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'wp.sqlite' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
PHP
wp core install --url=http://localhost --title="Sitewire demo" --admin_user=admin \
	--admin_password="$(php -r 'echo bin2hex(random_bytes(16));')" --admin_email=admin@example.com --skip-email --quiet

ln -sfn "$plugin" "$wp_dir/wp-content/plugins/sitewire"
# Yoast SEO, so the SEO tools show up too (they only exist when Yoast is active).
wp plugin install wordpress-seo --activate --quiet || echo "Yoast SEO not installed: SEO tools will be missing." >&2
wp plugin activate sitewire --quiet

cat > "$bin_dir/sitewire-mcp" <<SH
#!/bin/sh
# Sitewire over stdio, signed in as the demo site's admin.
# PHP messages go to stderr so they never mix with MCP messages on stdout.
exec php -d display_errors=stderr -d error_reporting=24575 "$bin_dir/wp" --allow-root --path="$wp_dir" mcp-adapter serve --server=sitewire-tools --user=admin "\$@"
SH
chmod +x "$bin_dir/sitewire-mcp"
echo "Ready: run sitewire-mcp"
