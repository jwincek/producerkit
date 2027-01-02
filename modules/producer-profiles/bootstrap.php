<?php
/**
 * Producer Profiles module bootstrap.
 *
 * Re-labels the product taxonomies and seeds the vocabulary for the trade the
 * site actually practises, and switches on the optional material / finish /
 * component fields for the trades that need them.
 *
 * Core knows nothing about this module. It exposes filters —
 * `pkit_taxonomy_names`, `pkit_taxonomy_default_terms` and
 * `pkit_should_seed_terms` among them — and this module answers them.
 * Deactivate the module and core falls back to its own farm vocabulary with no
 * other change.
 */

declare(strict_types=1);

namespace ProducerKit\ProducerProfiles;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/first-run.php';
require_once __DIR__ . '/includes/sample-hints.php';
require_once __DIR__ . '/includes/profiles.php';
require_once __DIR__ . '/includes/taxonomies.php';

require_once __DIR__ . '/includes/admin-settings.php';

// Registered now, at plugins_loaded, so both are in place before core's own
// init callback builds its labels and seeds its terms.
add_filter( 'pkit_taxonomy_names', __NAMESPACE__ . '\\Taxonomies\\filter_names', 10, 2 );
add_filter( 'pkit_taxonomy_default_terms', __NAMESPACE__ . '\\Taxonomies\\filter_default_terms', 10, 2 );
// No vocabulary until the trade is known. The default profile is a farm, and a
// term is never taken back, so seeding early left Produce on a potter's site.
add_filter( 'pkit_should_seed_terms', static fn ( $seed ): bool => $seed && FirstRun\trade_settled() );
add_filter( 'pkit_post_type_names', __NAMESPACE__ . '\\Taxonomies\\filter_post_type_names', 10, 2 );
add_filter( 'pkit_commission_names', __NAMESPACE__ . '\\Taxonomies\\filter_commission_names' );
add_filter( 'pkit_commission_questions', static fn ( $sets ): array => (array) $sets + Profiles\asks_about() );
add_filter( 'pkit_make_list_names', __NAMESPACE__ . '\\Taxonomies\\filter_make_list_names' );
add_filter( 'pkit_whole_pictures', static fn ( $whole ): bool => $whole || Profiles\any( 'whole_pictures' ) );
add_filter( 'pkit_meta_labels', __NAMESPACE__ . '\\Taxonomies\\filter_meta_labels' );
add_filter( 'pkit_producer_words', __NAMESPACE__ . '\\Taxonomies\\filter_producer_names', 10, 2 );

// Tells core which taxonomies are worth showing on a product. Without this
// module the list stays empty and templates render exactly as before.
add_filter(
	'pkit_detail_taxonomies',
	static fn ( array $taxonomies ): array => array_merge( $taxonomies, Profiles\active_taxonomies() )
);

// Core registers its three taxonomies at init/10; the optional ones follow.
add_action( 'init', __NAMESPACE__ . '\\Taxonomies\\register', 11 );

if ( is_admin() ) {
	// A profile change adds or removes taxonomy rewrite slugs, so permalinks
	// have to be rebuilt — but only once the new taxonomies have registered,
	// which is why this runs late on the request *after* the change.
	add_action( 'init', __NAMESPACE__ . '\\Admin\\maybe_flush', 99 );
}
