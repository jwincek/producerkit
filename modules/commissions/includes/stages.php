<?php
/**
 * Payments between the first and the last.
 *
 * A quote asks for something when it is accepted and for the rest when the
 * piece is finished. A longer job is often paid for in more goes than that:
 * half to start, a quarter once the design is approved, and a quarter at the
 * end. Each one in between has a name, which says when it is due, because no
 * step of the job says so by itself. The maker asks for it when it is time.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Stages;

use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Store;
use ProducerKit\Core\Deposits;

defined( 'ABSPATH' ) || exit;

/** The most there can be, besides the first and the last. */
const MOST = 4;

/** Longest name, in characters. */
const NAME_LENGTH = 100;

/**
 * Those of a quote, as what each is called and what it comes to.
 *
 * @param array $commission A row, or what to_public() makes of one.
 * @return array<int, array{name: string, amount: float}>
 */
function of( array $commission ): array {
	$stages = $commission['quoted_stages'] ?? [];
	$stages = is_string( $stages ) ? json_decode( $stages, true ) : $stages;

	return array_map(
		static fn ( array $stage ): array => [
			'name'   => (string) ( $stage['name'] ?? '' ),
			'amount' => (float) ( $stage['amount'] ?? 0 ),
		],
		array_values( array_filter( (array) $stages, 'is_array' ) )
	);
}

/**
 * What a quote's first payment and the ones after it come to, as money.
 *
 * Percentages are rounded as a running total, and each payment is the step
 * from one total to the next. Rounded one by one, 50%, 25% and 25% of $10.03
 * come to a cent more than it.
 *
 * @param float[] $asked The first and then each of the others, as they were typed.
 * @param string  $kind  'percent' or 'fixed', for all of them.
 * @return float[]
 */
function amounts( float $price, array $asked, string $kind ): array {
	$amounts = [];
	$typed   = 0.0;
	$so_far  = 0.0;

	foreach ( $asked as $amount ) {
		$typed += $amount;
		$total  = Deposits\split_line(
			$price,
			[
				'mode'  => Deposits\MODE_DEPOSIT,
				'kind'  => $kind,
				// 0.1 + 9.2 is a hair under 9.3, which can cost a cent.
				'value' => round( $typed, 6 ),
			]
		)['due_now'];

		$amounts[] = round( $total - $so_far, 2 );
		$so_far    = $total;
	}

	return $amounts;
}

/**
 * Work out a quote's payments in between, or say what is wrong with them.
 *
 * @param float|null $deposit What was typed for the first payment.
 * @param string     $kind    'percent' or 'fixed', for that and for these.
 * @param array      $sent    Each with a name and an amount, as it was sent.
 * @return array<int, array{name: string, amount: float}>|\WP_Error
 */
function read( float $price, ?float $deposit, string $kind, array $sent ): array|\WP_Error {
	$names = [];
	$asked = [];

	foreach ( $sent as $stage ) {
		$stage   = (array) $stage;
		$names[] = mb_substr( sanitize_text_field( (string) ( $stage['name'] ?? '' ) ), 0, NAME_LENGTH );
		$asked[] = (float) ( $stage['amount'] ?? 0 );
	}

	if ( ! $asked ) {
		return [];
	}

	if ( count( $asked ) > MOST ) {
		/* translators: %d: number of payments. */
		return problem( sprintf( __( 'There can be up to %d payments between the first and the last.', 'producerkit' ), MOST ) );
	}

	if ( in_array( '', $names, true ) ) {
		return problem( __( 'Say when each payment is due, such as “When the design is approved”.', 'producerkit' ) );
	}

	if ( null === $deposit ) {
		return problem( __( 'With more than one payment, say how much is due up front. It can be 0.', 'producerkit' ) );
	}

	// Rounded, because 33.3 + 33.3 + 33.4 is a hair over 100.
	if ( round( $deposit + array_sum( $asked ), 6 ) > ( 'fixed' === $kind ? $price : 100 ) ) {
		return problem( __( 'The payments come to more than the price.', 'producerkit' ) );
	}

	$amounts = array_slice( amounts( $price, [ $deposit, ...$asked ], $kind ), 1 );

	if ( min( $amounts ) <= 0 ) {
		return problem( __( 'Say how much each payment is.', 'producerkit' ) );
	}

	return array_map(
		static fn ( string $name, float $amount ): array => compact( 'name', 'amount' ),
		$names,
		$amounts
	);
}

function problem( string $why ): \WP_Error {
	return new \WP_Error( 'invalid_stages', $why );
}

/**
 * What the REST route and the ability both take.
 */
