<?php
/**
 * The page checklist.
 *
 * The rules that matter are the ones about restraint: drafts rather than
 * published, never touching a page the producer already has, and never bringing
 * back one they turned down.
 */

declare(strict_types=1);

namespace ProducerKit\Tests\Integration;

use ProducerKit\Core\Availability;
use ProducerKit\Core\ProductGrid;
use ProducerKit\DefaultPages;
use ProducerKit\ProducerProfiles\Profiles;
use RuntimeException;
use WP_UnitTestCase;

class DefaultPagesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		unset( $_POST, $_REQUEST['_wpnonce'], $_GET['pkit_pages'] );
		$_POST = [];

		delete_option( Profiles\OPTION );
		$this->reword();

		parent::tear_down();
	}

	/**
	 * Labels are worked out when the post types are registered.
	 */
	private function reword(): void {
		\ProducerKit\Core\Post_Types\register();
	}

	private function trade( string ...$slugs ): void {
		update_option( Profiles\OPTION, $slugs );
		$this->reword();
	}

	private function make_location( string $type = 'stand' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
				'post_title'  => 'The Stand',
			]
		);

		update_post_meta( $id, '_pkit_location_type', $type );

		return $id;
	}

	private function make_product( string $title = 'Heron Linocut' ): int {
		return (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'publish',
				'post_title'  => $title,
				'meta_input'  => [ '_pkit_price' => '$45' ],
			]
		);
	}

	private function switch_off( string $module ): void {
		add_filter( 'pkit_active_modules', static fn ( array $on ): array => array_values( array_diff( $on, [ $module ] ) ), 99 );
	}

	/** Create one page and return it. */
	private function create( string $key ): \WP_Post {
		$result = DefaultPages\create( [ $key ] );
		$this->assertCount( 1, $result['created'], "The {$key} page was not created." );

		return get_post( $result['created'][0]['id'] );
	}

	/** Every page that could be created now. */
	private function create_all(): array {
		return DefaultPages\create( array_keys( DefaultPages\definitions() ) );
	}

	/**
	 * Press the button on the dashboard.
	 *
	 * @param string[]      $ticked
	 * @param string[]|null $offered What the form was showing. Null for whatever it shows now.
	 */
	private function submit( array $ticked, ?array $offered = null ): string {
		$offered ??= array_keys( array_filter( DefaultPages\checklist(), static fn ( array $row ): bool => $row['can_create'] ) );

		$_POST = [ 'offered' => $offered ];
		if ( $ticked ) {
			$_POST['pages'] = $ticked;
		}
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'pkit_create_pages' );

		$sent_to = '';
		$stop    = static function ( string $location ) use ( &$sent_to ): void {
			$sent_to = $location;
			throw new RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			DefaultPages\handle_create();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

		return $sent_to;
	}

	private function section(): string {
		ob_start();
		DefaultPages\render_section();

		return (string) ob_get_clean();
	}

	private function ticked(): array {
		return array_keys( array_filter( DefaultPages\checklist(), static fn ( array $row ): bool => $row['ticked'] ) );
	}

	/* ── Restraint ─────────────────────────────────────── */

	/**
	 * Published pages on a live site is the mistake #68 was about. A whole page
	 * set is a larger version of it.
	 */
	public function test_pages_are_created_as_drafts(): void {
		$result = $this->create_all();

		$this->assertNotEmpty( $result['created'] );

		foreach ( $result['created'] as $page ) {
			$this->assertSame( 'draft', get_post_status( $page['id'] ), "{$page['title']} was published rather than drafted." );
		}
	}

	public function test_only_what_was_asked_for_is_created(): void {
		$result = DefaultPages\create( [ 'events' ] );

		$this->assertCount( 1, $result['created'] );
		$this->assertSame( [], $result['skipped'] );
		$this->assertSame( [ 'events' ], array_keys( DefaultPages\created_pages() ) );
	}

	public function test_a_second_run_creates_nothing(): void {
		$first  = $this->create_all();
		$second = $this->create_all();

		$this->assertNotEmpty( $first['created'] );
		$this->assertSame( [], $second['created'] );
	}

	/**
	 * A page the producer already wrote is left exactly as it was, and counts
	 * as the page: there is no box to make another at the same address.
	 */
	public function test_a_page_of_theirs_at_the_same_address_is_never_touched(): void {
		$this->make_location();
		$mine = (int) self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'My Own Visit Page',
				'post_name'    => 'visit',
				'post_content' => 'Hand-written, do not touch.',
			]
		);

		$row = DefaultPages\checklist()['visit'];
		$this->assertSame( $mine, $row['page']->ID );
		$this->assertSame( 'My Own Visit Page', $row['title'] );
		$this->assertFalse( $row['can_create'] );

		$this->assertSame( [ 'My Own Visit Page' ], DefaultPages\create( [ 'visit' ] )['skipped'] );

		$after = get_post( $mine );
		$this->assertSame( 'Hand-written, do not touch.', $after->post_content );
		$this->assertSame( 'publish', $after->post_status );
		$this->assertSame( '', get_post_meta( $mine, DefaultPages\PAGE_META, true ), 'It is theirs, and is not marked as ours.' );
	}

	/* ── Knowing which page is which ───────────────────── */

	/**
	 * 2.9.1 marked every page it made with 1. Read as the key of some other page
	 * of ours, that offered a second copy of each to every site that updated.
	 */
	public function test_pages_made_before_there_was_a_checklist_are_known(): void {
		$visit = self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Visit',
				'post_name'   => 'visit',
			]
		);
		update_post_meta( $visit, DefaultPages\PAGE_META, 1 );

		$row = DefaultPages\checklist()['visit'];

		$this->assertSame( $visit, $row['page']->ID ?? 0 );
		$this->assertFalse( $row['can_create'] );
		$this->assertSame( [], DefaultPages\create( [ 'visit' ] )['created'] );
	}

	public function test_a_page_is_still_known_after_it_is_renamed(): void {
		$page = $this->create( 'catalog' );
		wp_update_post(
			[
				'ID'          => $page->ID,
				'post_status' => 'publish',
				'post_title'  => 'Gallery',
				'post_name'   => 'gallery',
			]
		);

		$row = DefaultPages\checklist()['catalog'];

		$this->assertSame( $page->ID, $row['page']->ID );
		$this->assertSame( 'Gallery', $row['title'] );
		$this->assertSame( [], DefaultPages\create( [ 'catalog' ] )['created'] );
	}

	/**
	 * The words change with the trade, and the address with them. The page is
	 * the same page.
	 */
	public function test_changing_trade_does_not_offer_the_same_page_again(): void {
		$this->trade( 'farm' );
		$page = $this->create( 'catalog' );
		$this->assertSame( 'catalog', $page->post_name );

		$this->trade( 'visual-arts' );

		$row = DefaultPages\checklist()['catalog'];
		$this->assertSame( $page->ID, $row['page']->ID );
		$this->assertFalse( $row['can_create'] );
	}

	public function test_two_pages_that_share_a_word_are_not_mistaken_for_each_other(): void {
		add_filter( 'pkit_commission_names', static fn (): array => [ 'plural' => 'Catalog' ] );
		$this->trade( 'farm' );
		$catalog = $this->create( 'catalog' );

		$this->assertTrue( DefaultPages\checklist()['requests']['can_create'] );
		$requests = $this->create( 'requests' );

		$this->assertNotSame( $catalog->ID, $requests->ID );
		$this->assertStringContainsString( 'commission-form', $requests->post_content );
	}

	public function test_a_copy_does_not_stand_in_for_the_published_page(): void {
		$copy = $this->create( 'catalog' );
		$real = (int) self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $real, DefaultPages\PAGE_META, 'catalog' );

		$this->assertSame( $real, DefaultPages\find( 'catalog' )->ID );

		wp_trash_post( $real );
		$this->assertSame( $copy->ID, DefaultPages\find( 'catalog' )->ID, 'A deleted page is the last resort.' );
	}

	/* ── What starts ticked ────────────────────────────── */

	public function test_everything_possible_is_ticked_the_first_time(): void {
		$this->assertSame( [ 'catalog', 'home', 'events', 'requests' ], $this->ticked() );
	}

	public function test_a_page_that_was_turned_down_is_not_ticked_again(): void {
		$this->submit( [ 'catalog' ] );

		$this->assertSame( [], $this->ticked() );

		$rows = DefaultPages\checklist();
		$this->assertTrue( $rows['events']['can_create'], 'It is still there to tick.' );
		$this->assertInstanceOf( \WP_Post::class, $rows['catalog']['page'] );
	}

	/**
	 * The button this replaced made a deleted page again every time it was
	 * pressed.
	 */
	public function test_a_deleted_page_stays_gone_until_it_is_ticked(): void {
		$this->submit( [ 'catalog', 'events' ] );
		$page = DefaultPages\find( 'events' );

		wp_trash_post( $page->ID );
		$row = DefaultPages\checklist()['events'];
		$this->assertSame( 'trash', $row['page']->post_status );
		$this->assertTrue( $row['can_create'] );
		$this->assertFalse( $row['ticked'] );

		wp_delete_post( $page->ID, true );
		$row = DefaultPages\checklist()['events'];
		$this->assertNull( $row['page'] );
		$this->assertFalse( $row['ticked'] );

		$this->submit( [ 'events' ] );
		$this->assertSame( 'draft', DefaultPages\find( 'events' )->post_status );

		// The portfolio existed, so that form had no box for it. What was
		// answered before still stands.
		wp_delete_post( DefaultPages\find( 'catalog' )->ID, true );
		$this->assertNotContains( 'catalog', $this->ticked() );
	}

	/**
	 * A page that could not be made has not been turned down.
	 */
	public function test_a_page_that_becomes_possible_later_is_ticked(): void {
		$this->submit( [ 'catalog' ] );
		$this->assertNotContains( 'visit', $this->ticked() );

		$this->make_location();

		$this->assertSame( [ 'visit' ], $this->ticked() );
	}

	/**
	 * Nor has one that became possible while the form was open in another tab.
	 */
	public function test_only_what_the_form_showed_counts_as_offered(): void {
		$shown = array_keys( array_filter( DefaultPages\checklist(), static fn ( array $row ): bool => $row['can_create'] ) );
		$this->make_location();

		$this->submit( [ 'catalog' ], $shown );

		$this->assertSame( [ 'visit' ], $this->ticked() );
	}

	/* ── What a page is waiting for ────────────────────── */

	public function test_the_visit_page_waits_for_a_location(): void {
		$row = DefaultPages\checklist()['visit'];
		$this->assertFalse( $row['can_create'] );
		$this->assertStringContainsString( 'post_type=pkit_location', $row['needs']['url'] );
		$this->assertSame( [], DefaultPages\create( [ 'visit' ] )['created'], 'Ticking it anyway changes nothing.' );

		$first = $this->make_location();
		$page  = $this->create( 'visit' );

		$this->assertStringContainsString( 'The Stand', do_blocks( $page->post_content ) );

		// It names no location, so it follows a move to a new one.
		$this->assertStringNotContainsString( 'locationId', $page->post_content );
		wp_delete_post( $first, true );
		$this->make_location();
		$this->assertStringContainsString( 'The Stand', do_blocks( $page->post_content ) );
	}

	public function test_the_preorder_page_waits_for_something_to_order(): void {
		$this->assertStringContainsString( 'post_type=pkit_product', DefaultPages\checklist()['preorders']['needs']['url'] );

		$product = $this->make_product();
		$this->assertTrue( DefaultPages\checklist()['preorders']['can_create'] );

		Availability\upsert(
			[
				'product_id'     => $product,
				'status'         => 'sold_out',
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);

		$row = DefaultPages\checklist()['preorders'];
		$this->assertFalse( $row['can_create'], 'The form is blank when everything is sold out.' );
		$this->assertSame( '', $row['needs']['url'], 'They have products, so are not told to add one.' );
	}

	/**
	 * Prints sold in sizes are left off the form, so a studio that sells
	 * nothing else would be given a blank page.
	 */
	public function test_the_preorder_page_waits_when_everything_is_sold_in_sizes(): void {
		$this->make_product();
		add_filter(
			'pkit_shop_listing',
			static fn (): array => [
				'price'       => '$45.00 – $120.00',
				'url'         => 'https://example.org/shop/heron',
				'sold_out'    => false,
				'has_options' => true,
			]
		);

		$this->assertFalse( DefaultPages\checklist()['preorders']['can_create'] );
	}

	public function test_the_preorder_page_waits_when_nothing_is_for_sale(): void {
		update_post_meta( $this->make_product(), '_pkit_price', '' );

		$row = DefaultPages\checklist()['preorders'];
		$this->assertFalse( $row['can_create'] );
		$this->assertStringContainsString( 'no price', $row['needs']['text'] );
	}

	public function test_a_page_whose_module_is_off_says_so(): void {
		$this->make_product();
		$page = $this->create( 'preorders' );
		$this->switch_off( 'pre-order' );
		$this->switch_off( 'commissions' );

		$rows = DefaultPages\checklist();

		$this->assertStringContainsString( 'Pre-Orders', $rows['preorders']['needs']['text'] );
		$this->assertSame( $page->ID, $rows['preorders']['page']->ID, 'The page is still listed.' );
		$this->assertFalse( $rows['requests']['can_create'] );
		$this->assertStringContainsString( 'Commissions', $rows['requests']['needs']['text'] );
		$this->assertStringEndsWith( '#pkit-modules', $rows['requests']['needs']['url'] );
	}

	/**
	 * Their page at /pre-orders/ may have nothing to do with our form.
	 */
	public function test_a_page_without_the_block_is_not_waiting_for_anything(): void {
		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_name'    => 'pre-orders',
				'post_content' => 'Ring us.',
			]
		);
		$this->switch_off( 'pre-order' );

		$this->assertNull( DefaultPages\checklist()['preorders']['needs'] );
	}

	/* ── What the pages contain ────────────────────────── */

	/** A designer needs to see the logo. Nobody else is given a box for files unasked. */
	public function test_the_request_form_takes_files_where_the_job_starts_from_one(): void {
		$this->trade( 'visual-arts' );
		$this->assertStringContainsString( '"showFiles":true', DefaultPages\definitions()['requests']['content']() );

		$this->trade( 'pottery' );
		$this->assertStringNotContainsString( 'showFiles', DefaultPages\definitions()['requests']['content']() );
	}

	/**
	 * A square crop cuts the edges off a painting or a book cover. It does a
	 * loaf no harm.
	 *
	 * @dataProvider trades_and_their_pictures
	 */
	public function test_pictures_are_shown_whole_where_the_picture_is_the_work( array $trades, bool $whole ): void {
		update_option( Profiles\OPTION, $trades );
		$class = '"className":"is-style-pkit-whole-picture"';

		foreach ( [
			'the page'    => ProductGrid\page_markup(),
			'the section' => ProductGrid\section_markup(),
			'the editor'  => (string) wp_json_encode( ProductGrid\for_editor() ),
		] as $where => $grid ) {
			$this->assertSame( $whole ? 1 : 0, substr_count( $grid, $class ), $where );
			$this->assertStringContainsString( '"aspectRatio":"1"', $grid, "Every picture has the same space, so names line up on {$where}." );
		}
	}

	public static function trades_and_their_pictures(): array {
		return [
			'visual arts'          => [ [ 'visual-arts' ], true ],
			'painting'             => [ [ 'painting' ], true ],
			'comics'               => [ [ 'comics' ], true ],
			'screen printing'      => [ [ 'screen-printing' ], true ],
			'an author'            => [ [ 'author' ], true ],
			'a farm'               => [ [ 'farm' ], false ],
			'a potter'             => [ [ 'pottery' ], false ],
			'a farm that paints'   => [ [ 'farm', 'painting' ], true ],
			'nothing recognizable' => [ [ 'gone' ], false ],
		];
	}

	/**
	 * Titles follow the trade, so a musician is not sent to a "Calendar".
	 */
	public function test_titles_follow_the_trade(): void {
		$this->trade( 'visual-arts' );
		$this->assertSame( 'Portfolio', DefaultPages\definitions()['catalog']['title'] );
		$this->assertSame( 'Projects', DefaultPages\definitions()['requests']['title'] );
		$this->assertSame( 'portfolio', $this->create( 'catalog' )->post_name );

		$this->trade( 'musician' );
		$this->assertSame( get_post_type_object( 'pkit_event' )->labels->menu_name, DefaultPages\definitions()['events']['title'] );
		$this->assertNotSame( 'Calendar', DefaultPages\definitions()['events']['title'] );
	}

	/**
	 * Every block written must be one that is registered, and nothing may be
	 * left over as loose HTML.
	 */
	public function test_every_page_is_made_of_real_blocks(): void {
		$this->make_location();
		$this->make_product();

		foreach ( [ 'farm', 'visual-arts' ] as $trade ) {
			$this->trade( $trade );

			foreach ( DefaultPages\definitions() as $key => $def ) {
				$this->assert_real_blocks( parse_blocks( $def['content']() ), "{$trade} {$key}" );
			}
		}
	}

	private function assert_real_blocks( array $blocks, string $where ): void {
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				$this->assertSame( '', trim( $block['innerHTML'] ), "Loose HTML in {$where}." );
				continue;
			}

			$this->assertNotNull(
				\WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ),
				"{$where} uses {$block['blockName']}, which is not registered."
			);
			$this->assert_real_blocks( $block['innerBlocks'], $where );
		}
	}

	/**
	 * A page that renders nothing is worse than a page that is missing.
	 */
	public function test_no_page_on_offer_renders_empty(): void {
		foreach ( [ 'farm', 'visual-arts' ] as $trade ) {
			$this->trade( $trade );

			foreach ( DefaultPages\checklist() as $key => $row ) {
				if ( $row['can_create'] ) {
					$html = do_blocks( DefaultPages\definitions()[ $key ]['content']() );
					$this->assertNotSame( '', trim( wp_strip_all_tags( $html ) ), "The {$trade} {$key} page would be blank." );
				}
			}
		}
	}

	public function test_the_portfolio_page_shows_the_work(): void {
		$this->trade( 'visual-arts' );
		$heron = $this->make_product();
		update_post_meta( $heron, '_pkit_price', '$45' );

		$html = do_blocks( $this->create( 'catalog' )->post_content );

		$this->assertStringContainsString( 'Heron Linocut', $html );
		$this->assertStringContainsString( '$45', $html );
	}

	/**
	 * Text goes into the post as JSON and as HTML, through a function that
	 * strips slashes.
	 */
	public function test_awkward_words_survive_being_saved(): void {
		add_filter(
			'post_type_labels_pkit_product',
			static function ( object $labels ): object {
				$labels->menu_name = 'Prints & "Things" <3 \\o/';
				return $labels;
			}
		);
		$this->trade( 'visual-arts' );

		$home   = $this->create( 'home' );
		$blocks = parse_blocks( $home->post_content );

		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
		$this->assertStringContainsString( 'Prints &amp; &quot;Things&quot; &lt;3 \\o/', $blocks[0]['innerBlocks'][0]['innerHTML'] );
		$this->assertSame( ProductGrid\VARIATION, $blocks[0]['innerBlocks'][1]['attrs']['namespace'] );
		$this->assertSame( ProductGrid\attributes( ProductGrid\PER_SECTION ), $blocks[0]['innerBlocks'][1]['attrs'] );
	}

	/**
	 * Whether a stand is open is the first thing to say about a stand, and
	 * nothing to say about an artist.
	 */
	public function test_the_home_page_leads_with_what_the_trade_is_about(): void {
		$this->make_location();

		$this->trade( 'visual-arts' );
		$home = DefaultPages\definitions()['home']['content']();
		$this->assertStringNotContainsString( 'stand-status-banner', $home );
		$this->assertStringNotContainsString( 'availability-board', $home );
		$this->assertStringContainsString( ProductGrid\VARIATION, $home );
		$this->assertStringContainsString( 'event-list', $home );

		$this->trade( 'pottery', 'farm' );
		$home = DefaultPages\definitions()['home']['content']();
		$this->assertStringContainsString( 'stand-status-banner', $home );
		$this->assertStringContainsString( 'availability-board', $home );
		$this->assertStringNotContainsString( ProductGrid\VARIATION, $home );
	}

	public function test_the_home_page_links_to_a_portfolio_made_in_the_same_go(): void {
		$this->trade( 'visual-arts' );
		$this->assertStringNotContainsString( 'See everything', DefaultPages\definitions()['home']['content']() );

		DefaultPages\create( [ 'home', 'catalog' ] );

		// The address of a draft, which keeps working once it is published.
		$this->assertStringContainsString(
			'page_id=' . DefaultPages\find( 'catalog' )->ID . '">See everything',
			DefaultPages\find( 'home' )->post_content
		);
	}

	/* ── The section ───────────────────────────────────── */

	private function pattern(): array {
		// The registry keeps the content it worked out first.
		unregister_block_pattern( ProductGrid\PATTERN );
		ProductGrid\register_pattern();

		return \WP_Block_Patterns_Registry::get_instance()->get_registered( ProductGrid\PATTERN );
	}

	public function test_the_section_is_named_for_the_trade(): void {
		$this->trade( 'visual-arts' );

		$this->assertSame( 'Portfolio section', $this->pattern()['title'] );
		$this->assertStringContainsString( '>Portfolio</h2>', $this->pattern()['content'] );
	}

	/**
	 * It can be put on any page at any time, so it links only to a page that
	 * visitors can open.
	 */
	public function test_the_section_links_only_to_a_published_page(): void {
		$page = $this->create( 'catalog' );
		$this->assertStringNotContainsString( 'See everything', $this->pattern()['content'] );

		wp_publish_post( $page->ID );
		$this->assertStringContainsString( esc_url( get_permalink( $page->ID ) ), $this->pattern()['content'] );
	}

	public function test_the_section_shows_the_newest_few(): void {
		for ( $i = 1; $i <= 8; $i++ ) {
			$this->make_product( "Print {$i}" );
		}

		$html = do_blocks( ProductGrid\section_markup() );

		$this->assertSame( ProductGrid\PER_SECTION, substr_count( $html, '<li class="wp-block-post ' ) );
		$this->assertStringNotContainsString( 'wp-block-query-pagination', $html );
	}

	/**
	 * A page that is never opened in the editor still needs its page links.
	 */
	public function test_the_portfolio_page_can_be_paged_through(): void {
		for ( $i = 0; $i <= ProductGrid\PER_PAGE; $i++ ) {
			$this->make_product( "Print {$i}" );
		}

		$html = do_blocks( ProductGrid\page_markup() );

		$this->assertSame( ProductGrid\PER_PAGE, substr_count( $html, '<li class="wp-block-post ' ) );
		$this->assertStringContainsString( 'wp-block-query-pagination-next', $html );
	}

	/**
	 * The page and the editor are given the same grid.
	 */
	public function test_the_editor_inserts_the_grid_the_page_is_made_of(): void {
		$given  = json_decode( (string) wp_json_encode( ProductGrid\for_editor() ), true );
		$parsed = parse_blocks( ProductGrid\page_markup() )[0];

		$this->assertSame( $given['attributes'], $parsed['attrs'] );
		$this->assertSame( $this->names_in_template( $given['innerBlocks'] ), $this->names_in_page( $parsed['innerBlocks'] ) );

		// An empty list where the editor expects an object.
		$this->assertStringNotContainsString( '-numbers",[]', (string) wp_json_encode( ProductGrid\for_editor() ) );
	}

	private function names_in_template( array $blocks ): array {
		return array_map( fn ( array $b ): array => [ $b[0], $this->names_in_template( $b[2] ) ], $blocks );
	}

	private function names_in_page( array $blocks ): array {
		return array_map( fn ( array $b ): array => [ $b['blockName'], $this->names_in_page( $b['innerBlocks'] ) ], $blocks );
	}

	/* ── The dashboard ─────────────────────────────────── */

	public function test_the_checklist_reports_what_it_did_once(): void {
		$_GET['pkit_pages'] = 'done';

		$this->assertStringEndsWith( '#' . DefaultPages\ANCHOR, $this->submit( [ 'events' ] ) );

		$page = DefaultPages\find( 'events' );
		$html = $this->section();
		$this->assertStringContainsString( 'Created as drafts', $html );
		$this->assertStringContainsString( "post={$page->ID}", $html );

		$this->assertStringNotContainsString( 'Created as drafts', $this->section(), 'Reloading should not say it again.' );
	}

	public function test_ticking_nothing_says_so_and_creates_nothing(): void {
		$_GET['pkit_pages'] = 'done';
		$this->submit( [] );

		$this->assertStringContainsString( 'No pages were ticked', $this->section() );
		$this->assertSame( [], DefaultPages\created_pages() );
	}

	public function test_made_up_pages_are_ignored(): void {
		$this->submit( [ 'nonsense', 'events' ], [ 'nonsense', 'events' ] );

		$this->assertSame( [ 'events' ], get_option( DefaultPages\OFFERED_OPTION ) );
		$this->assertSame( [ 'events' ], array_keys( DefaultPages\created_pages() ) );
	}

	public function test_only_an_administrator_can_choose_pages(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->assertSame( '', $this->section() );

		$this->expectException( \WPDieException::class );
		$this->submit( [ 'events' ] );
	}

	public function test_a_request_from_elsewhere_is_refused(): void {
		$_POST                = [ 'pages' => [ 'events' ] ];
		$_REQUEST['_wpnonce'] = 'not-the-nonce';

		$this->expectException( \WPDieException::class );
		DefaultPages\handle_create();
	}

	public function test_boxes_match_what_can_be_created(): void {
		$this->submit( [ 'events' ] );
		$dom = new \WP_HTML_Tag_Processor( $this->section() );

		$boxes = [];
		while ( $dom->next_tag( 'input' ) ) {
			if ( 'checkbox' === $dom->get_attribute( 'type' ) ) {
				$boxes[ $dom->get_attribute( 'value' ) ] = [ null !== $dom->get_attribute( 'checked' ), null !== $dom->get_attribute( 'disabled' ) ];
			}
		}

		$this->assertSame(
			[
				'catalog'   => [ false, false ],
				'home'      => [ false, false ],
				'visit'     => [ false, true ],
				'preorders' => [ false, true ],
				'requests'  => [ false, false ],
			],
			$boxes,
			'Events exists, so it has no box.'
		);
	}

	/**
	 * The dashboard points at the checklist until somebody has used it, or has
	 * put the blocks somewhere themselves.
	 */
	public function test_the_question_is_open_until_it_is_answered(): void {
		$this->assertTrue( DefaultPages\undecided() );

		$theirs = (int) self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:producerkit/event-list /-->',
			]
		);
		$this->assertFalse( DefaultPages\undecided() );

		wp_delete_post( $theirs, true );
		$this->assertTrue( DefaultPages\undecided() );

		$this->submit( [] );
		$this->assertFalse( DefaultPages\undecided(), 'Wanting none of them is an answer.' );
	}

	private function gap_labels(): array {
		return wp_list_pluck( \ProducerKit\Admin\get_content_gaps(), 'label' );
	}

	public function test_the_dashboard_asks_only_after_the_trade_is_settled(): void {
		$this->assertNotContains( 'No pages yet', $this->gap_labels() );

		$this->trade( 'visual-arts' );
		$this->assertContains( 'No pages yet', $this->gap_labels() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertNotContains( 'No pages yet', $this->gap_labels() );
	}
}
