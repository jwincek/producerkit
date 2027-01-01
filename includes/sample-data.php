<?php
/**
 * Sample Data seeder for ProducerKit.
 *
 * Provides a "Load Sample Data" / "Remove Sample Data" toggle
 * on the admin dashboard. Creates realistic products, locations,
 * events, availability entries, and RSVP records for testing.
 *
 * All sample posts are tagged with a '_pkit_sample_data' meta key
 * so they can be cleanly identified and removed.
 */

declare(strict_types=1);

namespace ProducerKit\SampleData;

use ProducerKit\Core\EventTimes;

defined( 'ABSPATH' ) || exit;

const SAMPLE_META_KEY = '_pkit_sample_data';

/**
 * Check if sample data is currently loaded.
 */
function is_loaded(): bool {
	return (bool) get_option( 'pkit_sample_data_loaded', false );
}

/**
 * Handle the load/remove actions from the dashboard.
 */
add_action(
	'admin_init',
	function (): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( isset( $_GET['pkit_sample_action'] ) && wp_verify_nonce( $nonce, 'pkit_sample_action' ) ) {
			$action = sanitize_key( wp_unslash( $_GET['pkit_sample_action'] ) );

			if ( $action === 'load' && ! is_loaded() ) {
				seed_all();
				update_option( 'pkit_sample_data_loaded', true );
				wp_safe_redirect( admin_url( 'admin.php?page=producerkit&pkit_sample=loaded' ) );
				exit;
			}

			if ( $action === 'remove' && is_loaded() ) {
				remove_all();
				delete_option( 'pkit_sample_data_loaded' );
				wp_safe_redirect( admin_url( 'admin.php?page=producerkit&pkit_sample=removed' ) );
				exit;
			}
		}
	}
);

/**
 * Get the dashboard button HTML (called from admin-dashboard.php).
 */
function get_dashboard_html(): string {
	$loaded      = is_loaded();
	$action      = $loaded ? 'remove' : 'load';
	$label       = $loaded
		? __( 'Remove Sample Data', 'producerkit' )
		: __( 'Load Sample Data', 'producerkit' );
	$description = $loaded
		? __( 'Remove all sample products, locations, events, and availability entries.', 'producerkit' )
		// Says "published" plainly: every seeded post is created with
		// post_status => 'publish', so on a live site this is visible to
		// visitors straight away. The banner that warns about it is shown only
		// to logged-in editors, so the copy is where a producer finds out.
		: __( 'Publish example products, a location, events, and availability entries so you can see how the blocks look with content. These are published, so visitors can see them until you remove them.', 'producerkit' );

	$url = wp_nonce_url(
		admin_url( 'admin.php?page=producerkit&pkit_sample_action=' . $action ),
		'pkit_sample_action',
	);

	// Display-only flag, set by our own redirect after the nonce-checked
	// action above already ran. Nothing here changes state.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$result = isset( $_GET['pkit_sample'] ) ? sanitize_key( wp_unslash( $_GET['pkit_sample'] ) ) : '';

	$notice = '';
	if ( $result ) {
		$type   = $result === 'loaded' ? 'success' : 'info';
		$msg    = $result === 'loaded'
			? __( 'Sample data loaded! Check your Products, Locations, and Events.', 'producerkit' )
			: __( 'Sample data removed.', 'producerkit' );
		$notice = sprintf(
			'<div class="notice notice-%s inline" style="margin-bottom:0.75rem;"><p>%s</p></div>',
			esc_attr( $type ),
			esc_html( $msg ),
		);
	}

	$btn_class = $loaded ? 'button' : 'button button-primary';
	$confirm   = $loaded
		? 'return confirm("Remove all sample data? This cannot be undone.");'
		: '';

	return sprintf(
		'<div class="pkit-dashboard__section">
            <h2>%s</h2>
            %s
            <p class="description">%s</p>
            <a href="%s" class="%s" onclick=\'%s\'>%s</a>
        </div>',
		esc_html__( 'Sample Data', 'producerkit' ),
		$notice,
		esc_html( $description ),
		esc_url( $url ),
		esc_attr( $btn_class ),
		esc_attr( $confirm ),
		esc_html( $label ),
	);
}

