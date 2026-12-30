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
		unset( $_POST['site_profiles'], $_REQUEST['_wpnonce'] );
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
	 * @param string[] $slugs
	 */
	private function save_picker( array $slugs ): void {
		$_POST['site_profiles'] = $slugs;
		$_REQUEST['_wpnonce']   = wp_create_nonce( 'pkit_save_producer_profile' );

		// The handler ends in a redirect and exit. Stop it there.
		$stop = static function (): void {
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

	public function test_saving_one_trade_gives_a_site_of_one_trade(): void {
		$this->save_picker( [ 'visual-arts' ] );

		$this->assertSame( [ 'visual-arts' ], Profiles\active_slugs() );
	}
}
