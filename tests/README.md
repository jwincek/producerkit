# Tests

Four suites, the first two mirroring the plugin's module layout:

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

- **Browser** (`npm test --prefix tests/e2e`) — the JavaScript, in Chromium,
  Firefox and WebKit, the engine inside Safari. A guest books and cancels, a
  customer orders, a client sends a file, a visitor filters, and the owner
  adds every block and fills in the editor's panels.

`composer test` runs the first two. CI runs all four, on the oldest and the
newest versions the plugin supports.

A PHP deprecation notice fails a test, wherever it comes from. PHP gives years
of notice before taking something away, and only the newest PHP mentions it.

Put a test of this plugin's own rules in the integration suite. Put it in
`tests/wc` when it depends on how WooCommerce behaves, and in `tests/e2e` when
it takes a browser to notice.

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

The browser suite has a site of its own, and its own package file:

```sh
bash bin/install-e2e-site.sh <db-name> <db-user> <db-pass> <db-host> <wp-version>
npm ci --prefix tests/e2e
( cd tests/e2e && npx playwright install )
```

The site goes in `$TMPDIR/producerkit-e2e` (override with `E2E_DIR`). Its
tables start with `pkite2e_`, and nothing else in the database is touched.

**Local by Flywheel:** MySQL listens on a per-site socket, not
localhost. Find it and pass it as the host:

```sh
SOCK=$(find ~/Library/Application\ Support/Local/run -name mysqld.sock | head -1)
bash bin/install-wp-tests.sh wordpress_test root root "localhost:${SOCK}" 7.0
```

(If multiple Local sites are running, pick the socket whose run-id
matches this site in Local's `sites.json`.)

## The browser suite

```sh
cd tests/e2e
npx playwright test --project=chromium          # one browser
npx playwright test --project=firefox rsvp      # one file in it
npx playwright test --project=chromium --headed # watch it
```

Every run builds the plugin as it ships, empties the site, fills it with
made-up data (`site/seed.php`) and serves it on port 8899 (override with
`E2E_PORT`). Nothing leaves the computer: email is written to files, where
`emailTo()` reads it, and requests to anywhere else are blocked.

A test also fails when a script throws an error, or the site answers with a
server error. The run fails if PHP logged anything at all.

- Find things the way a person does, by the words and labels on the screen.
- Tests run side by side on one site. Make the event, order or place a test
  changes, and leave the seeded ones as they are.
- Each test is a visitor of its own, so the limits on how often one visitor can
  send a form don't add up across tests.
- Add `?plain` to an address to see the page in a theme with no blocks of its
  own (`site/plain-theme`). In WordPress's themes the menu loads things our
  blocks need, which hides it when they forget to ask.
- Don't use Playwright's fake clock. WordPress's own script stops working
  under it.

## Conventions

- Integration tests raise the pre-order rate limit via the
  `pkit_preorder_rate_limit` filter when a test legitimately creates
  several orders; the rate-limit test itself uses the default.
- Don't assert on block markup details beyond the load-bearing bits
  (data attributes, escaping) — markup is free to change.
- The `AbilitiesTest` class executes every read-only ability and lets
  `WP_Ability::execute()` validate output against the declared schemas;
  it is the early-warning system for core Abilities API drift.
