<?php
/**
 * From a finished request to a piece in the catalog.
 *
 * A finished job is often the best thing a maker has to show, and the request
 * already knows what kind of thing it was. What it mostly holds, though, is
 * somebody else's: their name, their address, what they told the maker they
 * wanted and what they paid. So this starts a draft that carries over the kind
 * and the material and nothing else. The maker adds the pictures and the words.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Portfolio;

use ProducerKit\Commissions\Store;
use ProducerKit\ProducerProfiles\Profiles;

defined( 'ABSPATH' ) || exit;

/**
 * Whether a finished request here is something to show.
 *
 * A portrait is. A band's booking is not merch, and nobody puts forty pounds
 * of bulk honey in a catalog twice.
 */
function makes_work(): bool {
	return ! \ProducerKit\is_module_active( 'producer-profiles' ) || Profiles\any( 'request_is_work' );
}

/** Whether this person could add it to the catalog by hand. */
function may_add(): bool {
	$type = get_post_type_object( 'pkit_product' );

	return null !== $type && current_user_can( Store\manage_cap() ) && current_user_can( $type->cap->create_posts );
}

/**
 * The piece made from a request, or null if there is none any more.
 */
function work( array $commission ): ?\WP_Post {
	$id   = (int) ( $commission['product_id'] ?? 0 );
	$work = $id > 0 ? get_post( $id ) : null;

	return $work instanceof \WP_Post && 'pkit_product' === $work->post_type && 'trash' !== $work->post_status ? $work : null;
}

/**
 * Start a draft for a finished request, or find the one already started.
 *
 * @return array{id: int, edit_url: string, created: bool}|\WP_Error
 */
function add( int $request_id ): array|\WP_Error {
	$request = Store\get( $request_id );

	if ( null === $request ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ), [ 'status' => 404 ] );
	}

	$work    = work( $request );
	$created = null === $work;

	if ( $created ) {
		if ( 'complete' !== $request['status'] ) {
			return new \WP_Error( 'not_complete', __( 'Mark it complete first.', 'producerkit' ), [ 'status' => 409 ] );
		}

		$id = wp_insert_post(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'draft',
				// The kind and material are all it is given, so there is nothing
				// here to name it after.
				'post_title'  => __( 'Untitled', 'producerkit' ),
			],
			true
		);

		if ( is_wp_error( $id ) ) {
			$id->add_data( [ 'status' => 500 ] );
			return $id;
		}

		carry_over( $request, $id );

		if ( ! Store\attach_product( $request_id, $id ) ) {
			// Left behind, it would be a stray, and pressing again would add another.
			wp_delete_post( $id, true );
			return new \WP_Error( 'db_error', __( 'Could not update the commission.', 'producerkit' ), [ 'status' => 500 ] );
		}

		$work = get_post( $id );
	}

	return [
		'id'       => $work->ID,
		'edit_url' => (string) get_edit_post_link( $work, 'raw' ),
		'created'  => $created,
	];
}

/**
 * The two things about a request that are not about the customer. Both were
 * picked from the maker's own lists.
 */
function carry_over( array $request, int $work_id ): void {
	foreach ( [
		'product_type' => 'pkit_product_type',
		'material'     => 'pkit_material',
	] as $field => $taxonomy ) {
		$slug = (string) ( $request[ $field ] ?? '' );
		$term = '' !== $slug && taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : false;

		if ( $term instanceof \WP_Term ) {
			wp_set_object_terms( $work_id, [ $term->term_id ], $taxonomy );
		}
	}
}

/**
 * Whether an unpublished piece started as somebody's request, which is when
 * there is still time to ask them.
 */
function needs_asking( int $work_id ): bool {
	global $wpdb;

	if ( $work_id < 1 || ! in_array( get_post_status( $work_id ), [ 'draft', 'pending', 'future' ], true ) ) {
		return false;
	}

	$table = Store\table_name();

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input.
	return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE product_id = %d LIMIT 1", $work_id ) );
}
