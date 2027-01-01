<?php
/**
 * REST API routes under the producerkit/v1 namespace.
 *
 * CPTs already expose themselves via show_in_rest + rest_namespace,
 * so these routes cover the custom availability table and any
 * cross-entity queries that feature plugins will need.
 */

declare(strict_types=1);

namespace ProducerKit\Core\REST;

use ProducerKit\Core\Availability;
use ProducerKit\Core\Locations;
use ProducerKit\Core\Requests;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );

foreach ( [ 'pkit_product', 'pkit_source', 'pkit_location', 'pkit_event' ] as $pkit_type ) {
	add_filter( "rest_prepare_{$pkit_type}", __NAMESPACE__ . '\\withhold_meta', 10, 3 );
}
unset( $pkit_type );

/**
 * Keep the details in when WordPress keeps the words in.
 *
 * It blanks the content and the excerpt of something behind a password, and
 * leaves its meta as it was. Here that is a price, the time of an event, or
 * the address of somebody's studio.
 */
function withhold_meta( \WP_REST_Response $response, \WP_Post $post, \WP_REST_Request $request ): \WP_REST_Response {
	// Core takes the password as a parameter too. It turns a wrong one away
	// only when it is in the address of a single item, so it is compared here.
	$given = $request['password'];
	if ( ! Requests\is_locked( $post ) || ( is_string( $given ) && hash_equals( $post->post_password, $given ) ) ) {
		return $response;
	}

	$data = $response->get_data();
	unset( $data['meta'] );
	$response->set_data( $data );

	return $response;
}

function register_routes(): void {
	$namespace = 'producerkit/v1';

	/* ── Availability ────────────────────────── */

	// GET  /producerkit/v1/availability          — all current rows
	// GET  /producerkit/v1/availability?product=1 — filtered by product
	register_rest_route(
		$namespace,
		'/availability',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_availability',
			'permission_callback' => '__return_true',
			'args'                => [
				'product'  => [
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				],
				'location' => [
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				],
			],
		]
	);

	// POST /producerkit/v1/availability          — upsert a row
	register_rest_route(
		$namespace,
		'/availability',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\upsert_availability',
			'permission_callback' => fn () => current_user_can( 'edit_posts' ),
			'args'                => [
				'product_id'     => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
				'location_id'    => [
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				],
				'status'         => [
					'type'     => 'string',
					'required' => true,
				],
				'quantity_note'  => [
					'type'    => 'string',
					'default' => '',
				],
				'effective_date' => [
					'type'     => 'string',
					'required' => true,
				],
				'expires_date'   => [
					'type'    => 'string',
					'default' => '',
				],
				'notes'          => [
					'type'    => 'string',
					'default' => '',
				],
			],
		]
	);

	// DELETE /producerkit/v1/availability/(?P<id>\d+)
	register_rest_route(
		$namespace,
		'/availability/(?P<id>\d+)',
		[
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => __NAMESPACE__ . '\\delete_availability',
			'permission_callback' => fn () => current_user_can( 'edit_posts' ),
			'args'                => [
				'id' => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
			],
		]
	);

	/* ── Cross-entity: product → sources ─── */

	// GET /producerkit/v1/products/(?P<id>\d+)/sources
	register_rest_route(
		$namespace,
		'/products/(?P<id>\d+)/sources',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_product_sources',
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
			],
		]
	);

	/* ── Cross-entity: event → location + products */

	// GET /producerkit/v1/events/(?P<id>\d+)/details
	register_rest_route(
		$namespace,
		'/events/(?P<id>\d+)/details',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_event_details',
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
			],
		]
	);

	/* ── Stand status (quick toggle) ─────── */

	// PATCH /producerkit/v1/locations/(?P<id>\d+)/toggle
	register_rest_route(
		$namespace,
		'/locations/(?P<id>\d+)/toggle',
		[
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => __NAMESPACE__ . '\\toggle_location_open',
			'permission_callback' => fn () => current_user_can( 'edit_posts' ),
			'args'                => [
				'id'      => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
				'is_open' => [
					'type'     => 'boolean',
					'required' => true,
				],
			],
		]
	);
}

/* ───────────────────────────────────────────────
 * Callbacks
 * ─────────────────────────────────────────────── */

function get_availability( \WP_REST_Request $request ): \WP_REST_Response {
	return new \WP_REST_Response(
		Availability\get_public(
			(int) $request->get_param( 'product' ),
			(int) $request->get_param( 'location' )
		),
		200
	);
}

function upsert_availability( \WP_REST_Request $request ): \WP_REST_Response {
	$data = [
		'product_id'     => $request->get_param( 'product_id' ),
		'location_id'    => $request->get_param( 'location_id' ),
		'status'         => $request->get_param( 'status' ),
		'quantity_note'  => $request->get_param( 'quantity_note' ),
		'effective_date' => $request->get_param( 'effective_date' ),
		'expires_date'   => $request->get_param( 'expires_date' ) ?: null,
		'notes'          => $request->get_param( 'notes' ),
	];

	$id = Availability\upsert( $data );

	if ( $id === false ) {
		return new \WP_REST_Response(
			[ 'message' => 'Invalid data. Check status value.' ],
			400,
		);
	}

	return new \WP_REST_Response( [ 'id' => $id ], $id ? 200 : 201 );
}

