<?php
/**
 * What somebody owes or has paid, told the same way everywhere.
 *
 * Pre-orders and commissions can each be paid for through a shop, and neither
 * knows how. They ask, and are answered with up to two of these: `now`, which
 * is asked for up front, and `later`, which is the rest. A commission can have
 * others in between, in `stages`, each with a name. What is here is what both
 * then say and do about it: the wording for a customer, the wording for staff,
 * and the two buttons.
 */

declare(strict_types=1);

namespace ProducerKit\Core\PaymentParts;

use ProducerKit\AdminAssets;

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
 * possible, and `shop_url` is where staff see the payment itself. `name` is
 * only set for one of the `stages`, where it says when the payment is due.
 */
const PART = [
	'name'      => '',
	'status'    => DUE,
	'amount'    => '',
	'pay_url'   => '',
	'in_person' => false,
	'shop_url'  => '',
];

/**
 * @return array{name: string, status: string, amount: string, pay_url: string, in_person: bool, shop_url: string}|null
 */
function part( mixed $part ): ?array {
	return is_array( $part ) ? array_merge( PART, array_intersect_key( $part, PART ) ) : null;
}

/**
 * Every part there is, in the order they fall due.
 *
 * @param array|null $state Anything with a `now`, a `later` and perhaps `stages`.
 * @return array<string, array> Keyed 'now', then 'stage-1' and so on, then 'later'.
 */
function parts( ?array $state ): array {
	return array_filter(
		[
			'now' => $state['now'] ?? null,
			...( $state['stages'] ?? [] ),
			'later' => $state['later'] ?? null,
		]
	);
}

function is_owed( ?array $part ): bool {
	return in_array( $part['status'] ?? '', [ DUE, WAITING ], true );
}

/**
 * Which part has to be paid next, as parts() names it, or '' when nothing is owed.
 */
function outstanding( ?array $state ): string {
	return (string) array_key_first( array_filter( parts( $state ), __NAMESPACE__ . '\\is_owed' ) );
}

/**
 * Where the customer can pay what is owed next, or ''.
 */
function pay_url( ?array $state ): string {
	return (string) ( parts( $state )[ outstanding( $state ) ]['pay_url'] ?? '' );
}

/**
 * Whether the customer has handed over anything that they still have not had back.
 */
function has_paid( ?array $state ): bool {
	return in_array( PAID, array_column( parts( $state ), 'status' ), true );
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
				esc_html( parts( $state )[ outstanding( $state ) ]['amount'] )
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
 * One of several parts, as staff read it: "$50.00 up front: paid online".
 *
 * @param string $stands How it stands, when staff_label() is not the word for it.
 */
function staff_line( string $which, array $part, string $stands = '' ): string {
	if ( '' !== $part['name'] ) {
		/* translators: 1: amount of money, 2: when a payment is due, such as "When the design is approved". */
		$label = sprintf( __( '%1$s, %2$s:', 'producerkit' ), $part['amount'], $part['name'] );
	} elseif ( 'now' === $which ) {
		/* translators: %s: amount of money. */
		$label = sprintf( __( '%s up front:', 'producerkit' ), $part['amount'] );
	} else {
		/* translators: %s: amount of money. */
		$label = sprintf( __( '%s balance:', 'producerkit' ), $part['amount'] );
	}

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
 * What makes the buttons work, for a screen that has any.
 *
 * @param string|false $hook What add_submenu_page() returned.
 */
function load_script( string|false $hook ): void {
	AdminAssets\script(
		$hook,
		'payments',
		static fn (): array => AdminAssets\rest() + [
			'failed' => __( 'That did not work. Please reload the page and try again.', 'producerkit' ),
		]
	);
}
