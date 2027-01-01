#!/usr/bin/env bash
###############################################################################
# Install WooCommerce into the throwaway WP core, for the suite in tests/wc.
#
# Run bin/install-wp-tests.sh first. This puts WooCommerce in that core's
# plugins folder, where tests/wc/bootstrap.php looks for it.
#
# Usage:
#   bin/install-woocommerce.sh <version>      # e.g. 11.4.2
#
# Honors WP_CORE_DIR, as bin/install-wp-tests.sh does.
###############################################################################

set -euo pipefail

WC_VERSION="${1:-}"

if [ -z "$WC_VERSION" ]; then
	echo "usage: $0 <version>" >&2
	exit 1
fi

TMPDIR="${TMPDIR:-/tmp}"
TMPDIR="${TMPDIR%/}"
PLUGINS="${WP_CORE_DIR:-$TMPDIR/wordpress}/wp-content/plugins"

# Never replaced: WP_CORE_DIR may point at a site somebody uses.
if [ -e "$PLUGINS/woocommerce" ]; then
	if grep -qF " * Version: $WC_VERSION" "$PLUGINS/woocommerce/woocommerce.php" 2>/dev/null; then
		echo "WooCommerce $WC_VERSION is already in $PLUGINS"
		exit 0
	fi
	echo "Another version of WooCommerce is in $PLUGINS. Remove it first." >&2
	exit 1
fi

mkdir -p "$PLUGINS"

echo "Downloading WooCommerce ${WC_VERSION}…"
curl -fsSL "https://downloads.wordpress.org/plugin/woocommerce.${WC_VERSION}.zip" -o "$TMPDIR/woocommerce.zip"
unzip -q -o "$TMPDIR/woocommerce.zip" -d "$PLUGINS"
rm -f "$TMPDIR/woocommerce.zip"

echo "Done. WooCommerce $WC_VERSION is in $PLUGINS"
