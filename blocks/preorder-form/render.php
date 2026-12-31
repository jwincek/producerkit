<?php
/**
 * Server-side render for producerkit.
 *
 * Lists orderable products with quantity steppers, contact fields, and a
 * pickup date, submitting to POST /producerkit/v1/preorders via the Interactivity
 * API view module. Payment stays at pickup — the confirmation panel shows
 * the pickup location's accepted payment methods.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// The block is registered even when the module is toggled off; bail quietly.
if ( ! function_exists( 'ProducerKit\\PreOrder\\Orders\\create_order' ) ) {
	return;
}

$location_id    = (int) ( $attributes['locationId'] ?? 0 );
$only_available = (bool) ( $attributes['onlyAvailable'] ?? true );

// ── Build the orderable product list. ──
$products = get_posts(
	[
		'post_type'   => 'pkit_product',
		'post_status' => 'publish',
		'numberposts' => 100,
		'orderby'     => 'title',
		'order'       => 'ASC',
	]
);

// Current availability status per product (0 = any location).
$status_by_product = [];
foreach ( \ProducerKit\Core\Availability\get_all_current() as $row ) {
	$pid = (int) $row->product_id;
	if ( ! isset( $status_by_product[ $pid ] ) ) {
		$status_by_product[ $pid ] = (string) $row->status;
	}
}

$orderable     = [];
$paid_up_front = [];
foreach ( $products as $product ) {
	$shop = \ProducerKit\Core\Shop\listing( $product->ID );
	if ( null !== $shop && $shop['has_options'] ) {
		// There is nowhere here to say which size, so it is ordered in the shop.
		continue;
	}

	$status = $status_by_product[ $product->ID ] ?? ( null !== $shop && $shop['sold_out'] ? 'sold_out' : '' );
	if ( $only_available && in_array( $status, [ 'sold_out', 'unavailable' ], true ) ) {
		continue;
	}

	$terms = \ProducerKit\PreOrder\Payments\terms( $product->ID );
	if ( '' !== $terms ) {
		$paid_up_front[] = $product->ID;
	}

	$price_parts = \ProducerKit\Core\Shop\price_parts( $product->ID );
	$orderable[] = [
		'id'     => $product->ID,
		'title'  => $product->post_title,
		'price'  => $price_parts['price'],
		'unit'   => $price_parts['unit'],
		'status' => $status,
		'terms'  => $terms,
	];
}

if ( ! $orderable ) {
	return;
}

$payment_methods = $location_id
	? \ProducerKit\Core\Payments\get_payment_methods( $location_id )
	: [];

$today    = current_time( 'Y-m-d' );
$max_date = gmdate( 'Y-m-d', strtotime( $today . ' +' . \ProducerKit\PreOrder\Orders\MAX_PICKUP_DAYS . ' days' ) );
$form_id  = wp_unique_id( 'pkit-preorder-' );

// Pickup constraints for the chosen location (open days, season, blackouts).
$constraints = \ProducerKit\PreOrder\Orders\pickup_constraints( $location_id );
$days_label  = $constraints['allowed_days'] !== null
	? implode( ', ', \ProducerKit\PreOrder\Orders\weekday_names( $constraints['allowed_days'] ) )
	: '';

$context = [
	'restBase'         => esc_url_raw( rest_url( 'producerkit/v1' ) ),
	'locationId'       => $location_id,
	'items'            => (object) [],
	'name'             => '',
	'email'            => '',
	'phone'            => '',
	'pickupDate'       => '',
	'allowedDays'      => $constraints['allowed_days'],
	'allowedLabel'     => $days_label,
	'blackouts'        => $constraints['blackouts'],
	'note'             => '',
	'_hp'              => '',
	'submitting'       => false,
	'submitted'        => false,
	'error'            => '',
	'token'            => '',
	// Products that ask for money before pickup. Choosing one changes what
	// the form says and asks for; the amounts are worked out on the server.
	'paidUpFront'      => $paid_up_front,
	'payUrl'           => '',
	'payNote'          => __( 'Payment is at pickup.', 'producerkit' ),
	// Template for the "view or cancel" link. The token is only known once the
	// order comes back, so the store substitutes it; the URL has to be built
	// in PHP because home_url() is not available to the view module.
	//
	// A placeholder rather than a bare prefix: add_query_arg() drops the "="
	// for an empty value, so concatenating onto url_for( '' ) would produce
	// ?pkit_preorderTOKEN. Underscores survive URL encoding; % does not.
	'orderUrlTemplate' => \ProducerKit\PreOrder\OrderResponse\url_for( '__TOKEN__' ),
];

$wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pkit-preorder-form',
	]
);
?>

<section
	<?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?>
	aria-label="<?php esc_attr_e( 'Pre-order form', 'producerkit' ); ?>"
	data-wp-interactive="producerkit"
	<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns a pre-escaped data-wp-context attribute. ?>
>
	<form data-wp-bind--hidden="context.submitted" data-wp-on--submit="actions.submit">

		<fieldset class="pkit-preorder-form__products">
			<legend><?php esc_html_e( 'What would you like to reserve?', 'producerkit' ); ?></legend>

			<?php foreach ( $orderable as $product ) : ?>
				<div class="pkit-preorder-form__product">
					<label class="pkit-preorder-form__product-label" for="<?php echo esc_attr( $form_id . '-p' . $product['id'] ); ?>">
						<span class="pkit-preorder-form__product-title"><?php echo esc_html( $product['title'] ); ?></span>
						<?php if ( $product['price'] ) : ?>
							<span class="pkit-preorder-form__product-price">
								<?php echo esc_html( $product['price'] ); ?><?php echo $product['unit'] ? esc_html( ' / ' . $product['unit'] ) : ''; ?>
							</span>
						<?php endif; ?>
						<?php if ( $product['status'] === 'limited' ) : ?>
							<span class="pkit-preorder-form__product-status"><?php esc_html_e( 'Limited', 'producerkit' ); ?></span>
						<?php endif; ?>
						<?php if ( $product['terms'] ) : ?>
							<span class="pkit-preorder-form__product-terms"><?php echo esc_html( $product['terms'] ); ?></span>
						<?php endif; ?>
					</label>
					<input
						type="number"
						id="<?php echo esc_attr( $form_id . '-p' . $product['id'] ); ?>"
						class="pkit-preorder-form__qty"
						min="0"
						max="99"
						step="1"
						placeholder="0"
						data-product-id="<?php echo (int) $product['id']; ?>"
						data-wp-on--input="actions.updateQty"
					>
				</div>
			<?php endforeach; ?>
		</fieldset>

		<div class="pkit-preorder-form__fields">
			<p>
				<label for="<?php echo esc_attr( $form_id ); ?>-name"><?php esc_html_e( 'Name', 'producerkit' ); ?> <span aria-hidden="true">*</span></label>
				<input type="text" id="<?php echo esc_attr( $form_id ); ?>-name" required
						data-field="name" data-wp-on--input="actions.updateField">
			</p>
			<p>
				<label for="<?php echo esc_attr( $form_id ); ?>-email">
					<?php esc_html_e( 'Email (for confirmation)', 'producerkit' ); ?>
					<?php if ( $paid_up_front ) : ?>
						<span aria-hidden="true" data-wp-bind--hidden="!state.paysUpFront" hidden>*</span>
					<?php endif; ?>
				</label>
				<input type="email" id="<?php echo esc_attr( $form_id ); ?>-email" autocomplete="email"
						<?php echo $paid_up_front ? 'data-wp-bind--required="state.paysUpFront"' : ''; ?>
						data-field="email" data-wp-on--input="actions.updateField">
			</p>
			<p>
				<label for="<?php echo esc_attr( $form_id ); ?>-phone"><?php esc_html_e( 'Phone', 'producerkit' ); ?></label>
				<input type="tel" id="<?php echo esc_attr( $form_id ); ?>-phone"
						data-field="phone" data-wp-on--input="actions.updateField">
			</p>
			<p>
				<label for="<?php echo esc_attr( $form_id ); ?>-date"><?php esc_html_e( 'Pickup date', 'producerkit' ); ?> <span aria-hidden="true">*</span></label>
				<input type="date" id="<?php echo esc_attr( $form_id ); ?>-date" required
						min="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( $max_date ); ?>"
						data-field="pickupDate" data-wp-on--input="actions.updateField">
				<?php if ( $days_label ) : ?>
					<span class="pkit-preorder-form__date-hint">
						<?php
						printf(
							/* translators: %s: comma-separated list of weekday names. */
							esc_html__( 'Pickup days: %s.', 'producerkit' ),
							esc_html( $days_label ),
						);
						?>
					</span>
				<?php endif; ?>
			</p>
			<p>
				<label for="<?php echo esc_attr( $form_id ); ?>-note"><?php esc_html_e( 'Note (optional)', 'producerkit' ); ?></label>
				<textarea id="<?php echo esc_attr( $form_id ); ?>-note" rows="2" maxlength="500"
							data-field="note" data-wp-on--input="actions.updateField"></textarea>
			</p>
			<p class="pkit-preorder-form__hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $form_id ); ?>-website"><?php esc_html_e( 'Website', 'producerkit' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $form_id ); ?>-website" tabindex="-1" autocomplete="off"
						data-field="_hp" data-wp-on--input="actions.updateField">
			</p>
		</div>

		<p class="pkit-preorder-form__error" role="alert" data-wp-bind--hidden="!context.error" data-wp-text="context.error" hidden></p>

		<button type="submit" class="pkit-preorder-form__submit wp-element-button" data-wp-bind--disabled="context.submitting">
			<span data-wp-bind--hidden="state.hidesPlainSubmit"><?php esc_html_e( 'Place Pre-Order', 'producerkit' ); ?></span>
			<?php if ( $paid_up_front ) : ?>
				<span data-wp-bind--hidden="state.hidesPaySubmit" hidden><?php esc_html_e( 'Place Pre-Order and Pay', 'producerkit' ); ?></span>
			<?php endif; ?>
			<span data-wp-bind--hidden="!context.submitting" hidden><?php esc_html_e( 'Sending…', 'producerkit' ); ?></span>
		</button>

		<p class="pkit-preorder-form__disclaimer" data-wp-bind--hidden="state.paysUpFront">
			<?php esc_html_e( 'No payment now — pay when you pick up.', 'producerkit' ); ?>
		</p>
		<?php if ( $paid_up_front ) : ?>
			<p class="pkit-preorder-form__disclaimer" data-wp-bind--hidden="!state.paysUpFront" hidden>
				<?php esc_html_e( 'You will see the exact amount on the next page, before you pay. We hold your order once it is paid.', 'producerkit' ); ?>
			</p>
		<?php endif; ?>
	</form>

	<div class="pkit-preorder-form__success" role="status" data-wp-bind--hidden="!context.submitted" hidden>
		<h3><?php esc_html_e( 'Pre-order received!', 'producerkit' ); ?></h3>

		<?php // What this order in particular owes. Filled in when it comes back, and only for one paid online. ?>
		<div data-wp-bind--hidden="!context.payUrl" hidden>
			<p data-wp-text="context.payNote"></p>
			<p>
				<a class="wp-element-button" data-wp-bind--href="context.payUrl" href="#"><?php esc_html_e( 'Go to payment', 'producerkit' ); ?></a>
			</p>
		</div>

		<p>
			<?php esc_html_e( 'We\'ll have it ready on your pickup date. If your plans change, you can view or cancel it here:', 'producerkit' ); ?>
			<a data-wp-bind--href="state.orderUrl" data-wp-text="state.orderUrl" href="#"></a>
		</p>

		<?php if ( $payment_methods ) : ?>
			<p class="pkit-preorder-form__pay-note" data-wp-bind--hidden="context.payUrl">
				<span data-wp-text="context.payNote"><?php esc_html_e( 'Payment is at pickup.', 'producerkit' ); ?></span>
				<?php esc_html_e( 'At pickup we accept:', 'producerkit' ); ?>
				<?php foreach ( $payment_methods as $i => $method ) : ?>
					<?php
					if ( $i > 0 ) {
						echo ' · '; }
					?>
					<?php if ( $method['is_link'] ) : ?>
						<a href="<?php echo esc_url( $method['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $method['label'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $method['label'] ); ?>
					<?php endif; ?>
				<?php endforeach; ?>
			</p>
		<?php else : ?>
			<p class="pkit-preorder-form__pay-note" data-wp-bind--hidden="context.payUrl" data-wp-text="context.payNote"><?php esc_html_e( 'Payment is at pickup.', 'producerkit' ); ?></p>
		<?php endif; ?>
	</div>
</section>
