<?php
/**
 * Plugin Name:       ProducerKit
 * Plugin URI:        https://github.com/jwincek/producerkit
 * Description:       Catalog, sales locations, live availability, pickup pre-orders and events for small independent producers — farms, makers and beekeepers. Blocks and Abilities API support.
 * Version:           2.12.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * WC requires at least: 8.2
 * WC tested up to:   11.4
 * Author:            Jerome Wincek
 * Author URI:        https://github.com/jwincek
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       producerkit
 * Domain Path:       /languages
 */

declare(strict_types=1);

namespace ProducerKit;

defined( 'ABSPATH' ) || exit;

const VERSION    = '2.12.0';
const PLUGIN_DIR = __DIR__;
const PREFIX     = 'pkit';

/**
 * The oldest PHP this plugin's code can be parsed by.
 *
 * Kept in step with the "Requires PHP" header above by check 14 in
 * bin/validate-config.php, because two numbers that must agree and are never
 * compared will eventually disagree.
 */
const MINIMUM_PHP = '8.1';

/* ───────────────────────────────────────────────
 * Version guard
 * ─────────────────────────────────────────────── */

/*
 * WordPress honours "Requires PHP" when a plugin is activated through the
 * admin, and not otherwise. Replace the files in place — an FTP upload over an
 * existing install, a host-level sync, a restored backup — and nothing checks
 * anything: the next request simply fatals.
 *
 * That is not hypothetical. A live install on a host whose web PHP was 7.x
 * while its control panel reported 8.4 went white with
 * "unexpected '=>' (T_DOUBLE_ARROW)" — a match expression in
 * modules/core/includes/meta-fields.php, which is PHP 8.0 syntax, read by a
 * PHP 7 parser. The owner had no way to tell from that what was wrong, or even
 * which plugin caused it.
 *
 * So: bail before requiring anything, and say so. Everything above this point
 * is deliberately syntax PHP 7 can parse, which is what makes the guard
 * reachable — that fatal happened in a file this one loads, so this file
 * itself parsed fine. Nothing below can be relied on to, which is why the
 * guard lives here and not in an include.
 *
 * The plugin's data is untouched: its post types simply never register, so the
 * content is invisible until PHP is fixed rather than gone.
 */
if ( version_compare( PHP_VERSION, MINIMUM_PHP, '<' ) ) {

	add_action(
		'admin_notices',
		function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			echo '<div class="notice notice-error"><p>';
			printf(
				/* translators: 1: required PHP version. 2: the PHP version this site is running. */
				esc_html__( 'ProducerKit needs PHP %1$s or newer and this site is running PHP %2$s, so it has not loaded. Your content is safe and will reappear once PHP is updated.', 'producerkit' ),
				esc_html( MINIMUM_PHP ),
				esc_html( PHP_VERSION )
			);
			echo '</p><p>';
			esc_html_e( 'If your host says you are already on a newer version, check the setting for this specific domain — the command line and the web server are often configured separately.', 'producerkit' );
			echo '</p></div>';
		}
	);

	return;
}

/* ───────────────────────────────────────────────
 * Module registry
 *
 * Each module has a slug, a label (for future admin UI),
 * and a bootstrap file. The core module is always loaded.
 * Feature modules can be toggled via the
 * 'pkit_active_modules' filter.
 * ─────────────────────────────────────────────── */

/**
 * Human-readable module labels, translated on demand.
 *
 * Kept separate from get_registered_modules() so that boot() — which
 * runs at plugins_loaded, before translations may load — never triggers
 * WordPress 6.7's just-in-time textdomain notice.
 *
 * @return array<string, string>
 */
function get_module_labels(): array {
	return [
		'core'               => __( 'Core Data Layer', 'producerkit' ),
		'producer-profiles'  => __( 'Producer Profiles', 'producerkit' ),
		'location-status'    => __( 'Location Status', 'producerkit' ),
		'availability-board' => __( 'Availability Board', 'producerkit' ),
		'event-manager'      => __( 'Event Manager', 'producerkit' ),
		'notifications'      => __( 'Notifications', 'producerkit' ),
		'pre-order'          => __( 'Pre-Orders', 'producerkit' ),
		'commissions'        => __( 'Commissions', 'producerkit' ),
		'woocommerce'        => __( 'WooCommerce Settlement', 'producerkit' ),
	];
}