function schema(): array {
	return [
		'type'        => 'array',
		'description' => 'Optional payments between the first and the last, in order. Each has a name that says when it is due, such as "When the design is approved", and an amount, which is a percentage or money as deposit_kind says. They need a deposit, which can be 0. Whatever the deposit and these leave is due when the piece is finished.',
		'maxItems'    => MOST,
		'items'       => [
			'type'       => 'object',
			'properties' => [
				'name'   => [ 'type' => 'string' ],
				'amount' => [ 'type' => 'number' ],
			],
		],
	];
}

/* ───────────────────────────────────────────────
 * On the quote form
 * ─────────────────────────────────────────────── */

/**
 * What the form should start from, for the first payment and these.
 *
 * For a commission already quoted, what that quote asked for: as percentages
 * where whole ones give the same amounts, and as money where they don't.
 *
 * @return array{kind: string, value: float, stages: array<int, array{name: string, amount: float}>}
 */
function typed( array $commission ): array {
	$price = (float) ( $commission['quoted_price'] ?? 0 );

	if ( $price <= 0 ) {
		return [
			'kind'   => 'percent',
			'value'  => (float) get_option( Store\USUAL_DEPOSIT_OPTION, 100 ),
			'stages' => [],
		];
	}

	$stages  = of( $commission );
	$money   = [ Payments\split_price( $commission )['now'], ...array_column( $stages, 'amount' ) ];
	$percent = array_map( static fn ( float $amount ): float => round( $amount / $price * 100 ), $money );
	$same    = [] === array_filter(
		array_map( static fn ( float $a, float $b ): bool => abs( $a - $b ) >= 0.005, amounts( $price, $percent, 'percent' ), $money )
	);
	$typed   = $same ? $percent : $money;

	return [
		'kind'   => $same ? 'percent' : 'fixed',
		'value'  => $typed[0],
		'stages' => array_map(
			static fn ( array $stage, float $amount ): array => [ 'amount' => $amount ] + $stage,
			$stages,
			array_slice( $typed, 1 )
		),
	];
}

/**
 * What to keep of a quote's payments in between, to offer with a later one.
 *
 * An amount of money was right for one price and says nothing about the next.
 *
 * @param array<int, array{name: string, amount: float}> $stages As stored with the quote.
 * @param array                                          $sent   As they were typed.
 * @return array<int, array{name: string, amount: float|string}>
 */
function to_remember( array $stages, array $sent, string $kind ): array {
	return array_map(
		static fn ( array $stage, mixed $typed ): array => [
			'name'   => $stage['name'],
			'amount' => 'percent' === $kind ? (float) ( (array) $typed )['amount'] : '',
		],
		$stages,
		array_values( $sent )
	);
}

/**
 * Those of the last quote that had any, which the button offers one by one.
 *
 * Offered, and not filled in to begin with: a small job has no use for them,
 * and they are easy to miss on a form that is otherwise as usual.
 *
 * @return array<int, array{name: string, amount: float|string}>
 */
function usual(): array {
	return array_values( (array) ( ( (array) get_option( Store\USUAL_TERMS_OPTION, [] ) )['stages'] ?? [] ) );
}

/**
 * One row of the form.
 */
function render_row( string $name = '', string $amount = '' ): void {
	?>
	<div class="pkit-stage" role="group" aria-label="<?php esc_attr_e( 'Payment in between', 'producerkit' ); ?>" style="display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin:0 0 8px;">
		<input type="text" class="pkit-stage-name" maxlength="<?php echo esc_attr( (string) NAME_LENGTH ); ?>" style="flex:1 1 100%;"
			aria-label="<?php esc_attr_e( 'When it is due', 'producerkit' ); ?>"
			placeholder="<?php esc_attr_e( 'For example: When the design is approved', 'producerkit' ); ?>"
			value="<?php echo esc_attr( $name ); ?>">
		<input type="number" step="any" min="0" class="pkit-stage-amount" style="width:7em;"
			aria-label="<?php esc_attr_e( 'How much', 'producerkit' ); ?>"
			value="<?php echo esc_attr( $amount ); ?>">
		<span class="pkit-stage-kind"></span>
		<button type="button" class="button-link button-link-delete pkit-remove-stage"><?php esc_html_e( 'Remove', 'producerkit' ); ?></button>
	</div>
	<?php
}

/**
 * The rows, the button that adds one, and the empty row it adds.
 *
 * @param array<int, array{name: string, amount: float}> $stages From typed().
 */
function render_fields( array $stages ): void {
	?>
	<div class="pkit-stages" style="grid-column:1/-1;"
		data-most="<?php echo esc_attr( (string) MOST ); ?>"
		data-usual="<?php echo esc_attr( (string) wp_json_encode( usual() ) ); ?>">
		<?php
		foreach ( $stages as $stage ) {
			render_row( $stage['name'], (string) $stage['amount'] );
		}
		?>
		<button type="button" class="button button-small pkit-add-stage"><?php esc_html_e( 'Add a payment in between', 'producerkit' ); ?></button>
		<template><?php render_row(); ?></template>
	</div>
	<?php
}
