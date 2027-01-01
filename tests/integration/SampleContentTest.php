<?php
/**
 * Sample content that reads as if it were written for the trade it is shown to.
 *
 * SampleHintsTest covers the names. This covers everything around them: the
 * notes, prices, event descriptions, address and payment methods, which stayed
 * a farm's whoever you were. A potter's "Open Studio" was described as
 * wood-fired pizza in the field, and a mug as "Nice big heads".
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;
use ProducerKit\ProducerProfiles\Profiles;
use ProducerKit\SampleData;

final class SampleContentTest extends WP_UnitTestCase {

	/** Words that only make sense where something is grown. */
	private const FARM_WORDS = '/\b(farms?|field|pizza|potluck|seeds?|seedlings?|garden\w*|till\w*|compost\w*|bunch(es)?|heads|jars|snap_ebt)\b/i';

	public function set_up(): void {
		parent::set_up();
		Availability\create_table();
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		\ProducerKit\Core\Taxonomies\register();
		parent::tear_down();
	}

	/**
	 * Choose a trade and load its samples, as the dashboard button does.
	 */
	private function load_as( string $slug ): void {
		update_option( Profiles\OPTION, [ $slug ] );
		\ProducerKit\Core\Taxonomies\register();
		\ProducerKit\ProducerProfiles\Taxonomies\register();
		SampleData\seed_all();
	}

	/**
	 * @return WP_Post[]
	 */
	private function samples( string $post_type ): array {
		return get_posts(
			[
				'post_type'   => $post_type,
				'numberposts' => -1,
				'meta_key'    => SampleData\SAMPLE_META_KEY,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			]
		);
	}

	/**
	 * Everything a visitor could read on a sample post.
	 */
	private function text_of( WP_Post $post ): string {
		$parts = [ $post->post_title, $post->post_excerpt, $post->post_content ];

		foreach ( get_post_meta( $post->ID ) as $values ) {
			$parts[] = implode( ' ', $values );
		}

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$parts = array_merge( $parts, wp_get_object_terms( $post->ID, $taxonomy, [ 'fields' => 'names' ] ) );
		}

		foreach ( 'pkit_product' === $post->post_type ? Availability\get_current( $post->ID ) : [] as $row ) {
			$parts[] = (string) $row->quantity_note;
		}

		return implode( "\n", $parts );
	}

	public static function other_trades(): array {
		$out = [];
		foreach ( glob( dirname( __DIR__, 2 ) . '/modules/producer-profiles/profiles/*.php' ) as $file ) {
			$slug = basename( $file, '.php' );
			if ( 'farm' !== $slug ) {
				$out[ $slug ] = [ $slug ];
			}
		}
		return $out;
	}

	/**
	 * @dataProvider other_trades
	 */
	public function test_no_other_trade_is_shown_a_farm( string $slug ): void {
		$this->load_as( $slug );

		foreach ( [ 'pkit_product', 'pkit_location', 'pkit_event' ] as $post_type ) {
			$samples = $this->samples( $post_type );
			$this->assertNotEmpty( $samples );

			foreach ( $samples as $post ) {
				$this->assertDoesNotMatchRegularExpression( self::FARM_WORDS, $this->text_of( $post ), "{$slug}: {$post->post_title}" );
			}
		}
	}

	/**
	 * @dataProvider other_trades
	 */
	public function test_an_event_is_filed_under_the_type_it_is_named_for( string $slug ): void {
		$this->load_as( $slug );

		foreach ( $this->samples( 'pkit_event' ) as $event ) {
			$this->assertSame(
				[ $event->post_title ],
				wp_get_object_terms( $event->ID, 'pkit_event_type', [ 'fields' => 'names' ] )
			);
		}
	}

	public function test_other_trades_are_not_out_of_season(): void {
		$this->load_as( 'visual-arts' );

		$studio = $this->samples( 'pkit_location' )[0];

		$this->assertSame( 'The Studio', $studio->post_title );
		$this->assertSame( '', get_post_meta( $studio->ID, '_pkit_season_end', true ) );
	}

	/**
	 * The season was written as May to December 2026, so from December 2 on
	 * every sample farm was shut, whatever its owner pressed.
	 */
	public function test_a_sample_farm_is_always_in_season(): void {
		$this->load_as( 'farm' );

		$stand = $this->samples( 'pkit_location' )[0];
		$today = current_time( 'Y-m-d' );

		$this->assertLessThan( $today, get_post_meta( $stand->ID, '_pkit_season_start', true ) );
		$this->assertGreaterThan( $today, get_post_meta( $stand->ID, '_pkit_season_end', true ) );
		$this->assertStringNotContainsString( 'December', get_post_meta( $stand->ID, '_pkit_hours', true ) );
	}

	/**
	 * A show for one evening, with a button to book a place at it, showed an
	 * artist nothing of what the calendar does for exhibitions.
	 */
	public function test_a_sample_exhibition_is_on_now_for_weeks(): void {
		$this->load_as( 'visual-arts' );

		$events = $this->samples( 'pkit_event' );
		$show   = $events[0];
		$start  = (string) get_post_meta( $show->ID, '_pkit_start_datetime', true );
		$when   = \ProducerKit\Core\EventTimes\describe( $start, (string) get_post_meta( $show->ID, '_pkit_end_datetime', true ) );

		$this->assertSame( 'Exhibition', $show->post_title );
		$this->assertLessThan( current_time( 'mysql' ), str_replace( 'T', ' ', $start ) );
		$this->assertFalse( \ProducerKit\Core\EventTimes\is_over( $show->ID ) );
		$this->assertStringContainsString( '–', $when['date'], 'Its card gives both dates.' );
		$this->assertSame( '', $when['time'], 'Nobody chose a time.' );
		$this->assertEmpty( get_post_meta( $show->ID, '_pkit_rsvp_enabled', true ), 'Nobody books a place for a month.' );

		$this->assertNotEmpty( get_post_meta( $events[1]->ID, '_pkit_rsvp_enabled', true ), 'The others still take RSVPs.' );
	}

	public function test_a_farm_keeps_the_original_content(): void {
		$this->load_as( 'farm' );

		$events = $this->samples( 'pkit_event' );

		// Named from the event types, the second and third had come out as
		// "Potluck" over the seed exchange and "Farm Dinner" over the tour.
		$this->assertSame(
			[ 'Pizza Night', 'Seed Exchange + Potluck', 'Farm Tour + Workshop' ],
			wp_list_pluck( $events, 'post_title' )
		);
		$this->assertStringContainsString( 'pizza', $events[0]->post_content );
		$this->assertStringContainsString( 'seeds', $events[1]->post_content );
		$this->assertStringContainsString( 'tour', $events[2]->post_content );

		$text = implode( "\n", array_map( [ $this, 'text_of' ], $this->samples( 'pkit_product' ) ) );
		$this->assertStringContainsString( '~4 bunches left', $text );
	}

	public function test_work_that_is_not_for_sale_has_no_price_or_status(): void {
		$this->load_as( 'visual-arts' );

		$by_name = [];
		foreach ( $this->samples( 'pkit_product' ) as $post ) {
			$by_name[ $post->post_title ] = $post->ID;
		}

		$logo = $by_name['Bakery Logo'];
		$this->assertSame( '', get_post_meta( $logo, '_pkit_price', true ) );
		$this->assertSame( '', get_post_meta( $logo, '_pkit_unit', true ) );
		$this->assertSame( [], Availability\get_current( $logo ) );

		$this->assertSame( '$45', get_post_meta( $by_name['Heron Linocut'], '_pkit_price', true ) );
		$this->assertCount( 1, Availability\get_current( $by_name['Heron Linocut'] ) );
	}

	/* ── Terms the samples bring with them ─────────────── */

	/**
	 * @return string[]
	 */
	private function type_names(): array {
		return get_terms(
			[
				'taxonomy'   => 'pkit_product_type',
				'hide_empty' => false,
				'fields'     => 'names',
			]
		);
	}

	public function test_samples_loaded_before_choosing_take_their_terms_with_them(): void {
		// Nobody has chosen a trade, so these are a farm's samples and the
		// terms on them are the only farm terms on the site.
		SampleData\seed_all();
		$this->assertContains( 'Produce', $this->type_names() );

		update_option( Profiles\OPTION, [ 'visual-arts' ] );
		SampleData\remove_all();

		$this->assertSame( [], $this->type_names() );
	}

	public function test_a_term_that_was_there_first_survives_removal(): void {
		wp_insert_term( 'Produce', 'pkit_product_type' );

		SampleData\seed_all();
		SampleData\remove_all();

		$this->assertSame( [ 'Produce' ], $this->type_names() );
	}

	public function test_a_term_put_to_real_use_survives_removal(): void {
		SampleData\seed_all();

		// A draft, because a term's stored count only includes published posts.
		$draft = self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'draft',
			]
		);
		wp_set_object_terms( $draft, [ 'Bread' ], 'pkit_product_type' );

		SampleData\remove_all();

		$this->assertSame( [ 'Bread' ], $this->type_names() );
	}

	public function test_a_renamed_or_nested_term_survives_removal(): void {
		SampleData\seed_all();

		$renamed = get_term_by( 'name', 'Produce', 'pkit_product_type' );
		wp_update_term( $renamed->term_id, 'pkit_product_type', [ 'name' => 'Vegetables' ] );

		$parent = get_term_by( 'name', 'Bread', 'pkit_product_type' );
		wp_insert_term( 'Rye', 'pkit_product_type', [ 'parent' => $parent->term_id ] );

		SampleData\remove_all();

		$this->assertEqualsCanonicalizing( [ 'Vegetables', 'Bread', 'Rye' ], $this->type_names() );
	}

	public function test_a_term_the_chosen_trade_uses_survives_removal(): void {
		SampleData\seed_all();
		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->load_an_admin_page();

		SampleData\remove_all();

		$this->assertContains( 'Produce', $this->type_names() );
	}

	public function test_samples_do_not_bring_a_deleted_term_back_for_good(): void {
		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->load_an_admin_page();
		wp_delete_term( get_term_by( 'name', 'Bread', 'pkit_product_type' )->term_id, 'pkit_product_type' );

		SampleData\seed_all();
		$this->load_an_admin_page();
		$this->assertContains( 'Bread', $this->type_names(), 'The sample sourdough needs it.' );

		SampleData\remove_all();

		$this->assertNotContains( 'Bread', $this->type_names() );
		$this->assertContains( 'Produce', $this->type_names() );
	}

	/**
	 * Terms are seeded on admin pages, and nowhere else.
	 */
	private function load_an_admin_page(): void {
		set_current_screen( 'dashboard' );
		\ProducerKit\Core\Taxonomies\register();
		unset( $GLOBALS['current_screen'] );
	}

	/**
	 * Most places escape a title before printing it, and so they should. A mark
	 * made of HTML came out as code on the page.
	 */
	public function test_a_samples_mark_reads_as_words_wherever_its_title_goes(): void {
		$this->load_as( 'visual-arts' );
		add_filter( 'the_title', 'ProducerKit\\SampleData\\Markers\\mark_title', 10, 2 );

		$place = $this->samples( 'pkit_location' )[0];
		$this->assertSame( $place->post_title . ' (Sample)', get_the_title( $place ) );

		$work = $this->samples( 'pkit_product' )[0];
		Availability\upsert(
			[
				'product_id'     => $work->ID,
				'location_id'    => $place->ID,
				'status'         => 'available',
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);
		$this->go_to( (string) get_permalink( $work ) );
		the_post();
		$page = apply_filters( 'the_content', get_the_content() );

		$this->assertStringContainsString( 'Where to find it', $page );
		$this->assertStringContainsString( $place->post_title . ' (Sample)', $page );
		$this->assertStringNotContainsString( '&lt;', $page );
	}

	public function test_a_title_that_says_sample_is_not_marked_twice(): void {
		$this->load_as( 'farm' );
		add_filter( 'the_title', 'ProducerKit\\SampleData\\Markers\\mark_title', 10, 2 );

		foreach ( $this->samples( 'pkit_location' ) as $place ) {
			$this->assertSame( 1, substr_count( get_the_title( $place ), '(Sample)' ) );
		}

		$own = self::factory()->post->create_and_get(
			[
				'post_type'  => 'pkit_product',
				'post_title' => 'Heron Linocut',
			]
		);
		$this->assertSame( 'Heron Linocut', get_the_title( $own ), 'Only samples are marked.' );
	}
}
