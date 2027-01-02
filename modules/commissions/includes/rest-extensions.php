<?php
/**
 * REST routes for commissions, under producerkit/v1.
 *
 * Public:
 *   POST   /commissions                          submit a request
 *   GET    /commissions/token/{token}            the customer's own view
 *   POST   /commissions/quote/{token}/accept     accept a quote
 *   POST   /commissions/quote/{token}/decline    decline a quote
 *
 * Staff (edit_posts):
 *   GET    /commissions                          list, optionally by status
 *   POST   /commissions/{id}/quote               send a quote
 *   POST   /commissions/{id}/status              move the status on
 *   DELETE /commissions/{id}/files               delete what they sent with it
 *
 * The public accept/decline routes authenticate with the quote token alone —
 * the guest has no account, and the token is the capability. They are POST
 * rather than GET so a link preview, a scanner, or a mail client prefetching
 * the URL cannot accept a quote on the customer's behalf.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\REST;

use ProducerKit\Commissions\Files;
use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Stages;
use ProducerKit\Commissions\Portfolio;
use ProducerKit\Commissions\Store;
use ProducerKit\Core\Requests;

defined( 'ABSPATH' ) || exit;

const NAMESPACE_V1 = 'producerkit/v1';

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );

function register_routes(): void {
	register_rest_route(
		NAMESPACE_V1,
		'/commissions',
		[
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => __NAMESPACE__ . '\\create',
				'permission_callback' => '__return_true',
				'args'                => create_args(),
			],
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => __NAMESPACE__ . '\\index',
				'permission_callback' => fn () => current_user_can( Store\manage_cap() ),
			],
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/token/(?P<token>[A-Za-z0-9]{16,64})',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\show_by_token',
			'permission_callback' => '__return_true',
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/quote/(?P<token>[A-Za-z0-9]{16,64})/(?P<decision>accept|decline)',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\decide',
			'permission_callback' => '__return_true',
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/(?P<id>\d+)/quote',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\quote',
			'permission_callback' => fn () => current_user_can( Store\manage_cap() ),
			'args'                => [
				// Left out, the quote asks for its whole price.
				'deposit'      => [
					'type'              => 'number',
					'validate_callback' => 'rest_validate_request_arg',
				],
				'deposit_kind' => [
					'type'              => 'string',
					'enum'              => [ 'percent', 'fixed' ],
					'default'           => 'percent',
					'validate_callback' => 'rest_validate_request_arg',
				],
				'stages'       => Stages\schema() + [
					'default'           => [],
					'validate_callback' => 'rest_validate_request_arg',
				],
				// Left out, the shop's sales tax applies as usual.
				'charge_tax'   => [
					'type'              => 'boolean',
					'default'           => true,
					'validate_callback' => 'rest_validate_request_arg',
				],
				'scope'        => [
					'type'              => 'string',
					'validate_callback' => 'rest_validate_request_arg',
				],
				// Null for one that says nothing about changes. 0 says there are none.
				'revisions'    => [
					'type'              => [ 'integer', 'null' ],
					'minimum'           => 0,
					'maximum'           => 99,
					'validate_callback' => 'rest_validate_request_arg',
				],
				'usage_rights' => [
					'type'              => 'string',
					'validate_callback' => 'rest_validate_request_arg',
				],
				'maker_note'   => [
					'type'              => 'string',
					'validate_callback' => 'rest_validate_request_arg',
				],
			],
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/(?P<id>\d+)/status',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\status',
			'permission_callback' => fn () => current_user_can( Store\manage_cap() ),
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/(?P<id>\d+)/files',
		[
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => __NAMESPACE__ . '\\delete_files',
			'permission_callback' => fn () => current_user_can( Store\manage_cap() ),
		]
	);

	register_rest_route(
		NAMESPACE_V1,
		'/commissions/(?P<id>\d+)/product',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\add_to_portfolio',
			'permission_callback' => fn () => Portfolio\may_add(),
		]
	);
}

function add_to_portfolio( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$work = Portfolio\add( (int) $request->get_param( 'id' ) );

	return is_wp_error( $work ) ? $work : new \WP_REST_Response( $work, $work['created'] ? 201 : 200 );
}

/**
 * @return array<string, array<string, mixed>>
 */
function create_args(): array {
	return [
		'name'         => [
			'required' => true,
			'type'     => 'string',
		],
		'email'        => [
			'required' => true,
			'type'     => 'string',
		],
		'description'  => [
			'required' => true,
			'type'     => 'string',
		],
		'phone'        => [ 'type' => 'string' ],
		'product_type' => [ 'type' => 'string' ],
		// Question => answer, for a type with questions of its own.
		'answers'      => [ 'type' => 'object' ],
		'material'     => [ 'type' => 'string' ],
		'budget_range' => [ 'type' => 'string' ],
		'deadline'     => [ 'type' => 'string' ],
		// One to a line.
		'links'        => [ 'type' => 'string' ],
		// Printed by a form that takes files. The files themselves come as files
		// do, in a box named files[].
		'files_key'    => [ 'type' => 'string' ],
		// Honeypot. Named for what a bot expects to see, not what it does.
		'website'      => [ 'type' => 'string' ],
	] + Requests\spam_guard_args();
}

/**
 * Map an error code to a status, preserving one the error already carries.
 */
function error_status( \WP_Error $error ): int {
	// The spam guard sets its own status (403) and names its codes after the
	// guard that fired, so a fixed map cannot cover them. Honour what the
	// error already says before falling back.
	$existing = $error->get_error_data();
	if ( is_array( $existing ) && isset( $existing['status'] ) ) {
		return (int) $existing['status'];
	}

	return [
		'rate_limited'       => 429,
		'not_found'          => 404,
		'invalid_transition' => 409,
		'use_send_quote'     => 409,
		'db_error'           => 500,
	][ $error->get_error_code() ] ?? 400;
}