/* ───────────────────────────────────────────────
 * Seeder
 * ─────────────────────────────────────────────── */

function seed_all(): void {
	$location_id = seed_locations();
	$product_ids = seed_products();
	seed_availability( $product_ids, $location_id );
	seed_events( $location_id, $product_ids );
}

function seed_locations(): int {
	$hints = sample_hints();
	$farm  = $hints['farm_content'];

	$id = wp_insert_post(
		[
			'post_type'    => 'pkit_location',
			'post_title'   => $hints['place'],
			'post_content' => $hints['place_blurb'],
			'post_status'  => 'publish',
		]
	);

	if ( is_wp_error( $id ) ) {
		return 0;
	}

	update_post_meta( $id, SAMPLE_META_KEY, '1' );
	update_post_meta( $id, '_pkit_address', $farm ? '123 Farm Road, Yourtown, ST 00000' : '123 Main Street, Yourtown, ST 00000' );
	update_post_meta( $id, '_pkit_location_type', \ProducerKit\Core\Locations\default_type() );
	update_post_meta( $id, '_pkit_payment_methods', (string) wp_json_encode( sample_payment_methods( $farm ) ) );
	update_post_meta( $id, '_pkit_is_open', false );
	update_post_meta( $id, '_pkit_lat', 36.3134 );
	update_post_meta( $id, '_pkit_lng', -82.3535 );

	// Only a farm shuts for part of the year. Its season is counted from today,
	// or a sample stand loaded in the wrong month could never be seen open.
	// With no season set, the schedule below applies all year.
	if ( $farm ) {
		update_post_meta( $id, '_pkit_venmo_handle', 'examplefarm' );
		update_post_meta( $id, '_pkit_hours', 'Saturdays 1:00 – 4:00 PM' );
		update_post_meta( $id, '_pkit_season_start', wp_date( 'Y-m-d', strtotime( '-2 months' ) ) );
		update_post_meta( $id, '_pkit_season_end', wp_date( 'Y-m-d', strtotime( '+5 months' ) ) );
	} else {
		update_post_meta( $id, '_pkit_hours', 'Saturdays 1:00 – 4:00 PM' );
	}

	update_post_meta(
		$id,
		'_pkit_weekly_schedule',
		wp_json_encode(
			[
				[
					'day'   => 6,
					'open'  => '13:00',
					'close' => '16:00',
				],
			]
		)
	);
	update_post_meta( $id, '_pkit_auto_toggle', true );

	// Also create a market location.
	$market_id = wp_insert_post(
		[
			'post_type'    => 'pkit_location',
			'post_title'   => __( 'Saturday Market (Sample)', 'producerkit' ),
			'post_content' => 'Courthouse Square, downtown Jonesborough. Saturdays 8 AM – 12 PM, May – October.',
			'post_status'  => 'publish',
		]
	);

	if ( ! is_wp_error( $market_id ) ) {
		update_post_meta( $market_id, SAMPLE_META_KEY, '1' );
		update_post_meta( $market_id, '_pkit_address', 'Courthouse Square, Jonesborough, TN 37659' );
		update_post_meta( $market_id, '_pkit_location_type', 'market' );
		update_post_meta( $market_id, '_pkit_hours', 'Saturdays 8:00 AM – 12:00 PM, May – October' );
	}

	return $id;
}

/**
 * How the sample location takes payment.
 *
 * SNAP/EBT is for food. Elsewhere the link goes to example.com, which is set
 * aside for examples, rather than to a Venmo name somebody may really have.
 *
 * @return array<int, array{type: string, value: string, label: string}>
 */
