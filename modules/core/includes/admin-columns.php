<?php
/**
 * Custom admin columns for plugin CPT list tables.
 *
 * Adds sortable columns with key meta for:
 *   - Products: price, availability status
 *   - Events: start date, location, RSVP count
 *   - Locations: type, open/closed status
 *
 * Taxonomy columns (product type, season, event type) are handled
 * automatically by show_admin_column => true in taxonomy registration.
 */

declare(strict_types=1);

namespace ProducerKit\Core\AdminColumns;

use ProducerKit\Core\EventTimes;

defined( 'ABSPATH' ) || exit;

/* ───────────────────────────────────────────────
 * Sorting
 * ─────────────────────────────────────────────── */

/** The columns that sort by a stored detail, and which one. */
const SORTED_BY = [
	'pkit_event_date' => '_pkit_start_datetime',
	'pkit_loc_type'   => '_pkit_location_type',
];

/**
 * Query arguments that sort by a stored detail and keep what hasn't got it.
 *
 * Naming the detail as `meta_key` leaves out every item without one, and an
 * item saved with only a title has none. Those come first going up and last
 * coming down, by title, so that each is on one page of a long list.
 *
 * @param string $order ASC or DESC.
 * @return array{meta_query: array<int|string, mixed>, orderby: array<string, string>}
 */
function sorted_by( string $key, string $order ): array {
	return [
		'meta_query' => [
			'relation'  => 'OR',
			// Sorting reads this one. WordPress joins it to the detail
			// itself, so it holds the value where there is one.
			'pkit_sort' => [
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			],
			[
				'key'     => $key,
				'compare' => 'EXISTS',
			],
		],
		'orderby'    => [
			'pkit_sort' => $order,
			'title'     => 'ASC',
			'ID'        => 'ASC',
		],
	];
}

/**
 * Every product in order of the price shown for it, those without one first
 * going up and last coming down.
 *
 * Worked out here because the database can't: a price is typed as text, where
 * "$120" comes before "$45", or belongs to the shop and isn't stored at all.
 *
 * @param string $order ASC or DESC.
 * @return int[]
 */
function products_by_price( string $order ): array {
	$ids = get_posts(
		[
			'post_type'   => 'pkit_product',
			'post_status' => array_keys( get_post_stati() ),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'fields'      => 'ids',
		]
	);
	update_meta_cache( 'post', $ids );

	$amounts = [];
	foreach ( $ids as $id ) {
		$amounts[ $id ] = \ProducerKit\Core\Shop\amount( $id ) ?? -1.0;
	}

	// Sorting keeps equals as they were, which is by title.
	$down = 'ASC' !== strtoupper( $order );
	usort( $ids, static fn ( int $a, int $b ): int => $down ? $amounts[ $b ] <=> $amounts[ $a ] : $amounts[ $a ] <=> $amounts[ $b ] );

	return $ids;
}

add_action( 'pre_get_posts', __NAMESPACE__ . '\\sort_list' );

/**
 * Sort a list by the column asked for. Events open in date order.
 */
function sort_list( \WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}

	$column = $query->get( 'orderby' );
	$order  = (string) $query->get( 'order' );

	if ( ! $column && 'pkit_event' === $query->get( 'post_type' ) ) {
		$column = 'pkit_event_date';
		$order  = 'ASC';
	}

	if ( 'pkit_price' === $column ) {
		$ids  = products_by_price( $order );
		$only = array_map( 'intval', (array) $query->get( 'post__in' ) );

		$query->set( 'post__in', $only ? array_values( array_intersect( $ids, $only ) ) ?: [ 0 ] : $ids );
		$query->set( 'orderby', 'post__in' );
		return;
	}

	if ( ! is_string( $column ) || ! isset( SORTED_BY[ $column ] ) ) {
		return;
	}

	$sorted = sorted_by( SORTED_BY[ $column ], $order );

	$query->set( 'orderby', $sorted['orderby'] );
	$query->set( 'meta_query', array_filter( [ $query->get( 'meta_query' ), $sorted['meta_query'] ] ) );
}