function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$data = [
		'name'         => (string) $request->get_param( 'name' ),
		'email'        => (string) $request->get_param( 'email' ),
		'description'  => (string) $request->get_param( 'description' ),
		'phone'        => (string) $request->get_param( 'phone' ),
		'product_type' => (string) $request->get_param( 'product_type' ),
		'answers'      => $request->get_param( 'answers' ),
		'material'     => (string) $request->get_param( 'material' ),
		'budget_range' => (string) $request->get_param( 'budget_range' ),
		'deadline'     => (string) $request->get_param( 'deadline' ),
		'links'        => (string) $request->get_param( 'links' ),
		'files'        => $request->get_file_params()['files'] ?? null,
		'files_key'    => (string) $request->get_param( 'files_key' ),
		'honeypot'     => (string) $request->get_param( 'website' ),
	] + Requests\sent_spam_guard_fields( $request );

	$result = Store\create( $data );

	if ( is_wp_error( $result ) ) {
		$result->add_data( [ 'status' => error_status( $result ) ] );
		return $result;
	}

	return new \WP_REST_Response( $result, 201 );
}

function index( \WP_REST_Request $request ): \WP_REST_Response {
	return new \WP_REST_Response(
		Store\list_commissions(
			[
				'status' => (string) $request->get_param( 'status' ),
				'limit'  => (int) ( $request->get_param( 'limit' ) ?: 50 ),
				'offset' => (int) $request->get_param( 'offset' ),
			]
		)
	);
}

function show_by_token( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$commission = Store\find_by_token( (string) $request->get_param( 'token' ) );

	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ), [ 'status' => 404 ] );
	}

	return new \WP_REST_Response( with_payment( Store\to_public( $commission ) ) );
}

/**
 * Accept or decline a quote using the quote token.
 */
function decide( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$commission = Store\find_by_quote_token( (string) $request->get_param( 'token' ) );

	if ( null === $commission ) {
		// Covers both "no such token" and "expired": a guest cannot tell the
		// difference, and neither answer helps someone guessing.
		return new \WP_Error(
			'not_found',
			__( 'That quote link is no longer valid. Please ask for a new one.', 'producerkit' ),
			[ 'status' => 404 ]
		);
	}

	$decision = 'accept' === $request->get_param( 'decision' ) ? 'accepted' : 'declined';
	$result   = Store\set_status( (int) $commission['id'], $decision, true );

	if ( is_wp_error( $result ) ) {
		$result->add_data( [ 'status' => error_status( $result ) ] );
		return $result;
	}

	return new \WP_REST_Response( with_payment( $result ) );
}

/**
 * Add what the customer needs to know about paying.
 */
function with_payment( array $commission ): array {
	return $commission + [ 'payment' => Payments\for_customer( $commission ) ];
}

function quote( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$deposit = $request->get_param( 'deposit' );
	$kind    = (string) $request->get_param( 'deposit_kind' );
	$rounds  = $request->get_param( 'revisions' );
	$terms   = [
		'scope'        => (string) $request->get_param( 'scope' ),
		'revisions'    => null === $rounds ? null : (int) $rounds,
		'usage_rights' => (string) $request->get_param( 'usage_rights' ),
		'charge_tax'   => (bool) $request->get_param( 'charge_tax' ),
		'stages'       => (array) $request->get_param( 'stages' ),
	];
	$result  = Store\send_quote(
		(int) $request->get_param( 'id' ),
		(float) $request->get_param( 'price' ),
		(string) $request->get_param( 'estimated_date' ),
		(string) $request->get_param( 'maker_note' ),
		null === $deposit ? null : (float) $deposit,
		$kind,
		$terms
	);

	if ( is_wp_error( $result ) ) {
		$result->add_data( [ 'status' => error_status( $result ) ] );
		return $result;
	}

	// Most makers ask for the same share every time, so the form starts there.
	// An amount of money was right for one price and says nothing about the next.
	if ( null !== $deposit && 'percent' === $kind ) {
		update_option( Store\USUAL_DEPOSIT_OPTION, (float) $deposit );
	}

	// So are these, by and large. What is included is different every time.
	$usual = (array) get_option( Store\USUAL_TERMS_OPTION, [] );

	if ( $request->has_param( 'revisions' ) || $request->has_param( 'usage_rights' ) ) {
		$usual['revisions']    = $result['revisions'];
		$usual['usage_rights'] = $result['usage_rights'];
	}

	// A job without any says nothing about the next one that needs them.
	if ( $terms['stages'] ) {
		$usual['stages'] = Stages\to_remember( $result['quoted_stages'], $terms['stages'], $kind );
	}

	if ( $usual ) {
		update_option( Store\USUAL_TERMS_OPTION, $usual, false );
	}

	return new \WP_REST_Response( $result );
}

function status( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$result = Store\set_status(
		(int) $request->get_param( 'id' ),
		(string) $request->get_param( 'status' )
	);

	if ( is_wp_error( $result ) ) {
		$result->add_data( [ 'status' => error_status( $result ) ] );
		return $result;
	}

	return new \WP_REST_Response( $result );
}

function delete_files( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$commission = Store\get( (int) $request->get_param( 'id' ) );

	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ), [ 'status' => 404 ] );
	}

	Files\discard_for( $commission );

	return new \WP_REST_Response( Store\to_public( (array) Store\get( (int) $commission['id'] ) ) );
}