function sample_payment_methods( bool $farm ): array {
	$methods = $farm
		? [
			'venmo'    => 'examplefarm',
			'cash'     => '',
			'snap_ebt' => '',
		]
		: [
			'link'  => 'https://example.com/pay',
			'cash'  => '',
			'check' => '',
		];

	$out = [];
	foreach ( $methods as $type => $value ) {
		$out[] = [
			'type'  => $type,
			'value' => $value,
			'label' => '',
		];
	}

	return $out;
}

/**
 * Create the sample products.
 *
 * @return int[] The ones for sale. Work shown only as an example of what
 *               somebody does has no price, and no availability to seed.
 */
function seed_products(): array {
	$hints     = sample_hints();
	$generated = function_exists( '\\ProducerKit\\ProducerProfiles\\SampleHints\\product_names' )
		? \ProducerKit\ProducerProfiles\SampleHints\product_names( 8 )
		: [];

	// Without the producer-profiles module there is no trade to follow, and
	// the farm content this started as is as good a default as any.
	if ( ! $generated ) {
		$generated = [
			[
				'name'     => 'Arugula',
				'type'     => '',
				'material' => '',
			],
			[
				'name'     => 'Cherry Tomatoes',
				'type'     => '',
				'material' => '',
			],
			[
				'name'     => 'Salad Mix',
				'type'     => '',
				'material' => '',
			],
			[
				'name'     => 'Country Sourdough',
				'type'     => '',
				'material' => '',
			],
		];
	}

	$ids = [];

	foreach ( $generated as $i => $product ) {
		$id = wp_insert_post(
			[
				'post_type'    => 'pkit_product',
				'post_title'   => $product['name'],
				'post_excerpt' => sprintf(
					/* translators: %s: the product name. */
					__( 'A sample %s, so you can see how the board and the blocks look with something in them.', 'producerkit' ),
					mb_strtolower( $product['name'] )
				),
				'post_status'  => 'publish',
			]
		);

		if ( is_wp_error( $id ) ) {
			continue;
		}

		update_post_meta( $id, SAMPLE_META_KEY, '1' );

		if ( '' !== $product['type'] ) {
			set_sample_terms( $id, [ $product['type'] ], 'pkit_product_type' );
		}

		if ( '' !== $product['material'] && taxonomy_exists( 'pkit_material' ) ) {
			set_sample_terms( $id, [ $product['material'] ], 'pkit_material' );
		}

		if ( ! ( $product['for_sale'] ?? true ) ) {
			continue;
		}

		update_post_meta( $id, '_pkit_price', $hints['price'] );
		update_post_meta( $id, '_pkit_unit', $hints['unit'] );

		// Keyed by position, so a gap does not shift the statuses that follow.
		$ids[ $i ] = $id;
	}

	return $ids;
}

/**
 * Give a sample post its terms, marking any this had to create.
 *
 * Samples can be loaded before a trade is chosen, when nothing has been seeded
 * and every term here is new. The mark lets remove_all() take them away again
 * instead of leaving a farm's terms on whatever site this turns out to be.
 *
 * The mark is the term's name, so that one renamed since can be told apart.
 *
 * @param int      $post_id  Sample post.
 * @param string[] $names    Term names.
 * @param string   $taxonomy Taxonomy slug.
 */
function set_sample_terms( int $post_id, array $names, string $taxonomy ): void {
	$ids = [];

	foreach ( $names as $name ) {
		$term = term_exists( $name, $taxonomy );

		if ( ! $term ) {
			$term = wp_insert_term( $name, $taxonomy );

			if ( is_wp_error( $term ) ) {
				continue;
			}

			update_term_meta( (int) $term['term_id'], SAMPLE_META_KEY, $name );
		}

		$ids[] = (int) $term['term_id'];
	}

	wp_set_object_terms( $post_id, $ids, $taxonomy );
}

/**
 * The trade's own sample hints, with a farm's as the fallback.
 *
 * The producer-profiles module is optional, so this cannot assume it.
 *
 * @return array{unit: string, price: string, place: string, place_blurb: string, farm_content: bool}
 */
