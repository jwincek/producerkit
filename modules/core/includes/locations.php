<?php
/**
 * Which locations the public may be told about, and which is the main one.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Locations;

defined( 'ABSPATH' ) || exit;

/**
 * An event's location, if it is one the public can see.
 *
 * An unpublished location gives null, the same as an event with none. Its name
 * and address used to be printed on every event held there, and a draft
 * location is quite likely to be somebody's home.
 */
function for_event( int $event_id ): ?\WP_Post {
	$location_id = (int) get_post_meta( $event_id, '_pkit_event_location_id', true );
	$location    = $location_id > 0 ? get_post( $location_id ) : null;

	if ( ! $location instanceof \WP_Post
		|| 'pkit_location' !== $location->post_type
		|| 'publish' !== $location->post_status
		|| '' !== (string) $location->post_password
	) {
		return null;
	}

	return $location;
}

/**
 * The producer's own place: what a block shows when no location was picked.
 *
 * Their own comes before a retailer that carries their goods, which is not
 * where to send someone who wants to visit. The one added first wins, so
 * adding a second later, for a market or a pop-up, doesn't move every block on
 * the site to it.
 *
 * @return int 0 when nothing is published.
 */
function main_id(): int {
	$query = [
		'post_type'     => 'pkit_location',
		'post_status'   => 'publish',
		'has_password'  => false,
		'numberposts'   => 1,
		'orderby'       => [
			'date' => 'ASC',
			'ID'   => 'ASC',
		],
		'fields'        => 'ids',
		'no_found_rows' => true,
	];

	$own = get_posts(
		$query + [
			'meta_query' => [
				'relation' => 'OR',
				[
					'key'     => '_pkit_location_type',
					'value'   => 'retailer',
					'compare' => '!=',
				],
				[
					'key'     => '_pkit_location_type',
					'compare' => 'NOT EXISTS',
				],
			],
		]
	);

	$found = $own ?: get_posts( $query );

	return $found ? (int) $found[0] : 0;
}

/**
 * The same, for the editor, which names it beside the choice.
 *
 * @return array{id: int, name: string}
 */
function main_for_editor(): array {
	$id = main_id();

	return [
		'id'   => $id,
		'name' => $id > 0 ? get_the_title( $id ) : '',
	];
}
