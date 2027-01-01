<?php
/**
 * Location status REST extensions.
 *
 * Adds a richer toggle endpoint and a public summary endpoint
 * that front-end blocks can poll without authentication.
 */

declare(strict_types=1);

namespace ProducerKit\LocationStatus\REST;

use ProducerKit\Core\LocalTime;
use ProducerKit\Core\Locations;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );

function register_routes(): void {
	$ns = 'producerkit/v1';

	/**
	 * PATCH /producerkit/v1/locations/{id}/status
	 *
	 * Enhanced toggle: sets is_open, status_message, and records timestamp.
	 * Designed to be called from the WP mobile app or admin bar.
	 */
	register_rest_route(
		$ns,
		'/locations/(?P<id>\d+)/status',
		[
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => __NAMESPACE__ . '\\update_status',
			'permission_callback' => fn () => current_user_can( 'edit_posts' ),
			'args'                => [
				'id'             => [
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				],
				'is_open'        => [
					'type'     => 'boolean',
					'required' => true,
				],
				'status_message' => [
					'type'    => 'string',
					'default' => '',
				],
			],
		]
	);

	/**
	 * GET /producerkit/v1/locations/{id}/info
	 *
	 * Public, cacheable summary for front-end blocks.
	 * Returns everything a visitor needs: open/closed, message, hours,
	 * address, Venmo, schedule, season dates.
	 */
	register_rest_route(
		$ns,
		'/locations/(?P<id>\d+)/info',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_info',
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

	/**
	 * GET /producerkit/v1/locations/status
	 *
	 * Public list of the places the producer opens and closes, and whether
	 * each is open. Not /locations, which is WordPress's own route for the post
	 * type.
	 */
	register_rest_route(
		$ns,
		'/locations/status',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\list_statuses',
			'permission_callback' => '__return_true',
		]
	);
}

/* ───────────────────────────────────────────────
 * Callbacks
 * ─────────────────────────────────────────────── */

function update_status( \WP_REST_Request $request ): \WP_REST_Response {
	$location_id    = $request->get_param( 'id' );
	$is_open        = $request->get_param( 'is_open' );
	$status_message = $request->get_param( 'status_message' );

	$post = get_post( $location_id );
	if ( ! $post || $post->post_type !== 'pkit_location' ) {
		return new \WP_REST_Response( [ 'message' => 'Location not found.' ], 404 );
	}

	// Update core meta.
	update_post_meta( $location_id, '_pkit_is_open', $is_open );

	// Update location-status-specific meta.
	update_post_meta( $location_id, '_pkit_status_message', sanitize_text_field( $status_message ) );
	update_post_meta( $location_id, '_pkit_last_toggled', gmdate( 'c' ) );

	/**
	 * Fires after a location is opened or closed.
	 *
	 * Feature plugins can hook here for notifications, logging, etc.
	 *
	 * @param int    $location_id
	 * @param bool   $is_open
	 * @param string $status_message
	 */
	do_action( 'pkit_location_status_changed', $location_id, $is_open, $status_message );

	return new \WP_REST_Response(
		[
			'id'             => $location_id,
			// Not simply what was asked for: a schedule or season can overrule it.
			'is_open'        => Locations\is_open( $location_id ),
			'status_message' => get_post_meta( $location_id, '_pkit_status_message', true ),
			'last_toggled'   => get_post_meta( $location_id, '_pkit_last_toggled', true ),
		],
		200
	);
}

function get_info( \WP_REST_Request $request ): \WP_REST_Response {
	$post = \ProducerKit\Core\BlockSubject\if_public( 'pkit_location', (int) $request->get_param( 'id' ) );
	if ( ! $post ) {
		return new \WP_REST_Response( [ 'message' => 'Location not found.' ], 404 );
	}

	return new \WP_REST_Response( build_data( $post ) + [ 'text' => banner_text( $post->ID ) ], 200 );
}

function list_statuses( \WP_REST_Request $request ): \WP_REST_Response {
	$locations = Locations\with_switch( [ 'has_password' => false ] );
	$result = array_map( fn ( \WP_Post $p ) => build_data( $p ), $locations );

	return new \WP_REST_Response( $result, 200 );
}

/* ───────────────────────────────────────────────
 * Helpers
 * ─────────────────────────────────────────────── */

function build_data( \WP_Post $post ): array {
	$id = $post->ID;

	$schedule     = get_post_meta( $id, '_pkit_weekly_schedule', true );
	$season_start = (string) get_post_meta( $id, '_pkit_season_start', true );
	$season_end   = (string) get_post_meta( $id, '_pkit_season_end', true );

	return [
		'id'              => $id,
		'name'            => $post->post_title,
		'type'            => get_post_meta( $id, '_pkit_location_type', true ),
		'type_label'      => Locations\type_label( $id ),
		'is_open'         => Locations\is_open( $id ),
		'in_season'       => is_in_season( $season_start, $season_end ),
		'status_message'  => get_post_meta( $id, '_pkit_status_message', true ),
		'last_toggled'    => get_post_meta( $id, '_pkit_last_toggled', true ),
		'address'         => get_post_meta( $id, '_pkit_address', true ),
		'hours'           => get_post_meta( $id, '_pkit_hours', true ),
		'schedule'        => $schedule ? json_decode( $schedule, true ) : null,
		'season_start'    => $season_start,
		'season_end'      => $season_end,
		'venmo_handle'    => get_post_meta( $id, '_pkit_venmo_handle', true ),
		'payment_methods' => \ProducerKit\Core\Payments\get_payment_methods( $id ),
		'lat'             => (float) get_post_meta( $id, '_pkit_lat', true ),
		'lng'             => (float) get_post_meta( $id, '_pkit_lng', true ),
	];
}