function sample_hints(): array {
	if ( function_exists( '\\ProducerKit\\ProducerProfiles\\SampleHints\\hints' ) ) {
		return \ProducerKit\ProducerProfiles\SampleHints\hints();
	}

	return [
		'unit'         => 'bunch',
		'price'        => '$4',
		'place'        => __( 'Farm Stand', 'producerkit' ),
		'farm_content' => true,
		'place_blurb'  => __( 'Our honor-system roadside stand. Cash and Venmo accepted.', 'producerkit' ),
	];
}

function seed_availability( array $product_ids, int $location_id ): void {
	if ( empty( $product_ids ) || $location_id < 1 ) {
		return;
	}

	$statuses = [ 'abundant', 'available', 'available', 'limited', 'available', 'available', 'limited', 'sold_out' ];
	$notes    = sample_hints()['farm_content']
		? [ '', '', 'Nice big heads', '~4 bunches left', '', '', '~3 jars remaining', '' ]
		: [ '', '', __( 'New this week', 'producerkit' ), __( '4 left', 'producerkit' ), '', '', __( '3 left', 'producerkit' ), '' ];
	$today    = current_time( 'Y-m-d' );

	foreach ( $product_ids as $i => $pid ) {
		$status = $statuses[ $i ] ?? 'available';
		$note   = $notes[ $i ] ?? '';

		\ProducerKit\Core\Availability\upsert(
			[
				'product_id'     => $pid,
				'location_id'    => $location_id,
				'status'         => $status,
				'quantity_note'  => $note,
				'effective_date' => $today,
			]
		);
	}
}

/**
 * The wording for three sample events.
 *
 * A farm gets the events this was first written with. Every other trade gets
 * its own event types as names over a description that fits any of them:
 * giving a potter's Open Studio the pizza night's text is worse than saying
 * plainly that it is a sample.
 *
 * One that sets `weeks` is a show: on now, and open for that many more weeks.
 *
 * @return array<int, array{title: string, excerpt: string, content: string, types: string[], cost: string, bring: string, link: string, weeks?: int}>
 */
function sample_events(): array {
	if ( sample_hints()['farm_content'] ) {
		return [
			[
				'title'   => __( 'Pizza Night', 'producerkit' ),
				'excerpt' => 'Wood-fired pizza in the field. Bring a dish to share!',
				'content' => 'Join us for a laid-back evening of wood-fired pizza made with our own sourdough and farm-fresh toppings. This is a donation-based event — pay what you can. Bring a side dish, a dessert, or just your appetite.',
				'types'   => [ 'Pizza Night' ],
				'cost'    => 'Donation-based — suggested $10/person',
				'bring'   => 'A side dish or dessert to share',
				'link'    => 'https://venmo.com/examplefarm',
			],
			[
				'title'   => __( 'Seed Exchange + Potluck', 'producerkit' ),
				'excerpt' => 'Swap seeds, share stories, and enjoy a community potluck.',
				'content' => 'Bring your saved seeds, extra seedlings, or gardening knowledge to share. We\'ll have tables set up for swapping and a potluck lunch. Everyone is welcome — you don\'t need to bring seeds to attend.',
				'types'   => [ 'Seed Exchange', 'Potluck' ],
				'cost'    => 'Free!',
				'bring'   => 'Seeds to swap, a dish for the potluck, and your curiosity',
				'link'    => '',
			],
			[
				'title'   => __( 'Farm Tour + Workshop', 'producerkit' ),
				'excerpt' => 'Learn how we grow without tilling and see the farm up close.',
				'content' => 'A guided tour of the farm followed by a hands-on workshop on no-till growing methods. We\'ll cover bed preparation, mulching, composting, and succession planting. Great for beginning and experienced gardeners alike.',
				'types'   => [ 'Farm Tour', 'Workshop' ],
				'cost'    => '$15/person — supports the farm',
				'bring'   => 'Comfortable shoes and water',
				'link'    => 'https://venmo.com/examplefarm',
			],
		];
	}

	$details = [
		[ __( 'Pay what you can — $10 suggested', 'producerkit' ), __( 'A friend', 'producerkit' ), 'https://example.com/pay' ],
		[ __( 'Free', 'producerkit' ), '', '' ],
		[ __( '$15 per person', 'producerkit' ), __( 'Comfortable shoes', 'producerkit' ), 'https://example.com/pay' ],
	];

	$out = [];

	// Only reachable with the producer-profiles module on: without it,
	// sample_hints() always asks for the farm content.
	foreach ( \ProducerKit\ProducerProfiles\SampleHints\event_names( 3 ) as $i => $name ) {
		if ( in_array( $name, sample_hints()['long_events'], true ) ) {
			$out[] = [
				'title'   => $name,
				'excerpt' => __( 'A sample show that runs for weeks. It stays on the list until it closes, with both dates on its card.', 'producerkit' ),
				'content' => __( 'This is where you say what is on show, whose work it is and when people can come. The details below come from the event’s own settings.', 'producerkit' ),
				'types'   => [ $name ],
				'cost'    => __( 'Free', 'producerkit' ),
				'bring'   => '',
				'link'    => '',
				'weeks'   => 4,
			];
			continue;
		}

		[ $cost, $bring, $link ] = $details[ $i ];

		$out[] = [
			'title'   => $name,
			'excerpt' => __( 'A sample event, so you can see how the date, cost and RSVP button look.', 'producerkit' ),
			'content' => __( 'This is where you say what is happening, who it is for and what to expect. The details below come from the event’s own settings.', 'producerkit' ),
			'types'   => [ $name ],
			'cost'    => $cost,
			'bring'   => $bring,
			'link'    => $link,
		];
	}

	return $out;
}