/* ───────────────────────────────────────────────
 * Product columns
 * ─────────────────────────────────────────────── */

add_filter(
	'manage_pkit_product_posts_columns',
	function ( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			// Insert after title.
			if ( $key === 'title' ) {
				$new['pkit_price']        = __( 'Price', 'producerkit' );
				$new['pkit_availability'] = __( 'Availability', 'producerkit' );
			}
		}
		// Remove the default date column — not useful for products.
		unset( $new['date'] );
		return $new;
	}
);

add_action(
	'manage_pkit_product_posts_custom_column',
	function ( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'pkit_price':
				[ 'price' => $price, 'unit' => $unit ] = \ProducerKit\Core\Shop\price_parts( $post_id );
				if ( $price ) {
					echo esc_html( $price );
					if ( $unit ) {
						echo '<span style="opacity:0.6"> / ' . esc_html( $unit ) . '</span>';
					}
				} else {
					echo '<span style="opacity:0.4">—</span>';
				}
				break;

			case 'pkit_availability':
				$rows = \ProducerKit\Core\Shop\status_rows( $post_id );
				if ( ! empty( $rows ) ) {
					$row         = $rows[0];
					$status_text = \ProducerKit\Core\Availability\status_label( (string) $row->status );
					$colors      = [
						'abundant'    => '#065f46',
						'available'   => '#1e40af',
						'limited'     => '#92400e',
						'sold_out'    => '#991b1b',
						'unavailable' => '#6b7280',
					];
					$bgs         = [
						'abundant'    => '#d1fae5',
						'available'   => '#dbeafe',
						'limited'     => '#fef3c7',
						'sold_out'    => '#fee2e2',
						'unavailable' => '#f3f4f6',
					];
					$color       = $colors[ $row->status ] ?? '#6b7280';
					$bg          = $bgs[ $row->status ] ?? '#f3f4f6';

					printf(
						'<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:12px;font-weight:600;background:%s;color:%s">%s</span>',
						esc_attr( $bg ),
						esc_attr( $color ),
						esc_html( $status_text ),
					);
					if ( $row->quantity_note ) {
						echo '<br><span style="font-size:12px;opacity:0.7">' . esc_html( $row->quantity_note ) . '</span>';
					}
				} else {
					echo '<span style="opacity:0.4">—</span>';
				}
				break;
		}
	},
	10,
	2
);

// Make price column sortable.
add_filter(
	'manage_edit-pkit_product_sortable_columns',
	function ( array $columns ): array {
		$columns['pkit_price'] = 'pkit_price';
		return $columns;
	}
);

/* ───────────────────────────────────────────────
 * Event columns
 * ─────────────────────────────────────────────── */

add_filter(
	'manage_pkit_event_posts_columns',
	function ( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( $key === 'title' ) {
				$new['pkit_event_date']     = __( 'Event Date', 'producerkit' );
				$new['pkit_event_location'] = __( 'Location', 'producerkit' );
				$new['pkit_event_rsvp']     = __( 'RSVPs', 'producerkit' );
			}
		}
		unset( $new['date'] );
		return $new;
	}
);

