#!/usr/bin/env bash
#
# End-to-end check in a throwaway WordPress (SQLite): crops, recrop from the
# media field and REST, cache-busting, CLI import, rendered output, and no PHP
# notice or warning from the plugin. Complements the stubbed unit tests.
#
# Usage: composer integration           (or bin/integration-check.sh)
#        WP_VERSION=7.1 composer integration
#
# Requires: wp-cli, php with pdo_sqlite and gd, curl, unzip, network access.

set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_VERSION="${WP_VERSION:-latest}"
WPDIR="$(mktemp -d /tmp/afp-wp.XXXXXX)"
cleanup() { rm -rf "$WPDIR" "/tmp/afp-sqlite.$$.zip"; }
trap cleanup EXIT

echo "🌐 Throwaway WordPress ${WP_VERSION} (SQLite) ..."
wp core download --path="$WPDIR" --version="$WP_VERSION" --force >/dev/null 2>&1
curl -sL https://downloads.wordpress.org/plugin/sqlite-database-integration.zip -o "/tmp/afp-sqlite.$$.zip"
unzip -q -o "/tmp/afp-sqlite.$$.zip" -d "$WPDIR/wp-content/plugins/"
cp "$WPDIR/wp-content/plugins/sqlite-database-integration/db.copy" "$WPDIR/wp-content/db.php"
php -r '$f=$argv[1];$d=$argv[2];$c=file_get_contents($f);
  $c=str_replace("{SQLITE_IMPLEMENTATION_FOLDER_PATH}",$d."/wp-content/plugins/sqlite-database-integration",$c);
  $c=str_replace("{SQLITE_PLUGIN}","sqlite-database-integration/load.php",$c);
  file_put_contents($f,$c);' "$WPDIR/wp-content/db.php" "$WPDIR"
wp config create --path="$WPDIR" --dbname=wp --dbuser=root --dbpass='' --skip-check --force >/dev/null
wp config set WP_DEBUG true --raw --path="$WPDIR" >/dev/null
wp core install --path="$WPDIR" --url=http://localhost --title=AFP \
  --admin_user=admin --admin_password=admin --admin_email=a@b.test --skip-email >/dev/null

ln -s "$PLUGIN_DIR" "$WPDIR/wp-content/plugins/zirkel-image-focus"
wp plugin activate zirkel-image-focus --path="$WPDIR" >/dev/null
wp plugin install elementor --activate --path="$WPDIR" >/dev/null 2>&1 || echo "⚠️  Elementor could not be installed; its checks are skipped."
if wp plugin install wp-retina-2x --activate --path="$WPDIR" >/dev/null 2>&1; then
  wp option update wr2x_options '{"auto_generate":true,"module_retina_enabled":true,"retina_sizes":["thumbnail"]}' --format=json --path="$WPDIR" >/dev/null
else
  echo "⚠️  WP Retina 2x could not be installed; its checks are skipped."
fi

echo "🔎 Running checks ..."
wp eval-file "$PLUGIN_DIR/bin/integration-check.php" --path="$WPDIR" --user=admin 2>&1 | grep -v -E '^(Deprecated|PHP Deprecated)'

echo "🔎 Checking the import command on the command line ..."
if out=$(wp zirkel-image-focus import --from=nope --path="$WPDIR" 2>&1); then
  echo "❌ import --from=nope should fail"; exit 1
fi
echo "$out" | grep -q 'Unknown plugin "nope"' || { echo "❌ import --from=nope: unexpected output: $out"; exit 1; }
wp zirkel-image-focus import --dry-run --path="$WPDIR" 2>&1 | grep -q 'Would import' || { echo "❌ import --dry-run found nothing to report"; exit 1; }
echo "✅ import command checks passed"
