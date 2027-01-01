<?php
/**
 * Server-side render for producerkit-banner.
 *
 * Accessibility improvements:
 *   - <section> landmark with aria-label for navigation
 *   - aria-live="polite" on status region for polling announcements
 *   - Visually-hidden labels for icon-prefixed details
 *   - Screen-reader-only text for the new-tab payment link
 *   - prefers-reduced-motion handled in CSS
 *   - Status communicated via text, not color alone
 *   - Configurable heading level (defaults to h2)
 *
 * @var array    $attributes
 * @var string   $content
 * @var WP_Block $block
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$show_address    = (bool) ( $attributes['showAddress'] ?? true );
$show_hours      = (bool) ( $attributes['showHours'] ?? true );
$show_payments   = (bool) ( $attributes['showPayments'] ?? true );
$show_season     = (bool) ( $attributes['showSeasonDates'] ?? true );
$layout          = $attributes['layout'] ?? 'banner';
$polling_enabled = (bool) ( $attributes['pollingEnabled'] ?? false );

$location = \ProducerKit\Core\BlockSubject\find( 'pkit_location', $attributes['locationId'] ?? 0, $block );
if ( ! $location ) {
	return;
}

$location_id = $location->ID;

// Gather all meta.
$is_open        = \ProducerKit\Core\Locations\is_open( $location_id );
$address        = get_post_meta( $location_id, '_pkit_address', true );
$hours          = get_post_meta( $location_id, '_pkit_hours', true );
$pay_methods    = \ProducerKit\Core\Payments\get_payment_methods( $location_id );
$status_message = get_post_meta( $location_id, '_pkit_status_message', true );
$season_start   = get_post_meta( $location_id, '_pkit_season_start', true );
$season_end     = get_post_meta( $location_id, '_pkit_season_end', true );

$in_season = \ProducerKit\LocationStatus\REST\is_in_season( (string) $season_start, (string) $season_end );

$status_slug = $is_open ? 'open' : 'closed';
$words       = \ProducerKit\LocationStatus\REST\banner_text( $location_id );

// Primary payment link: the first link-kind method (legacy Venmo merges in first).
$pay_link = null;
foreach ( $pay_methods as $m ) {
	if ( $m['is_link'] ) {
		$pay_link = $m;
		break;
	}
}

// Season display strings.
$season_range_full = ( $season_start && $season_end )
	? sprintf(
		/* translators: %1$s: season start date, %2$s: season end date. */
		__( 'Our season runs %1$s – %2$s. See you then!', 'producerkit' ),
		date_i18n( 'F j', strtotime( $season_start ) ),
		date_i18n( 'F j', strtotime( $season_end ) ),
	)
	: '';

$season_range_short = ( $season_start && $season_end )
	? sprintf(
		/* translators: %1$s: season start date, %2$s: season end date. */
		__( 'Season: %1$s – %2$s', 'producerkit' ),
		date_i18n( 'M j', strtotime( $season_start ) ),
		date_i18n( 'M j', strtotime( $season_end ) ),
	)
	: '';

// Interactivity API context.
$context = [
	'locationId'     => $location_id,
	'isOpen'         => $is_open,
	'inSeason'       => $in_season,
	'statusLabel'    => $words['status'],
	'statusMessage'  => $status_message ?: '',
	'nextOpen'       => $words['next_open'],
	'updated'        => $words['updated'],
	'restBase'       => esc_url_raw( rest_url( 'producerkit/v1' ) ),
];

$wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pkit-open-closed-banner pkit-open-closed-banner--' . esc_attr( $layout ) . ' pkit-open-closed-banner--' . $status_slug,
	]
);

// Aria label for the section landmark.
$section_label = sprintf(
	/* translators: %s: name of a location. */
	__( '%s — Open or Closed', 'producerkit' ),
	$location->post_title,
);
?>

<section
	<?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?>
	aria-label="<?php echo esc_attr( $section_label ); ?>"
	data-wp-interactive="producerkit"
	<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns a pre-escaped data-wp-context attribute. ?>
	<?php echo $polling_enabled ? 'data-wp-on-window--pkit-location-refresh="actions.refreshStatus"' : ''; ?>

	data-wp-class--pkit-open-closed-banner--open="context.isOpen"
	data-wp-class--pkit-open-closed-banner--closed="!context.isOpen"
