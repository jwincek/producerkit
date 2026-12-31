<?php
/**
 * Limited editions in WooCommerce's own screens: the product, each of its
 * sizes, and the order.
 *
 * There rather than on a screen of ours, because how many are left is the
 * stock count, and that is where the maker sets it.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\EditionFields;

use ProducerKit\WooCommerce\Certificates;
use ProducerKit\WooCommerce\Editions;

defined( 'ABSPATH' ) || exit;

listen();

function listen(): void {
	add_action( 'woocommerce_product_options_inventory_product_data', __NAMESPACE__ . '\\render_for_product' );
	add_action( 'woocommerce_variation_options_pricing', __NAMESPACE__ . '\\render_for_size', 10, 3 );
	add_action( 'woocommerce_admin_process_product_object', __NAMESPACE__ . '\\save_product' );
	add_action( 'woocommerce_admin_process_variation_object', __NAMESPACE__ . '\\save_size', 10, 2 );
	add_action( 'woocommerce_after_order_itemmeta', __NAMESPACE__ . '\\render_on_order', 10, 2 );
	add_action( 'woocommerce_saved_order_items', __NAMESPACE__ . '\\save_order_lines', 10, 2 );
}

/* ── On a product ─────────────────────────────────────────── */

function render_for_product(): void {
	$product = $GLOBALS['product_object'] ?? null;

	if ( ! $product instanceof \WC_Product ) {
		return;
	}

	echo '<div class="options_group show_if_simple show_if_variable">';
	render_fields( $product, 'pkit_edition_size', 'pkit_edition_gone', 'pkit_edition' );
	printf(
		'<p class="form-field show_if_variable">%s</p>',
		esc_html__( 'This is one edition across every size. If each size is an edition of its own, leave this empty and set it on the size, under Variations.', 'producerkit' )
	);
	echo '</div>';
}

function render_for_size( mixed $loop, mixed $data, mixed $post ): void {
	$variation = $post instanceof \WP_Post ? wc_get_product( $post->ID ) : null;

	if ( ! $variation instanceof \WC_Product ) {
		return;
	}

	render_fields( $variation, 'pkit_size_edition_size[' . (int) $loop . ']', 'pkit_size_edition_gone[' . (int) $loop . ']', 'pkit_size_edition_' . (int) $loop, true );
}

function render_fields( \WC_Product $product, string $size_name, string $gone_name, string $id, bool $side_by_side = false ): void {
	$id_of     = $product->get_id();
	$size      = Editions\size( $id_of );
	$gone      = $size ? Editions\gone( $id_of ) : [];
	$sold      = array_filter( $gone, static fn ( array $row ): bool => $row['order_id'] > 0 );
	$elsewhere = array_keys( array_diff_key( $gone, $sold ) );

	woocommerce_wp_text_input(
		[
			'id'                => $id . '_size',
			'name'              => $size_name,
			'label'             => __( 'Limited edition of', 'producerkit' ),
			'value'             => $size ? (string) $size : '',
			'type'              => 'number',
			'wrapper_class'     => $side_by_side ? 'form-row form-row-first' : '',
			'custom_attributes' => [
				'min'  => '1',
				'max'  => (string) Editions\MAX_SIZE,
				'step' => '1',
			] + ( $sold ? [ 'readonly' => 'readonly' ] : [] ),
			'description'       => $sold
				? __( 'This can’t change now that one has sold.', 'producerkit' )
				: __( 'Each one sold gets the next number, and the stock count is set for you. Leave empty if it isn’t limited.', 'producerkit' ),
		]
	);

	woocommerce_wp_text_input(
		[
			'id'            => $id . '_gone',
			'name'          => $gone_name,
			'label'         => __( 'Numbers already gone', 'producerkit' ),
			'value'         => str_replace( '–', '-', Editions\ranges( $elsewhere ) ),
			'placeholder'   => '1-7, 12',
			'wrapper_class' => $side_by_side ? 'form-row form-row-last' : '',
			'description'   => __( 'Sold in person, given away or kept back. The shop won’t give these out.', 'producerkit' ),
		]
	);

	if ( $size ) {
		render_state( $id_of, $size, $sold, $elsewhere );
	}
}

/**
 * How it stands, and who has which.
 *
 * @param array<int, array{order_id: int, item_id: int}> $sold      By number.
 * @param int[]                                          $elsewhere
 */
function render_state( int $product_id, int $size, array $sold, array $elsewhere ): void {
	$left = Editions\left( $product_id );

	echo '<p class="form-field form-row form-row-full">';
	echo esc_html(
		$left
			/* translators: 1: how many are left, 2: how many are in the edition, 3: an edition number. */
			? sprintf( __( '%1$s of %2$s left. The next one sold is No. %3$s.', 'producerkit' ), number_format_i18n( count( $left ) ), number_format_i18n( $size ), $left[0] )
			: __( 'Every number in this edition is gone.', 'producerkit' )
	);

	if ( $elsewhere ) {
		printf(
			' <a href="%s" target="_blank">%s</a>',
			esc_url( Certificates\url( $product_id, $elsewhere ) ),
			esc_html__( 'Print certificates for the numbers already gone', 'producerkit' )
		);
	}

	foreach ( by_order( $sold ) as $order_id => $numbers ) {
		$order = wc_get_order( $order_id );

		echo '<br>' . esc_html( Editions\label( $numbers, $size ) ) . ': ';

		if ( $order instanceof \WC_Order ) {
			/* translators: %s: order number. */
			printf( '<a href="%s">%s</a>', esc_url( $order->get_edit_order_url() ), esc_html( sprintf( __( 'order #%s', 'producerkit' ), $order->get_order_number() ) ) );
		} else {
			/* translators: %s: order number. */
			echo esc_html( sprintf( __( 'order #%s, since deleted', 'producerkit' ), $order_id ) );
		}
	}

	echo '</p>';
}

