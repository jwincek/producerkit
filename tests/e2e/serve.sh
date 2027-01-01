#!/usr/bin/env bash
###############################################################################
# Make the browser tests' site afresh, and serve it until stopped.
#
# Playwright runs this. It builds the plugin first, so what is tested is what
# ships, as it is now.
###############################################################################

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

TMPDIR="${TMPDIR:-/tmp}"
E2E_DIR="${E2E_DIR:-${TMPDIR%/}/producerkit-e2e}"
SITE="$E2E_DIR/site"
HERE="tests/e2e/site"

if [ ! -f "$E2E_DIR/db.json" ]; then
	echo "There is no site yet. Run bin/install-e2e-site.sh first." >&2
	exit 1
fi

bin/build-dist.sh > /dev/null
mkdir -p "$SITE/wp-content/mu-plugins"
rsync -a --delete build/producerkit/ "$SITE/wp-content/plugins/producerkit/"
cp "$HERE/config.php" "$SITE/wp-config.php"
cp "$HERE/mu-plugin.php" "$SITE/wp-content/mu-plugins/producerkit-e2e.php"
rsync -a --delete "$HERE/plain-theme/" "$SITE/wp-content/themes/plain-theme/"

php "$HERE/install.php" "$SITE"
php "$HERE/seed.php" "$SITE"

# From here on, whatever is in these came from the tests.
rm -rf "${E2E_DIR:?}/mail" "${E2E_DIR:?}/debug.log"

# More than one worker, because a page asks for several things at once.
export PHP_CLI_SERVER_WORKERS=8
exec php -d upload_max_filesize=10M -d post_max_size=40M \
	-S "127.0.0.1:${E2E_PORT:-8899}" -t "$SITE" "$HERE/router.php" > "$E2E_DIR/server.log" 2>&1
