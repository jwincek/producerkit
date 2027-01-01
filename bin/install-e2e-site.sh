#!/usr/bin/env bash
###############################################################################
# Download WordPress for the browser tests in tests/e2e.
#
# This only gets the files and notes the database. tests/e2e/serve.sh makes a
# new site in them at the start of every run.
#
# Usage:
#   bin/install-e2e-site.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
#
# db-host may be "host", "host:port", or "host:/path/to/mysqld.sock".
# The database may hold other things: only tables starting with pkite2e_ are
# touched. Honors E2E_DIR for where the site goes.
###############################################################################

set -euo pipefail

DB_NAME="${1:-}"
DB_USER="${2:-}"
DB_PASS="${3:-}"
DB_HOST="${4:-localhost}"
WP_VERSION="${5:-7.2}"

if [ -z "$DB_NAME" ] || [ -z "$DB_USER" ]; then
	echo "usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version]" >&2
	exit 1
fi

TMPDIR="${TMPDIR:-/tmp}"
E2E_DIR="${E2E_DIR:-${TMPDIR%/}/producerkit-e2e}"
SITE="$E2E_DIR/site"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../tests/e2e/site" && pwd)"

mkdir -p "$E2E_DIR"

if [ -f "$SITE/wp-includes/version.php" ]; then
	if ! grep -qF "\$wp_version = '$WP_VERSION'" "$SITE/wp-includes/version.php"; then
		echo "Another version of WordPress is in $SITE. Remove it first." >&2
		exit 1
	fi
	echo "WordPress $WP_VERSION is already in $SITE"
else
	echo "Downloading WordPress ${WP_VERSION}…"
	curl -fsSL "https://wordpress.org/wordpress-${WP_VERSION}.zip" -o "$E2E_DIR/wordpress.zip"
	unzip -q -o "$E2E_DIR/wordpress.zip" -d "$E2E_DIR/unzipped"
	mv "$E2E_DIR/unzipped/wordpress" "$SITE"
	rm -rf "${E2E_DIR:?}/unzipped" "${E2E_DIR:?}/wordpress.zip"
fi

cp "$HERE/config.php" "$SITE/wp-config.php"
php -r 'echo json_encode( array_combine( [ "name", "user", "pass", "host" ], array_slice( $argv, 1 ) ) );' \
	-- "$DB_NAME" "$DB_USER" "$DB_PASS" "$DB_HOST" > "$E2E_DIR/db.json"

echo "Done. Run the tests with: npm test --prefix tests/e2e"
