#!/usr/bin/env bash
# Build the installable release ZIP: build/sitewire-<version>.zip
# It contains the plugin plus the MCP Adapter (installed with Composer, no dev tools).
set -euo pipefail
cd "$(dirname "$0")/.."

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

rm -rf build
mkdir -p build/sitewire
rsync -a --exclude-from=.distignore ./ build/sitewire/
cp composer.json composer.lock build/sitewire/ 2>/dev/null || true
(
	cd build/sitewire
	composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
	rm -f composer.lock
)
(cd build && zip -qr "sitewire-$version.zip" sitewire)
echo "Built build/sitewire-$version.zip ($(du -h "build/sitewire-$version.zip" | cut -f1))"
