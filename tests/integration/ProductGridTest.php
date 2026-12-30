<?php
/**
 * The Product Grid: price and availability inside core's Query Loop.
 *
 * Rendered as a page would render it, because the parts that can go wrong are
 * in the join — whether core passes the right product to the binding, and what
 * is left behind when a product has nothing to say.
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;
use ProducerKit\Core\ProductFields;

final class ProductGridTest extends WP_UnitTestCase {

	/**
	 * @param array<string, mixed> $args
	 */
	private function product( string $title, string $price = '', string $unit = '', array $args = [] ): int {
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
		update_post_meta( $id, '_pkit_price', $price );
		update_post_meta( $id, '_pkit_unit', $unit );

		return $id;
	}

	private function set_status( int $product, string $status ): void {
		Availability\upsert(
			[
				'product_id'     => $product,
				'status'         => $status,
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);
	}

	private static function bound( string $field, string $saved_text = '' ): string {
		return sprintf(
			'<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"producerkit/product","args":{"field":"%s"}}}}} --><p>%s</p><!-- /wp:paragraph -->',
			$field,
			$saved_text
		);
	}

	private static function grid( string $inner ): string {
		return do_blocks(
			'<!-- wp:query {"queryId":1,"query":{"perPage":12,"pages":0,"offset":0,"postType":"pkit_product","order":"asc","orderBy":"title","inherit":false},"namespace":"producerkit/product-grid"} -->'
			. '<div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /-->'
			. $inner
			. '<!-- /wp:post-template --></div><!-- /wp:query -->'
		);
	}

	/**
	 * The rendered <li> for one product.
	 */
	private static function card( string $html, int $product ): string {
		preg_match( '~<li class="[^"]*\bpost-' . $product . '\b.*?</li>~s', $html, $m );

		return self::plain( $m[0] ?? '' );
	}

	/**
	 * Core adds a class to every paragraph from 7.0. It is not what these
	 * tests are about, and 6.9 does not add it.
	 */
	private static function plain( string $html ): string {
		return str_replace( '<p class="wp-block-paragraph">', '<p>', $html );
	}

	public function test_each_product_shows_its_own_price_and_status(): void {
		$heron = $this->product( 'Heron Linocut', '$45', 'print' );
		$owl   = $this->product( 'Barn Owl', '$250' );
		$this->set_status( $heron, 'limited' );
		$this->set_status( $owl, 'sold_out' );

		$html = self::grid( self::bound( 'price' ) . self::bound( 'status' ) );

		$this->assertStringContainsString( '<p>$45 / print</p>', self::card( $html, $heron ) );
		$this->assertStringContainsString( '<p>Limited</p>', self::card( $html, $heron ) );
		$this->assertStringContainsString( '<p>$250</p>', self::card( $html, $owl ) );
		$this->assertStringContainsString( '<p>Sold out</p>', self::card( $html, $owl ) );
	}

	/**
	 * The reason this exists beside the availability board, which leaves out
	 * anything without a current status.
	 */
	public function test_a_product_with_no_status_is_still_listed(): void {
		$logo = $this->product( 'Bakery Logo' );

		$card = self::card( self::grid( self::bound( 'price' ) . self::bound( 'status' ) ), $logo );

		$this->assertStringContainsString( 'Bakery Logo', $card );
		$this->assertStringNotContainsString( '<p', $card, 'An empty paragraph leaves a gap in the grid.' );
	}

	/**
	 * Core keeps a block's saved text when a binding answers null. That text is
	 * whatever stood in for the price in the editor.
	 */
	public function test_text_saved_in_the_block_never_reaches_a_visitor(): void {
		$logo = $this->product( 'Bakery Logo' );

		$card = self::card( self::grid( self::bound( 'price', 'Stand-in words' ) ), $logo );

		$this->assertNotSame( '', $card );
		$this->assertStringNotContainsString( 'Stand-in words', $card );
	}

	public function test_an_unknown_field_shows_nothing(): void {
		$heron = $this->product( 'Heron Linocut', '$45' );

		$this->assertStringNotContainsString( '<p', self::card( self::grid( self::bound( 'cost', 'Old' ) ), $heron ) );
	}

	public function test_an_empty_paragraph_of_someone_elses_is_left_alone(): void {
		$this->assertStringContainsString(
			'<p></p>',
			self::plain( do_blocks( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' ) )
		);
	}

	public function test_a_unit_without_a_price_is_not_a_price(): void {
		$this->assertSame( '', ProductFields\price( $this->product( 'Zine', '', 'each' ) ) );
	}

	/* ── Who may see it ───────────────────────────────────────── */

	private function bound_value( int $post_id, string $post_type = 'pkit_product' ): string {
		$block = new WP_Block(
			[
				'blockName'    => 'core/paragraph',
				'attrs'        => [],
				'innerBlocks'  => [],
				'innerHTML'    => '<p></p>',
				'innerContent' => [ '<p></p>' ],
			]
		);

		$block->context = [
			'postId'   => $post_id,
			'postType' => $post_type,
		];

		return ProductFields\binding_value( [ 'field' => 'price' ], $block );
	}

	public function test_a_visitor_is_not_told_about_products_they_cannot_see(): void {
		wp_set_current_user( 0 );

		$this->assertSame( '$45', $this->bound_value( $this->product( 'Public', '$45' ) ) );

		$this->assertSame( '', $this->bound_value( $this->product( 'Draft', '$45', '', [ 'post_status' => 'draft' ] ) ) );
		$this->assertSame( '', $this->bound_value( $this->product( 'Private', '$45', '', [ 'post_status' => 'private' ] ) ) );
		$this->assertSame( '', $this->bound_value( $this->product( 'Locked', '$45', '', [ 'post_password' => 'secret' ] ) ) );
	}

	public function test_only_a_product_can_answer(): void {
		$page = (int) self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_post_meta( $page, '_pkit_price', '$45' );

		$this->assertSame( '', $this->bound_value( $page, 'page' ) );
		// A context claiming to be a product is not taken at its word.
		$this->assertSame( '', $this->bound_value( $page ) );
		$this->assertSame( '', $this->bound_value( 0 ) );
	}

	/* ── The editor ───────────────────────────────────────────── */

	/**
	 * @return array<string, mixed>
	 */
	private function rest_product( int $id, string $context ): array {
		$request = new WP_REST_Request( 'GET', '/producerkit/v1/products/' . $id );
		$request->set_param( 'context', $context );

		return (array) rest_do_request( $request )->get_data();
	}

	public function test_the_editor_is_given_the_text_visitors_see(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$heron = $this->product( 'Heron Linocut', '$45', 'print' );
		$this->set_status( $heron, 'limited' );

		$this->assertSame(
			[
				'price'  => '$45 / print',
				'status' => 'Limited',
			],
			$this->rest_product( $heron, 'edit' )['pkit_display'] ?? null
		);
	}

	public function test_the_public_api_does_not_gain_a_field(): void {
		wp_set_current_user( 0 );

		$response = $this->rest_product( $this->product( 'Heron Linocut', '$45' ), 'view' );

		$this->assertSame( 'Heron Linocut', $response['title']['rendered'] ?? '' );
		$this->assertArrayNotHasKey( 'pkit_display', $response );
	}

	public function test_the_inserter_finds_the_grid_by_the_trades_own_word(): void {
		$keywords = ProductFields\for_editor()['keywords'];

		$this->assertContains( get_post_type_object( 'pkit_product' )->labels->name, $keywords );
		$this->assertContains( get_post_type_object( 'pkit_product' )->labels->menu_name, $keywords );
	}

	public function test_the_binding_source_is_registered_with_the_context_it_reads(): void {
		$source = get_block_bindings_source( ProductFields\SOURCE );

		$this->assertNotNull( $source );
		$this->assertSame( [ 'postId', 'postType' ], $source->uses_context );
	}
}
