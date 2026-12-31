<?php
/**
 * Shared Taxonomies.
 *
 * pkit_product_type — Produce, Bread, Pantry Good, Seedling, etc.
 * pkit_season       — Spring, Summer, Fall, Winter (shared across products & events).
 * pkit_event_type   — Pizza Night, Potluck, Farm Dinner, Workshop, Tour, Market, etc.
 *
 * The display names and the seeded default terms both run through filters so
 * that the producer-profiles module can re-label a taxonomy for a different
 * trade — "Material" becomes "Floral Source" for a beekeeper, "Wood Species"
 * for a woodworker — without core knowing that module exists. With no profile
 * active the defaults below are what ships.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Taxonomies;

defined( 'ABSPATH' ) || exit;

function register(): void {
	register_product_type();
	register_season();
	register_event_type();
}

/**
 * Build a full WordPress label set from a singular/plural pair.
 *
 * Filterable as a pair rather than as a finished label array: a profile
 * declaring `[ 'Floral Source', 'Floral Sources' ]` gets all eleven labels
 * derived for it, instead of having to restate each one.
 *
 * @param string $taxonomy Taxonomy slug, passed to the filter for context.
 * @param string $singular Default singular name.
 * @param string $plural   Default plural name.
 * @return array<string, string>
 */
function build_labels( string $taxonomy, string $singular, string $plural ): array {
	/**
	 * Filters the singular/plural display names for one of the plugin's taxonomies.
	 *
	 * @param array{0: string, 1: string} $names    [ singular, plural ].
	 * @param string                      $taxonomy Taxonomy slug.
	 */
	[ $singular, $plural ] = apply_filters( 'pkit_taxonomy_names', [ $singular, $plural ], $taxonomy );

	return [
		'name'              => $plural,
		'singular_name'     => $singular,
		/* translators: %s: plural taxonomy name. */
		'search_items'      => sprintf( __( 'Search %s', 'producerkit' ), $plural ),
		/* translators: %s: plural taxonomy name. */
		'all_items'         => sprintf( __( 'All %s', 'producerkit' ), $plural ),
		/* translators: %s: singular taxonomy name. */
		'parent_item'       => sprintf( __( 'Parent %s', 'producerkit' ), $singular ),
		/* translators: %s: singular taxonomy name. */
		'parent_item_colon' => sprintf( __( 'Parent %s:', 'producerkit' ), $singular ),
		/* translators: %s: singular taxonomy name. */
		'edit_item'         => sprintf( __( 'Edit %s', 'producerkit' ), $singular ),
		/* translators: %s: singular taxonomy name. */
		'update_item'       => sprintf( __( 'Update %s', 'producerkit' ), $singular ),
		/* translators: %s: singular taxonomy name. */
		'add_new_item'      => sprintf( __( 'Add New %s', 'producerkit' ), $singular ),
		/* translators: %s: singular taxonomy name. */
		'new_item_name'     => sprintf( __( 'New %s Name', 'producerkit' ), $singular ),
		'menu_name'         => $plural,
	];
}

/** Option recording which default terms each taxonomy has already been given. */
const SEEDED_OPTION = 'pkit_seeded_terms';

/**
 * Is it time to seed this taxonomy?
 *
 * Seeding only ever adds, so terms seeded too early are there for good. Core
 * has one vocabulary and no reason to wait. The producer-profiles module does:
 * until somebody has said what they make, the terms would be a guess.
 */
function should_seed( string $taxonomy ): bool {
	/**
	 * Filters whether a taxonomy's default terms may be seeded yet.
	 *
	 * @param bool   $seed     Whether to seed.
	 * @param string $taxonomy Taxonomy slug.
	 */
	return (bool) apply_filters( 'pkit_should_seed_terms', true, $taxonomy );
}

/**
 * Seed a taxonomy's default terms, once each, without ever removing any.
 *
 * Runs on every admin page, so it keeps a record of what it has handed out and
 * only adds what is new to the list: everything on a new site, one trade's
 * terms when a trade is added, a single term when an update extends a profile.
 * A term deleted or renamed since is the owner's decision and is left alone.
 *
 * The record follows the list rather than growing for ever. Untick a trade and
 * its terms drop off it, so ticking the trade again restores them.
 *
 * @param string   $taxonomy Taxonomy slug.
 * @param string[] $defaults Term names to ensure exist.
 */
function seed_terms( string $taxonomy, array $defaults ): void {
	if ( ! should_seed( $taxonomy ) ) {
		return;
	}

	/**
	 * Filters the default terms seeded into one of the plugin's taxonomies.
	 *
	 * @param string[] $defaults Term names.
	 * @param string   $taxonomy Taxonomy slug.
	 */
	$defaults = (array) apply_filters( 'pkit_taxonomy_default_terms', $defaults, $taxonomy );
	$defaults = array_map( static fn ( $term ): string => trim( (string) $term ), $defaults );
	$defaults = array_values( array_unique( array_filter( $defaults, static fn ( string $term ): bool => '' !== $term ) ) );

	$record = (array) get_option( SEEDED_OPTION, [] );
	$given  = (array) ( $record[ $taxonomy ] ?? [] );

	if ( $given === $defaults ) {
		return;
	}

	$now = [];

	foreach ( $defaults as $term ) {
		// One that fails is left off the record, so the next page tries again.
		if ( in_array( $term, $given, true ) || give_term( $term, $taxonomy ) ) {
			$now[] = $term;
		}
	}

	if ( $now !== $given ) {
		$record[ $taxonomy ] = $now;
		update_option( SEEDED_OPTION, $record );
	}
}

/**
 * Make sure one default term exists.
 *
 * The sample data may have created it first and marked it for removal. It is
 * part of the site's own vocabulary now, so the mark comes off.
 */