>
	<!--
		The status region uses aria-live="polite" so screen readers
		announce changes when polling updates the open/closed state.
		"polite" waits for the user's current reading to finish.
		Not how long ago it changed, which is different every minute.
	-->
	<div class="pkit-open-closed-banner__main" aria-live="polite" aria-atomic="true">
		<div class="pkit-open-closed-banner__status-row">
			<span
				class="pkit-open-closed-banner__indicator"
				aria-hidden="true"
				data-wp-class--pkit-open-closed-banner__indicator--open="context.isOpen"
				data-wp-class--pkit-open-closed-banner__indicator--closed="!context.isOpen"
			></span>
			<span
				class="pkit-open-closed-banner__status-label"
				role="status"
				data-wp-text="context.statusLabel"
			><?php echo esc_html( $words['status'] ); ?></span>
		</div>

		<h2 class="pkit-open-closed-banner__name"><?php echo esc_html( $location->post_title ); ?></h2>

		<p
			class="pkit-open-closed-banner__message"
			data-wp-text="context.statusMessage"
			data-wp-bind--hidden="!context.statusMessage"
			<?php echo $status_message ? '' : 'hidden'; ?>
		><?php echo esc_html( $status_message ); ?></p>

		<p
			class="pkit-open-closed-banner__next-open"
			data-wp-text="context.nextOpen"
			data-wp-bind--hidden="!context.nextOpen"
			<?php echo $words['next_open'] ? '' : 'hidden'; ?>
		><?php echo esc_html( $words['next_open'] ); ?></p>

		<span
			class="pkit-open-closed-banner__updated"
			aria-live="off"
			data-wp-text="context.updated"
			data-wp-bind--hidden="!context.updated"
			<?php echo $words['updated'] ? '' : 'hidden'; ?>
		><?php echo esc_html( $words['updated'] ); ?></span>
	</div>

	<div class="pkit-open-closed-banner__details">
		<?php if ( ! $in_season && $show_season && $season_range_full ) : ?>
			<p class="pkit-open-closed-banner__off-season">
				<?php echo esc_html( $season_range_full ); ?>
			</p>
		<?php endif; ?>

		<?php if ( $in_season && $show_season && $season_range_short ) : ?>
			<p class="pkit-open-closed-banner__season-note">
				<?php echo esc_html( $season_range_short ); ?>
			</p>
		<?php endif; ?>

		<?php if ( $show_address && $address ) : ?>
			<p class="pkit-open-closed-banner__address">
				<span class="pkit-open-closed-banner__icon pkit-icon" aria-hidden="true">📍</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Address:', 'producerkit' ); ?> </span>
				<?php echo esc_html( $address ); ?>
			</p>
		<?php endif; ?>

		<?php if ( $show_hours && $hours ) : ?>
			<p class="pkit-open-closed-banner__hours">
				<span class="pkit-open-closed-banner__icon pkit-icon" aria-hidden="true">🕐</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Hours:', 'producerkit' ); ?> </span>
				<?php echo esc_html( $hours ); ?>
			</p>
		<?php endif; ?>

		<?php if ( $show_payments && $pay_link ) : ?>
			<a class="pkit-open-closed-banner__payment-link"
				href="<?php echo esc_url( $pay_link['url'] ); ?>"
				target="_blank"
				rel="noopener noreferrer">
				<span class="pkit-open-closed-banner__icon pkit-icon" aria-hidden="true">💸</span>
				<?php
				if ( in_array( $pay_link['type'], [ 'venmo', 'cashapp', 'paypal' ], true ) ) {
					printf(
						/* translators: 1: payment service name, 2: account handle. */
						esc_html__( 'Pay with %1$s (@%2$s)', 'producerkit' ),
						esc_html( $pay_link['label'] ),
						esc_html( $pay_link['value'] ),
					);
				} else {
					printf(
						/* translators: %s: payment method label. */
						esc_html__( 'Pay online: %s', 'producerkit' ),
						esc_html( $pay_link['label'] ),
					);
				}
				?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'producerkit' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
</section>