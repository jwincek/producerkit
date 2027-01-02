<?php
/**
 * Creating shop products for many catalog entries at once, from their list.
 *
 * The same as pressing the button on each, with one difference. Alone, an
 * entry with nothing to copy and no price still gets its draft, because its
 * maker is looking at it. Forty of those would be forty names in WooCommerce
 * to clear away again, so here they are left out and the notice says why.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\BulkCreate;

use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\CreateProduct;
use ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

const ACTION = 'pkit_create_shop_products';

/** What the notice after it is told, in the address of the page. */
const RESULT = 'pkit_shop_made';

/** Seconds before it stops and leaves the rest for another go. Many hosts give up at 30. */
const TIME_LIMIT = 15.0;

const COLUMN = 'pkit_shop';

listen();

function listen(): void {
	add_filter( 'bulk_actions-edit-pkit_product', __NAMESPACE__ . '\\offer' );
	add_filter( 'handle_bulk_actions-edit-pkit_product', __NAMESPACE__ . '\\handle', 10, 3 );
	add_filter( 'removable_query_args', __NAMESPACE__ . '\\forget_result' );
	add_action( 'admin_notices', __NAMESPACE__ . '\\render_result' );
	// After the price and availability are in.
	add_filter( 'manage_pkit_product_posts_columns', __NAMESPACE__ . '\\add_column', 20 );
	add_action( 'manage_pkit_product_posts_custom_column', __NAMESPACE__ . '\\render_column', 10, 2 );
}

/* ── The action ───────────────────────────────────────────── */

function offer( mixed $actions ): array {
	$actions = (array) $actions;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which list is open.
	if ( CreateProduct\may_create() && 'trash' !== sanitize_key( $_GET['post_status'] ?? '' ) ) {
		$actions[ ACTION ] = __( 'Create shop products', 'producerkit' );
	}

	return $actions;
}

/** WordPress has checked the nonce before it asks. */
function handle( mixed $url, mixed $action, mixed $ids ): mixed {
	if ( ACTION !== $action || ! CreateProduct\may_create() ) {
		return $url;
	}

	return add_query_arg( RESULT, make( array_map( 'intval', (array) $ids ), TIME_LIMIT ), $url );
}

/**
 * Draft a shop product for each entry that needs one.
 *
 * @param int[] $work_ids
 * @return array<string, int|string> How many were made, or not made and why, and
 *                                   the IDs of the shop products copied.
 */
function make( array $work_ids, float $seconds ): array {
	$until   = microtime( true ) + $seconds;
	$result  = array_fill_keys( [ 'made', 'plain', 'linked', 'unnamed', 'bare', 'failed', 'later' ], 0 );
	$sources = [];
	$copied  = [];

	$work_ids = array_filter( $work_ids, static fn ( int $id ): bool => current_user_can( 'edit_post', $id ) );

	// Chosen for all of them first. The newest shop product is the one that is
	// copied, and after the first draft that would be the draft.
	foreach ( $work_ids as $id ) {
		$sources[ $id ] = CreateProduct\is_linked( $id ) ? null : CreateProduct\suggested( $id );
	}

	foreach ( $work_ids as $id ) {
		if ( CreateProduct\is_linked( $id ) ) {
			++$result['linked'];
			continue;
		}

		if ( microtime( true ) > $until ) {
			++$result['later'];
			continue;
		}

		if ( ! $sources[ $id ] && null === Checkout\chargeable_price( (string) get_post_meta( $id, '_pkit_price', true ) ) ) {
			++$result['bare'];
			continue;
		}

		$source = $sources[ $id ] ? $sources[ $id ]->get_id() : 0;
		$made   = CreateProduct\create( $id, $source );

		if ( ! is_wp_error( $made ) ) {
			++$result['made'];
			$result['plain'] += $source ? 0 : 1;
			$copied[]         = $source;
			continue;
		}

		++$result[ 'pkit_no_name' === $made->get_error_code() ? 'unnamed' : 'failed' ];
	}

	return array_filter( $result ) + [ 'from' => implode( ',', array_unique( array_filter( $copied ) ) ) ];
}

/* ── What came of it ──────────────────────────────────────── */

/** So that reloading the page doesn't say it all again. */
function forget_result( mixed $args ): array {
	return array_merge( (array) $args, [ RESULT ] );
}

function render_result(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only numbers are read from it, below, and it changes nothing.
	$result = $_GET[ RESULT ] ?? null;

	if ( ! is_array( $result ) || 'edit-pkit_product' !== ( get_current_screen()->id ?? '' ) || ! CreateProduct\may_create() ) {
		return;
	}

	$from   = array_filter( wp_parse_id_list( is_string( $result['from'] ?? null ) ? $result['from'] : '' ) );
	$counts = array_map( 'absint', $result );
	$lines  = say( $counts, array_values( array_filter( array_map( 'ProducerKit\WooCommerce\CreateProduct\source', $from ) ) ) );

	if ( ! $lines ) {
		return;
	}

	$link = empty( $counts['made'] ) ? '' : sprintf(
		'<p><a href="%s">%s</a></p>',
		esc_url( admin_url( 'edit.php?post_type=product&post_status=draft' ) ),
		esc_html__( 'See the drafts in WooCommerce', 'producerkit' )
	);

	wp_admin_notice(
		'<p>' . implode( '</p><p>', array_map( 'esc_html', $lines ) ) . '</p>' . $link,
		[
			'type'           => empty( $counts['made'] ) ? 'warning' : 'success',
			'dismissible'    => true,
			'paragraph_wrap' => false,
		]
	);
}

