<?php
/**
 * Which locations the public may be told about.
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
