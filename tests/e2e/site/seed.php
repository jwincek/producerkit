<?php
/**
 * Fill the browser tests' site: one made-up studio, and a page for each block
 * a visitor uses.
 *
 * What a test changes, it makes for itself. What is here is only read, so that
 * tests can run side by side.
 *
 * Usage: php seed.php <site folder>
 */

declare(strict_types=1);

$_SERVER['HTTP_HOST'] = '127.0.0.1';

require rtrim( $argv[1] ?? '', '/' ) . '/wp-load.php';

wp_set_current_user( 1 );

update_option( 'timezone_string', 'America/New_York' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'show_avatars', '0' );

// No tour of the editor, and no choice of patterns, in front of what a test is
// looking for.
foreach ( get_users( [ 'fields' => 'ID' ] ) as $pkit_e2e_user ) {
	update_user_meta(
		(int) $pkit_e2e_user,
		$GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences',
		[
			'core/edit-post' => [ 'welcomeGuide' => false ],
			'core'           => [ 'enableChoosePatternModal' => false ],
			'_modified'      => gmdate( 'c' ),
		]
	);
}

update_option( \ProducerKit\ProducerProfiles\Profiles\OPTION, [ 'visual-arts' ] );

$pkit_e2e_make = static function ( string $type, string $title, array $meta = [], array $terms = [], string $content = '' ): int {
	$id = wp_insert_post(
		[
			'post_type'    => $type,
			'post_title'   => $title,
			'post_name'    => sanitize_title( $title ),
			'post_status'  => 'publish',
			'post_content' => wp_slash( $content ),
			'meta_input'   => wp_slash( $meta ),
		],
		true
	);

	if ( is_wp_error( $id ) ) {
		throw new \RuntimeException( esc_html( $type . ': ' . $id->get_error_message() ) );
	}

	foreach ( $terms as $taxonomy => $name ) {
		$term = term_exists( $name, $taxonomy ) ?: wp_insert_term( $name, $taxonomy );
		wp_set_object_terms( $id, (int) $term['term_id'], $taxonomy );
	}

	return $id;
};

$pkit_e2e_on = static fn ( string $when ): string => current_datetime()->modify( $when )->format( 'Y-m-d\TH:i:s' );

/* ── The studio, open whenever its switch says so ───────── */

$pkit_e2e_studio = $pkit_e2e_make(
	'pkit_location',
	'The Studio',
	[
		'_pkit_location_type' => 'studio',
		'_pkit_address'       => '123 Main Street, Yourtown',
		'_pkit_is_open'       => true,
	]
);

/* ── Its work ───────────────────────────────────────────── */

$pkit_e2e_works = [
	'Foggy Harbor'  => [ 'Print', '$30', 'available' ],
	'Night Train'   => [ 'Print', '$50', 'sold_out' ],
	'Market Poster' => [ 'Poster', '$40', 'limited' ],
];

foreach ( $pkit_e2e_works as $pkit_e2e_title => [ $pkit_e2e_type, $pkit_e2e_price, $pkit_e2e_status ] ) {
	\ProducerKit\Core\Availability\upsert(
		[
			'product_id'     => $pkit_e2e_make( 'pkit_product', $pkit_e2e_title, [ '_pkit_price' => $pkit_e2e_price ], [ 'pkit_product_type' => $pkit_e2e_type ] ),
			'location_id'    => $pkit_e2e_studio,
			'status'         => $pkit_e2e_status,
			'effective_date' => current_time( 'Y-m-d' ),
		]
	);
}

// One of the trade's own types, which the first admin page would have added.
// The request form has questions for it.
wp_insert_term( 'Website', 'pkit_product_type' );

/* ── Its calendar ───────────────────────────────────────── */

foreach ( [
	'Linocut Evening' => [ 'Workshop', '+7 days 18:00' ],
	'Winter Market'   => [ 'Market', '+10 days 10:00' ],
	'Autumn Workshop' => [ 'Workshop', '-30 days 18:00' ],
] as $pkit_e2e_title => [ $pkit_e2e_type, $pkit_e2e_when ] ) {
	$pkit_e2e_make(
		'pkit_event',
		$pkit_e2e_title,
		[
			'_pkit_start_datetime'    => $pkit_e2e_on( $pkit_e2e_when ),
			'_pkit_event_location_id' => $pkit_e2e_studio,
		],
		[ 'pkit_event_type' => $pkit_e2e_type ]
	);
}

/* ── A page for each block somebody uses ────────────────── */

$pkit_e2e_block = static fn ( string $name, array $attributes = [] ): string => \ProducerKit\DefaultPages\block( $name, $attributes );
$pkit_e2e_here  = [ 'locationId' => $pkit_e2e_studio ];

foreach ( [
	'Calendar'   => $pkit_e2e_block( 'event-list', [ 'showPastEvents' => true, 'perPage' => 50 ] ) . $pkit_e2e_block( 'event-list' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	'Board'      => $pkit_e2e_block( 'availability-board', $pkit_e2e_here ),
	'Pre-order'  => $pkit_e2e_block( 'preorder-form', $pkit_e2e_here ),
	'Commission' => $pkit_e2e_block( 'commission-form', [ 'showFiles' => true ] ),
] as $pkit_e2e_title => $pkit_e2e_content ) {
	$pkit_e2e_make( 'page', $pkit_e2e_title, [], [], $pkit_e2e_content );
}

flush_rewrite_rules( false );