function get_registered_modules(): array {
	return [
		'core'               => [
			'bootstrap' => PLUGIN_DIR . '/modules/core/bootstrap.php',
			'required'  => true,
		],
		'producer-profiles'  => [
			'bootstrap' => PLUGIN_DIR . '/modules/producer-profiles/bootstrap.php',
			'required'  => false,
		],
		'location-status'    => [
			'bootstrap' => PLUGIN_DIR . '/modules/location-status/bootstrap.php',
			'required'  => false,
		],
		'availability-board' => [
			'bootstrap' => PLUGIN_DIR . '/modules/availability-board/bootstrap.php',
			'required'  => false,
		],
		'event-manager'      => [
			'bootstrap' => PLUGIN_DIR . '/modules/event-manager/bootstrap.php',
			'required'  => false,
		],
		'notifications'      => [
			'bootstrap' => PLUGIN_DIR . '/modules/notifications/bootstrap.php',
			'required'  => false,
		],
		'pre-order'          => [
			'bootstrap' => PLUGIN_DIR . '/modules/pre-order/bootstrap.php',
			'required'  => false,
		],
		'commissions'        => [
			'bootstrap' => PLUGIN_DIR . '/modules/commissions/bootstrap.php',
			'required'  => false,
		],
		'woocommerce'        => [
			'bootstrap' => PLUGIN_DIR . '/modules/woocommerce/bootstrap.php',
			'required'  => false,
		],
		// Future modules:
		// 'grain-stories' => [ ... ],
	];
}

/**
 * Get the list of currently active module slugs.
 *
 * Every registered module, less the ones switched off on the dashboard (see
 * includes/modules.php, where WooCommerce starts off). Can be filtered to
 * disable specific features without deactivating the plugin.
 *
 * @return string[]
 */
function get_active_modules(): array {
	$registered = get_registered_modules();
	$defaults   = array_keys( $registered );

	/** @var string[] $active */
	$active = apply_filters( 'pkit_active_modules', $defaults );

	// Ensure required modules are always loaded.
	foreach ( $registered as $slug => $config ) {
		if ( $config['required'] && ! in_array( $slug, $active, true ) ) {
			array_unshift( $active, $slug );
		}
	}

	return $active;
}

/**
 * Check whether a module is active.
 */
function is_module_active( string $slug ): bool {
	return in_array( $slug, get_active_modules(), true );
}

/* ───────────────────────────────────────────────
 * Boot
 * ─────────────────────────────────────────────── */

/**
 * Load active modules.
 */
