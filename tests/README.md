# Tests

Three suites, the first two mirroring the plugin's module layout:

- **Unit** (`composer test:unit`) — pure helpers (price parsing, schema
  mapping, payment URL building) with WP-function stubs. No database,
  no WordPress; runs in milliseconds.
- **Integration** (`composer test:integration`) — everything else, on
  the WordPress PHPUnit test library: one test class per feature area
  (abilities, payment methods, meta sanitizers, availability table,
  pre-orders, pickup dates, harvest list, structured data). Each test
  runs in a rolled-back transaction, so nothing leaks between tests.

- **WooCommerce** (`composer test:wc`) — payments, stock, tax, editions and
  the print list against the real WooCommerce. The integration suite uses a
  stand-in for it (`woocommerce-stand-in.php`), which needs no download but
  only knows what it was told. Runs twice: with orders in WooCommerce's own
  tables, then as posts.

`composer test` runs the first two. CI runs all three, on the oldest and the
newest versions the plugin supports.

A PHP deprecation notice fails a test, wherever it comes from. PHP gives years
of notice before taking something away, and only the newest PHP mentions it.

Put a test of this plugin's own rules in the integration suite. Put it in
`tests/wc` when it depends on how WooCommerce behaves.

## One-time setup

```sh
composer install
bash bin/install-wp-tests.sh wordpress_test <db-user> <db-pass> <db-host> <wp-version>
```

The test library installs to `$TMPDIR/wordpress-tests-lib` (override
with `WP_TESTS_DIR`) and is wiped on reboot — rerun the install script
if the integration suite reports "WordPress test library not found".

The WooCommerce suite also needs WooCommerce in that throwaway core:

```sh
bash bin/install-woocommerce.sh <wc-version>
```

Or point `WC_PLUGIN_DIR` at a copy you already have; it is only read. A
WooCommerce from before PHP 8.3 fails its own way on a newer PHP.

**Local by Flywheel:** MySQL listens on a per-site socket, not
localhost. Find it and pass it as the host:

```sh
SOCK=$(find ~/Library/Application\ Support/Local/run -name mysqld.sock | head -1)
bash bin/install-wp-tests.sh wordpress_test root root "localhost:${SOCK}" 7.0
```

(If multiple Local sites are running, pick the socket whose run-id
matches this site in Local's `sites.json`.)

## Conventions

- Integration tests raise the pre-order rate limit via the
  `pkit_preorder_rate_limit` filter when a test legitimately creates
  several orders; the rate-limit test itself uses the default.
- Don't assert on block markup details beyond the load-bearing bits
  (data attributes, escaping) — markup is free to change.
- The `AbilitiesTest` class executes every read-only ability and lets
  `WP_Ability::execute()` validate output against the declared schemas;
  it is the early-warning system for core Abilities API drift.