function delete_availability( \WP_REST_Request $request ): \WP_REST_Response {
	$deleted = Availability\delete_row( $request->get_param( 'id' ) );
	return new \WP_REST_Response( [ 'deleted' => $deleted ], $deleted ? 200 : 404 );
}

function get_product_sources( \WP_REST_Request $request ): \WP_REST_Response {
	// Checks the product is published before revealing anything about it —
	// this used to read the meta from any ID a caller supplied (#102).
	$sources = \ProducerKit\Core\Sources\for_product( (int) $request->get_param( 'id' ) );

	$result = array_map(
		fn ( \WP_Post $p ) => [
			'id'               => $p->ID,
			'title'            => $p->post_title,
			'excerpt'          => $p->post_excerpt,
			'source_name'      => get_post_meta( $p->ID, '_pkit_source_name', true ),
			'location'         => get_post_meta( $p->ID, '_pkit_source_location', true ),
			'history'          => get_post_meta( $p->ID, '_pkit_source_history', true ),
			'processing_notes' => get_post_meta( $p->ID, '_pkit_source_processing_notes', true ),
		],
		$sources
	);

	return new \WP_REST_Response( $result, 200 );
}

function get_event_details( \WP_REST_Request $request ): \WP_REST_Response {
	$event_id = (int) $request->get_param( 'id' );
	$event    = get_post( $event_id );

	// An unpublished event gets the same answer as an ID that was never used.
	if ( ! $event
		|| 'pkit_event' !== $event->post_type
		|| 'publish' !== $event->post_status
		|| '' !== (string) $event->post_password
	) {
		return new \WP_REST_Response( [ 'message' => 'Event not found.' ], 404 );
	}

	$product_ids = get_post_meta( $event_id, '_pkit_featured_product_ids', true ) ?: [];

	$loc_post = \ProducerKit\Core\Locations\for_event( $event_id );
	$location = $loc_post ? [
		'id'      => $loc_post->ID,
		'title'   => $loc_post->post_title,
		'address' => get_post_meta( $loc_post->ID, '_pkit_address', true ),
		'type'    => get_post_meta( $loc_post->ID, '_pkit_location_type', true ),
		'venmo'   => get_post_meta( $loc_post->ID, '_pkit_venmo_handle', true ),
	] : null;

	$products = [];
	if ( ! empty( $product_ids ) ) {
		$posts    = get_posts(
			[
				'post_type'    => 'pkit_product',
				'post__in'     => $product_ids,
				'numberposts'  => 20,
				'post_status'  => 'publish',
				'has_password' => false,
			]
		);
		$products = array_map(
			fn ( \WP_Post $p ) => [
				'id'    => $p->ID,
				'title' => $p->post_title,
				'price' => \ProducerKit\Core\Shop\price_parts( $p->ID )['price'],
			],
			$posts
		);
	}

	return new \WP_REST_Response(
		[
			'event'    => [
				'id'              => $event->ID,
				'title'           => $event->post_title,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core's own filter, which is how post content is meant to be rendered.
				'content'         => apply_filters( 'the_content', $event->post_content ),
				'start'           => get_post_meta( $event_id, '_pkit_start_datetime', true ),
				'end'             => get_post_meta( $event_id, '_pkit_end_datetime', true ),
				'recurrence_rule' => get_post_meta( $event_id, '_pkit_recurrence_rule', true ),
				// Four things any event can have. doors_datetime() rather than
				// the raw meta, so a doors time at or after the start is absent
				// instead of reading as "Doors 9pm, starts 7pm". The
				// event-manager module owns it and is optional.
				'also_appearing'  => get_post_meta( $event_id, '_pkit_also_appearing', true ),
				'doors'           => function_exists( '\\ProducerKit\\EventManager\\Meta\\doors_datetime' )
					? \ProducerKit\EventManager\Meta\doors_datetime( $event_id )
					: '',
				'age_restriction' => get_post_meta( $event_id, '_pkit_age_restriction', true ),
				'ticket_url'      => get_post_meta( $event_id, '_pkit_ticket_url', true ),
				'rsvp_cap'        => (int) get_post_meta( $event_id, '_pkit_rsvp_cap', true ),
				'donation_link'   => get_post_meta( $event_id, '_pkit_donation_link', true ),
			],
			'location' => $location,
			'products' => $products,
		],
		200
	);
}

function toggle_location_open( \WP_REST_Request $request ): \WP_REST_Response {
	$location_id = $request->get_param( 'id' );
	$is_open     = $request->get_param( 'is_open' );

	$post = get_post( $location_id );
	if ( ! $post || $post->post_type !== 'pkit_location' ) {
		return new \WP_REST_Response( [ 'message' => 'Location not found.' ], 404 );
	}

	update_post_meta( $location_id, '_pkit_is_open', $is_open );

	return new \WP_REST_Response(
		[
			'id'      => $location_id,
			'is_open' => Locations\is_open( $location_id ),
		],
		200
	);
}