add_action(
	'manage_pkit_event_posts_custom_column',
	function ( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'pkit_event_date':
				$start = get_post_meta( $post_id, '_pkit_start_datetime', true );
				$end   = get_post_meta( $post_id, '_pkit_end_datetime', true );

				if ( $start ) {
					echo esc_html( EventTimes\short_dates( (string) $start, (string) $end ) );
					echo '<br><span style="font-size:12px;opacity:0.7">';
					echo esc_html( EventTimes\describe( (string) $start, (string) $end )['time'] );
					echo '</span>';

					if ( EventTimes\is_over( $post_id ) ) {
						echo '<br><span style="font-size:11px;color:#6b7280;font-style:italic">' . esc_html__( 'Past', 'producerkit' ) . '</span>';
					}
				} else {
					echo '<span style="opacity:0.4">—</span>';
				}

				// Cancelled badge.
				if ( (bool) get_post_meta( $post_id, '_pkit_cancelled', true ) ) {
					echo '<br><span style="display:inline-block;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;background:#fee2e2;color:#991b1b">Cancelled</span>';
				}
				break;

			case 'pkit_event_location':
				$location_id = (int) get_post_meta( $post_id, '_pkit_event_location_id', true );
				if ( $location_id > 0 ) {
					$location = get_post( $location_id );
					if ( $location ) {
						printf(
							'<a href="%s">%s</a>',
							esc_url( get_edit_post_link( $location_id ) ),
							esc_html( $location->post_title ),
						);
					} else {
						echo '<span style="opacity:0.4">—</span>';
					}
				} else {
					echo '<span style="opacity:0.4">—</span>';
				}
				break;

			case 'pkit_event_rsvp':
				$enabled = (bool) get_post_meta( $post_id, '_pkit_rsvp_enabled', true );
				if ( ! $enabled ) {
					echo '<span style="opacity:0.4">Off</span>';
					break;
				}

				if ( function_exists( 'ProducerKit\\EventManager\\RSVP\\get_headcount' ) ) {
					$headcount = \ProducerKit\EventManager\RSVP\get_headcount( $post_id );
					$cap       = (int) get_post_meta( $post_id, '_pkit_rsvp_cap', true );
					$closed    = (bool) get_post_meta( $post_id, '_pkit_rsvp_closed', true );

					echo '<strong>' . (int) $headcount . '</strong>';
					if ( $cap > 0 ) {
						echo ' / ' . (int) $cap;
					}
					echo ' people';

					if ( $closed ) {
						echo '<br><span style="font-size:11px;color:#92400e">Closed</span>';
					} elseif ( $cap > 0 && $headcount >= $cap ) {
						echo '<br><span style="font-size:11px;color:#991b1b;font-weight:600">Full</span>';
					}
				} else {
					echo '<span style="opacity:0.4">—</span>';
				}
				break;
		}
	},
	10,
	2
);

// Make event date sortable.
add_filter(
	'manage_edit-pkit_event_sortable_columns',
	function ( array $columns ): array {
		$columns['pkit_event_date'] = 'pkit_event_date';
		return $columns;
	}
);

/* ───────────────────────────────────────────────
 * Location columns
 * ─────────────────────────────────────────────── */

add_filter(
	'manage_pkit_location_posts_columns',
	function ( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( $key === 'title' ) {
				$new['pkit_loc_type']    = __( 'Type', 'producerkit' );
				$new['pkit_loc_status']  = __( 'Status', 'producerkit' );
				$new['pkit_loc_address'] = __( 'Address', 'producerkit' );
			}
		}
		unset( $new['date'] );
		return $new;
	}
);

add_action(
	'manage_pkit_location_posts_custom_column',
	function ( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'pkit_loc_type':
				$type = \ProducerKit\Core\Locations\type_label( $post_id );
				echo $type ? esc_html( $type ) : '<span style="opacity:0.4">—</span>';
				break;

			case 'pkit_loc_status':
				$is_open = \ProducerKit\Core\Locations\is_open( $post_id );
				if ( $is_open ) {
					echo '<span style="display:inline-block;padding:2px 8px;border-radius:9999px;font-size:12px;font-weight:600;background:#d1fae5;color:#065f46">Open</span>';
				} else {
					echo '<span style="display:inline-block;padding:2px 8px;border-radius:9999px;font-size:12px;font-weight:600;background:#fee2e2;color:#991b1b">Closed</span>';
				}
				break;

			case 'pkit_loc_address':
				$address = get_post_meta( $post_id, '_pkit_address', true );
				echo $address ? esc_html( $address ) : '<span style="opacity:0.4">—</span>';
				break;
		}
	},
	10,
	2
);

// Make type column sortable.
add_filter(
	'manage_edit-pkit_location_sortable_columns',
	function ( array $columns ): array {
		$columns['pkit_loc_type'] = 'pkit_loc_type';
		return $columns;
	}
);
