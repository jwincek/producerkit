<?php
/**
 * Shared event card rendering helper.
 *
 * Accessibility improvements:
 *   - <article> with aria-label summarizing the event
 *   - Screen-reader labels on emoji-prefixed content
 *   - Donation link has "(opens in a new tab)" SR text
 *   - RSVP form inputs have proper <label> elements
 *   - RSVP section is aria-live for headcount announcements
 *   - Cancelled badge uses role="status" for prominence
 *   - Honeypot field for spam prevention
 *   - Image alt="" when decorative (name is in heading)
 */

declare(strict_types=1);

namespace ProducerKit\EventManager\Render;

use ProducerKit\EventManager\RSVP;

defined( 'ABSPATH' ) || exit;

function render_event_card( array $event, bool $show_image, bool $show_rsvp, bool $show_location ): string {
	$id        = (int) $event['id'];
	$cancelled = (bool) $event['cancelled'];
	$type_slug = $event['event_slugs'][0] ?? '';
	$rsvp      = $event['rsvp'];

	$date_str = $event['when']['date'];
	$time_str = $event['when']['time'];

	// Build rich aria-label for the article.
	$aria_parts = [ $event['title'] ];
	if ( $cancelled ) {
		$aria_parts[] = __( 'Cancelled', 'producerkit' );
	}
	if ( $date_str ) {
		$aria_parts[] = $date_str;
	}
	if ( $time_str ) {
		$aria_parts[] = $time_str;
	}
	if ( $event['event_types'] ) {
		$aria_parts[] = $event['event_types'][0];
	}
	$article_aria_label = implode( ' — ', $aria_parts );

	$context = wp_json_encode( [ 'eventTypes' => $event['event_slugs'] ] + rsvp_context( $event ) );

	ob_start();
	?>
	<article
		class="pkit-event-card<?php echo $cancelled ? ' pkit-event-card--cancelled' : ''; ?>"
		data-type-slug="<?php echo esc_attr( $type_slug ); ?>"
		data-wp-bind--hidden="state.isEventHidden"
		data-wp-context='<?php echo esc_attr( $context ); ?>'
		aria-label="<?php echo esc_attr( $article_aria_label ); ?>"
	>
		<?php if ( $show_image && $event['thumbnail_url'] ) : ?>
			<div class="pkit-event-card__image">
				<img src="<?php echo esc_url( $event['thumbnail_url'] ); ?>"
					alt=""
					loading="lazy">
			</div>
		<?php endif; ?>

		<div class="pkit-event-card__body">
			<div class="pkit-event-card__header">
				<?php if ( $event['event_types'] ) : ?>
					<span class="pkit-event-card__type-badge">
						<?php echo esc_html( $event['event_types'][0] ); ?>
					</span>
				<?php endif; ?>

				<?php if ( $cancelled ) : ?>
					<span class="pkit-event-card__cancelled-badge" role="status">
						<?php esc_html_e( 'Cancelled', 'producerkit' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<h3 class="pkit-event-card__title">
				<a href="<?php echo esc_url( $event['permalink'] ); ?>">
					<?php echo esc_html( $event['title'] ); ?>
				</a>
			</h3>

			<?php if ( $date_str ) : ?>
				<p class="pkit-event-card__datetime">
					<span class="screen-reader-text"><?php esc_html_e( 'Date:', 'producerkit' ); ?> </span>
					<span class="pkit-event-card__date"><?php echo esc_html( $date_str ); ?></span>
					<?php if ( $time_str ) : ?>
						<span class="pkit-event-card__time">
							<span class="screen-reader-text"><?php esc_html_e( 'Time:', 'producerkit' ); ?> </span>
							<?php echo esc_html( $time_str ); ?>
						</span>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php if ( $show_location && $event['location'] ) : ?>
				<p class="pkit-event-card__location">
					<span class="pkit-event-card__icon pkit-icon" aria-hidden="true">📍</span>
					<span class="screen-reader-text"><?php esc_html_e( 'Location:', 'producerkit' ); ?> </span>
					<?php echo esc_html( $event['location']['title'] ); ?>
					<?php if ( $event['location']['address'] ) : ?>
						<span class="pkit-event-card__address">— <?php echo esc_html( $event['location']['address'] ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php if ( $event['excerpt'] ) : ?>
				<p class="pkit-event-card__excerpt"><?php echo esc_html( $event['excerpt'] ); ?></p>
			<?php endif; ?>

			<?php if ( $event['cost_note'] || $event['what_to_bring'] ) : ?>
				<div class="pkit-event-card__details">
					<?php if ( $event['cost_note'] ) : ?>
						<span class="pkit-event-card__cost">
							<span class="pkit-icon" aria-hidden="true">💸</span>
							<span class="screen-reader-text"><?php esc_html_e( 'Cost:', 'producerkit' ); ?> </span>
							<?php echo esc_html( $event['cost_note'] ); ?>
						</span>
					<?php endif; ?>
					<?php if ( $event['what_to_bring'] ) : ?>
						<span class="pkit-event-card__bring">
							<span class="pkit-icon" aria-hidden="true">🧺</span>
							<span class="screen-reader-text"><?php esc_html_e( 'What to bring:', 'producerkit' ); ?> </span>
							<?php echo esc_html( $event['what_to_bring'] ); ?>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $event['donation_link'] && ! $cancelled ) : ?>
				<a class="pkit-event-card__donate-link"
					href="<?php echo esc_url( $event['donation_link'] ); ?>"
					target="_blank"
					rel="noopener noreferrer">
					<?php esc_html_e( 'Donate / Pay', 'producerkit' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'producerkit' ); ?></span>
				</a>
			<?php endif; ?>

			<?php if ( $show_rsvp && $rsvp && $rsvp['enabled'] && ! $cancelled ) : ?>
				<?php echo render_rsvp( $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_rsvp() escapes all output internally. ?>
			<?php endif; ?>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * What the form's script keeps track of, for the element around the form.
 *
 * @param array $event From REST\build_event_data().
 */
function rsvp_context( array $event ): array {
	return [
		'eventId'       => (int) $event['id'],
		'rsvpName'      => '',
		'rsvpEmail'     => '',
		'rsvpSize'      => 1,
		'rsvpSubmitted' => false,
		'rsvpMessage'   => '',
		'rsvpToken'     => '',
		'rsvpError'     => '',
		'submitting'    => false,
		'rsvpSummary'   => $event['rsvp']['text'] ?? '',
	];
}

/**
 * How many are coming, and the form, or why there isn't one.
 *
 * Goes inside an element that has the store's name and rsvp_context().
 *
 * @param array $event From REST\build_event_data(), with RSVPs switched on.
 */
function render_rsvp( array $event ): string {
	$rsvp = $event['rsvp'];

	// Unique ID prefix for form label associations. The same event can be on a
	// page twice, in a list and in a card of its own.
	$uid = wp_unique_id( rsvp_id_prefix( (int) $event['id'] ) );

	ob_start();
	?>
	<div class="pkit-event-card__rsvp" id="<?php echo esc_attr( $uid ); ?>" aria-live="polite">
		<div class="pkit-event-card__rsvp-summary">
			<span data-wp-text="context.rsvpSummary"><?php echo esc_html( $rsvp['text'] ); ?></span>
		</div>

		<div data-wp-bind--hidden="context.rsvpSubmitted">
			<?php if ( ! $rsvp['closed'] && ! $rsvp['is_full'] ) : ?>
				<?php /* translators: %s: event title. */ ?>
				<form class="pkit-event-card__rsvp-form" data-wp-on--submit="actions.submitRsvp" aria-label="<?php echo esc_attr( sprintf( __( 'RSVP for %s', 'producerkit' ), $event['title'] ) ); ?>">
					<div class="pkit-event-card__rsvp-field">
						<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Your name', 'producerkit' ); ?></label>
						<input
							type="text"
							id="<?php echo esc_attr( $uid ); ?>-name"
							class="pkit-event-card__rsvp-input"
							autocomplete="name"
							data-wp-on--input="actions.updateRsvpName"
							data-wp-bind--value="context.rsvpName"
							required
						>
					</div>
					<div class="pkit-event-card__rsvp-field">
						<label for="<?php echo esc_attr( $uid ); ?>-email"><?php echo esc_html( $rsvp['needs_email'] ? __( 'Email', 'producerkit' ) : __( 'Email (optional)', 'producerkit' ) ); ?></label>
						<input
							type="email"
							id="<?php echo esc_attr( $uid ); ?>-email"
							class="pkit-event-card__rsvp-input"
							autocomplete="email"
							<?php if ( $rsvp['confirms'] ) : ?>
								aria-describedby="<?php echo esc_attr( $uid ); ?>-why"
							<?php endif; ?>
							data-wp-on--input="actions.updateRsvpEmail"
							data-wp-bind--value="context.rsvpEmail"
							<?php echo $rsvp['needs_email'] ? 'required' : ''; ?>
						>
					</div>
					<div class="pkit-event-card__rsvp-field pkit-event-card__rsvp-field--size">
						<label for="<?php echo esc_attr( $uid ); ?>-size"><?php esc_html_e( 'How many', 'producerkit' ); ?></label>
						<input
							type="number"
							id="<?php echo esc_attr( $uid ); ?>-size"
							class="pkit-event-card__rsvp-size"
							min="1"
							max="<?php echo (int) RSVP\MAX_PARTY_SIZE; ?>"
							autocomplete="off"
							data-wp-on--input="actions.updateRsvpSize"
							data-wp-bind--value="context.rsvpSize"
						>
					</div>

					<!-- Honeypot: hidden from humans, bots fill it -->
					<div class="pkit-event-card__rsvp-hp" aria-hidden="true" tabindex="-1">
						<label for="<?php echo esc_attr( $uid ); ?>-website">Website</label>
						<input
							type="text"
							id="<?php echo esc_attr( $uid ); ?>-website"
							name="website"
							autocomplete="off"
							tabindex="-1"
						>
					</div>
					<?php \ProducerKit\Core\Requests\print_spam_guard_fields(); ?>

					<button
						type="submit"
						class="pkit-event-card__rsvp-btn wp-element-button"
						data-wp-bind--disabled="context.submitting"
					>
						<span data-wp-bind--hidden="context.submitting"><?php echo esc_html( $rsvp['button'] ); ?></span>
						<span data-wp-bind--hidden="!context.submitting" hidden><?php esc_html_e( 'Sending…', 'producerkit' ); ?></span>
					</button>
					<?php if ( $rsvp['confirms'] ) : ?>
						<p class="pkit-event-card__rsvp-why" id="<?php echo esc_attr( $uid ); ?>-why">
							<?php
							echo esc_html(
								$rsvp['needs_email']
									? __( 'We’ll send a confirmation and a link to cancel.', 'producerkit' )
									: __( 'Leave your email for a confirmation and a link to cancel.', 'producerkit' )
							);
							?>
						</p>
					<?php endif; ?>
				</form>
				<p class="pkit-event-card__rsvp-error"
					role="alert"
					data-wp-text="context.rsvpError"
					data-wp-bind--hidden="!context.rsvpError"></p>
			<?php elseif ( $rsvp['is_full'] ) : ?>
				<p class="pkit-event-card__rsvp-full">
					<?php esc_html_e( 'This event is full!', 'producerkit' ); ?>
				</p>
			<?php else : ?>
				<p class="pkit-event-card__rsvp-closed">
					<?php esc_html_e( 'RSVPs are closed.', 'producerkit' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<div data-wp-bind--hidden="!context.rsvpSubmitted">
			<p class="pkit-event-card__rsvp-success" role="status" data-wp-text="context.rsvpMessage"></p>
			<button
				type="button"
				class="pkit-event-card__rsvp-cancel-btn"
				data-wp-on--click="actions.cancelRsvp"
			><?php esc_html_e( 'Cancel my RSVP', 'producerkit' ); ?></button>
		</div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/** How the ID of every form for one event begins, on any page. */
function rsvp_id_prefix( int $event_id ): string {
	return "pkit-rsvp-{$event_id}-";
}
