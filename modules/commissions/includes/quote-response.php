<?php
/**
 * The page a customer's links open: first to answer a quote, then to see
 * where their commission stands and to pay for it.
 *
 * The REST route that records the decision is POST-only, and correctly so: a
 * mail client prefetching a link, a scanner following it, or a browser
 * pre-rendering it must not be able to accept a quote on someone's behalf.
 * GET is for reading.
 *
 * But the quote email can only send a clickable link, and a click is a GET —
 * so with nothing in between, every customer who clicked Accept got a 404 and
 * no quote could ever be accepted. This is the missing half: a GET lands here
 * and shows what is being agreed to, and a button POSTs the decision back with
 * a nonce.
 *
 * Deliberately a query var on the home URL rather than a block the site owner
 * has to place somewhere. The email has to know the address before the site
 * owner has built any page, and a quote link that depends on a page still
 * existing is a quote link that breaks.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\QuoteResponse;

use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Questions;
use ProducerKit\Commissions\Store;
use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\LocalTime;
use ProducerKit\Core\PaymentParts;
use ProducerKit\Core\TokenPage;

defined( 'ABSPATH' ) || exit;

/** Query var carrying either of a commission's tokens. */
const QUERY_VAR = 'pkit_quote';

add_filter( 'query_vars', __NAMESPACE__ . '\\register_query_var' );
add_action( 'template_redirect', __NAMESPACE__ . '\\maybe_render' );

/**
 * @param string[] $vars
 * @return string[]
 */
function register_query_var( array $vars ): array {
	$vars[] = QUERY_VAR;
	return $vars;
}

/**
 * The address to put in an email.
 *
 * With the quote token it asks for an answer, until it has one. With the
 * commission's own token it shows where things stand, for good.
 */
function url_for( string $token ): string {
	return TokenPage\url_for( QUERY_VAR, $token );
}

/**
 * Intercept the request when a token is present.
 */