function give_term( string $name, string $taxonomy ): bool {
	$term = term_exists( $name, $taxonomy );

	if ( $term ) {
		delete_term_meta( (int) $term['term_id'], \ProducerKit\SampleData\SAMPLE_META_KEY );
		return true;
	}

	return ! is_wp_error( wp_insert_term( $name, $taxonomy ) );
}

/**
 * Forget what a taxonomy was given, because no active trade uses it.
 *
 * seed_terms() only hears about taxonomies that are registered. Without this,
 * a potter who tried another trade and came back would get their product types
 * restored but not their clay bodies.
 */
function forget_seeded( string $taxonomy ): void {
	$record = (array) get_option( SEEDED_OPTION, [] );

	if ( isset( $record[ $taxonomy ] ) ) {
		unset( $record[ $taxonomy ] );
		update_option( SEEDED_OPTION, $record );
	}
}

/**
 * The trade-specific terms a product carries, keyed by their current label.
 *
 * Product type and season have their own places in every template. These are
 * the optional ones a producer profile switches on — a potter's Clay Body and
 * Glaze, a printer's Substrate and Ink — which otherwise had somewhere to be
 * entered and nowhere to be seen.
 *
 * Core asks rather than knows: the list arrives by filter, so with the
 * producer-profiles module off this returns nothing and every caller carries
 * on unchanged.
 *
 * @param int $post_id Product id.
 * @return array<string, string[]> Display label => term names.
 */
function detail_terms( int $post_id ): array {
	/**
	 * Filters which taxonomies count as trade detail on a product.
	 *
	 * @param string[] $taxonomies Taxonomy slugs, in display order.
	 * @param int      $post_id    Product id.
	 */
	$taxonomies = (array) apply_filters( 'pkit_detail_taxonomies', [], $post_id );

	$out = [];

	foreach ( $taxonomies as $taxonomy ) {
		if ( ! is_string( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}

		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			continue;
		}

		// Keyed by the label the current viewer sees, which under
		// multi-profile is not the same for everyone.
		$out[ get_taxonomy( $taxonomy )->labels->singular_name ] = wp_list_pluck( $terms, 'name' );
	}

	return $out;
}

/* ───────────────────────────────────────────────
 * Product Type
 * ─────────────────────────────────────────────── */
function register_product_type(): void {
	register_taxonomy(
		'pkit_product_type',
		[ 'pkit_product' ],
		[
			'labels'            => build_labels(
				'pkit_product_type',
				__( 'Product Type', 'producerkit' ),
				__( 'Product Types', 'producerkit' )
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'rest_base'         => 'product-types',
			'rest_namespace'    => 'producerkit/v1',
			'rewrite'           => [
				'slug'       => 'product-type',
				'with_front' => false,
			],
			'show_admin_column' => true,
		]
	);

	// Seed default terms (self-healing, admin only).
	if ( is_admin() ) {
		seed_terms( 'pkit_product_type', [ 'Produce', 'Bread', 'Baked Good', 'Pantry Good', 'Seedling' ] );
	}
}

/* ───────────────────────────────────────────────
 * Season (shared: products + events)
 * ─────────────────────────────────────────────── */
function register_season(): void {
	register_taxonomy(
		'pkit_season',
		[ 'pkit_product', 'pkit_event' ],
		[
			'labels'            => build_labels(
				'pkit_season',
				__( 'Season', 'producerkit' ),
				__( 'Seasons', 'producerkit' )
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'rest_base'         => 'seasons',
			'rest_namespace'    => 'producerkit/v1',
			'rewrite'           => [
				'slug'       => 'season',
				'with_front' => false,
			],
			'show_admin_column' => true,
		]
	);

	if ( is_admin() ) {
		seed_terms( 'pkit_season', [ 'Spring', 'Summer', 'Fall', 'Winter' ] );
	}
}

/* ───────────────────────────────────────────────
 * Event Type
 * ─────────────────────────────────────────────── */
function register_event_type(): void {
	register_taxonomy(
		'pkit_event_type',
		[ 'pkit_event' ],
		[
			'labels'            => build_labels(
				'pkit_event_type',
				__( 'Event Type', 'producerkit' ),
				__( 'Event Types', 'producerkit' )
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'rest_base'         => 'event-types',
			'rest_namespace'    => 'producerkit/v1',
			'rewrite'           => [
				'slug'       => 'event-type',
				'with_front' => false,
			],
			'show_admin_column' => true,
		]
	);

	if ( is_admin() ) {
		seed_terms(
			'pkit_event_type',
			[
				'Pizza Night',
				'Potluck',
				'Farm Dinner',
				'Workshop',
				'Farm Tour',
				'Seed Exchange',
				'Mini Market',
			]
		);
	}
}

/**
 * Put one type first among the types something has.
 *
 * Cards and boards name an item by its first type. In a list limited to
 * workshops, something that is both an exhibition and a workshop is there
 * because it is a workshop, so that is what to call it.
 *
 * @param string[] $slugs
 * @param string[] $names  In the same order as the slugs.
 * @param string   $wanted The slug to lead with. '' changes nothing.
 * @return array{0: string[], 1: string[]} Slugs, then names.
 */
function lead_with( array $slugs, array $names, string $wanted ): array {
	$slugs = array_values( $slugs );
	$names = array_values( $names );
	$at    = array_search( $wanted, $slugs, true );

	if ( '' === $wanted || false === $at ) {
		return [ $slugs, $names ];
	}

	$slug = array_splice( $slugs, $at, 1 );
	$name = array_splice( $names, $at, 1 );

	return [ array_merge( $slug, $slugs ), array_merge( $name, $names ) ];
}
