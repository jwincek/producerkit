<?php
/**
 * Switching optional modules off (#89).
 *
 * Three of the four own tables holding a customer's name, email and phone, and
 * each owns the only screen that shows them. The control has to be honest
 * about that and must never delete anything — those are the properties worth
 * asserting, more than the mechanics of the option.
 *
 * The boot-with-each-off cases are the reason #70 had to land first: these
 * files are only visible to the suite now that the admin is loaded
 * unconditionally.
 */

declare(strict_types=1);

namespace ProducerKit\Tests\Integration;

use WP_UnitTestCase;

use ProducerKit\Modules;

class ModuleTogglesTest extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_option( Modules\OPTION );
		parent::tear_down();
	}

	/* ── WooCommerce starts off ───────────────────────────────── */

	/**
	 * Written by the settlement module, and only once it has run with
	 * WooCommerce present. Spelled out rather than read from the module's
	 * constant, which is not loaded while the module is off; SettlementTest
	 * checks that the two agree.
	 */
	private const HAS_SETTLED = 'pkit_wc_settlement_db_version';

	public function test_a_new_site_starts_with_only_woocommerce_off(): void {
		delete_option( Modules\OPTION );
		delete_option( self::HAS_SETTLED );

		$this->assertSame( [ 'woocommerce' ], Modules\disabled() );
		$this->assertFalse( \ProducerKit\is_module_active( 'woocommerce' ) );

		foreach ( [ 'pre-order', 'commissions', 'notifications' ] as $slug ) {
			$this->assertTrue( \ProducerKit\is_module_active( $slug ), "{$slug} should still start on." );
		}
	}

	/**
	 * A store that has been taking payment must not stop because of an update.
	 */
	public function test_a_site_already_settling_through_woocommerce_keeps_it_on(): void {
		delete_option( Modules\OPTION );
		update_option( self::HAS_SETTLED, '1.0.0' );

		$this->assertSame( [], Modules\disabled() );
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );
	}

	/**
	 * An empty list is an answer, not a missing one: it is what switching the
	 * module on stores.
	 */
	public function test_a_stored_list_is_used_as_it_is(): void {
		delete_option( self::HAS_SETTLED );

		update_option( Modules\OPTION, [] );
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );

		update_option( Modules\OPTION, [ 'commissions' ] );
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );

		update_option( self::HAS_SETTLED, '1.0.0' );
		update_option( Modules\OPTION, [ 'woocommerce' ] );
		$this->assertFalse( \ProducerKit\is_module_active( 'woocommerce' ) );
	}

	/**
	 * Recorded before the modules load, so the answer cannot change later.
	 * Uninstalling removes the settlement marker but keeps this setting unless
	 * the owner asked for everything to go, and a reinstall has to find the
	 * module as it was left.
	 */
	public function test_the_starting_choice_is_recorded_once(): void {
		delete_option( Modules\OPTION );
		update_option( self::HAS_SETTLED, '1.0.0' );

		Modules\record_starting_choice();
		$this->assertSame( [], get_option( Modules\OPTION ) );

		delete_option( self::HAS_SETTLED );
		Modules\record_starting_choice();
		$this->assertSame( [], get_option( Modules\OPTION ), 'A recorded choice was overwritten.' );
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );

		$this->assertLessThan(
			has_action( 'plugins_loaded', 'ProducerKit\\boot' ),
			has_action( 'plugins_loaded', 'ProducerKit\\Modules\\record_starting_choice' ),
			'It has to be recorded before the modules load.'
		);
	}

	/**
	 * Through the real handler, since that is what turns "nothing stored" into
	 * a list, and a list that forgot WooCommerce would switch it on.
	 */
	public function test_switching_another_module_off_leaves_woocommerce_off(): void {
		delete_option( Modules\OPTION );
		delete_option( self::HAS_SETTLED );

		$this->toggle( 'commissions' );

		$this->assertFalse( \ProducerKit\is_module_active( 'commissions' ) );
		$this->assertFalse( \ProducerKit\is_module_active( 'woocommerce' ) );
	}

	public function test_woocommerce_can_be_switched_on_and_stays_on(): void {
		delete_option( Modules\OPTION );
		delete_option( self::HAS_SETTLED );

		$this->toggle( 'woocommerce' );
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );

		Modules\record_starting_choice();
		$this->assertTrue( \ProducerKit\is_module_active( 'woocommerce' ) );
	}

	/**
	 * Off by default is only fair if the owner can find out what it is for.
	 */
	public function test_the_dashboard_says_what_the_module_is_for_while_it_is_off(): void {
		delete_option( Modules\OPTION );
		delete_option( self::HAS_SETTLED );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$offer = Modules\offer( 'woocommerce' );
		$this->assertStringContainsString( 'WooCommerce', $offer );
		$this->assertStringContainsString( esc_html( $offer ), $this->dashboard() );

		update_option( Modules\OPTION, [] );
		$this->assertStringNotContainsString( esc_html( $offer ), $this->dashboard() );
	}

	private function dashboard(): string {
		ob_start();
		\ProducerKit\Admin\render_dashboard();
		return (string) ob_get_clean();
	}

	/**
	 * Press the dashboard's button for one module.
	 */
	private function toggle( string $slug ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Core looks for updates on admin_init, and says so in a warning when
		// wordpress.org is slow to answer. Nothing here is about that.
		foreach ( [ 'core', 'plugins', 'themes' ] as $what ) {
			remove_action( 'admin_init', "_maybe_update_{$what}" );
		}

		// admin_init has listeners in core that object to running anywhere else.
		set_current_screen( 'dashboard' );

		$_GET['pkit_module'] = $slug;
		$_GET['_wpnonce']    = wp_create_nonce( 'pkit_module_' . $slug );

		// The handler redirects and exits, so stop it at the redirect.
		$stop = static function (): void {
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			do_action( 'admin_init' );
			$this->fail( 'The switch did nothing.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
			unset( $_GET['pkit_module'], $_GET['_wpnonce'] );
		}
	}

	/* ── The switches ─────────────────────────────────────────── */

	/**
	 * Only the four. Producer Profiles especially is a vocabulary switch, not
	 * a feature: turning it off reverts every word on a pottery site.
	 */
	public function test_only_low_coupling_modules_are_offered(): void {
		$this->assertSame(
			[ 'pre-order', 'commissions', 'notifications', 'woocommerce' ],
			Modules\toggleable()
		);

		foreach ( [ 'core', 'producer-profiles', 'availability-board', 'event-manager', 'location-status' ] as $slug ) {
			$this->assertNotContains( $slug, Modules\toggleable(), "{$slug} must not be toggleable." );
		}
	}

	public function test_a_disabled_module_drops_out_of_the_active_list(): void {
		$this->assertContains( 'pre-order', \ProducerKit\get_active_modules() );

		update_option( Modules\OPTION, [ 'pre-order' ] );

		$this->assertNotContains( 'pre-order', \ProducerKit\get_active_modules() );
		$this->assertFalse( \ProducerKit\is_module_active( 'pre-order' ) );
	}

	/**
	 * Code beats a click: a site with its own filter is not overridden by the
	 * dashboard, so the documented extension point keeps working.
	 */
	public function test_a_later_filter_still_wins_over_the_option(): void {
		update_option( Modules\OPTION, [ 'commissions' ] );

		$restore = static function ( array $active ): array {
			$active[] = 'commissions';
			return array_values( array_unique( $active ) );
		};

		add_filter( 'pkit_active_modules', $restore, 20 );

		$this->assertContains( 'commissions', \ProducerKit\get_active_modules() );

		remove_filter( 'pkit_active_modules', $restore, 20 );
	}

	/**
	 * A required module can never be switched off, whatever is in the option.
	 */
	public function test_core_survives_a_tampered_option(): void {
		update_option( Modules\OPTION, [ 'core', 'producer-profiles', 'pre-order' ] );

		$active = \ProducerKit\get_active_modules();

		$this->assertContains( 'core', $active );
		// Not toggleable, so the option must not reach it either.
		$this->assertContains( 'producer-profiles', $active );
		$this->assertNotContains( 'pre-order', $active );
	}

	/**
	 * The warning has to be built from real data, or it is decoration.
	 */
	public function test_usage_reports_a_page_that_would_go_blank(): void {
		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:producerkit/preorder-form /-->',
			]
		);

		$usage = Modules\usage( 'pre-order' );

		$this->assertNotEmpty( $usage['lines'] );
		$this->assertStringContainsString( 'render nothing', implode( ' ', $usage['lines'] ) );
	}

	/**
	 * One that is packed and waiting still has to be collected.
	 */
	public function test_an_order_ready_to_collect_has_not_been_collected(): void {
		global $wpdb;

		\ProducerKit\PreOrder\Orders\create_table();
		foreach ( \ProducerKit\PreOrder\Orders\valid_statuses() as $status ) {
			$wpdb->insert(
				\ProducerKit\PreOrder\Orders\table_name(),
				[
					'token'       => wp_generate_password( 32, false ),
					'name'        => 'Pat',
					'pickup_date' => gmdate( 'Y-m-d' ),
					'items'       => '[]',
					'status'      => $status,
				]
			);
		}

		$this->assertSame( '5 orders, 3 still to collect', Modules\usage( 'pre-order' )['lines'][0] );
	}

	public function test_usage_is_quiet_when_nothing_depends_on_it(): void {
		$usage = Modules\usage( 'pre-order' );

		$this->assertSame( [], $usage['lines'] );
		$this->assertFalse( $usage['holds_data'] );
	}

	/**
	 * Switching off must not touch the data. This is the promise the notice
	 * makes in as many words.
	 */
	public function test_switching_off_deletes_nothing(): void {
		global $wpdb;

		if ( ! function_exists( '\\ProducerKit\\PreOrder\\Orders\\table_name' ) ) {
			$this->markTestSkipped( 'Pre-order module not loaded.' );
		}

		$table  = \ProducerKit\PreOrder\Orders\table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table name, counted in a test.
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		update_option( Modules\OPTION, [ 'pre-order' ] );

		$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$this->assertSame( $before, $after, 'Switching a module off changed its table.' );
		$this->assertNotFalse(
			$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ),
			'Switching a module off dropped its table.'
		);
	}

	/**
	 * The reason #70 came first: with each of the four off, the plugin still
	 * has to boot and its screens still have to render.
	 *
	 * @dataProvider toggleable_modules
	 */
	public function test_the_dashboard_survives_each_module_being_off( string $slug ): void {
		update_option( Modules\OPTION, [ $slug ] );

		$this->assertNotContains( $slug, \ProducerKit\get_active_modules() );

		// The dashboard reads every module's usage while rendering.
		foreach ( Modules\toggleable() as $other ) {
			$usage = Modules\usage( $other );
			$this->assertIsArray( $usage['lines'], "usage({$other}) broke with {$slug} off." );
		}

		// And the guide, which resolves vocabulary from several modules.
		$this->assertNotSame( '', \ProducerKit\Guide\html(), "The guide broke with {$slug} off." );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function toggleable_modules(): array {
		return [
			'pre-order'     => [ 'pre-order' ],
			'commissions'   => [ 'commissions' ],
			'notifications' => [ 'notifications' ],
			'woocommerce'   => [ 'woocommerce' ],
		];
	}
}
