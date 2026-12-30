<?php
/**
 * No trade's terms until somebody has said what the trade is.
 *
 * The default profile is a farm, so the first admin page after activation used
 * to add Produce, Bread and the four seasons before anybody was asked. Choosing
 * another trade never removes a term, so they stayed: an artist's public
 * request form offered "Produce".
 *
 * The picker made it worse. It arrived with Farm already ticked, so adding a
 * second tick gave a site that was a farm first and an artist second.
 */

declare(strict_types=1);

use ProducerKit\Core\Taxonomies;
use ProducerKit\ProducerProfiles\Admin;
use ProducerKit\ProducerProfiles\FirstRun;
use ProducerKit\ProducerProfiles\Profiles;

final class TradeTermsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		delete_option( Profiles\OPTION );
		delete_option( FirstRun\DISMISSED );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Terms are only seeded in the admin.
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		delete_option( FirstRun\DISMISSED );
		$_POST = [];
		unset( $_REQUEST['_wpnonce'], $_GET['pkit_profile'] );
		unset( $GLOBALS['current_screen'] );

		// Back to the default labels, for the tests that follow.
		Taxonomies\register();
		parent::tear_down();
	}

	/**
	 * What an admin page load does.
	 */
	private function load_admin(): void {
		Taxonomies\register();
		\ProducerKit\ProducerProfiles\Taxonomies\register();
	}

	/**
	 * @return string[]
	 */
	private function names( string $taxonomy ): array {
		return get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'names',
			]
		);
	}

	private function picker(): string {
		ob_start();
		Admin\render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Submit the form as a browser does, which sends nothing at all for a
	 * checkbox that is not ticked.
	 *
	 * @param string[]              $slugs Trades ticked.
	 * @param array<string, string> $other The rest of the form.
	 * @return string Which notice the page is told to show.
	 */
	private function save_picker( array $slugs, array $other = [] ): string {
		$_POST = $other;
		if ( $slugs ) {
			$_POST['site_profiles'] = $slugs;
		}
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'pkit_save_producer_profile' );

		// The handler ends in a redirect and exit. Stop it there.
		$sent_to = '';
		$stop    = static function ( string $location ) use ( &$sent_to ): void {
			$sent_to = $location;
			throw new RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			Admin\handle_save();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

		parse_str( (string) wp_parse_url( $sent_to, PHP_URL_QUERY ), $query );

		return (string) ( $query['pkit_profile'] ?? '' );
	}

	/* ── Seeding ───────────────────────────────────────── */

	public function test_nothing_is_seeded_before_a_trade_is_chosen(): void {
		$this->load_admin();

		$this->assertSame( [], $this->names( 'pkit_product_type' ) );
		$this->assertSame( [], $this->names( 'pkit_season' ) );
		$this->assertSame( [], $this->names( 'pkit_event_type' ) );
	}

	public function test_an_artist_gets_only_an_artists_terms(): void {
		$this->load_admin();
		update_option( Profiles\OPTION, [ 'visual-arts' ] );
		$this->load_admin();

		$this->assertContains( 'Photograph', $this->names( 'pkit_product_type' ) );
		$this->assertNotContains( 'Produce', $this->names( 'pkit_product_type' ) );
		$this->assertNotContains( 'Pizza Night', $this->names( 'pkit_event_type' ) );
		$this->assertSame( [], $this->names( 'pkit_season' ), 'A print has no growing season.' );
	}

	public function test_choosing_farm_seeds_a_farm(): void {
		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->load_admin();

		$this->assertContains( 'Produce', $this->names( 'pkit_product_type' ) );
		$this->assertContains( 'Spring', $this->names( 'pkit_season' ) );
	}

	public function test_saying_im_a_farm_on_the_prompt_seeds_a_farm(): void {
		// The dismiss button reads "I'm a farm — don't ask again", so it is an
		// answer and not only a dismissal.
		update_option( FirstRun\DISMISSED, 1 );
		$this->load_admin();

		$this->assertContains( 'Produce', $this->names( 'pkit_product_type' ) );
	}

	public function test_terms_already_there_are_left_alone(): void {
		// A site from before this change, that never answered the prompt.
		wp_insert_term( 'Produce', 'pkit_product_type' );
		$this->load_admin();

		$this->assertSame( [ 'Produce' ], $this->names( 'pkit_product_type' ) );
	}

	public function test_without_the_profiles_module_core_seeds_as_before(): void {
		remove_all_filters( 'pkit_should_seed_terms' );
		$this->load_admin();

		$this->assertContains( 'Produce', $this->names( 'pkit_product_type' ) );
	}

	/**
	 * Activate the plugin as WordPress does.
	 *
	 * The hook fires after plugins_loaded has been and gone, so only core is
	 * loaded and no profile is there to answer its filters.
	 *
	 * The table updates are skipped. MySQL commits on ALTER TABLE, which would
	 * leave this test's terms and chosen trade behind for every later one.
	 */
	private function activate(): void {
		remove_all_filters( 'pkit_should_seed_terms' );
		remove_all_filters( 'pkit_taxonomy_default_terms' );
		add_filter( 'query', static fn ( $sql ) => preg_match( '/^\s*ALTER\s/i', (string) $sql ) ? '' : $sql );

		\ProducerKit\activate();
	}

	public function test_activating_seeds_nothing(): void {
		$this->activate();

		$this->assertSame( [], $this->names( 'pkit_product_type' ) );
		$this->assertSame( [], $this->names( 'pkit_season' ) );
		$this->assertSame( [], $this->names( 'pkit_event_type' ) );
	}

	public function test_reactivating_does_not_bring_a_farm_to_another_trade(): void {
		// Turning a plugin off and on again is how people troubleshoot.
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$before = $this->names( 'pkit_product_type' );
		$this->assertContains( 'Mug', $before );

		$this->activate();

		$this->assertSame( $before, $this->names( 'pkit_product_type' ) );
	}

	/* ── What the owner changes stays changed ──────────── */

	private function delete_term( string $name, string $taxonomy = 'pkit_product_type' ): void {
		$term = get_term_by( 'name', $name, $taxonomy );
		$this->assertInstanceOf( WP_Term::class, $term, "{$name} was never seeded." );
		wp_delete_term( $term->term_id, $taxonomy );
	}

	public function test_a_deleted_term_stays_deleted(): void {
		// The request form lists every product type, so a term that comes back
		// is an offer the owner cannot withdraw.
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$this->delete_term( 'Mug' );
		$this->delete_term( 'Workshop', 'pkit_event_type' );
		$this->delete_term( 'Porcelain', 'pkit_material' );

		$this->load_admin();

		$this->assertNotContains( 'Mug', $this->names( 'pkit_product_type' ) );
		$this->assertContains( 'Bowl', $this->names( 'pkit_product_type' ) );
		$this->assertNotContains( 'Workshop', $this->names( 'pkit_event_type' ) );
		$this->assertNotContains( 'Porcelain', $this->names( 'pkit_material' ) );
	}

	public function test_deleting_every_term_is_allowed(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		foreach ( $this->names( 'pkit_season' ) as $season ) {
			$this->delete_term( $season, 'pkit_season' );
		}

		$this->load_admin();

		$this->assertSame( [], $this->names( 'pkit_season' ) );
	}

	public function test_a_renamed_term_does_not_get_its_old_self_beside_it(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$mug = get_term_by( 'name', 'Mug', 'pkit_product_type' );
		wp_update_term(
			$mug->term_id,
			'pkit_product_type',
			[
				'name' => 'Tankard',
				'slug' => 'tankard',
			]
		);

		$this->load_admin();

		$this->assertContains( 'Tankard', $this->names( 'pkit_product_type' ) );
		$this->assertNotContains( 'Mug', $this->names( 'pkit_product_type' ) );
	}

	public function test_adding_a_trade_brings_only_that_trades_terms(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$this->delete_term( 'Mug' );
		// Both trades have one of these.
		$this->delete_term( 'Bowl' );

		update_option( Profiles\OPTION, [ 'pottery', 'woodworking' ] );
		$this->load_admin();

		$types = $this->names( 'pkit_product_type' );
		$this->assertContains( 'Cutting Board', $types );
		$this->assertNotContains( 'Mug', $types );
		$this->assertNotContains( 'Bowl', $types );
	}

	public function test_unticking_a_trade_and_ticking_it_again_restores_its_terms(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$this->delete_term( 'Mug' );
		$this->delete_term( 'Porcelain', 'pkit_material' );

		// A farm has no material field at all, so that one is not even
		// registered in between.
		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->load_admin();
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();

		$this->assertContains( 'Mug', $this->names( 'pkit_product_type' ) );
		$this->assertContains( 'Porcelain', $this->names( 'pkit_material' ) );
	}

	public function test_a_term_added_to_a_trade_later_still_arrives(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();
		$this->delete_term( 'Mug' );

		// What an update that extends the profile would do.
		add_filter(
			'pkit_taxonomy_default_terms',
			static fn ( array $terms, string $taxonomy ): array => 'pkit_product_type' === $taxonomy ? array_merge( $terms, [ 'Butter Dish' ] ) : $terms,
			20,
			2
		);
		$this->load_admin();

		$this->assertContains( 'Butter Dish', $this->names( 'pkit_product_type' ) );
		$this->assertNotContains( 'Mug', $this->names( 'pkit_product_type' ) );
	}

	public function test_an_ordinary_admin_page_looks_nothing_up(): void {
		// It used to check every default term, one at a time, on each page.
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$this->load_admin();

		$before = get_num_queries();
		$this->load_admin();

		$this->assertSame( $before, get_num_queries() );
	}

	/* ── The picker ────────────────────────────────────── */

	public function test_the_picker_starts_with_nothing_ticked(): void {
		$this->assertStringNotContainsString( "checked='checked'", $this->picker() );
	}

	public function test_the_picker_ticks_what_was_chosen(): void {
		update_option( Profiles\OPTION, [ 'visual-arts' ] );

		$html = $this->picker();

		$this->assertSame( 1, substr_count( $html, "checked='checked'" ) );
		$this->assertMatchesRegularExpression( "/value=\"visual-arts\"\s+checked='checked'/", $html );
	}

	public function test_the_picker_ticks_farm_for_somebody_who_said_so(): void {
		update_option( FirstRun\DISMISSED, 1 );

		$this->assertMatchesRegularExpression( "/value=\"farm\"\s+checked='checked'/", $this->picker() );
	}

	public function test_saving_farm_counts_as_choosing_it(): void {
		// Farm is what an unset site falls back to, so the save saw no change
		// and stored nothing: the prompt came straight back.
		$this->save_picker( [ 'farm' ] );

		$this->assertTrue( FirstRun\profile_chosen() );
		$this->assertFalse( FirstRun\should_prompt() );
	}

	public function test_saving_with_nothing_ticked_asks_for_a_trade(): void {
		$this->assertSame( 'none', $this->save_picker( [] ) );
		$this->assertFalse( FirstRun\profile_chosen() );
		$this->assertTrue( FirstRun\should_prompt(), 'The question is still open.' );
	}

	public function test_unticking_every_trade_changes_nothing_and_says_so(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );

		$this->assertSame( 'none', $this->save_picker( [] ) );
		$this->assertSame( [ 'pottery' ], Profiles\active_slugs() );
	}

	public function test_the_rest_of_the_page_is_saved_without_a_trade(): void {
		// The other settings do not depend on it. Dropping them would leave
		// "Delete everything" on for somebody who had just turned it off.
		update_option( Profiles\OPTION, [ 'pottery', 'farm' ] );
		update_option( 'pkit_delete_data_on_uninstall', 1 );

		$this->assertSame( 'none', $this->save_picker( [], [ 'my_profile' => 'farm' ] ) );

		$this->assertSame( 0, (int) get_option( 'pkit_delete_data_on_uninstall' ) );
		$this->assertSame( 'farm', Profiles\user_slug( get_current_user_id() ) );
	}

	public function test_somebody_who_is_not_shown_the_trades_is_not_asked_for_one(): void {
		update_option( Profiles\OPTION, [ 'pottery', 'farm' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->assertSame( 'saved', $this->save_picker( [], [ 'my_profile' => 'farm' ] ) );
		$this->assertSame( 'farm', Profiles\user_slug( get_current_user_id() ) );
	}

	public function test_an_editor_cannot_change_the_trades(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->assertSame( 'saved', $this->save_picker( [ 'farm' ] ) );
		$this->assertSame( [ 'pottery' ], Profiles\active_slugs() );
	}

	public function test_the_page_shows_the_message(): void {
		$_GET['pkit_profile'] = 'none';

		$this->assertStringContainsString( 'Pick at least one trade', $this->picker() );
	}

	public function test_saving_one_trade_gives_a_site_of_one_trade(): void {
		$this->save_picker( [ 'visual-arts' ] );

		$this->assertSame( [ 'visual-arts' ], Profiles\active_slugs() );
	}
}