/**
 * @param array<string, int> $counts As make() returns them.
 * @param \WC_Product[]      $from   The shop products that were copied.
 * @return string[] Plain text, a paragraph each.
 */
function say( array $counts, array $from ): array {
	$counts += array_fill_keys( [ 'made', 'plain', 'linked', 'unnamed', 'bare', 'failed', 'later' ], 0 );
	$lines   = [];

	if ( $counts['made'] > 0 ) {
		/* translators: %s: how many. */
		$made = [ sprintf( _n( '%s shop product drafted.', '%s shop products drafted.', $counts['made'], 'producerkit' ), number_format_i18n( $counts['made'] ) ) ];

		if ( $from ) {
			/* translators: %l: names of products, such as "Heron Linocut and Card Set". */
			$made[] = wp_sprintf( __( 'Sizes and prices were copied from %l.', 'producerkit' ), array_map( static fn ( \WC_Product $source ): string => ShopLink\plain( $source->get_name() ), $from ) );
		}

		if ( $counts['plain'] > 0 ) {
			/* translators: %s: how many of the drafts. */
			$made[] = sprintf( _n( '%s has only its own price, because there is no shop product of the same type to copy sizes from.', '%s have only their own price, because there is no shop product of the same type to copy sizes from.', $counts['plain'], 'producerkit' ), number_format_i18n( $counts['plain'] ) );
		}

		$made[]  = __( 'Check them in WooCommerce, then publish them to put them on sale.', 'producerkit' );
		$lines[] = implode( ' ', $made );

		$notes = array_merge( ...array_map( static fn ( \WC_Product $source ): array => CreateProduct\to_finish( $source, $source, true ), $from ) );
		$lines = array_merge( $lines, $notes );
	}

	if ( $counts['later'] > 0 ) {
		/* translators: %s: how many. */
		$lines[] = sprintf( _n( 'There wasn’t time for %s more. Select it again and repeat this.', 'There wasn’t time for %s more. Select them again and repeat this. Those that are done will be passed over.', $counts['later'], 'producerkit' ), number_format_i18n( $counts['later'] ) );
	}

	if ( $counts['linked'] > 0 ) {
		/* translators: %s: how many. */
		$lines[] = sprintf( _n( '%s already had a shop product.', '%s already had a shop product each.', $counts['linked'], 'producerkit' ), number_format_i18n( $counts['linked'] ) );
	}

	if ( $counts['bare'] > 0 ) {
		/* translators: %s: how many. */
		$lines[] = sprintf( _n( '%s was left out, because it has no price and there is no shop product of the same type to copy one from. Set one up in WooCommerce, and link it in the Online Shop panel.', '%s were left out, because they have no price and there is no shop product of the same type to copy one from. Set one up in WooCommerce, and link it in the Online Shop panel.', $counts['bare'], 'producerkit' ), number_format_i18n( $counts['bare'] ) );
	}

	if ( $counts['unnamed'] > 0 ) {
		/* translators: %s: how many. */
		$lines[] = sprintf( _n( '%s was left out, because it has no name yet.', '%s were left out, because they have no name yet.', $counts['unnamed'], 'producerkit' ), number_format_i18n( $counts['unnamed'] ) );
	}

	if ( $counts['failed'] > 0 ) {
		/* translators: %s: how many. */
		$lines[] = sprintf( _n( '%s could not be created. Try it on its own, from its Online Shop panel.', '%s could not be created. Try them one at a time, from the Online Shop panel.', $counts['failed'], 'producerkit' ), number_format_i18n( $counts['failed'] ) );
	}

	return $lines;
}

/* ── Which ones have one ──────────────────────────────────── */

function add_column( mixed $columns ): array {
	$new = [];

	foreach ( (array) $columns as $key => $label ) {
		$new[ $key ] = $label;

		if ( 'pkit_availability' === $key ) {
			$new[ COLUMN ] = __( 'Online shop', 'producerkit' );
		}
	}

	return $new + [ COLUMN => __( 'Online shop', 'producerkit' ) ];
}

function render_column( mixed $column, mixed $work_id ): void {
	if ( COLUMN !== $column ) {
		return;
	}

	if ( ! CreateProduct\is_linked( (int) $work_id ) ) {
		echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not in the shop', 'producerkit' ) . '</span>';
		return;
	}

	$shop_id = (int) get_post_meta( (int) $work_id, ShopLink\META, true );
	$status  = (string) get_post_status( $shop_id );
	$label   = 'publish' === $status ? __( 'In the shop', 'producerkit' ) : ( get_post_status_object( $status )->label ?? $status );
	// Nothing for somebody who can't open it.
	$url = get_edit_post_link( $shop_id );

	if ( $url ) {
		printf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
	} else {
		echo esc_html( $label );
	}
}