function boot(): void {
	$registered = get_registered_modules();
	$active     = get_active_modules();

	foreach ( $active as $slug ) {
		if ( isset( $registered[ $slug ] ) && file_exists( $registered[ $slug ]['bootstrap'] ) ) {
			require_once $registered[ $slug ]['bootstrap'];
		}
	}
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\\boot', 5 );

/* ───────────────────────────────────────────────
 * Admin dashboard
 * ─────────────────────────────────────────────── */

// Loaded unconditionally, and gated on their hooks instead.
//
// These register admin_menu, admin_init, admin_post_* and the user-profile
// hooks, none of which fire outside the admin — so the guard bought nothing at
// runtime and cost the whole surface its test coverage: is_admin() is false
// under PHPUnit, so none of this was ever loaded when the suite ran. A
// dashboard that could not be reached by clicking shipped that way (#67), and
// so did sample-data removal that deleted more than sample data (#69).
//
// Loading them in tests by some other path would be worse than not testing
// them: the test would exercise a load order production never uses. See #70.
require_once PLUGIN_DIR . '/includes/admin-assets.php';
require_once PLUGIN_DIR . '/includes/admin-dashboard.php';
require_once PLUGIN_DIR . '/includes/sample-data.php';
require_once PLUGIN_DIR . '/includes/default-pages.php';
require_once PLUGIN_DIR . '/includes/admin-guide.php';

// Sample data markers load on both front and admin.
require_once PLUGIN_DIR . '/includes/modules.php';
require_once PLUGIN_DIR . '/includes/guide.php';
require_once PLUGIN_DIR . '/includes/styles.php';
require_once PLUGIN_DIR . '/includes/sample-data-markers.php';

// Data migrations. Front and admin both, since a site may be reached by a
// front-end request first and the renamed keys have to be in place either way.
require_once PLUGIN_DIR . '/includes/upgrade.php';

/* ───────────────────────────────────────────────
 * Block registration (all blocks, flat directory)
 * ─────────────────────────────────────────────── */

/**
 * Register the stylesheets that are not one block's own.
 *
 * `pkit-shared` holds every color, corner and shadow the blocks use, so a
 * block.json asks for it by name beside its own style.css. A name has to be
 * registered before it is asked for, which is why this runs first below. The
 * style chosen for the site is printed after it.
 */
function register_shared_styles(): void {
	wp_register_style( 'pkit-shared', plugins_url( 'assets/css/shared.css', __FILE__ ), [], VERSION );
	wp_register_style( 'pkit-single', plugins_url( 'assets/css/single.css', __FILE__ ), [ 'pkit-shared' ], VERSION );
	wp_register_style( 'pkit-rsvp', plugins_url( 'assets/css/rsvp.css', __FILE__ ), [ 'pkit-shared' ], VERSION );
	wp_register_style( 'pkit-whole-picture', plugins_url( 'assets/css/whole-picture.css', __FILE__ ), [], VERSION );

	// Small stylesheets with a known path are printed into the page rather than
	// fetched, as WordPress already does for each block's own.
	wp_style_add_data( 'pkit-shared', 'path', PLUGIN_DIR . '/assets/css/shared.css' );
	wp_style_add_data( 'pkit-single', 'path', PLUGIN_DIR . '/assets/css/single.css' );
	wp_style_add_data( 'pkit-rsvp', 'path', PLUGIN_DIR . '/assets/css/rsvp.css' );
	wp_style_add_data( 'pkit-whole-picture', 'path', PLUGIN_DIR . '/assets/css/whole-picture.css' );

	Styles\apply();
}

/**
 * Register the editor controls the blocks share.
 *
 * Not one block's own, so no block.json can bring it: each block's
 * index.asset.php asks for it by this name.
 */
function register_block_controls(): void {
	wp_register_script(
		'pkit-block-controls',
		plugins_url( 'assets/js/editor-block-controls.js', __FILE__ ),
		[ 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-html-entities', 'wp-i18n' ],
		VERSION,
		true
	);
	wp_set_script_translations( 'pkit-block-controls', 'producerkit' );
}

add_action(
	'init',
	function (): void {
		register_shared_styles();
		register_block_controls();

		$blocks_dir = PLUGIN_DIR . '/blocks';

		foreach ( glob( $blocks_dir . '/*/block.json' ) as $block_json ) {
			$type = register_block_type( dirname( $block_json ) );

			if ( ! $type instanceof \WP_Block_Type ) {
				continue;
			}

			// Script modules do not get their translations from
			// wp_set_script_translations() — that only covers classic scripts,
			// which is why the availability board's footer reverted to English
			// the moment anyone touched a filter. WP 7.0 added this; it loads
			// the module's .json from our own languages directory and calls
			// wp.i18n.setLocaleData(), so the module can use the global
			// wp.i18n with real plural rules rather than a guess.
			if ( ! function_exists( 'wp_set_script_module_translations' ) ) {
				continue;
			}

			foreach ( (array) ( $type->view_script_module_ids ?? [] ) as $module_id ) {
				wp_set_script_module_translations( $module_id, 'producerkit', PLUGIN_DIR . '/languages' );
			}
		}
	}
);

/* ───────────────────────────────────────────────
 * Front-end QR support (bundled qrcode-generator, MIT)
 *
 * Registered here, enqueued on demand by blocks that render a
 * [data-pkit-qr] container (e.g. location-info with showQR on).
 * ─────────────────────────────────────────────── */

function register_qr_scripts(): void {
	wp_register_script(
		'pkit-qrcode-vendor',
		plugins_url( 'assets/js/vendor/qrcode.js', __FILE__ ),
		[],
		VERSION,
		true,
	);
	wp_register_script(
		'pkit-qr',
		plugins_url( 'assets/js/pkit-qr.js', __FILE__ ),
		[ 'pkit-qrcode-vendor' ],
		VERSION,
		true,
	);
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\register_qr_scripts' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\register_qr_scripts' );

/* ───────────────────────────────────────────────
 * WooCommerce feature compatibility
 * ─────────────────────────────────────────────── */

/**
 * Declare compatibility with WooCommerce's optional features.
 *
 * WooCommerce treats silence as incompatibility. An undeclared active plugin
 * does not merely earn a warning: FeaturesController disables the HPOS radio
 * outright, so the store cannot turn High-Performance Order Storage on at all
 * while this plugin is active. Both claims below are true today —
 *
 *   custom_order_tables  Nothing here reads or writes order storage directly.
 *                        The settlement module keeps its own order_id mapping
 *                        in its own table, and the checkout module goes
 *                        through $order CRUD, both of which are storage
 *                        agnostic. The one update_post_meta() call in that
 *                        module is on a product, which is still a post.
 *
 *   cart_checkout_blocks The four woocommerce_order_status_* transitions are
 *                        the entire integration surface. Nothing hooks the
 *                        cart, registers a gateway, or adds checkout fields,
 *                        so there is nothing for the block checkout to break.
 *                        Payment goes through an order's own pay-for-order
 *                        URL rather than the cart, which sidesteps the
 *                        classic/blocks split entirely.
 *
 * Declared unconditionally rather than from the WooCommerce module, which is
 * optional: a site that has switched that module off integrates with nothing
 * and is trivially compatible, and must not be blocking HPOS either.
 *
 * declare_compatibility() insists on being called inside
 * before_woocommerce_init and returns false with a _doing_it_wrong() notice
 * anywhere else, so the hook is not decorative.
 */
add_action(
	'before_woocommerce_init',
	function (): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		foreach ( [ 'custom_order_tables', 'cart_checkout_blocks' ] as $feature ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, __FILE__, true );
		}
	}
);