/**
 * The words on the status banner that change as the day goes on.
 *
 * Worked out here for the page and for the route it refreshes from, so a
 * refreshed banner says what a fresh page would, in the site's language.
 *
 * @return array{status: string, next_open: string, updated: string} Empty where there is nothing to say.
 */
function banner_text( int $id ): array {
	$is_open   = Locations\is_open( $id );
	$schedule  = (string) get_post_meta( $id, '_pkit_weekly_schedule', true );
	$next_open = '';

	if ( ! $is_open && is_in_season( (string) get_post_meta( $id, '_pkit_season_start', true ), (string) get_post_meta( $id, '_pkit_season_end', true ) ) ) {
		$next_open = compute_next_open( $schedule );
	}

	// Stored with its offset, so this is a true timestamp. current_time( 'timestamp' )
	// would be off by the site's whole offset beside it.
	$toggled = strtotime( (string) get_post_meta( $id, '_pkit_last_toggled', true ) );

	return [
		'status'    => $is_open ? __( 'Open Now', 'producerkit' ) : __( 'Closed', 'producerkit' ),
		'next_open' => '' === $next_open ? '' : sprintf(
			/* translators: %s: day and time the location next opens. */
			__( 'Next open: %s', 'producerkit' ),
			$next_open
		),
		'updated'   => ! $toggled ? '' : sprintf(
			/* translators: %s: human-readable time since the last update (e.g. "5 mins"). */
			__( 'Updated %s ago', 'producerkit' ),
			human_time_diff( $toggled, time() )
		),
	];
}

/**
 * Determine open/closed from a JSON-encoded weekly schedule.
 *
 * Schedule format: [{ "day": 6, "open": "13:00", "close": "16:00" }, ...]
 * Days: 0 = Sunday, 6 = Saturday (matches PHP date('w')).
 */
function compute_schedule_status( string $schedule_json ): bool {
	$schedule = json_decode( $schedule_json, true );
	if ( ! is_array( $schedule ) ) {
		return false;
	}

	$now     = current_datetime();
	$today   = (int) $now->format( 'w' );
	$current = $now->format( 'H:i' );

	foreach ( $schedule as $entry ) {
		if (
			isset( $entry['day'], $entry['open'], $entry['close'] )
			&& (int) $entry['day'] === $today
			&& $current >= $entry['open']
			&& $current < $entry['close']
		) {
			return true;
		}
	}

	return false;
}

/**
 * Check whether today falls within the season boundaries.
 */
function is_in_season( string $start, string $end ): bool {
	if ( empty( $start ) || empty( $end ) ) {
		return true; // No bounds defined = always in season.
	}

	$today      = current_time( 'Y-m-d' );
	$start_date = $start;
	$end_date   = $end;

	return $today >= $start_date && $today <= $end_date;
}

/**
 * Compute the next scheduled opening as a human-readable string.
 *
 * @param string $schedule_json JSON-encoded schedule array.
 * @return string e.g. "Saturday at 1:00 PM"
 */
function compute_next_open( string $schedule_json ): string {
	$schedule = json_decode( $schedule_json, true );
	if ( ! is_array( $schedule ) || empty( $schedule ) ) {
		return '';
	}

	$now   = current_datetime();
	$today = (int) $now->format( 'w' );
	$time  = $now->format( 'H:i' );

	$day_names = [
		0 => __( 'Sunday', 'producerkit' ),
		1 => __( 'Monday', 'producerkit' ),
		2 => __( 'Tuesday', 'producerkit' ),
		3 => __( 'Wednesday', 'producerkit' ),
		4 => __( 'Thursday', 'producerkit' ),
		5 => __( 'Friday', 'producerkit' ),
		6 => __( 'Saturday', 'producerkit' ),
	];

	$candidates = [];
	foreach ( $schedule as $entry ) {
		$day  = (int) ( $entry['day'] ?? -1 );
		$open = $entry['open'] ?? '';
		if ( $day < 0 || $day > 6 || ! $open ) {
			continue;
		}

		$delta = $day - $today;
		if ( $delta < 0 ) {
			$delta += 7;
		}
		if ( $delta === 0 && $time >= ( $entry['close'] ?? '23:59' ) ) {
			$delta = 7;
		}

		$candidates[] = [
			'delta' => $delta,
			'day'   => $day,
			'open'  => $open,
		];
	}

	if ( empty( $candidates ) ) {
		return '';
	}

	usort( $candidates, fn ( $a, $b ) => $a['delta'] <=> $b['delta'] );
	$next = $candidates[0];

	$formatted_time = LocalTime\clock( (string) $next['open'] );

	if ( $next['delta'] === 0 ) {
		/* translators: %s: opening time (e.g. "9:00 AM"). */
		return sprintf( __( 'Today at %s', 'producerkit' ), $formatted_time );
	}
	if ( $next['delta'] === 1 ) {
		/* translators: %s: opening time (e.g. "9:00 AM"). */
		return sprintf( __( 'Tomorrow at %s', 'producerkit' ), $formatted_time );
	}

	return sprintf( '%s at %s', $day_names[ $next['day'] ], $formatted_time );
}
