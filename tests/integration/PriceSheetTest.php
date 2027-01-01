<?php
/**
 * The Price Sheet: what goes on the page an owner prints for a table or a
 * wall, and which place it opens on.
 *
 * It began as a farm's Fresh Sheet and listed only what had been marked
 * available that day. An artist prices the work and marks nothing, so theirs
 * came out nearly empty.
 */

declare(strict_types=1);

use ProducerKit\AvailabilityBoard\PriceSheet;
use ProducerKit\Core\Availability;
use ProducerKit\ProducerProfiles\Profiles;

class PriceSheetTest extends WP_UnitTestCase {

	private int $studio;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		update_option( Profiles\OPTION, [ 'visual-arts' ] );
		$this->studio = $this->place( 'Mill Street Studio', 'studio' );
	}

	public function tear_down(): void {
		unset( $_GET['location_id'] );
		parent::tear_down();
	}

	private function place( string $name, string $type, string $status = 'publish' ): int {
		return self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_title'  => $name,
				'post_status' => $status,
				'meta_input'  => [ '_pkit_location_type' => $type ],
			]
		);
	}

	private function work( string $title, string $price = '', array $post = [] ): int {
		return self::factory()->post->create(
			$post + [
				'post_type'   => 'pkit_product',
				'post_title'  => $title,
				'post_status' => 'publish',
				'meta_input'  => '' === $price ? [] : [ '_pkit_price' => $price ],
			]
		);
	}

	private function say( int $work, string $status, int $place = 0, string $note = '' ): void {
		Availability\upsert(
			[
				'product_id'     => $work,
				'location_id'    => $place,
				'status'         => $status,
				'quantity_note'  => $note,
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);
	}

	/**
	 * @return string[] Titles, in the order printed.
	 */
	private function listed( int $place ): array {
		return array_merge( ...array_map( static fn ( array $g ): array => array_column( $g['items'], 'product_name' ), PriceSheet\groups( $place ) ), ...[ [] ] );
	}

	private function screen(): string {
		ob_start();
		PriceSheet\render_page();

		return (string) ob_get_clean();
	}

	/**
	 * @return string[] What is printed beside each title, in order.
	 */
	private function notes(): array {
		preg_match_all( '#<td class="pkit-price-sheet__product">(.*?)</td>#s', $this->screen(), $cells );

		return array_map(
			static fn ( string $cell ): string => preg_match( '#<span[^>]*>(.*?)</span>#s', $cell, $m ) ? trim( html_entity_decode( $m[1] ) ) : '',
			$cells[1]
		);
	}

	/* ── What is on it ────────────────────────────────── */

	public function test_an_artists_sheet_lists_whatever_has_a_price(): void {
		$this->work( 'Priced', '$45' );
		$this->work( 'In words', 'Ask me' );
		$this->work( 'Finished commission' );
		$this->work( 'Draft', '$45', [ 'post_status' => 'draft' ] );
		$this->work( 'Behind a password', '$45', [ 'post_password' => 'x' ] );
		// Marked available says it is for sale, whether or not for how much.
		$this->say( $this->work( 'Marked' ), 'available' );

		$this->assertSame( [ 'In words', 'Marked', 'Priced' ], $this->listed( $this->studio ) );
	}

	public function test_what_has_gone_is_left_off(): void {
		$gallery = $this->place( 'Old Mill Gallery', 'retailer' );
		$this->work( 'Here', '$45' );
		$this->say( $this->work( 'Sold', '$45' ), 'sold_out' );
		$this->say( $this->work( 'Put away', '$45' ), 'unavailable', $this->studio );
		// The one original, sold on somebody else's wall.
		$this->say( $this->work( 'Sold at the gallery', '$45' ), 'sold_out', $gallery );
		// A print they ran out of, and there are more in the drawer.
		$print = $this->work( 'Still here', '$45' );
		$this->say( $print, 'limited', $this->studio );
		$this->say( $print, 'sold_out', $gallery );

		$sold_in_shop = $this->work( 'Sold in the shop', '$45' );
		add_filter( 'pkit_shop_listing', static fn ( $l, int $id ) => $id === $sold_in_shop ? [ 'sold_out' => true ] : $l, 10, 2 );

		$this->assertSame( [ 'Here', 'Still here' ], $this->listed( $this->studio ) );
	}

	/**
	 * A gallery has what was delivered to it, so a price is no sign that it
	 * has the work.
	 */
	public function test_a_retailers_sheet_lists_only_what_they_have(): void {
		$gallery = $this->place( 'Old Mill Gallery', 'retailer' );
		$this->work( 'At the studio', '$45' );
		$this->say( $this->work( 'On their wall', '$60' ), 'available', $gallery );

		$this->assertSame( [ 'On their wall' ], $this->listed( $gallery ) );
	}

	/**
	 * @dataProvider stands
	 */
	public function test_a_stand_lists_only_what_is_marked_available( array $trades ): void {
		update_option( Profiles\OPTION, $trades );
		$this->work( 'Not in season', '$4' );
		$this->say( $this->work( 'Picked today', '$5' ), 'abundant' );

		$this->assertSame( [ 'Picked today' ], $this->listed( $this->studio ) );
	}

	/**
	 * @return array<string, array{string[]}>
	 */
	public static function stands(): array {
		return [
			'farm'         => [ [ 'farm' ] ],
			'bakery'       => [ [ 'bakery' ] ],
			'beekeeping'   => [ [ 'beekeeping' ] ],
			'both'         => [ [ 'visual-arts', 'farm' ] ],
			'not said yet' => [ [] ],
		];
	}

	public function test_it_is_grouped_by_type_and_then_by_title(): void {
		$type = fn ( string $name ): int => self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => $name,
			]
		);
		$prints = $type( 'Zinc Prints' );
		$cards  = $type( 'Art Cards' );

		foreach ( [ [ 'Wren', $prints ], [ 'Loose', 0 ], [ 'Heron', $prints ], [ 'Birthday', $cards ] ] as [ $title, $term ] ) {
			$id = $this->work( $title, '$45' );
			if ( $term ) {
				wp_set_object_terms( $id, [ $term ], 'pkit_product_type' );
			}
			if ( 'Wren' === $title ) {
				// On the board already, which must not put it ahead.
				$this->say( $id, 'limited', $this->studio, 'Last two' );
			}
		}

		$groups = PriceSheet\groups( $this->studio );
		$this->assertSame( [ 'Art Cards', 'Zinc Prints', 'Other' ], array_column( $groups, 'label' ) );
		$this->assertSame( [ 'Birthday', 'Heron', 'Wren', 'Loose' ], $this->listed( $this->studio ) );
		$this->assertSame( [ '', 'Last two' ], array_column( $groups[1]['items'], 'quantity_note' ) );
	}

	/**
	 * Beside a list of work with no word at all, "Available" on two of them
	 * says the rest are not.
	 */
	public function test_an_artists_sheet_says_only_what_sets_a_piece_apart(): void {
		$this->say( $this->work( 'A', '$45' ), 'available' );
		$this->say( $this->work( 'B', '$45' ), 'abundant', $this->studio, 'Framed' );
		$this->say( $this->work( 'C', '$45' ), 'limited' );

		$this->assertSame( [ '', '', 'limited' ], array_column( PriceSheet\groups( $this->studio )[0]['items'], 'status' ) );
		$this->assertSame( [ '', 'Framed', 'Limited' ], $this->notes() );
	}

	public function test_a_stand_says_how_much_there_is(): void {
		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->say( $this->work( 'Kale', '$4' ), 'abundant', $this->studio, 'Two crates' );

		$this->assertSame( [ 'Abundant — Two crates' ], $this->notes() );
	}

	/* ── The screen ───────────────────────────────────── */

	public function test_it_prints_the_shops_price_and_no_status_where_none_is_set(): void {
		$work = $this->work( 'Heron', '$1' );
		add_filter( 'pkit_shop_listing', static fn ( $l, int $id ) => $id === $work ? [ 'price' => '$45.00 – $120.00' ] : $l, 10, 2 );

		$html = preg_replace( '/\s+/', ' ', $this->screen() );

		$this->assertStringContainsString( '$45.00 – $120.00', $html );
		$this->assertStringNotContainsString( '$1 ', $html );
		$this->assertDoesNotMatchRegularExpression( '/Available|Abundant|Limited/', wp_strip_all_tags( $html ) );
	}

	public function test_it_opens_on_your_own_place(): void {
		$first = $this->place( 'A Corner Gallery', 'retailer' );

		$this->assertStringContainsString( '— Mill Street Studio', $this->screen() );

		$_GET['location_id'] = (string) $first;
		$this->assertStringContainsString( '— A Corner Gallery', $this->screen() );
	}

	/**
	 * @dataProvider not_places
	 */
	public function test_it_names_nothing_but_your_places( string $asked ): void {
		$private = self::factory()->post->create(
			[
				'post_title'  => 'Secret plans',
				'post_status' => 'private',
			]
		);

		$_GET['location_id'] = sprintf( $asked, $private );
		$html                = $this->screen();

		$this->assertStringNotContainsString( 'Secret plans', $html );
		$this->assertStringContainsString( '— Mill Street Studio', $html );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function not_places(): array {
		return [
			'another post' => [ '%d' ],
			'less than 0'  => [ '-%d' ],
			'words'        => [ 'studio' ],
		];
	}

	public function test_an_empty_sheet_says_what_to_do(): void {
		$this->assertStringContainsString( 'has a price', $this->screen() );

		update_option( Profiles\OPTION, [ 'farm' ] );
		$this->assertStringContainsString( 'marked available', $this->screen() );
	}
}