function maybe_render(): void {
	$token = get_query_var( QUERY_VAR );

	if ( ! is_string( $token ) || '' === $token ) {
		return;
	}

	$quoted = Store\find_by_quote_token( $token );

	if ( null === $quoted ) {
		TokenPage\render( ...standing_page( Store\find_for_customer( $token ) ) );
	}

	$commission = Store\to_public( (array) $quoted );

	if ( ! TokenPage\is_submission( 'pkit_decision' ) ) {
		TokenPage\render( __( 'Your quote', 'producerkit' ), confirmation_html( $token, $commission ) );
	}

	if ( ! TokenPage\verify( 'pkit_quote_' . $token ) ) {
		TokenPage\render_unknown(
			__( 'That form had expired', 'producerkit' ),
			__( 'Please open the link from your email again.', 'producerkit' )
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified just above, by TokenPage\verify().
	$accepts = isset( $_POST['pkit_decision'] ) && 'accept' === sanitize_key( wp_unslash( $_POST['pkit_decision'] ) );
	$result  = Store\set_status( $commission['id'], $accepts ? 'accepted' : 'declined', true );

	if ( is_wp_error( $result ) ) {
		TokenPage\render_unknown( __( 'We could not record that', 'producerkit' ), $result->get_error_message() );
	}

	// Always on to somewhere else, so that refreshing the page they end up on
	// does not send their answer again.
	wp_safe_redirect( after_answering( (array) $result ), 303 );
	exit;
}

/**
 * Where to send somebody who has just answered: to pay, if there is anything
 * to pay, or to the page that says where things stand.
 *
 * A payment page on another site is not gone to directly, because WordPress
 * only redirects within its own. The other page has a button for it.
 */
function after_answering( array $commission ): string {
	return wp_validate_redirect(
		Payments\for_customer( $commission )['pay_url'],
		''
	) ?: url_for( (string) $commission['token'] );
}

/**
 * What to show for a link whose quote is not there to be answered.
 *
 * @param array|null $row The commission, or null when the link matches none.
 * @return array{0: string, 1: string} Title, and markup already escaped.
 */
function standing_page( ?array $row ): array {
	if ( null === $row ) {
		return [
			__( 'This link is not valid', 'producerkit' ),
			'<p>' . esc_html__( 'It may be incomplete, or there may be a newer one in a later email. Please get in touch if you cannot find it.', 'producerkit' ) . '</p>',
		];
	}

	$commission = Store\to_public( $row );

	if ( 'quoted' === $commission['status'] ) {
		return [
			__( 'This quote is not open here', 'producerkit' ),
			'<p>' . esc_html__( 'If this link came with your quote, the quote has expired. Please get in touch and we will send you a new one.', 'producerkit' ) . '</p>',
		];
	}

	return [
		sprintf(
			/* translators: %s: this trade's word for a commission, lowercase singular. */
			__( 'Your %s', 'producerkit' ),
			Vocabulary\singular_lower()
		),
		standing_html( $commission ),
	];
}

/**
 * The quote, and the two buttons that answer it.
 */
function confirmation_html( string $token, array $commission ): string {
	ob_start();
	?>
	<p><?php echo esc_html( greeting( $commission ) ); ?></p>
	<p><?php esc_html_e( 'Here is the quote for the piece you asked about. Nothing is agreed until you choose below.', 'producerkit' ); ?></p>

	<?php render_details( $commission ); ?>

	<?php if ( ! empty( $commission['maker_note'] ) ) : ?>
		<p><?php echo nl2br( esc_html( (string) $commission['maker_note'] ) ); ?></p>
	<?php endif; ?>

	<form method="post" class="pkit-quote__actions">
		<?php wp_nonce_field( 'pkit_quote_' . $token, 'pkit_token_nonce' ); ?>
		<button type="submit" name="pkit_decision" value="accept" class="wp-element-button">
			<?php esc_html_e( 'Accept this quote', 'producerkit' ); ?>
		</button>
		<button type="submit" name="pkit_decision" value="decline" class="wp-element-button is-style-outline" style="background:none;color:inherit;border:1px solid currentColor;">
			<?php esc_html_e( 'No thank you', 'producerkit' ); ?>
		</button>
	</form>
	<?php
	return (string) ob_get_clean();
}

/**
 * Where a commission stands, and the way to pay for it.
 */
function standing_html( array $commission ): string {
	ob_start();
	?>
	<p><?php echo esc_html( greeting( $commission ) ); ?></p>
	<p><?php echo esc_html( status_sentence( (string) $commission['status'] ) ); ?></p>

	<?php
	render_details( $commission );
	PaymentParts\render_pay_button( Payments\state( $commission ) );

	return (string) ob_get_clean();
}

function greeting( array $commission ): string {
	/* translators: %s: customer name. */
	return sprintf( __( 'Hello %s,', 'producerkit' ), (string) $commission['name'] );
}

/**
 * What was agreed, or is about to be.
 */
function render_details( array $commission ): void {
	$details = [
		__( 'Price', 'producerkit' )              => Payments\price( $commission ),
		__( 'Payment', 'producerkit' )            => Payments\sentence( $commission ),
		__( 'Estimated ready', 'producerkit' )    => estimated_date( $commission ),
		...terms( $commission ),
		__( 'What you asked for', 'producerkit' ) => (string) $commission['description'],
		...Questions\rows( $commission ),
		__( 'Links you sent', 'producerkit' )     => implode( "\n", (array) ( $commission['links'] ?? [] ) ),
		__( 'Files you sent', 'producerkit' )     => file_names( $commission ),
	];
	?>
	<dl class="pkit-quote__terms">
		<?php foreach ( array_filter( $details ) as $label => $value ) : ?>
			<dt><?php echo esc_html( $label ); ?></dt>
			<dd><?php echo nl2br( esc_html( $value ) ); ?></dd>
		<?php endforeach; ?>
	</dl>
	<?php
}

/**
 * What the price covers, as label => words, without anything that was not said.
 *
 * @return array<string, string>
 */
function terms( array $commission ): array {
	$rounds = $commission['revisions'] ?? null;

	if ( null === $rounds ) {
		$changes = '';
	} elseif ( 0 === (int) $rounds ) {
		$changes = __( 'None', 'producerkit' );
	} else {
		/* translators: %d: how many times the customer can ask for changes. */
		$changes = sprintf( _n( '%d round', '%d rounds', (int) $rounds, 'producerkit' ), (int) $rounds );
	}

	return array_filter(
		[
			__( 'What is included', 'producerkit' )   => (string) ( $commission['scope'] ?? '' ),
			__( 'Changes included', 'producerkit' )   => $changes,
			__( 'How it can be used', 'producerkit' ) => (string) ( $commission['usage_rights'] ?? '' ),
		]
	);
}

/**
 * What the files that came with it are called, one to a line, or ''.
 */
function file_names( array $commission ): string {
	return implode( "\n", array_column( (array) ( $commission['files'] ?? [] ), 'name' ) );
}

/**
 * When it should be ready, as the site writes dates, or ''.
 */
function estimated_date( array $commission ): string {
	$date = (string) ( $commission['estimated_date'] ?? '' );

	return '' === $date ? '' : LocalTime\format( $date, (string) get_option( 'date_format' ) );
}

/**
 * Customer-facing wording for a status.
 */
function status_sentence( string $status ): string {
	$word = Vocabulary\singular_lower();

	return match ( $status ) {
		'new'         => __( 'We have your request, and will send you a quote.', 'producerkit' ),
		/* translators: %s: this trade's word for a commission, lowercase singular. */
		'accepted'    => sprintf( __( 'Thank you — your %s is confirmed.', 'producerkit' ), $word ),
		/* translators: %s: this trade's word for a commission, lowercase singular. */
		'in_progress' => sprintf( __( 'Your %s is in progress.', 'producerkit' ), $word ),
		/* translators: %s: this trade's word for a commission, lowercase singular. */
		'complete'    => sprintf( __( 'Your %s is finished.', 'producerkit' ), $word ),
		'declined'    => __( 'Thank you for letting us know that you would rather not go ahead. Nothing further will happen.', 'producerkit' ),
		/* translators: %s: this trade's word for a commission, lowercase singular. */
		'cancelled'   => sprintf( __( 'Your %s has been cancelled.', 'producerkit' ), $word ),
		default       => $status,
	};
}
