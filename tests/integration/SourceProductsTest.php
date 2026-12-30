<?php
/**
 * A source's page lists the products that use it.
 *
 * It never did. `_pkit_source_ids` is stored as integers, because its sanitize
 * callback casts them, and the page searched the serialized value for a quoted
 * string. The query was valid and simply matched nothing, so the "Used in" row
 * was left out as though no product had ever named the source.
 */

declare(strict_types=1);

use ProducerKit\Core\SingleContent;
use ProducerKit\Core\Sources;

final class SourceProductsTest extends WP_UnitTestCase {

	private function source( string $title = 'Hillside Mill' ): int {
		return (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_source',
				'post_status' => 'publish',
				'post_title'  => $title,
			]
		);
	}

	/**
	 * @param int[]                $source_ids
	 * @param array<string, mixed> $args
	 */
	private function product( string $title, array $source_ids, array $args = [] ): int {
		$id = (int) self::factory()->post->create(
			array_merge(
				[
					'post_type'   => 'pkit_product',
					'post_status' => 'publish',
					'post_title'  => $title,
				],
				$args
			)
		);
		update_post_meta( $id, '_pkit_source_ids', $source_ids );

		return $id;
	}

	/**
	 * @return string[]
	 */
	private function titles( int $source_id ): array {
		return wp_list_pluck( Sources\products_for( $source_id ), 'post_title' );
	}

	public function test_the_source_page_lists_a_product_that_uses_it(): void {
		$source = $this->source();
		$this->product( 'Country Sourdough', [ $source ] );

		$html = SingleContent\render_source_details( get_post( $source ) );

		$this->assertStringContainsString( 'Used in', $html );
		$this->assertStringContainsString( 'Country Sourdough', $html );
	}

	public function test_a_source_nothing_uses_has_no_row(): void {
		$html = SingleContent\render_source_details( get_post( $this->source() ) );

		$this->assertStringNotContainsString( 'Used in', $html );
	}

	public function test_only_products_naming_this_source_are_listed(): void {
		$mill  = $this->source();
		$other = $this->source( 'Valley Orchard' );

		$this->product( 'Rye Loaf', [ $other, $mill ] );
		$this->product( 'Apple Butter', [ $other ] );
		$this->product( 'Plain Crackers', [] );

		$this->assertSame( [ 'Rye Loaf' ], $this->titles( $mill ) );
	}

	/**
	 * A serialized list holds positions as well as values, and both look like
	 * `i:3;`. Matching the text alone would credit source 3 to any product
	 * with four or more sources.
	 */
	public function test_a_position_in_the_list_is_not_mistaken_for_an_id(): void {
		$sources = [];
		for ( $i = 0; $i < 4; $i++ ) {
			$sources[] = $this->source( "Source {$i}" );
		}
		$this->product( 'Many-Grain Loaf', $sources );

		// Not a real source: only the position 3 could match it.
		$this->assertNotContains( 3, $sources );
		$this->assertSame( [], $this->titles( 3 ) );
	}

	public function test_an_id_that_begins_with_another_is_not_matched(): void {
		$source = $this->source();
		$this->product( 'Oat Bar', [ (int) ( $source . '7' ) ] );

		$this->assertSame( [], $this->titles( $source ) );
	}

	/**
	 * The other direction refuses to name the sources behind anything that is
	 * not public (#102). Naming the product from the source's side would give
	 * away the same link.
	 */
	public function test_products_the_public_cannot_see_are_not_named(): void {
		$source = $this->source();
		$this->product( 'Draft Loaf', [ $source ], [ 'post_status' => 'draft' ] );
		$this->product( 'Private Loaf', [ $source ], [ 'post_status' => 'private' ] );
		$this->product( 'Locked Loaf', [ $source ], [ 'post_password' => 'secret' ] );
		$this->product( 'Public Loaf', [ $source ] );

		$this->assertSame( [ 'Public Loaf' ], $this->titles( $source ) );
	}

	public function test_products_are_listed_alphabetically(): void {
		$source = $this->source();
		$this->product( 'Rye Loaf', [ $source ] );
		$this->product( 'Country Sourdough', [ $source ] );

		$this->assertSame( [ 'Country Sourdough', 'Rye Loaf' ], $this->titles( $source ) );
	}

	public function test_nothing_is_returned_for_a_meaningless_id(): void {
		$this->product( 'Rye Loaf', [ 0 ] );

		$this->assertSame( [], $this->titles( 0 ) );
		$this->assertSame( [], $this->titles( -5 ) );
	}
}
