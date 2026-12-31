<?php
/**
 * What somebody owes or has paid, told the same way everywhere.
 *
 * Pre-orders and commissions can each be paid for through a shop, and neither
 * knows how. They ask, and are answered with up to two of these: `now`, which
 * is asked for up front, and `later`, which is the rest. What is here is what
 * both then say and do about it: the wording for a customer, the wording for
 * staff, and the two buttons.
 */

declare(strict_types=1);

namespace ProducerKit\Core\PaymentParts;

defined( 'ABSPATH' ) || exit;

/** Nothing has been paid. */
const DUE = 'due';

/** On its way, such as a check or a bank transfer. */
const WAITING = 'waiting';

const PAID = 'paid';

/** Paid once, then refunded or cancelled in the shop. */
const REVERSED = 'reversed';

/**
 * What a payment says, and what it means when nobody does.
 *
 * `amount` is text, ready to show. `pay_url` is only set while paying is
 * possible, and `shop_url` is where staff see the payment itself.
 */
const PART = [
	'status'    => DUE,
	'amount'    => '',
	'pay_url'   => '',
	'in_person' => false,
	'shop_url'  => '',
];

/**
 * @return array{status: string, amount: string, pay_url: string, in_person: bool, shop_url: string}|null
 */
function part( mixed $part ): ?array {
	return is_array( $part ) ? array_merge( PART, array_intersect_key( $part, PART ) ) : null;
}

function is_owed( ?array $part ): bool {
	return in_array( $part['status'] ?? '', [ DUE, WAITING ], true );
}

/**
 * Which part has to be paid next: 'now', 'later' or '' when nothing is owed.
 *
 * @param array|null $state Anything with a `now` and a `later`.
 */
function outstanding( ?array $state ): string {
	foreach ( [ 'now', 'later' ] as $which ) {
		if ( is_owed( $state[ $which ] ?? null ) ) {
			return $which;
		}
	}

	return '';
}

/**
 * Where the customer can pay what is owed next, or ''.
 */
function pay_url( ?array $state ): string {
	$which = outstanding( $state );

	return '' === $which ? '' : (string) $state[ $which ]['pay_url'];
}

/**
 * Whether the customer has handed over anything that they still have not had back.
 */
function has_paid( ?array $state ): bool {
	return PAID === ( $state['now']['status'] ?? '' ) || PAID === ( $state['later']['status'] ?? '' );
}

/**
 * The button that goes to the payment page, when there is one to go to.
 */
function render_pay_button( ?array $state ): void {
	$url = pay_url( $state );

	if ( '' === $url ) {
		return;
	}
	?>
	<p style="margin:1.5em 0;">
		<a class="wp-element-button" href="<?php echo esc_url( $url ); ?>">
			<?php
			printf(
				/* translators: %s: amount of money. */
				esc_html__( 'Pay %s', 'producerkit' ),
				esc_html( $state[ outstanding( $state ) ]['amount'] )
			);
			?>
		</a>
	</p>
	<?php
}

/**
 * What to tell the customer once a payment has got somewhere.
 *
 * '' while it is still due. What to ask for then, and why, depends on what it
 * is for.
 *
 * @param bool $is_balance Whether another part was asked for before this one.
 */
function sentence( ?array $part, bool $is_balance = false ): string {
	return match ( $part['status'] ?? '' ) {
		/* translators: %s: amount of money. */
		WAITING  => sprintf( __( 'We are waiting for your payment of %s to arrive.', 'producerkit' ), $part['amount'] ),
		PAID     => $is_balance
			/* translators: %s: amount of money. */
			? sprintf( __( 'You have paid the balance of %s.', 'producerkit' ), $part['amount'] )
			/* translators: %s: amount of money. */
			: sprintf( __( 'You have paid %s.', 'producerkit' ), $part['amount'] ),
		/* translators: %s: amount of money. */
		REVERSED => sprintf( __( 'Your payment of %s was cancelled or refunded.', 'producerkit' ), $part['amount'] ),
		default  => '',
	};
}

/**
 * How a payment stands, in the words staff read.
 */
function staff_label( array $part ): string {
	return match ( $part['status'] ) {
		PAID     => $part['in_person'] ? __( 'paid in person', 'producerkit' ) : __( 'paid online', 'producerkit' ),
		WAITING  => __( 'waiting for it to arrive', 'producerkit' ),
		REVERSED => __( 'cancelled or refunded in WooCommerce', 'producerkit' ),
		default  => __( 'not paid', 'producerkit' ),
	};
}

/**
 * One of two parts, as staff read it: "$50.00 up front: paid online".
 *
 * @param string $stands How it stands, when staff_label() is not the word for it.
 */
function staff_line( string $which, array $part, string $stands = '' ): string {
	$label = 'now' === $which
		/* translators: %s: amount of money. */
		? sprintf( __( '%s up front:', 'producerkit' ), $part['amount'] )
		/* translators: %s: amount of money. */
		: sprintf( __( '%s balance:', 'producerkit' ), $part['amount'] );

	return $label . ' ' . ( $stands ?: staff_label( $part ) );
}

/**
 * A link for staff to the payment itself, where there is one.
 */
function render_shop_link( array $part ): void {
	if ( '' !== $part['shop_url'] ) {
		printf( ' <a href="%s">%s</a>', esc_url( $part['shop_url'] ), esc_html__( 'View', 'producerkit' ) );
	}
}

/**
 * The two things staff can do about a payment that is owed.
 *
 * @param array  $part  The payment, from part().
 * @param string $route What to post to, under producerkit/v1, such as "preorders/12/payment".
 * @param string $email Where the link would be sent, or ''.
 * @param array  $args  Anything else the route needs to be told.
 */
function render_actions( array $part, string $route, string $email, array $args = [] ): void {
	if ( ! is_owed( $part ) ) {
		return;
	}

	/* translators: %s: amount of money. */
	$confirm = sprintf( __( 'Record that %s was paid in person? Any payment link you have sent will stop working.', 'producerkit' ), $part['amount'] );
	?>
	<span class="pkit-payment-actions" data-route="<?php echo esc_attr( $route ); ?>" data-args="<?php echo esc_attr( (string) wp_json_encode( (object) $args ) ); ?>"
		style="display:inline-flex;flex-wrap:wrap;gap:4px;margin-top:4px;">
		<?php if ( DUE === $part['status'] ) : ?>
			<button type="button" class="button button-small pkit-payment-action" data-action="send_link">
				<?php echo '' !== $email ? esc_html__( 'Email payment link', 'producerkit' ) : esc_html__( 'Get payment link', 'producerkit' ); ?>
			</button>
		<?php endif; ?>
		<button type="button" class="button button-small pkit-payment-action" data-action="in_person" data-confirm="<?php echo esc_attr( $confirm ); ?>">
			<?php esc_html_e( 'Paid in person', 'producerkit' ); ?>
		</button>
	</span>
	<p class="pkit-payment-message" role="status" style="margin:4px 0 0;overflow-wrap:anywhere;"></p>
	<?php
}

/**
 * What makes the buttons work. Once per screen that has any.
 */
function print_script(): void {
	$config = [
		'root'   => esc_url_raw( rest_url( 'producerkit/v1/' ) ),
		'nonce'  => wp_create_nonce( 'wp_rest' ),
		'failed' => __( 'That did not work. Please reload the page and try again.', 'producerkit' ),
	];
	?>
	<script>
	( function () {
		var cfg = <?php echo wp_json_encode( $config ); ?>;

		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.pkit-payment-action' );
			if ( ! button || ( button.dataset.confirm && ! window.confirm( button.dataset.confirm ) ) ) return;

			var actions = button.closest( '.pkit-payment-actions' );
			var message = button.closest( 'td' ).querySelector( '.pkit-payment-message' );
			button.disabled = true;
			message.textContent = '';

			fetch( cfg.root + actions.dataset.route, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify( Object.assign( { action: button.dataset.action }, JSON.parse( actions.dataset.args ) ) ),
			} )
				.then( function ( r ) { return r.json().then( function ( d ) { return { ok: r.ok, data: d }; } ); } )
				.then( function ( result ) {
					if ( result.ok && button.dataset.action === 'in_person' ) {
						window.location.reload();
						return;
					}

					message.textContent = result.data.message || cfg.failed;
					if ( result.ok && ! result.data.emailed ) {
						var link = document.createElement( 'a' );
						link.href = link.textContent = result.data.pay_url;
						message.append( ' ', link );
					}
					button.disabled = false;
				} )
				.catch( function () {
					message.textContent = cfg.failed;
					button.disabled = false;
				} );
		} );
	} )();
	</script>
	<?php
}