function seed_events( int $location_id, array $product_ids ): void {
	// When each one happens and how its RSVPs work: one capped, one open to
	// anybody, one small. The same for every trade.
	$slots = [
		[ '+3 weeks', '18:00:00', '21:00:00', 30, 'Count me in!' ],
		[ '+5 weeks', '11:00:00', '14:00:00', 0, "I'll be there!" ],
		[ '+6 weeks', '10:00:00', '12:00:00', 15, 'Reserve my spot' ],
	];

	foreach ( sample_events() as $i => $event ) {
		[ $when, $start, $end, $cap, $rsvp_label ] = $slots[ $i ];

		$id = wp_insert_post(
			[
				'post_type'    => 'pkit_event',
				'post_title'   => $event['title'],
				'post_excerpt' => $event['excerpt'],
				'post_content' => $event['content'],
				'post_status'  => 'publish',
			]
		);

		if ( is_wp_error( $id ) ) {
			continue;
		}

		$long   = ( $event['weeks'] ?? 0 ) > 0;
		$starts = wp_date( 'Y-m-d', strtotime( $long ? '-1 week' : $when ) );
		$ends   = $long ? wp_date( 'Y-m-d', strtotime( "+{$event['weeks']} weeks" ) ) : $starts;

		// A show is saved the way the editor saves two dates with no times.
		if ( $long ) {
			$start = EventTimes\NO_START_TIME . ':00';
			$end   = EventTimes\NO_END_TIME . ':00';
		}

		update_post_meta( $id, SAMPLE_META_KEY, '1' );
		update_post_meta( $id, '_pkit_start_datetime', $starts . 'T' . $start );
		update_post_meta( $id, '_pkit_end_datetime', $ends . 'T' . $end );
		update_post_meta( $id, '_pkit_event_location_id', $location_id );

		// Nobody books a place at something that is open for a month.
		if ( ! $long ) {
			update_post_meta( $id, '_pkit_rsvp_cap', $cap );
			update_post_meta( $id, '_pkit_rsvp_enabled', true );
			update_post_meta( $id, '_pkit_rsvp_label', $rsvp_label );
		}

		update_post_meta( $id, '_pkit_cost_note', $event['cost'] );

		if ( '' !== $event['bring'] ) {
			update_post_meta( $id, '_pkit_what_to_bring', $event['bring'] );
		}

		if ( '' !== $event['link'] ) {
			update_post_meta( $id, '_pkit_donation_link', $event['link'] );
		}

		if ( 0 === $i && $product_ids ) {
			update_post_meta( $id, '_pkit_featured_product_ids', array_slice( array_values( $product_ids ), 0, 3 ) );
		}

		set_sample_terms( $id, $event['types'], 'pkit_event_type' );
	}
}

