#!/usr/bin/env bash
# Build the installable release ZIP: build/sitewire-<version>.zip
# It contains the plugin plus the MCP Adapter (installed with Composer, no dev tools).
#
#   bash bin/build-zip.sh           GitHub build (includes "Run PHP code")
#   bash bin/build-zip.sh --wporg   WordPress.org build: build/sitewire-<version>-wordpress-org.zip
#                                   content tools only: leaves out the PHP sandbox, "Run PHP code",
#                                   and the Files, Users and Options ability groups.
set -euo pipefail
cd "$(dirname "$0")/.."

edition="github"
if [ "${1:-}" = "--wporg" ]; then
	edition="wporg"
fi

version=$(sed -n 's/^ \* Version: *//p' sitewire.php | tr -d '[:space:]')
constant=$(sed -n "s/^define( 'SITEWIRE_VERSION', '\(.*\)' );/\1/p" sitewire.php)
stable=$(sed -n 's/^Stable tag: *//p' readme.txt | tr -d '[:space:]')
registry=$(sed -n 's/^  "version": "\(.*\)",/\1/p' server.json)

echo "Plugin header: $version | constant: $constant | readme Stable tag: $stable | server.json: $registry"
if [ "$version" != "$constant" ] || [ "$version" != "$stable" ] || [ "$version" != "$registry" ]; then
	echo "Version numbers do not match. Update them all (see docs/releasing.md)." >&2
	exit 1
fi
if [ -n "${GITHUB_REF_NAME:-}" ] && [ "${GITHUB_REF_NAME#v}" != "$version" ]; then
	echo "Tag $GITHUB_REF_NAME does not match plugin version $version." >&2
	exit 1
fi

rm -rf build/sitewire
mkdir -p build/sitewire
rsync -a --exclude-from=.distignore ./ build/sitewire/
zip_name="sitewire-$version.zip"
if [ "$edition" = "wporg" ]; then
	rm -f build/sitewire/includes/class-sandbox.php \
		build/sitewire/includes/class-path-guard.php \
		build/sitewire/includes/abilities/class-code-abilities.php \
		build/sitewire/includes/abilities/class-file-abilities.php \
		build/sitewire/includes/abilities/class-user-abilities.php \
		build/sitewire/includes/abilities/class-option-abilities.php
	zip_name="sitewire-$version-wordpress-org.zip"
fi
cp composer.json composer.lock build/sitewire/ 2>/dev/null || true
(
	cd build/sitewire
	composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
	rm -f composer.lock
)
rm -f "build/$zip_name"
(cd build && zip -qr "$zip_name" sitewire)
rm -rf build/sitewire
echo "Built build/$zip_name ($(du -h "build/$zip_name" | cut -f1))"
