<?php
/**
 * Server-side render for producerkit/product-card.
 *
 * Accessibility: <article> with aria-label, decorative image,
 * screen-reader labels on price and availability, focus-visible
 * on links handled in CSS.
 *
 * @var array    $attributes
 * @var string   $content
 * @var WP_Block $block
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$show_availability = (bool) ( $attributes['showAvailability'] ?? true );
$show_source       = (bool) ( $attributes['showSource'] ?? false );

$product = \ProducerKit\Core\BlockSubject\find( 'pkit_product', $attributes['productId'] ?? 0, $block );
if ( ! $product ) {
	return;
}

$product_id    = $product->ID;
$price_parts   = \ProducerKit\Core\Shop\price_parts( $product_id );
$price         = $price_parts['price'];
$unit          = $price_parts['unit'];
$growing_notes = get_post_meta( $product_id, '_pkit_production_notes', true );
$thumbnail     = get_the_post_thumbnail( $product_id, 'medium', [ 'alt' => '' ] );

// No featured image: fall back to the product type's placeholder. Still empty
// when the type has no bundled art, in which case no image renders at all.
$placeholder = $thumbnail ? '' : \ProducerKit\Core\Product_Images\placeholder_url( $product_id );
$types       = get_the_terms( $product_id, 'pkit_product_type' );
$seasons     = get_the_terms( $product_id, 'pkit_season' );

// Trade-specific terms the active producer profiles switched on — a potter's
// Clay Body, a printer's Ink. Empty when no profile asks for any.
$detail_terms = \ProducerKit\Core\Taxonomies\detail_terms( $product_id );

$availability_rows = [];
if ( $show_availability ) {
	$availability_rows = \ProducerKit\Core\Shop\status_rows( $product_id );

	// One row for each place that has it. The card does not name the places, so
	// two that say the same thing would read as a stutter.
	$availability_rows = array_values(
		array_reduce(
			$availability_rows,
			static fn ( array $said, object $row ): array => $said + [ $row->status . '|' . $row->quantity_note => $row ],
			[]
		)
	);
}

$sources = [];
if ( $show_source ) {
	$source_ids = get_post_meta( $product_id, '_pkit_source_ids', true );
	if ( is_array( $source_ids ) && ! empty( $source_ids ) ) {
		$sources = get_posts(
			[
				'post_type'   => 'pkit_source',
				'post__in'    => $source_ids,
				'numberposts' => 10,
				'post_status' => 'publish',
			]
		);
	}
}

// Only rendered on a site with more than one producer to tell apart;
// byline_for() returns '' otherwise.
$pkit_byline = \ProducerKit\Core\Producers\byline_for( $product_id );

// Build aria-label.
$aria_parts = [ $product->post_title ];
if ( '' !== $pkit_byline ) {
	$aria_parts[] = $pkit_byline;
}
if ( $price ) {
	$aria_parts[] = $price . ( $unit ? '/' . $unit : '' );
}
if ( ! empty( $availability_rows ) ) {
	$aria_parts[] = \ProducerKit\Core\Availability\status_label( (string) $availability_rows[0]->status );
}

$wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pkit-product-card',
	]
);
?>

<article <?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?> aria-label="<?php echo esc_attr( implode( ' — ', $aria_parts ) ); ?>">
	<?php if ( $thumbnail ) : ?>
		<div class="pkit-product-card__image">
			<?php echo $thumbnail; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core get_the_post_thumbnail() output. ?>
		</div>
	<?php elseif ( $placeholder ) : ?>
		<div class="pkit-product-card__image pkit-product-card__image--placeholder">
			<img src="<?php echo esc_url( $placeholder ); ?>" alt="" loading="lazy" width="400" height="400">
		</div>
	<?php endif; ?>

	<div class="pkit-product-card__body">
		<h3 class="pkit-product-card__title">
			<a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>">
				<?php echo esc_html( $product->post_title ); ?>
			</a>
		</h3>

		<?php if ( '' !== $pkit_byline ) : ?>
			<span class="pkit-product-card__producer"><?php echo esc_html( $pkit_byline ); ?></span>
		<?php endif; ?>

		<?php if ( $types && ! is_wp_error( $types ) ) : ?>
			<span class="pkit-product-card__type">
				<?php echo esc_html( implode( ', ', wp_list_pluck( $types, 'name' ) ) ); ?>
			</span>
		<?php endif; ?>

		<?php if ( $price ) : ?>
			<span class="pkit-product-card__price">
				<span class="screen-reader-text"><?php esc_html_e( 'Price:', 'producerkit' ); ?> </span>
				<?php echo esc_html( $price ); ?>
				<?php if ( $unit ) : ?>
					<span class="pkit-product-card__unit"> / <?php echo esc_html( $unit ); ?></span>
				<?php endif; ?>
			</span>
		<?php endif; ?>

		<?php if ( $seasons && ! is_wp_error( $seasons ) ) : ?>
			<div class="pkit-product-card__seasons" aria-label="<?php esc_attr_e( 'Available seasons', 'producerkit' ); ?>">
				<?php foreach ( $seasons as $season ) : ?>
					<span class="pkit-product-card__season-badge"><?php echo esc_html( $season->name ); ?></span>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $detail_terms ) : ?>
			<dl class="pkit-product-card__details">
				<?php foreach ( $detail_terms as $label => $terms ) : ?>
					<dt class="pkit-product-card__detail-label"><?php echo esc_html( $label ); ?></dt>
					<dd class="pkit-product-card__detail-value"><?php echo esc_html( implode( ', ', $terms ) ); ?></dd>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>

		<?php if ( $growing_notes ) : ?>
			<p class="pkit-product-card__notes"><?php echo esc_html( $growing_notes ); ?></p>
		<?php endif; ?>

		<?php if ( $show_availability && ! empty( $availability_rows ) ) : ?>
			<div class="pkit-product-card__availability" aria-label="<?php esc_attr_e( 'Current availability', 'producerkit' ); ?>">
				<?php foreach ( $availability_rows as $row ) : ?>
					<span class="pkit-availability-badge pkit-availability-badge--<?php echo esc_attr( $row->status ); ?>">
						<?php echo esc_html( \ProducerKit\Core\Availability\status_label( (string) $row->status ) ); ?>
					</span>
					<?php if ( $row->quantity_note ) : ?>
						<span class="pkit-product-card__quantity-note"><?php echo esc_html( $row->quantity_note ); ?></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $show_source && ! empty( $sources ) ) : ?>
			<div class="pkit-product-card__sources">
				<strong><?php esc_html_e( 'Sourced from:', 'producerkit' ); ?></strong>
				<?php foreach ( $sources as $source ) : ?>
					<div class="pkit-product-card__source">
						<a href="<?php echo esc_url( get_permalink( $source->ID ) ); ?>">
							<?php echo esc_html( get_post_meta( $source->ID, '_pkit_source_name', true ) ?: $source->post_title ); ?>
						</a>
						<?php $loc = get_post_meta( $source->ID, '_pkit_source_location', true ); ?>
						<?php if ( $loc ) : ?>
							<span class="pkit-product-card__source-location">(<?php echo esc_html( $loc ); ?>)</span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</article>