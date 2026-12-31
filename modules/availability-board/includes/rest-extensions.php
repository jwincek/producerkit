<?php
/**
 * Availability Board REST extensions.
 *
 * Adds a purpose-built endpoint for the front-end board block
 * that returns availability grouped by product type, with
 * product thumbnails, prices, and filter support.
 */

declare(strict_types=1);

namespace ProducerKit\AvailabilityBoard\REST;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );

function register_routes(): void {
	$ns = 'producerkit/v1';

	/**
	 * GET /producerkit/v1/board
	 *
	 * Public endpoint returning the full board data structure.
	 * Optimized for a single fetch from the front-end block.
	 *
	 * Query params:
	 *   status       — filter by status (e.g. "abundant,available,limited")
	 *   product_type — filter by product type term slug
	 *   location     — filter by location ID
	 */
	register_rest_route(
		$ns,
		'/board',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_board',
			'permission_callback' => '__return_true',
			'args'                => [
				'status'       => [
					'type'        => 'string',
					'default'     => '',
					'description' => 'Comma-separated status filter.',
				],
				'product_type' => [
					'type'        => 'string',
					'default'     => '',
					'description' => 'Product type term slug filter.',
				],
				'location'     => [
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
					'description'       => 'Location ID filter.',
				],
			],
		]
	);

	/**
	 * GET /producerkit/v1/board/last-updated
	 *
	 * Returns the timestamp of the most recent availability change.
	 * Used by the front-end polling to skip full refetches when nothing changed.
	 */
	register_rest_route(
		$ns,
		'/board/last-updated',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\get_last_updated',
			'permission_callback' => '__return_true',
		]
	);
}

/* ───────────────────────────────────────────────
 * GET /board
 * ─────────────────────────────────────────────── */