/* ───────────────────────────────────────────────
 * Remover
 * ─────────────────────────────────────────────── */

function remove_all(): void {
	$post_types = [ 'pkit_product', 'pkit_location', 'pkit_event', 'pkit_source' ];

	// Collected before anything is deleted: once the posts are gone these IDs
	// are the only way to identify the rows that belonged to them.
	$sample_ids = [];

	foreach ( $post_types as $pt ) {
		$sample_ids[ $pt ] = get_posts(
			[
				'post_type'     => $pt,
				'post_status'   => 'any',
				'numberposts'   => -1,
				'fields'        => 'ids',
				'no_found_rows' => true,
				'meta_query'    => [
					[
						'key'   => SAMPLE_META_KEY,
						'value' => '1',
					],
				],
			]
		);
	}

	purge_sample_rows( $sample_ids );

	foreach ( $sample_ids as $ids ) {
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	remove_sample_terms();
}

/**
 * Remove the terms the samples created, unless they have become somebody's.
 *
 * Kept, and no longer marked: a term on any other post, one that has been
 * renamed, and one with terms nested under it. A term the chosen trade seeds
 * is not marked by now; see Taxonomies\give_term().
 */
function remove_sample_terms(): void {
	foreach ( [ 'pkit_product_type', 'pkit_event_type', 'pkit_material' ] as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}

		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'meta_query' => [
					[
						'key'     => SAMPLE_META_KEY,
						'compare' => 'EXISTS',
					],
				],
			]
		);

		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$keep = get_term_meta( $term->term_id, SAMPLE_META_KEY, true ) !== $term->name
				|| get_term_children( $term->term_id, $taxonomy )
				// Not $term->count, which leaves out drafts.
				|| get_objects_in_term( $term->term_id, $taxonomy );

			if ( $keep ) {
				delete_term_meta( $term->term_id, SAMPLE_META_KEY );
			} else {
				wp_delete_term( $term->term_id, $taxonomy );
			}
		}
	}
}

/**
 * Remove table rows belonging to the sample posts about to be deleted.
 *
 * Both tables already clean themselves up on before_delete_post — availability
 * by product_id and location_id, RSVPs by event_id — so in the normal case
 * wp_delete_post() below would handle this. It does not when the module owning
 * a table has been deactivated since the sample data was loaded, because the
 * listener is then not registered.
 *
 * This used to be a pair of "delete anything orphaned" sweeps, which cleaned up
 * after real products and events the producer had deleted at some other time as
 * well. Scoping it to the IDs being removed keeps the belt-and-braces without
 * a button labelled "remove sample data" doing site-wide garbage collection.
 *
 * @param array<string, array<int, int>> $sample_ids Post type => sample IDs.
 */
function purge_sample_rows( array $sample_ids ): void {
	global $wpdb;

	$delete_in = static function ( string $table, string $column, array $ids ) use ( $wpdb ): void {
		if ( ! $ids ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers cannot be parameterized; $placeholders is a generated list of %d.
				"DELETE FROM {$table} WHERE {$column} IN ({$placeholders})",
				...array_map( 'intval', $ids )
			)
		);
	};

	$availability = $wpdb->prefix . 'pkit_availability';
	$delete_in( $availability, 'product_id', $sample_ids['pkit_product'] ?? [] );
	$delete_in( $availability, 'location_id', $sample_ids['pkit_location'] ?? [] );

	$delete_in( $wpdb->prefix . 'pkit_rsvps', 'event_id', $sample_ids['pkit_event'] ?? [] );
}