/* ───────────────────────────────────────────────
 * Block category
 * ─────────────────────────────────────────────── */

add_filter(
	'block_categories_all',
	function ( array $categories ): array {
		array_unshift(
			$categories,
			[
				'slug'  => 'producerkit',
				'title' => __( 'ProducerKit', 'producerkit' ),
				'icon'  => 'store',
			]
		);
		return $categories;
	}
);

/* ───────────────────────────────────────────────
 * Editor settings (shared across all blocks)
 * ─────────────────────────────────────────────── */

add_action(
	'enqueue_block_editor_assets',
	function (): void {
		wp_add_inline_script(
			'wp-blocks',
			sprintf(
				'window.pkitSettings = %s;',
				wp_json_encode(
					[
						'restBase'       => esc_url_raw( rest_url( 'producerkit/v1' ) ),
						'nonce'          => wp_create_nonce( 'wp_rest' ),
						'pluginUrl'      => plugins_url( '', __FILE__ ),
						'activeModules'  => get_active_modules(),
						'locationTypes'  => array_map(
							static fn ( string $type, string $name ): array => [
								'value' => $type,
								'label' => $name,
							],
							array_keys( Core\Locations\types() ),
							Core\Locations\types()
						),
						// Distinct from the module being active: a site can have
						// the module switched on with WooCommerce uninstalled,
						// in which case its bootstrap returns early and any
						// payment control would be inert.
						'hasWooCommerce' => class_exists( '\\WooCommerce' ),
						// And distinct again from being able to charge: a new
						// store has no payment method switched on.
						'takesPayments'  => function_exists( '\\ProducerKit\\WooCommerce\\Checkout\\can_take_payment' )
							&& \ProducerKit\WooCommerce\Checkout\can_take_payment(),
						// Whether the Online Shop panel may offer to create the
						// product, and what it would copy.
						'newShopProduct' => function_exists( '\\ProducerKit\\WooCommerce\\CreateProduct\\for_editor' )
							? \ProducerKit\WooCommerce\CreateProduct\for_editor()
							: null,
						// What this trade calls a quote-then-make job, so the
						// request form's placeholder does not tell a beekeeper
						// to "commission a piece".
						'requestWords'   => function_exists( '\\ProducerKit\\Commissions\\Vocabulary\\words' )
							? \ProducerKit\Commissions\Vocabulary\words()
							: null,
						// What the form asks about some types, since the
						// form in the editor is only a summary of itself.
						'typeQuestions'  => function_exists( '\\ProducerKit\\Commissions\\Questions\\for_editor' )
							? \ProducerKit\Commissions\Questions\for_editor()
							: [],
						// Whether this is a draft of something made for a
						// customer, who may not want it shown.
						'askFirst'       => function_exists( '\\ProducerKit\\Commissions\\Portfolio\\needs_asking' )
							&& \ProducerKit\Commissions\Portfolio\needs_asking( (int) get_the_ID() ),
						// What a location block shows when none was picked.
						'mainLocation'   => \ProducerKit\Core\Locations\main_for_editor(),
						// Trade-specific field wording. Taxonomy labels reach
						// the editor free through the REST types endpoint;
						// meta labels have no equivalent, so they ride along
						// here rather than needing a route of their own.
						'metaLabels'     => \ProducerKit\Core\MetaLabels\for_editor(),
						// The Product Grid's bindings source: which fields it
						// answers for, and what they are called.
						'productFields'  => \ProducerKit\Core\ProductFields\for_editor(),
						// And the grid itself, which PHP also writes into pages.
						'productGrid'    => \ProducerKit\Core\ProductGrid\for_editor(),
					]
				),
			),
			'before',
		);

		// The Product Grid. In every editor, because a grid can go on any page
		// or template, unlike the sidebar panels below.
		wp_enqueue_script(
			'pkit-editor-product-grid',
			plugins_url( 'assets/js/editor-product-grid.js', __FILE__ ),
			[ 'wp-blocks', 'wp-core-data', 'wp-i18n' ],
			filemtime( PLUGIN_DIR . '/assets/js/editor-product-grid.js' ),
			true,
		);
		wp_set_script_translations( 'pkit-editor-product-grid', 'producerkit' );

		// CPT-specific editor sidebar panels.
		$screen    = get_current_screen();
		$post_type = $screen->post_type ?? '';

		$scripts = [
			'pkit_location' => 'editor-location.js',
			'pkit_product'  => 'editor-product.js',
			'pkit_event'    => 'editor-event.js',
			'pkit_source'   => 'editor-source.js',
		];

		if ( isset( $scripts[ $post_type ] ) ) {
			$handle = 'pkit-editor-' . $post_type;

			wp_enqueue_script(
				$handle,
				plugins_url( 'assets/js/' . $scripts[ $post_type ], __FILE__ ),
				[ 'wp-plugins', 'wp-editor', 'wp-components', 'wp-compose', 'wp-data', 'wp-core-data', 'wp-element', 'wp-html-entities', 'wp-i18n', 'wp-api-fetch' ],
				filemtime( PLUGIN_DIR . '/assets/js/' . $scripts[ $post_type ] ),
				true,
			);

			// Without this the __() calls in these files still run but resolve
			// to themselves: wp-i18n has no catalogue registered against the
			// handle, so every sidebar label stays English however complete
			// the translation is. Blocks get the equivalent for free from
			// block.json's textdomain, which is why they need no counterpart.
			//
			// No path argument: the plugin ships no bundled translations, so
			// the domain registry resolves this to WP_LANG_DIR/plugins, which
			// is where WordPress.org delivers them.
			wp_set_script_translations( $handle, 'producerkit' );

			wp_enqueue_style(
				'pkit-editor-panels',
				plugins_url( 'assets/css/editor-panels.css', __FILE__ ),
				[ 'wp-components' ],
				(string) filemtime( PLUGIN_DIR . '/assets/css/editor-panels.css' ),
			);
		}
	}
);

