<?php
/**
 * What happens to personal data when the thing it belongs to goes away.
 *
 * These rows hold names, email addresses and phone numbers. Left behind they
 * point at a post id that no longer exists, are invisible in every admin
 * screen, and outlive the event or location indefinitely.
 */

declare(strict_types=1);

use ProducerKit\EventManager\RSVP;
use ProducerKit\PreOrder\Orders;

final class DataRetentionTest extends WP_UnitTestCase {

	/* ── RSVPs follow their event ─────────────────────────────── */

	public function test_deleting_an_event_removes_its_rsvps(): void {
		global $wpdb;

		$event = $this->an_event();
		$this->assertNotWPError(
			RSVP\add_rsvp(
				[
					'event_id' => $event,
					'name'     => 'Jimmy',
				]
			)
		);

		$table = RSVP\table_name();
		$count = static fn (): int => (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE event_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event
			)
		);

		$this->assertSame( 1, $count(), 'Precondition: the RSVP is stored.' );

		wp_delete_post( $event, true );

		$this->assertSame( 0, $count(), 'Attendee names and emails must not outlive the event.' );
	}

	/**
	 * A trashed event can be restored, and its guest list should come back
	 * with it — so trashing must not delete anything.
	 */
	public function test_trashing_an_event_keeps_its_rsvps(): void {
		global $wpdb;

		$event = $this->an_event();
		RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Johnny',
			]
		);

		wp_trash_post( $event );

		$table = RSVP\table_name();
		$this->assertSame(
			1,
			(int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE event_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event
				)
			)
		);
	}

	public function test_deleting_an_unrelated_post_leaves_rsvps_alone(): void {
		global $wpdb;

		$event = $this->an_event();
		RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Jimmy',
			]
		);

		wp_delete_post( self::factory()->post->create(), true );

		$table = RSVP\table_name();
		$this->assertSame(
			1,
			(int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE event_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event
				)
			)
		);
	}

	/* ── Pre-orders follow their pickup location ──────────────── */

	public function test_deleting_a_location_removes_its_preorders(): void {
		global $wpdb;

		$location = self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
			]
		);

		$wpdb->insert(
			Orders\table_name(),
			[
				'token'       => 'tok' . wp_generate_password( 20, false ),
				'location_id' => $location,
				'name'        => 'Dana',
				'email'       => 'dana@example.com',
				'pickup_date' => gmdate( 'Y-m-d' ),
				'status'      => 'pending',
				'items'       => '[]',
			]
		);

		$table = Orders\table_name();
		$count = static fn (): int => (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE location_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location
			)
		);

		$this->assertSame( 1, $count() );

		wp_delete_post( $location, true );

		$this->assertSame( 0, $count(), 'An order that cannot be collected should not keep the customer on file.' );
	}

	/* ── Uninstall ────────────────────────────────────────────── */

	public function test_uninstall_is_gated_and_defaults_to_keeping_content(): void {
		$this->assertFalse(
			(bool) get_option( 'pkit_delete_data_on_uninstall' ),
			'Deleting a plugin to troubleshoot must not destroy a catalogue by default.'
		);
	}

	/**
	 * Every identifier uninstall.php removes should be one the plugin really
	 * creates — a stale name there deletes nothing and hides the fact.
	 */
	public function test_uninstall_names_only_real_tables(): void {
		global $wpdb;

		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );

		// Deliberately not matched against the loop's syntax — an earlier
		// version of this test pinned the variable name and broke when it was
		// renamed, which told us nothing about whether the list was right.
		foreach ( [ 'pkit_availability', 'pkit_rsvps', 'pkit_preorders', 'pkit_commissions' ] as $table ) {
			$this->assertStringContainsString(
				"'{$table}'",
				$source,
				"uninstall.php should name {$table}."
			);

			$name = $wpdb->prefix . $table;
			$this->assertSame(
				$name,
				$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ),
				"uninstall.php names {$table}, so the plugin must really create it."
			);
		}
	}

	public function test_uninstall_refuses_to_run_outside_wordpress(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );

		$this->assertStringContainsString(
			"defined( 'WP_UNINSTALL_PLUGIN' ) || exit;",
			$source,
			'Without the guard the file is a remotely reachable script that drops tables.'
		);
	}

	/**
	 * The kept-content path: what goes regardless, and what stays for a
	 * reinstall to pick up again.
	 */
	public function test_uninstall_always_removes_bookkeeping(): void {
		update_option( 'pkit_meta_key_version', 2 );
		update_option( 'pkit_wc_settlement_db_version', '1.0.0' );
		update_option( 'pkit_disabled_modules', [ 'commissions' ] );

		$producer = self::factory()->user->create();
		update_user_meta( $producer, 'pkit_producer_name', 'Hilltop Honey' );

		$product = self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );

		$this->run_uninstall();

		$this->assertFalse( get_option( 'pkit_meta_key_version' ), 'A schema version means nothing without the plugin.' );
		$this->assertFalse( get_option( 'pkit_wc_settlement_db_version' ), 'A schema version means nothing without the plugin.' );

		$this->assertSame( [ 'commissions' ], get_option( 'pkit_disabled_modules' ), 'Settings stay unless deletion was asked for.' );
		$this->assertSame( 'Hilltop Honey', get_user_meta( $producer, 'pkit_producer_name', true ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $product ) );
	}

	/**
	 * WordPress writes a {taxonomy}_children option for every hierarchical
	 * taxonomy. Nothing in the plugin calls update_option() for it, so the
	 * validator cannot see it; only running uninstall shows it left behind.
	 */
	public function test_uninstall_removes_the_term_hierarchy_cache(): void {
		$hierarchical = array_filter(
			get_taxonomies( [ 'hierarchical' => true ] ),
			static fn ( string $taxonomy ): bool => str_starts_with( $taxonomy, 'pkit_' )
		);

		$this->assertNotEmpty( $hierarchical, 'Precondition: the plugin registers hierarchical taxonomies.' );

		foreach ( $hierarchical as $taxonomy ) {
			$parent = self::factory()->term->create( [ 'taxonomy' => $taxonomy ] );
			self::factory()->term->create(
				[
					'taxonomy' => $taxonomy,
					'parent'   => $parent,
				]
			);
			_get_term_hierarchy( $taxonomy );

			$this->assertIsArray( get_option( "{$taxonomy}_children" ), "Precondition: WordPress cached {$taxonomy}'s hierarchy." );
		}

		$this->run_uninstall();

		foreach ( $hierarchical as $taxonomy ) {
			$this->assertFalse( get_option( "{$taxonomy}_children" ), "{$taxonomy}_children should not outlive the plugin." );
		}
	}

	/**
	 * What was noted on the shop's own products and orders goes too, and the
	 * products and orders stay.
	 */
	public function test_uninstall_on_request_clears_its_notes_from_the_shop(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i ( meta_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_item_id BIGINT UNSIGNED, meta_key VARCHAR(255), meta_value LONGTEXT )', $table ) );
		foreach ( [
			'_pkit_made' => '2',
			'_qty'       => '3',
		] as $key => $value ) {
			$wpdb->insert(
				$table,
				[
					'order_item_id' => 1,
					'meta_key'      => $key,
					'meta_value'    => $value,
				]
			);
		}

		// Made temporary by the test suite, and SHOW TABLES leaves those out.
		add_filter(
			'query',
			static fn ( string $query ): string => str_starts_with( $query, 'SHOW TABLES LIKE' ) && str_contains( $query, 'order' ) && str_contains( $query, 'itemmeta' )
				? "SELECT '{$table}'"
				: $query
		);

		$shop_product = self::factory()->post->create( [ 'post_type' => 'post' ] );
		update_post_meta( $shop_product, '_pkit_off_make_list', '1' );

		$this->run_uninstall();
		$this->assertSame( '1', get_post_meta( $shop_product, '_pkit_off_make_list', true ), 'Kept unless deletion was asked for.' );
		$this->assertCount( 2, $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ) ) );

		update_option( 'pkit_delete_data_on_uninstall', 1 );
		$this->run_uninstall();

		$this->assertSame( '', get_post_meta( $shop_product, '_pkit_off_make_list', true ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $shop_product ) );
		$this->assertSame( [ '_qty' ], $wpdb->get_col( $wpdb->prepare( 'SELECT meta_key FROM %i', $table ) ) );
	}

	/**
	 * Asking for content to go on uninstall has to reach the terms: the site's
	 * own, and the vocabulary a producer profile seeded.
	 */
	public function test_uninstall_on_request_removes_terms(): void {
		global $wpdb;

		update_option( 'pkit_delete_data_on_uninstall', 1 );

		$parent = self::factory()->term->create( [ 'taxonomy' => 'pkit_product_type' ] );
		$child  = self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'parent'   => $parent,
			]
		);
		$season = self::factory()->term->create( [ 'taxonomy' => 'pkit_season' ] );
		// An ordinary post, so the relationship can only go with the term.
		$tagged = self::factory()->post->create( [ 'post_type' => 'post' ] );
		wp_set_object_terms( $tagged, [ $child ], 'pkit_product_type' );

		$count = static fn (): int => (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE 'pkit\\_%'"
		);

		$this->assertGreaterThanOrEqual( 3, $count(), 'Precondition: terms exist in the plugin taxonomies.' );

		$this->run_uninstall();

		$this->assertSame( 0, $count(), 'Every term in a plugin taxonomy should go when deletion was asked for.' );
		$this->assertNull( get_term( $season ), 'The term row itself should go, not just its taxonomy link.' );
		$this->assertSame( [], wp_get_object_terms( $tagged, 'pkit_product_type', [ 'fields' => 'ids' ] ), 'No relationship should point at a deleted term.' );
		$this->assertFalse( get_option( 'pkit_product_type_children' ), 'Emptying a taxonomy must not rebuild its hierarchy cache.' );
	}

	/**
	 * Registration is the source of truth for what uninstall has to reach.
	 * A post type or taxonomy added later without touching uninstall.php
	 * would otherwise keep its content forever, whatever the site asked for.
	 */
	public function test_uninstall_names_every_registered_post_type_and_taxonomy(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );

		$registered = array_filter(
			array_merge( array_values( get_post_types() ), array_values( get_taxonomies() ) ),
			static fn ( string $name ): bool => str_starts_with( $name, 'pkit_' )
		);

		$this->assertGreaterThanOrEqual( 7, count( $registered ), 'Precondition: four post types and at least three taxonomies.' );

		foreach ( $registered as $name ) {
			$this->assertStringContainsString( "'{$name}'", $source, "{$name} is registered but uninstall.php never names it." );
		}
	}

	/**
	 * The record of which default terms were given out describes the terms, so
	 * it shares their fate. Removed on its own, a reinstall would bring back
	 * every one the owner had deleted.
	 */
	public function test_uninstall_keeps_the_seeded_record_as_long_as_the_terms(): void {
		$record = [ 'pkit_product_type' => [ 'Mug' ] ];
		update_option( 'pkit_seeded_terms', $record );

		delete_option( 'pkit_delete_data_on_uninstall' );
		$this->run_uninstall();
		$this->assertSame( $record, get_option( 'pkit_seeded_terms' ) );

		update_option( 'pkit_delete_data_on_uninstall', 1 );
		$this->run_uninstall();
		$this->assertFalse( get_option( 'pkit_seeded_terms' ) );
	}

	/**
	 * The deletion path has to reach every setting, including per-person ones.
	 */
	public function test_uninstall_on_request_removes_settings_and_user_meta(): void {
		update_option( 'pkit_delete_data_on_uninstall', 1 );
		update_option( 'pkit_disabled_modules', [ 'commissions' ] );
		update_option( 'pkit_offered_pages', [ 'catalog' ] );
		update_option( 'pkit_commission_deposit_percent', 50.0 );
		update_option( 'pkit_commission_terms', [ 'revisions' => 2 ] );
		update_option( 'pkit_commission_budgets', [ 'usual' => [ 25 ] ] );
		update_option( 'pkit_style', 'professional' );

		$producer = self::factory()->user->create();
		update_user_meta( $producer, 'pkit_producer_name', 'Hilltop Honey' );
		update_user_meta( $producer, 'pkit_producer_profile', 'potter' );

		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_post_meta( $page, '_pkit_generated_page', 'catalog' );

		$this->run_uninstall();

		$this->assertFalse( get_option( 'pkit_disabled_modules' ) );
		$this->assertFalse( get_option( 'pkit_offered_pages' ) );
		$this->assertFalse( get_option( 'pkit_commission_deposit_percent' ) );
		$this->assertFalse( get_option( 'pkit_commission_terms' ) );
		$this->assertFalse( get_option( 'pkit_commission_budgets' ) );
		$this->assertFalse( get_option( 'pkit_style' ) );
		$this->assertSame( '', get_user_meta( $producer, 'pkit_producer_name', true ) );
		$this->assertSame( '', get_user_meta( $producer, 'pkit_producer_profile', true ) );

		$this->assertInstanceOf( WP_Post::class, get_post( $page ), 'A generated page is an ordinary page by now, and may have been edited.' );
		$this->assertSame( '', get_post_meta( $page, '_pkit_generated_page', true ), 'The marker should not outlive the plugin that set it.' );
	}

	/**
	 * What strangers sent in is customers' data, and goes with the rest of it.
	 */
	public function test_files_sent_with_requests_go_only_with_the_requests(): void {
		$uploads = get_temp_dir() . 'pkit-' . wp_generate_password( 12, false );
		add_filter( 'upload_dir', fn ( array $dirs ): array => array_merge( $dirs, [ 'basedir' => $uploads ] ), 1 );
		\ProducerKit\Commissions\Files\prepare_folder();
		file_put_contents( $uploads . '/producerkit-requests/abc', 'x' );
		file_put_contents( $uploads . '/somebody-elses.jpg', 'x' );

		update_option( 'pkit_delete_data_on_uninstall', 0 );
		$this->run_uninstall();
		$this->assertFileExists( $uploads . '/producerkit-requests/abc' );
		$this->assertFalse( wp_next_scheduled( 'pkit_request_files_cleanup' ) );

		update_option( 'pkit_delete_data_on_uninstall', 1 );
		$this->run_uninstall();
		$this->assertDirectoryDoesNotExist( $uploads . '/producerkit-requests' );
		$this->assertFileExists( $uploads . '/somebody-elses.jpg' );

		unlink( $uploads . '/somebody-elses.jpg' );
		rmdir( $uploads );
	}

	private function an_event(): int {
		$event = self::factory()->post->create(
			[
				'post_type'   => 'pkit_event',
				'post_status' => 'publish',
			]
		);

		update_post_meta( $event, '_pkit_rsvp_enabled', 1 );

		return $event;
	}

	/**
	 * Run uninstall.php for real, under the conditions of a real uninstall.
	 *
	 * Safe inside a test: the test case rewrites DROP TABLE to DROP TEMPORARY
	 * TABLE, which leaves the real tables alone and does not commit, so every
	 * deletion rolls back with the rest of the test.
	 *
	 * During a real uninstall the plugin is not loaded, so none of its
	 * taxonomies are registered. Here they have been since init, and a test
	 * that left them registered would pass where the real thing fails (#115).
	 * They are set aside for the run and put back exactly as they were.
	 */
	private function run_uninstall(): void {
		global $wp_taxonomies;

		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'producerkit/producerkit.php' );

		$set_aside = [];
		foreach ( get_taxonomies( [], 'objects' ) as $name => $taxonomy ) {
			if ( str_starts_with( $name, 'pkit_' ) ) {
				$set_aside[ $name ] = $taxonomy;
				unregister_taxonomy( $name );
			}
		}

		try {
			// The file calls pkit_uninstall() itself, and can only be loaded once.
			if ( function_exists( 'pkit_uninstall' ) ) {
				pkit_uninstall();
			} else {
				require dirname( __DIR__, 2 ) . '/uninstall.php';
			}
		} finally {
			foreach ( $set_aside as $name => $taxonomy ) {
				$taxonomy->add_rewrite_rules();
				$taxonomy->add_hooks();
				$wp_taxonomies[ $name ] = $taxonomy; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the registrations this helper removed.
			}
		}
	}
}