function get_board( \WP_REST_Request $request ): \WP_REST_Response {
	global $wpdb;

	$table = $wpdb->prefix . 'pkit_availability';
	$today = current_time( 'Y-m-d' );

	// Build WHERE clause.
	$where_parts = [
		$wpdb->prepare( 'a.effective_date <= %s', $today ),
		$wpdb->prepare( '(a.expires_date IS NULL OR a.expires_date >= %s)', $today ),
		"p.post_status = 'publish'",
		"p.post_password = ''",
	];

	// Status filter — read here, applied only after each product's winning row
	// has been chosen. Filtering in SQL first would let last week's "abundant"
	// survive a filter that today's "sold out" did not, and then win: the
	// get-board ability passes a status, so an agent asking what is abundant
	// would be told about honey that sold out this morning.
	$statuses      = [];
	$status_filter = $request->get_param( 'status' );
	if ( $status_filter ) {
		$statuses = array_values(
			array_intersect(
				array_filter( array_map( 'sanitize_text_field', explode( ',', (string) $status_filter ) ) ),
				\ProducerKit\Core\Availability\valid_statuses()
			)
		);
	}

	// Location filter.
	$location_id = (int) $request->get_param( 'location' );
	if ( $location_id > 0 ) {
		// The same rule every other path uses. This query used to hardcode the
		// version from before #53, so a board on a retailer's page listed
		// everything the producer makes rather than what the shop carries.
		$where_parts[] = \ProducerKit\Core\Availability\location_clause( $location_id, 'a.location_id' );
	}

	// Product type filter. A type brings the ones under it, as it does in every
	// other list of products, and one that no longer exists matches nothing.
	$product_type_slug = sanitize_title( (string) $request->get_param( 'product_type' ) );
	if ( '' !== $product_type_slug ) {
		$type  = get_term_by( 'slug', $product_type_slug, 'pkit_product_type' );
		$types = $type instanceof \WP_Term
			? array_merge( [ $type->term_id ], (array) get_term_children( $type->term_id, 'pkit_product_type' ) )
			: [ 0 ];

		$where_parts[] = "p.ID IN (
            SELECT tr.object_id
            FROM {$wpdb->term_relationships} tr
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            WHERE tt.taxonomy = 'pkit_product_type' AND tt.term_id IN (" . implode( ',', array_map( 'intval', $types ) ) . ')
        )';
	}

	$where = implode( ' AND ', $where_parts );

	// Query: one row per product (most recent availability per product).
	$sql = "
        SELECT
            a.id AS availability_id,
            a.product_id,
            a.location_id,
            a.status,
            a.quantity_note,
            a.effective_date,
            a.notes,
            a.updated_at,
            p.post_title AS product_name,
            p.post_excerpt AS product_excerpt
        FROM {$table} a
        INNER JOIN {$wpdb->posts} p ON p.ID = a.product_id
        WHERE {$where}
    ";

	$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every variable fragment in $sql is built with $wpdb->prepare() or intval() above; remaining interpolations are wpdb table names.

	// Which row speaks for each product, decided by the same rule as every
	// other path: the most recent statement wins. This used to fall out of the
	// display order — best status first — so a product marked sold out this
	// morning kept showing last week's "abundant" beneath a comment claiming
	// the latest status won.
	$rows = \ProducerKit\Core\Availability\winners( (array) $rows );

	if ( $statuses ) {
		$rows = array_values(
			array_filter( $rows, static fn ( object $row ): bool => in_array( $row->status, $statuses, true ) )
		);
	}

	// Then, and only then, the display order: best news first, alphabetical
	// within it. The order the board has always shown.
	$rank = array_flip( \ProducerKit\Core\Availability\valid_statuses() );
	usort(
		$rows,
		static fn ( object $a, object $b ): int =>
			[ $rank[ $a->status ] ?? PHP_INT_MAX, (string) $a->product_name ]
			<=> [ $rank[ $b->status ] ?? PHP_INT_MAX, (string) $b->product_name ]
	);

	// Enrich with product meta and taxonomy terms.
	$items = [];

	foreach ( $rows as $row ) {
		$pid = (int) $row->product_id;

		// Product type terms.
		$types      = get_the_terms( $pid, 'pkit_product_type' );
		$type_names = ( $types && ! is_wp_error( $types ) )
			? wp_list_pluck( $types, 'name' )
			: [];
		$type_slugs = ( $types && ! is_wp_error( $types ) )
			? wp_list_pluck( $types, 'slug' )
			: [];

		[ $type_slugs, $type_names ] = \ProducerKit\Core\Taxonomies\lead_with( $type_slugs, $type_names, $product_type_slug );

		// Season terms.
		$seasons      = get_the_terms( $pid, 'pkit_season' );
		$season_names = ( $seasons && ! is_wp_error( $seasons ) )
			? wp_list_pluck( $seasons, 'name' )
			: [];

		// Thumbnail.
		// Featured image if the product has one, otherwise the placeholder for
		// its product type. Resolved here rather than in the block so the
		// server render, the editor preview and any REST consumer all agree.
		$thumb_url = \ProducerKit\Core\Product_Images\thumbnail_url( $pid, 'thumbnail' );

		$price_parts = \ProducerKit\Core\Shop\price_parts( $pid );

		$items[] = [
			'availability_id' => (int) $row->availability_id,
			'product_id'      => $pid,
			'product_name'    => $row->product_name,
			'product_excerpt' => $row->product_excerpt ?: '',
			'thumbnail_url'   => $thumb_url ?: '',
			'status'          => $row->status,
			'quantity_note'   => $row->quantity_note,
			'effective_date'  => $row->effective_date,
			'notes'           => $row->notes,
			'price'           => $price_parts['price'],
			'unit'            => $price_parts['unit'],
			'product_types'   => $type_names,
			'product_slugs'   => $type_slugs,
			'seasons'         => array_values( $season_names ),
			// Trade fields the active producer profile switched on — a
			// potter's Clay Body, a printer's Ink. Keyed by taxonomy so the
			// board can offer one filter row per field without knowing which
			// fields exist.
			'traits'          => trait_slugs( $pid ),
			'permalink'       => get_permalink( $pid ),
		];
	}

	// Filter rows for the trade fields, built from what is actually on the
	// board rather than the whole taxonomy: offering "Cone 10 Gas" when
	// nothing on the board is fired that way is a dead end.
	$filter_traits = collect_trait_filters( $items );

	// Group by primary product type for the board layout.
	$grouped = [];
	foreach ( $items as $item ) {
		$group_key   = $item['product_slugs'][0] ?? 'other';
		$group_label = $item['product_types'][0] ?? __( 'Other', 'producerkit' );

		if ( ! isset( $grouped[ $group_key ] ) ) {
			$grouped[ $group_key ] = [
				'slug'  => $group_key,
				'label' => $group_label,
				'items' => [],
			];
		}

		$grouped[ $group_key ]['items'][] = $item;
	}

	$filter_types = collect_type_filters( $items );

	return new \WP_REST_Response(
		[
			'groups'        => array_values( $grouped ),
			'total_items'   => count( $items ),
			'filter_types'  => $filter_types,
			'filter_traits' => $filter_traits,
			'statuses'      => \ProducerKit\Core\Availability\valid_statuses(),
			'generated_at'  => current_time( 'c' ),
		],
		200
	);
}

