<?php
/**
 * Pre-order lifecycle: creation hardening, cancellation rules, status
 * transitions, hooks, and the REST surface.
 */

declare(strict_types=1);

use function ProducerKit\PreOrder\Orders\cancel_order_by_token;
use function ProducerKit\PreOrder\Orders\create_order;
use function ProducerKit\PreOrder\Orders\get_order_by_token;
use function ProducerKit\PreOrder\Orders\get_orders;
use function ProducerKit\PreOrder\Orders\update_status;

final class PreOrdersTest extends WP_UnitTestCase {

	private int $product;

	public function set_up(): void {
		parent::set_up();
		$this->product = self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'publish',
				'post_title'  => 'Kale',
			]
		);
		update_post_meta( $this->product, '_pkit_unit', 'bunch' );
		update_post_meta( $this->product, '_pkit_price', '$4' );
	}

	/** Most tests create several orders; lift the per-IP limit for them. */
	private function allow_many_orders(): void {
		add_filter( 'pkit_preorder_rate_limit', fn () => 100 );
	}

	private function tomorrow(): string {
		return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );
	}

	private function valid_order( array $overrides = [] ): array {
		return array_merge(
			[
				'name'        => 'Pat Customer',
				'pickup_date' => $this->tomorrow(),
				'items'       => [
					[
						'product_id' => $this->product,
						'qty'        => 2,
					],
				],
			],
			$overrides
		);
	}

	public function test_create_merges_duplicate_lines_and_snapshots_product(): void {
		$order = create_order(
			$this->valid_order(
				[
					'items' => [
						[
							'product_id' => $this->product,
							'qty'        => 3,
						],
						[
							'product_id' => $this->product,
							'qty'        => 2,
						],
					],
				]
			)
		);

		$this->assertNotWPError( $order );
		$this->assertCount( 1, $order['items'] );
		$this->assertSame( 5, $order['items'][0]['qty'] );
		$this->assertSame( 'Kale', $order['items'][0]['title'] );
		$this->assertSame( 'bunch', $order['items'][0]['unit'] );
		$this->assertGreaterThan( 0, $order['id'], 'insert id must survive the rate-limit transient write' );
		$this->assertSame( 32, strlen( $order['token'] ) );
		$this->assertSame( 1, did_action( 'pkit_preorder_created' ) );
	}

	public function test_create_rejects_bad_inputs(): void {
		$this->allow_many_orders();

		$cases = [
			'missing name'    => [ $this->valid_order( [ 'name' => '' ] ), 'name_required' ],
			'unknown product' => [
				$this->valid_order(
					[
						'items' => [
							[
								'product_id' => 999999,
								'qty'        => 1,
							],
						],
					]
				),
				'invalid_product',
			],
			'no items'        => [ $this->valid_order( [ 'items' => [] ] ), 'items_required' ],
			'far-future date' => [ $this->valid_order( [ 'pickup_date' => '2030-01-01' ] ), 'invalid_pickup_date' ],
			'past date'       => [ $this->valid_order( [ 'pickup_date' => '2020-01-01' ] ), 'invalid_pickup_date' ],
			'bad location'    => [ $this->valid_order( [ 'location_id' => 999999 ] ), 'invalid_location' ],
		];

		foreach ( $cases as $label => [$input, $expected_code] ) {
			$result = create_order( $input );
			$this->assertWPError( $result, $label );
			$this->assertSame( $expected_code, $result->get_error_code(), $label );
		}
	}

	public function test_honeypot_returns_fake_success_without_inserting(): void {
		$result = create_order( $this->valid_order( [ 'honeypot' => 'http://spam' ] ) );
		$this->assertSame( 0, $result['id'], 'bots get a fake success' );
		$this->assertSame( 0, get_orders()['total'], 'nothing may be stored' );
	}

	public function test_rate_limit_blocks_fourth_order(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->assertNotWPError( create_order( $this->valid_order( [ 'name' => "Customer {$i}" ] ) ) );
		}
		$fourth = create_order( $this->valid_order( [ 'name' => 'Customer 4' ] ) );
		$this->assertWPError( $fourth );
		$this->assertSame( 'rate_limited', $fourth->get_error_code() );
	}

	public function test_customer_cancel_allowed_only_while_pending_or_confirmed(): void {
		$this->allow_many_orders();

		$order = create_order( $this->valid_order() );
		update_status( $order['id'], 'confirmed' );
		$this->assertTrue( cancel_order_by_token( $order['token'] ), 'confirmed orders are cancellable' );
		$this->assertSame( 1, did_action( 'pkit_preorder_cancelled' ) );

		$order2 = create_order( $this->valid_order( [ 'name' => 'Second' ] ) );
		update_status( $order2['id'], 'ready' );
		$refused = cancel_order_by_token( $order2['token'] );
		$this->assertWPError( $refused );
		$this->assertSame( 'not_cancellable', $refused->get_error_code() );
	}

	public function test_status_transitions_fire_hook_and_reject_unknown_status(): void {
		$order = create_order( $this->valid_order() );

		$this->assertTrue( update_status( $order['id'], 'confirmed' ) );
		$this->assertTrue( update_status( $order['id'], 'ready' ) );
		$this->assertSame( 2, did_action( 'pkit_preorder_status_changed' ) );
		$this->assertSame( 'ready', get_order_by_token( $order['token'] )['status'] );

		$bad = update_status( $order['id'], 'teleported' );
		$this->assertWPError( $bad );
		$this->assertSame( 'invalid_status', $bad->get_error_code() );

		$missing = update_status( 999999, 'confirmed' );
		$this->assertSame( 'not_found', $missing->get_error_code() );
	}

	public function test_rest_create_lookup_and_cancel_by_token(): void {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/preorders' );
		$request->set_body_params(
			[
				'name'        => 'Rest Customer',
				'pickup_date' => $this->tomorrow(),
				'items'       => [
					[
						'product_id' => $this->product,
						'qty'        => 1,
					],
				],
			]
		);
		$created = rest_do_request( $request );
		$this->assertSame( 201, $created->get_status() );
		$token = $created->get_data()['order']['token'];

		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/preorders/{$token}" ) )->get_status() );

		$cancelled = rest_do_request( new WP_REST_Request( 'DELETE', "/producerkit/v1/preorders/{$token}" ) );
		$this->assertSame( 200, $cancelled->get_status() );
		$this->assertSame( 'cancelled', get_order_by_token( $token )['status'] );
	}

	public function test_rest_staff_routes_refuse_anonymous(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders' ) )->get_status() );

		$status = new WP_REST_Request( 'POST', '/producerkit/v1/preorders/1/status' );
		$status->set_body_params( [ 'status' => 'confirmed' ] );
		$this->assertSame( 401, rest_do_request( $status )->get_status() );
	}

	/**
	 * A pre-order is a customer's name, email and phone. edit_posts is
	 * Contributor, too low a bar for that, as it is for commissions and RSVPs.
	 */
	public function test_management_requires_more_than_contributor(): void {
		$cap = \ProducerKit\PreOrder\Orders\manage_cap();

		$this->assertFalse( user_can( self::factory()->user->create( [ 'role' => 'contributor' ] ), $cap ) );
		$this->assertTrue( user_can( self::factory()->user->create( [ 'role' => 'editor' ] ), $cap ) );
	}

	public function test_rest_staff_routes_refuse_contributor(): void {
		$order = create_order( $this->valid_order() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders/harvest' ) )->get_status() );

		$status = new WP_REST_Request( 'POST', "/producerkit/v1/preorders/{$order['id']}/status" );
		$status->set_body_params( [ 'status' => 'confirmed' ] );
		$this->assertSame( 403, rest_do_request( $status )->get_status() );
		$this->assertSame( 'pending', \ProducerKit\PreOrder\Orders\get_order( $order['id'] )['status'] );
	}

	/**
	 * A site can widen or narrow who manages pre-orders, as it can for
	 * commissions and RSVPs.
	 */
	public function test_the_capability_can_be_filtered(): void {
		$contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );
		add_filter( 'pkit_preorder_manage_cap', static fn (): string => 'edit_posts' );
		wp_set_current_user( $contributor );

		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders' ) )->get_status() );
	}

	public function test_rest_staff_routes_allow_editor(): void {
		$order = create_order( $this->valid_order() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$list = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertSame( 1, $list->get_data()['total'] );

		$status = new WP_REST_Request( 'POST', "/producerkit/v1/preorders/{$order['id']}/status" );
		$status->set_body_params( [ 'status' => 'confirmed' ] );
		$this->assertSame( 200, rest_do_request( $status )->get_status() );
	}

	/**
	 * A catalog doubles as a portfolio, so it holds finished work nobody can
	 * buy. What says otherwise is a price, or a word on the board.
	 *
	 * @dataProvider signs_of_being_for_sale
	 */
	public function test_only_what_is_for_sale_can_be_ordered( string $price, string $status, bool $for_sale ): void {
		update_post_meta( $this->product, '_pkit_price', $price );

		if ( '' !== $status ) {
			$this->put_on_the_board( $status );
		}

		// Showing everything offers what has run out, not what was never for sale.
		foreach ( [ true, false ] as $only_available ) {
			$offered = array_column( \ProducerKit\PreOrder\Orderable\products( $only_available ), 'id' );
			$this->assertSame( $for_sale, in_array( $this->product, $offered, true ) );
		}

		$order = create_order( $this->valid_order() );

		if ( $for_sale ) {
			$this->assertNotWPError( $order );
			return;
		}

		$this->assertWPError( $order );
		$this->assertSame( 'not_for_sale', $order->get_error_code() );
		$this->assertStringContainsString( 'Kale', $order->get_error_message() );
	}

	/**
	 * Last week's row is still in the table, and "available" comes before
	 * "sold out" in the alphabet.
	 */
	public function test_what_sold_out_today_is_not_offered_because_of_last_week(): void {
		$this->put_on_the_board( 'available', '-7 days' );
		$this->assertCount( 1, \ProducerKit\PreOrder\Orderable\products() );

		$this->put_on_the_board( 'sold_out' );
		$this->assertSame( [], \ProducerKit\PreOrder\Orderable\products() );
	}

	/**
	 * The same, for an order sent without the form: with no price, a word on
	 * the board is all that says it is for sale, and last week's is not it.
	 */
	public function test_what_sold_out_today_cannot_be_ordered_because_of_last_week(): void {
		update_post_meta( $this->product, '_pkit_price', '' );
		$this->put_on_the_board( 'available', '-7 days' );
		$this->assertNotWPError( create_order( $this->valid_order() ) );

		$this->put_on_the_board( 'sold_out' );
		$order = create_order( $this->valid_order() );

		$this->assertWPError( $order );
		$this->assertSame( 'not_for_sale', $order->get_error_code() );
	}

	/**
	 * A shop that has run out says nothing about what is left at the studio,
	 * which is where this is collected.
	 */
	public function test_the_form_goes_by_the_place_it_is_collected_from(): void {
		$place = static function ( string $type ): int {
			$id = self::factory()->post->create( [ 'post_type' => 'pkit_location' ] );
			update_post_meta( $id, '_pkit_location_type', $type );
			return $id;
		};
		$studio = $place( 'stand' );
		$shop   = $place( 'retailer' );
		$form   = static fn ( int $at ): string => do_blocks( '<!-- wp:producerkit/preorder-form {"locationId":' . $at . '} /-->' );

		// Nobody has said the studio still has one, so it has gone.
		$this->put_on_the_board( 'sold_out', 'now', $shop );
		$this->assertStringNotContainsString( 'Kale', $form( $studio ) );

		$this->put_on_the_board( 'available', '-7 days', $studio );
		$this->assertStringContainsString( 'Kale', $form( $studio ) );
		$this->assertStringNotContainsString( 'Kale', $form( $shop ) );

		// With no price, the studio's word is what says it is for sale.
		update_post_meta( $this->product, '_pkit_price', '' );
		$this->assertStringContainsString( 'Kale', $form( $studio ) );
		$this->assertNotWPError( create_order( $this->valid_order( [ 'location_id' => $studio ] ) ) );

		$this->put_on_the_board( 'sold_out', 'now', $studio );
		$this->assertStringNotContainsString( 'Kale', $form( $studio ) );
	}

	public function test_what_sold_out_in_the_shop_is_offered_only_if_you_say_there_is_more(): void {
		$titles = static fn (): array => array_column( \ProducerKit\PreOrder\Orderable\products(), 'title' );
		$this->assertSame( [ 'Kale' ], $titles() );

		add_filter(
			'pkit_shop_listing',
			static fn (): array => [
				'has_options' => false,
				'sold_out'    => true,
				'price'       => '$4.00',
			]
		);
		$this->assertSame( [], $titles() );

		$this->put_on_the_board( 'limited' );
		$this->assertSame( [ 'Kale' ], $titles() );
	}

	private function put_on_the_board( string $status, string $when = 'now', int $location = 0 ): void {
		\ProducerKit\Core\Availability\upsert(
			[
				'product_id'     => $this->product,
				'location_id'    => $location,
				'status'         => $status,
				'effective_date' => current_datetime()->modify( $when )->format( 'Y-m-d' ),
			]
		);
	}

	public static function signs_of_being_for_sale(): array {
		return [
			'a price'                        => [ '$4', '', true ],
			'a price in words'               => [ 'market price', '', true ],
			'on the board, no price'         => [ '', 'available', true ],
			'a few left, no price'           => [ '', 'limited', true ],
			'neither'                        => [ '', '', false ],
			'only spaces for a price'        => [ '  ', '', false ],
			'no price, and it has gone'      => [ '', 'sold_out', false ],
			'no price, and marked not to be' => [ '', 'unavailable', false ],
		];
	}
}