/**
 * @param array<int, array{order_id: int, item_id: int}> $sold By number.
 * @return array<int, int[]> Numbers, by order.
 */
function by_order( array $sold ): array {
	$orders = [];

	foreach ( $sold as $number => $row ) {
		$orders[ $row['order_id'] ][] = $number;
	}

	return $orders;
}

/** WooCommerce has checked the nonce and the permission before it asks. */
function save_product( mixed $product ): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- See above.
	if ( ! $product instanceof \WC_Product || ! isset( $_POST['pkit_edition_size'] ) || ! $product->is_type( [ 'simple', 'variable' ] ) ) {
		return;
	}

	save(
		$product,
		sanitize_text_field( wp_unslash( $_POST['pkit_edition_size'] ) ),
		sanitize_text_field( wp_unslash( $_POST['pkit_edition_gone'] ?? '' ) )
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

function save_size( mixed $variation, mixed $i ): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce has checked it, as above.
	if ( ! $variation instanceof \WC_Product || ! isset( $_POST['pkit_size_edition_size'][ $i ] ) ) {
		return;
	}

	save(
		$variation,
		sanitize_text_field( wp_unslash( $_POST['pkit_size_edition_size'][ $i ] ) ),
		sanitize_text_field( wp_unslash( $_POST['pkit_size_edition_gone'][ $i ] ?? '' ) )
	);
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

function save( \WC_Product $product, string $size, string $gone ): void {
	foreach ( Editions\save( $product, $size, $gone ) as $problem ) {
		\WC_Admin_Meta_Boxes::add_error( $problem );
	}
}

/* ── On an order ──────────────────────────────────────────── */

function render_on_order( mixed $item_id, mixed $item = null ): void {
	if ( ! $item instanceof \WC_Order_Item_Product ) {
		return;
	}

	$held = Editions\held_by( [ (int) $item_id ] )[ (int) $item_id ] ?? null;

	if ( null === $held ) {
		return;
	}

	$field = 'pkit-edition-' . (int) $item_id;
	$many  = count( $held['numbers'] );

	printf(
		'<div class="pkit-edition"><strong>%s</strong> <a href="%s" target="_blank">%s</a>',
		esc_html( Editions\label( $held['numbers'], Editions\size( $held['product_id'] ) ) ),
		esc_url( Certificates\url( $held['product_id'], $held['numbers'] ) ),
		esc_html( _n( 'Print certificate', 'Print certificates', $many, 'producerkit' ) )
	);

	// Not behind WooCommerce's pencil, which it takes away once an order is
	// paid. That is when somebody finds out which one came out of the drawer.
	// What the box said is sent along, to tell a number that was typed from
	// one that was there.
	printf(
		'<details><summary>%1$s</summary><label for="%2$s">%3$s</label> <input type="text" id="%2$s" name="pkit_edition_numbers[%4$d]" value="%5$s" style="width: 8em;"><input type="hidden" name="pkit_edition_shown[%4$d]" value="%5$s"><br><span class="description">%6$s</span></details></div>',
		esc_html( _n( 'Change the number', 'Change the numbers', $many, 'producerkit' ) ),
		esc_attr( $field ),
		esc_html( _n( 'Edition number', 'Edition numbers', $many, 'producerkit' ) ),
		(int) $item_id,
		esc_attr( str_replace( '–', '-', Editions\ranges( $held['numbers'] ) ) ),
		esc_html__( 'Then press Update to save the order.', 'producerkit' )
	);
}

/**
 * After an order's lines are saved: numbers for one more, or back from one
 * fewer, and any the maker chose.
 *
 * @param mixed $posted WooCommerce's copy of the form, already unslashed.
 */
function save_order_lines( mixed $order_id, mixed $posted ): void {
	$order = wc_get_order( (int) $order_id );

	if ( ! $order instanceof \WC_Order ) {
		return;
	}

	Editions\settle( $order, $order->get_items(), false );

	foreach ( $order->get_items() as $item ) {
		$typed = is_array( $posted ) ? ( $posted['pkit_edition_numbers'][ $item->get_id() ] ?? null ) : null;
		$shown = is_array( $posted ) ? ( $posted['pkit_edition_shown'][ $item->get_id() ] ?? null ) : null;

		if ( ! is_string( $typed ) || $typed === $shown || ! $item instanceof \WC_Order_Item_Product ) {
			continue;
		}

		$problem = Editions\change( $item, sanitize_text_field( $typed ) );

		if ( '' === $problem ) {
			continue;
		}

		// Saving only the lines leaves the page as it is, except for the notes.
		if ( wp_doing_ajax() ) {
			$order->add_order_note( $problem );
		} else {
			\WC_Admin_Meta_Boxes::add_error( $problem );
		}
	}
}