/* ───────────────────────────────────────────────
 * Activation / Deactivation
 * ─────────────────────────────────────────────── */

function activate(): void {
	// Core module handles table creation.
	require_once PLUGIN_DIR . '/modules/core/bootstrap.php';
	\ProducerKit\Core\Availability\create_table();
	\ProducerKit\Core\Post_Types\register();

	// Registered here so the flush below knows their permalinks, but not
	// seeded: no other module is loaded during activation, so core would seed
	// a farm's terms on every site, and again each time one was reactivated.
	// The next admin page seeds them, with the site's own trade in force.
	add_filter( 'pkit_should_seed_terms', '__return_false', PHP_INT_MAX );
	\ProducerKit\Core\Taxonomies\register();
	remove_filter( 'pkit_should_seed_terms', '__return_false', PHP_INT_MAX );

	// Event manager RSVP table.
	require_once PLUGIN_DIR . '/modules/event-manager/includes/rsvp-table.php';
	\ProducerKit\EventManager\RSVP\create_table();

	// Pre-order table.
	require_once PLUGIN_DIR . '/modules/pre-order/includes/orders-table.php';
	\ProducerKit\PreOrder\Orders\create_table();

	// Schedule daily availability cleanup.
	\ProducerKit\Core\Availability\schedule_cleanup();

	// The event-manager module owns this one, and it is optional — a site
	// running without it has no series to top up.
	if ( function_exists( '\\ProducerKit\\EventManager\\Series\\schedule_extend' ) ) {
		\ProducerKit\EventManager\Series\schedule_extend();
	}

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );

function deactivate(): void {
	\ProducerKit\Core\Availability\unschedule_cleanup();

	if ( function_exists( '\\ProducerKit\\EventManager\\Series\\unschedule_extend' ) ) {
		\ProducerKit\EventManager\Series\unschedule_extend();
	}

	if ( function_exists( '\\ProducerKit\\Commissions\\Files\\unschedule_cleanup' ) ) {
		\ProducerKit\Commissions\Files\unschedule_cleanup();
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );
