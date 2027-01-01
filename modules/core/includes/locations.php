<?php
/**
 * Which locations the public may be told about, which is the main one, what
 * kinds there are, and whether one is open.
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

/**
 * The kinds of place a location can be, as the editor offers them and as
 * visitors read them.
 *
 * @return array<string, string> Stored value => name.
 */
function types(): array {
	return [
		'stand'    => __( 'Farm Stand', 'producerkit' ),
		'studio'   => __( 'Studio or Workshop', 'producerkit' ),
		'market'   => __( 'Farmers Market', 'producerkit' ),
		'on-farm'  => __( 'On-Farm', 'producerkit' ),
		'retailer' => __( 'Retailer', 'producerkit' ),
		'other'    => __( 'Other', 'producerkit' ),
	];
}

function type_label( int $location_id ): string {
	$type = (string) get_post_meta( $location_id, '_pkit_location_type', true );

	return types()[ $type ] ?? ucfirst( $type );
}

/**
 * What a new location is until somebody says otherwise.
 *
 * One of OPENED_BY_HAND, always: with_switch() counts a location with nothing
 * stored as this.
 */
function default_type(): string {
	return \ProducerKit\DefaultPages\sells_from_a_stand() ? 'stand' : 'studio';
}

/**
 * The kinds of place the producer opens and closes, so the ones with a button
 * in the top bar. A market or a shop opens without them.
 */
const OPENED_BY_HAND = [ 'stand', 'studio' ];

/**
 * The published locations with that button, by name.
 *
 * @param array<string, mixed> $query Anything to add for get_posts().
 * @return \WP_Post[]
 */
function with_switch( array $query = [] ): array {
	return get_posts(
		$query + [
			'post_type'   => 'pkit_location',
			'post_status' => 'publish',
			'numberposts' => 50,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'meta_query'  => [
				'relation' => 'OR',
				[
					'key'     => '_pkit_location_type',
					'value'   => OPENED_BY_HAND,
					'compare' => 'IN',
				],
				// The type is stored only once something in its panel is.
				[
					'key'     => '_pkit_location_type',
					'compare' => 'NOT EXISTS',
				],
			],
		]
	);
}

/**
 * Whether a location is open right now, as visitors are told.
 *
 * The switch is only part of the answer. A location can keep to its weekly
 * schedule instead, and is closed outside its season whatever either says.
 */
function is_open( int $location_id ): bool {
	$is_open = (bool) get_post_meta( $location_id, '_pkit_is_open', true );

	// Schedules and seasons belong to the location-status module.
	if ( ! function_exists( '\\ProducerKit\\LocationStatus\\REST\\compute_schedule_status' ) ) {
		return $is_open;
	}

	$schedule = (string) get_post_meta( $location_id, '_pkit_weekly_schedule', true );
	if ( '' !== $schedule && get_post_meta( $location_id, '_pkit_auto_toggle', true ) ) {
		$is_open = \ProducerKit\LocationStatus\REST\compute_schedule_status( $schedule );
	}

	return $is_open && \ProducerKit\LocationStatus\REST\is_in_season(
		(string) get_post_meta( $location_id, '_pkit_season_start', true ),
		(string) get_post_meta( $location_id, '_pkit_season_end', true )
	);
}
