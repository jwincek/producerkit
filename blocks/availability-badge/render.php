<?php
/**
 * Server-side render for producerkit/availability-badge.
 *
 * Accessibility: screen-reader label "Availability:" before the badge,
 * role="status" on the wrapper for context.
 *
 * @var array    $attributes
 * @var string   $content
 * @var WP_Block $block
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$product = \ProducerKit\Core\BlockSubject\find( 'pkit_product', $attributes['productId'] ?? 0, $block );
if ( ! $product ) {
	return;
}

$product_id = $product->ID;

// 0 is any location, not the main one: most products are sold everywhere.
$location_id = (int) ( $attributes['locationId'] ?? 0 );

// A location's badge is about that place, so the online shop has no say in it.
$rows = $location_id > 0
	? \ProducerKit\Core\Availability\get_current( $product_id, $location_id )
	: \ProducerKit\Core\Shop\status_rows( $product_id );

if ( empty( $rows ) ) {
	return;
}

$row          = $rows[0];
$status_text  = \ProducerKit\Core\Availability\status_label( (string) $row->status );
$product_name = $product->post_title;

$wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pkit-availability-badge-wrapper',
	]
);
?>

<span <?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?> role="status">
	<span class="screen-reader-text">
		<?php
		if ( $product_name ) {
			/* translators: %s: product name. */
			printf( esc_html__( '%s availability:', 'producerkit' ), esc_html( $product_name ) );
		} else {
			esc_html_e( 'Availability:', 'producerkit' );
		}
		?>
	</span>
	<span class="pkit-availability-badge pkit-availability-badge--<?php echo esc_attr( $row->status ); ?>">
		<?php echo esc_html( $status_text ); ?>
	</span>
	<?php if ( $row->quantity_note ) : ?>
		<span class="pkit-availability-badge__note"><?php echo esc_html( $row->quantity_note ); ?></span>
	<?php endif; ?>
</span>