/* ───────────────────────────────────────────────
 * GET /board/last-updated
 * ─────────────────────────────────────────────── */

function get_last_updated( \WP_REST_Request $request ): \WP_REST_Response {
	global $wpdb;

	$table = $wpdb->prefix . 'pkit_availability';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$last = $wpdb->get_var( "SELECT MAX(updated_at) FROM {$table}" );

	return new \WP_REST_Response(
		[
			'last_updated' => $last ?: null,
		],
		200
	);
}

/**
 * The trade-field terms on one product, keyed by taxonomy.
 *
 * Empty when the producer-profiles module is off, or when no active profile
 * asks for any of these fields — which is how a farm sees no extra filters.
 *
 * @return array<string, string[]> Taxonomy => term slugs.
 */
function trait_slugs( int $product_id ): array {
	$out = [];

	// The same filter core uses to avoid knowing that profiles exist.
	foreach ( (array) apply_filters( 'pkit_detail_taxonomies', [], $product_id ) as $taxonomy ) {
		if ( ! is_string( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}

		$terms = get_the_terms( $product_id, $taxonomy );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$out[ $taxonomy ] = array_values( wp_list_pluck( $terms, 'slug' ) );
		}
	}

	return $out;
}

/**
 * Build one filter row per trade field, from the terms actually on the board.
 *
 * Not from the whole taxonomy: offering "Cone 10 Gas" when nothing on the
 * board is fired that way is a dead end, and a row with a single option
 * filters nothing, so both are dropped.
 *
 * Labelled as the *current viewer* names them, which under multi-profile is
 * not the same for everyone — the grower reads Material where the baker reads
 * Flour, over the same field.
 *
 * @param array[] $items
 * @return array<int, array{taxonomy: string, label: string, terms: array<int, array{slug: string, label: string}>}>
 */
/**
 * The product-type filters, built from what is actually on the board.
 *
 * Previously read from get_terms( hide_empty => true ), which means "has a
 * post assigned" and not "is on this board". A product with a type but no
 * current availability row — or one whose only row is sold out while the
 * sold-out filter is off — left its term non-empty and so kept its button,
 * and clicking it emptied the board.
 *
 * The counts were wrong for the same reason: they were the number of posts
 * carrying the term, so a type with four products and one in stock read "4".
 *
 * collect_trait_filters() below has always worked this way. The two rows sit
 * side by side in the same interface and now agree about what they mean.
 *
 * @param array<int, array> $items Board items.
 * @return array<int, array{slug: string, label: string, count: int}>
 */
function collect_type_filters( array $items ): array {
	$present = [];

	foreach ( $items as $item ) {
		foreach ( (array) ( $item['product_slugs'] ?? [] ) as $i => $slug ) {
			if ( ! isset( $present[ $slug ] ) ) {
				$present[ $slug ] = [
					'slug'  => $slug,
					'label' => (string) ( $item['product_types'][ $i ] ?? $slug ),
					'count' => 0,
				];
			}

			++$present[ $slug ]['count'];
		}
	}

	// Alphabetical by the word a person reads, which is what the row shows.
	uasort(
		$present,
		static fn ( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] )
	);

	return array_values( $present );
}

function collect_trait_filters( array $items ): array {
	$present = [];

	foreach ( $items as $item ) {
		foreach ( (array) ( $item['traits'] ?? [] ) as $taxonomy => $slugs ) {
			foreach ( $slugs as $slug ) {
				$present[ $taxonomy ][ $slug ] = true;
			}
		}
	}

	$out = [];

	foreach ( $present as $taxonomy => $slugs ) {
		if ( ! taxonomy_exists( $taxonomy ) || count( $slugs ) < 2 ) {
			continue;
		}

		$terms = [];
		foreach ( array_keys( $slugs ) as $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$terms[] = [
					'slug'  => $term->slug,
					'label' => $term->name,
				];
			}
		}

		usort( $terms, static fn ( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] ) );

		$out[] = [
			'taxonomy' => $taxonomy,
			'label'    => get_taxonomy( $taxonomy )->labels->singular_name,
			'terms'    => $terms,
		];
	}

	return $out;
}
