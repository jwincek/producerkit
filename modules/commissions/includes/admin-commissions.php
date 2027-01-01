<?php
/**
 * Commissions admin screen.
 *
 * Submenu under the ProducerKit dashboard: the request queue, a quote form,
 * and one-click moves along the status machine. Actions go through the
 * plugin's own REST endpoints with a wp_rest nonce — the same pattern as
 * Pre-Orders and Quick Entry — so the transition rules are enforced in one
 * place rather than re-implemented for the admin.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Admin;

use ProducerKit\Commissions\Files;
use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Portfolio;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Store;
use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\Deposits;
use ProducerKit\Core\LocalTime;
use ProducerKit\Core\PaymentParts;
use ProducerKit\Core\ProductGrid;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\register_page' );

function register_page(): void {
	$open  = Store\count_by_status()['new'] ?? 0;
	$badge = $open > 0
		? sprintf( ' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $open )
		: '';

	add_submenu_page(
		'producerkit',
		Vocabulary\menu(),
		Vocabulary\menu() . $badge,
		Store\manage_cap(),
		'producerkit-commissions',
		__NAMESPACE__ . '\\render_page'
	);
}

/**
 * @return array<string, string>
 */
function status_labels(): array {
	return [
		'new'         => __( 'New', 'producerkit' ),
		'quoted'      => __( 'Quoted', 'producerkit' ),
		'accepted'    => __( 'Accepted', 'producerkit' ),
		'in_progress' => __( 'In progress', 'producerkit' ),
		'complete'    => __( 'Complete', 'producerkit' ),
		'declined'    => __( 'Declined', 'producerkit' ),
		'cancelled'   => __( 'Cancelled', 'producerkit' ),
	];
}

function status_label( string $status ): string {
	return status_labels()[ $status ] ?? $status;
}

/**
 * Colour per status, mirroring the admin's own palette.
 */
function status_color( string $status ): string {
	return match ( $status ) {
		'new'         => '#2271b1',
		'quoted'      => '#dba617',
		'accepted'    => '#00a32a',
		'in_progress' => '#8c5db0',
		'complete'    => '#1a6b1a',
		default       => '#787c82',
	};
}

function render_page(): void {
	if ( ! current_user_can( Store\manage_cap() ) ) {
		wp_die(
			esc_html(
				sprintf(
					/* translators: %s: this trade's word for commissions, lowercase plural. */
					__( 'You do not have permission to view %s.', 'producerkit' ),
					Vocabulary\plural_lower()
				)
			),
			403
		);
	}

	// Read-only view selector; no state changes happen on this request.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	if ( '' !== $filter && ! isset( status_labels()[ $filter ] ) ) {
		$filter = '';
	}

	// One grouped query for every filter count, rather than a COUNT plus a
	// discarded SELECT * per status — that was about twenty queries to draw a
	// row of links.
	$by_status = Store\count_by_status();

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only paging.
	$paged    = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
	$per_page = 50;

	$list  = Store\list_commissions(
		[
			'status' => $filter,
			'limit'  => $per_page,
			'offset' => ( $paged - 1 ) * $per_page,
		]
	);
	$base  = admin_url( 'admin.php?page=producerkit-commissions' );
	$money = Deposits\currency_symbol();
	?>
	<div class="wrap">
		<h1><?php echo esc_html( Vocabulary\plural() ); ?></h1>

		<ul class="subsubsub">
			<li>
				<a href="<?php echo esc_url( $base ); ?>" class="<?php echo '' === $filter ? 'current' : ''; ?>">
					<?php esc_html_e( 'All', 'producerkit' ); ?>
					<span class="count">(<?php echo (int) array_sum( $by_status ); ?>)</span>
				</a>
			</li>
			<?php
			$counts = [];
			foreach ( status_labels() as $slug => $label ) {
				$count = $by_status[ $slug ] ?? 0;
				if ( $count > 0 || $slug === $filter ) {
					$counts[ $slug ] = [ $label, $count ];
				}
			}
			?>
			<?php foreach ( $counts as $slug => list( $label, $count ) ) : ?>
				<li>
					| <a href="<?php echo esc_url( add_query_arg( 'status', $slug, $base ) ); ?>"
						class="<?php echo $slug === $filter ? 'current' : ''; ?>">
						<?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $count; ?>)</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>

		<p id="pkit-commission-status" style="min-height:1.5em;color:#2271b1;"></p>

		<?php if ( Files\is_full() ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				printf(
					/* translators: %s: a size, e.g. "1 GB". */
					esc_html__( 'The files sent with your requests have almost filled the %s set aside for them. Delete the ones you no longer need, or customers will be asked to send links instead.', 'producerkit' ),
					esc_html( (string) size_format( Files\limits()['storage'] ) )
				);
				?>
			</p></div>
		<?php endif; ?>

		<?php if ( ! $list['commissions'] ) : ?>
			<div class="notice notice-info inline"><p>
				<?php
				printf(
					/* translators: %s: this trade's word for commissions, lowercase plural. */
					esc_html__( 'No %s yet. Add the request form to a page so customers can send one.', 'producerkit' ),
					esc_html( Vocabulary\plural_lower() )
				);
				?>
			</p></div>
		<?php else : ?>
			<?php if ( array_filter( $list['commissions'], __NAMESPACE__ . '\\can_add_to_portfolio' ) ) : ?>
				<p class="description" style="clear:both;margin-bottom:1em;">
					<?php
					printf(
						/* translators: %s: what the button says, e.g. "Add to Portfolio". */
						esc_html__( '“%s” starts a draft for you to add pictures to. The customer’s name and what they wrote are left out.', 'producerkit' ),
						esc_html( add_label() )
					);
					?>
				</p>
			<?php endif; ?>
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Request', 'producerkit' ); ?></th>
						<th scope="col" style="width:9em"><?php esc_html_e( 'Status', 'producerkit' ); ?></th>
						<th scope="col" style="width:15em"><?php esc_html_e( 'Quote', 'producerkit' ); ?></th>
						<th scope="col" style="width:22em"><?php esc_html_e( 'Actions', 'producerkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $list['commissions'] as $c ) : ?>
					<?php
					$id     = (int) $c['id'];
					$status = (string) $c['status'];
					// 'quoted' is deliberately not offered as a plain status
					// button: quoting needs a price, and the quote form below
					// is the only thing that can supply one. set_status()
					// refuses it too, but an unusable button is still a trap.
					$onward = array_values(
						array_diff( Store\transitions()[ $status ] ?? [], [ 'quoted' ] )
					);
					// Stored as slugs; shown as words. "live-edge-walnut" is not
					// what the customer typed and not what the maker reads.
					$details = array_filter(
						[
							Store\term_label( (string) ( $c['product_type'] ?? '' ), 'pkit_product_type' ),
							Store\term_label( (string) ( $c['material'] ?? '' ), 'pkit_material' ),
							(string) ( Store\budget_ranges()[ $c['budget_range'] ?? '' ] ?? '' ),
						]
					);
					?>
					<tr data-commission="<?php echo esc_attr( (string) $id ); ?>">
						<td>
							<strong><?php echo esc_html( (string) $c['name'] ); ?></strong><br>
							<a href="mailto:<?php echo esc_attr( (string) $c['email'] ); ?>"><?php echo esc_html( (string) $c['email'] ); ?></a>
							<?php if ( ! empty( $c['phone'] ) ) : ?>
								· <?php echo esc_html( (string) $c['phone'] ); ?>
							<?php endif; ?>
							<?php render_description( (string) $c['description'] ); ?>
							<?php if ( $details ) : ?>
								<p style="margin:.25em 0 0;color:#646970;font-size:12px;">
									<?php echo esc_html( implode( ' · ', $details ) ); ?>
								</p>
							<?php endif; ?>
							<?php if ( ! empty( $c['deadline'] ) ) : ?>
								<p style="margin:.25em 0 0;color:#646970;font-size:12px;">
									<?php
									printf(
										/* translators: %s: date the customer needs the piece by. */
										esc_html__( 'Needed by %s', 'producerkit' ),
										esc_html( LocalTime\format( (string) $c['deadline'], (string) get_option( 'date_format' ) ) )
									);
									?>
								</p>
							<?php endif; ?>
							<?php render_enclosures( $c ); ?>
						</td>
						<td>
							<span style="display:inline-block;padding:2px 8px;border-radius:9px;color:#fff;font-size:12px;background:<?php echo esc_attr( status_color( $status ) ); ?>">
								<?php echo esc_html( status_label( $status ) ); ?>
							</span>
						</td>
						<td>
							<?php if ( null !== ( $c['quoted_price'] ?? null ) ) : ?>
								<strong><?php echo esc_html( Deposits\money( (float) $c['quoted_price'] ) ); ?></strong>
								<?php if ( ! empty( $c['estimated_date'] ) ) : ?>
									<br><span style="color:#646970;font-size:12px;"><?php echo esc_html( QuoteResponse\estimated_date( $c ) ); ?></span>
								<?php endif; ?>
								<?php
								render_untaxed( $c );
								render_terms( $c );
								render_payment( $c );
								render_agreed( $c );
								?>
							<?php else : ?>
								<span style="color:#646970;">—</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( in_array( $status, [ 'new', 'quoted' ], true ) ) : ?>
								<?php render_quote_form( $c, $money ); ?>
							<?php endif; ?>

							<?php foreach ( $onward as $next ) : ?>
								<button type="button" class="button pkit-set-status"
									data-status="<?php echo esc_attr( $next ); ?>">
									<?php echo esc_html( status_label( $next ) ); ?>
								</button>
							<?php endforeach; ?>

							<?php if ( ! $onward && 'new' !== $status ) : ?>
								<span style="color:#646970;"><?php esc_html_e( 'Closed', 'producerkit' ); ?></span>
							<?php endif; ?>

							<?php render_portfolio( $c ); ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$total_pages = (int) ceil( $list['total'] / $per_page );
			if ( $total_pages > 1 ) :
				?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="displaying-num">
							<?php
							printf(
								/* translators: %d: number of commissions. */
								esc_html( _n( '%d item', '%d items', (int) $list['total'], 'producerkit' ) ),
								(int) $list['total']
							);
							?>
						</span>
						<?php
						echo wp_kses_post(
							paginate_links(
								[
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
									'total'     => $total_pages,
									'current'   => $paged,
								]
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
	render_script();
	PaymentParts\print_script();
}

/**
 * What they asked for, in full. A long one opens when it is wanted, since a
 * quote for half a brief is a quote for the wrong job.
 */
function render_description( string $text ): void {
	$start = wp_trim_words( $text, 40, '…' );

	echo '<div style="margin:.5em 0 0;color:#3c434a;">';

	if ( str_word_count( $text ) > 60 ) {
		echo '<details><summary style="cursor:pointer;">' . esc_html( $start ) . '</summary><p>' . nl2br( esc_html( $text ) ) . '</p></details>';
	} else {
		echo nl2br( esc_html( $text ) );
	}

	echo '</div>';
}

/**
 * The links and files that came with it.
 *
 * A link is shown as the address it goes to. These are strangers' links, and
 * words of their choosing could say it goes somewhere else.
 */
function render_enclosures( array $commission ): void {
	$links = (array) ( $commission['links'] ?? [] );
	$files = (array) ( $commission['files'] ?? [] );
	$small = 'margin:.25em 0 0;color:#646970;font-size:12px;';

	if ( $links ) {
		echo '<ul style="' . esc_attr( $small ) . '">';
		foreach ( $links as $link ) {
			printf(
				'<li style="margin:0;"><a href="%s" target="_blank" rel="noopener noreferrer nofollow" style="overflow-wrap:anywhere;">%s</a></li>',
				esc_url( (string) $link, [ 'http', 'https' ] ),
				esc_html( wp_html_excerpt( (string) $link, 80, '…' ) )
			);
		}
		echo '</ul>';
	}

	if ( ! $files ) {
		return;
	}

	echo '<ul style="' . esc_attr( $small ) . '">';
	foreach ( array_values( $files ) as $number => $file ) {
		printf(
			'<li style="margin:0;"><a href="%s" target="_blank" rel="noopener" style="overflow-wrap:anywhere;">%s</a> (%s)</li>',
			esc_url( Files\url( (int) $commission['id'], $number ) ),
			esc_html( (string) $file['name'] ),
			esc_html( (string) size_format( (int) $file['size'] ) )
		);
	}
	echo '</ul>';

	$days = Files\limits()['days'];
	?>
	<p style="<?php echo esc_attr( $small ); ?>">
		<button type="button" class="button-link button-link-delete pkit-delete-files" style="font-size:12px;">
			<?php esc_html_e( 'Delete files', 'producerkit' ); ?>
		</button>
		<?php
		if ( $days > 0 ) {
			echo ' · ' . esc_html(
				sprintf(
					/* translators: %d: number of days. */
					_n( 'Deleted %d day after this is finished or goes quiet', 'Deleted %d days after this is finished or goes quiet', $days, 'producerkit' ),
					$days
				)
			);
		}
		?>
	</p>
	<?php
}

/**
 * The price, when it should be ready, and how much of it to ask for up front.
 *
 * A revised quote starts from the last one, so that sending a fresh link does
 * not quietly change what was offered.
 */
function render_quote_form( array $commission, string $money ): void {
	$id      = (int) $commission['id'];
	$deposit = usual_deposit( $commission );
	?>
	<div class="pkit-quote-form" style="display:grid;grid-template-columns:max-content 1fr;gap:6px 8px;align-items:center;margin-bottom:8px;">
		<label for="pkit-price-<?php echo esc_attr( (string) $id ); ?>">
			<?php
			/* translators: %s: currency symbol. */
			printf( esc_html__( 'Price (%s)', 'producerkit' ), esc_html( $money ) );
			?>
		</label>
		<span>
			<input type="number" step="0.01" min="0.01" class="pkit-price" style="width:7em;"
				id="pkit-price-<?php echo esc_attr( (string) $id ); ?>"
				value="<?php echo esc_attr( (string) ( $commission['quoted_price'] ?? '' ) ); ?>">
		</span>

		<?php if ( shop_charges_tax() ) : ?>
			<label style="grid-column:1/-1;">
				<input type="checkbox" class="pkit-charge-tax" <?php checked( Store\charges_tax( $commission ) ); ?>>
				<?php esc_html_e( 'Charge sales tax', 'producerkit' ); ?>
			</label>
		<?php endif; ?>

		<label for="pkit-deposit-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Up front', 'producerkit' ); ?></label>
		<span>
			<input type="number" step="any" min="0" class="pkit-deposit" style="width:7em;"
				id="pkit-deposit-<?php echo esc_attr( (string) $id ); ?>"
				aria-describedby="pkit-split-<?php echo esc_attr( (string) $id ); ?>"
				value="<?php echo esc_attr( (string) $deposit['value'] ); ?>">
			<select class="pkit-deposit-kind" aria-label="<?php esc_attr_e( 'Up front, as a percentage or an amount', 'producerkit' ); ?>">
				<option value="percent" <?php selected( $deposit['kind'], 'percent' ); ?>>%</option>
				<option value="fixed" <?php selected( $deposit['kind'], 'fixed' ); ?>><?php echo esc_html( $money ); ?></option>
			</select>
		</span>
		<p class="pkit-split description" id="pkit-split-<?php echo esc_attr( (string) $id ); ?>" style="grid-column:1/-1;margin:0;"></p>

		<label for="pkit-date-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Estimated ready', 'producerkit' ); ?></label>
		<span>
			<input type="date" class="pkit-date"
				id="pkit-date-<?php echo esc_attr( (string) $id ); ?>"
				value="<?php echo esc_attr( (string) ( $commission['estimated_date'] ?? '' ) ); ?>">
		</span>

		<?php render_terms_fields( $commission ); ?>

		<span style="grid-column:1/-1;">
			<button type="button" class="button button-primary pkit-send-quote">
				<?php
				echo 'quoted' === $commission['status']
					? esc_html__( 'Re-quote', 'producerkit' )
					: esc_html__( 'Send quote', 'producerkit' );
				?>
			</button>
		</span>
	</div>
	<?php
}

/**
 * What the price covers, folded away until somebody wants it.
 *
 * Open when there is something in it, so that nothing goes out unseen.
 */
function render_terms_fields( array $commission ): void {
	$terms = usual_terms( $commission );
	$id    = (string) (int) $commission['id'];
	?>
	<details class="pkit-terms" style="grid-column:1/-1;" <?php echo implode( '', $terms ) !== '' ? 'open' : ''; ?>>
		<summary style="cursor:pointer;"><?php esc_html_e( 'What the price covers (optional)', 'producerkit' ); ?></summary>

		<p style="margin:.75em 0;">
			<label for="pkit-scope-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'What is included', 'producerkit' ); ?></label>
			<textarea class="pkit-scope widefat" rows="3" id="pkit-scope-<?php echo esc_attr( $id ); ?>"
				placeholder="<?php esc_attr_e( 'What they get, how many, and in what form.', 'producerkit' ); ?>"><?php echo esc_textarea( $terms['scope'] ); ?></textarea>
		</p>
		<p style="margin:.75em 0;">
			<label for="pkit-revisions-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Rounds of changes', 'producerkit' ); ?></label>
			<input type="number" min="0" max="99" step="1" class="pkit-revisions" style="width:5em;" id="pkit-revisions-<?php echo esc_attr( $id ); ?>"
				value="<?php echo esc_attr( $terms['revisions'] ); ?>">
		</p>
		<p style="margin:.75em 0;">
			<label for="pkit-usage-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'How it can be used', 'producerkit' ); ?></label>
			<textarea class="pkit-usage widefat" rows="2" id="pkit-usage-<?php echo esc_attr( $id ); ?>"
				placeholder="<?php esc_attr_e( 'For example: on your website and menus, but not on things you sell.', 'producerkit' ); ?>"><?php echo esc_textarea( $terms['usage_rights'] ); ?></textarea>
		</p>
		<p style="margin:.75em 0;">
			<label for="pkit-note-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Note to them', 'producerkit' ); ?></label>
			<textarea class="pkit-note widefat" rows="2" id="pkit-note-<?php echo esc_attr( $id ); ?>"><?php echo esc_textarea( $terms['maker_note'] ); ?></textarea>
		</p>
	</details>
	<?php
}

/**
 * What the form should start from: the last quote for this one, or else what
 * was said about changes and use in the last quote for anybody.
 *
 * @return array{scope: string, revisions: string, usage_rights: string, maker_note: string}
 */
function usual_terms( array $commission ): array {
	$terms = null === ( $commission['quoted_price'] ?? null )
		? (array) get_option( Store\USUAL_TERMS_OPTION, [] )
		: $commission;

	$out = [];
	foreach ( [ 'scope', 'revisions', 'usage_rights', 'maker_note' ] as $term ) {
		$out[ $term ] = (string) ( $terms[ $term ] ?? '' );
	}

	return $out;
}

/**
 * What was agreed, once there is no longer a form that says so.
 */
function render_agreed( array $commission ): void {
	$terms = QuoteResponse\terms( $commission );
	$note  = (string) ( $commission['maker_note'] ?? '' );

	if ( '' !== $note ) {
		$terms[ __( 'Your note', 'producerkit' ) ] = $note;
	}

	if ( ! $terms || in_array( $commission['status'], [ 'new', 'quoted' ], true ) ) {
		return;
	}

	echo '<details style="margin-top:.4em;font-size:12px;"><summary style="cursor:pointer;">' . esc_html__( 'What the price covers', 'producerkit' ) . '</summary>';
	foreach ( $terms as $label => $words ) {
		printf( '<p style="margin:.5em 0;"><strong>%s</strong><br>%s</p>', esc_html( $label ), nl2br( esc_html( $words ) ) );
	}
	echo '</details>';
}

/**
 * What the form should offer to ask for up front.
 *
 * For a commission already quoted, what that quote asked for: as a percentage
 * where a whole one gives the same amount, and as money where none does.
 *
 * @return array{value: float, kind: string}
 */
function usual_deposit( array $commission ): array {
	$price = (float) ( $commission['quoted_price'] ?? 0 );

	if ( $price <= 0 ) {
		return [
			'value' => (float) get_option( Store\USUAL_DEPOSIT_OPTION, 100 ),
			'kind'  => 'percent',
		];
	}

	$now     = Payments\split_price( $commission )['now'];
	$percent = round( $now / $price * 100 );
	$same    = abs( round( $price * $percent / 100, 2 ) - $now ) < 0.005;

	return [
		'value' => $same ? $percent : $now,
		'kind'  => $same ? 'percent' : 'fixed',
	];
}

/**
 * Whether quotes are paid for in a shop that charges tax, so that there is a
 * choice to make.
 */
function shop_charges_tax(): bool {
	return function_exists( '\\ProducerKit\\WooCommerce\\PaymentView\\charges_tax' )
		&& \ProducerKit\WooCommerce\PaymentView\charges_tax();
}

/**
 * Say so when a quote was sent without tax, which its price alone does not show.
 */
function render_untaxed( array $commission ): void {
	if ( shop_charges_tax() && ! Store\charges_tax( $commission ) ) {
		printf( '<br><span style="color:#646970;font-size:12px;">%s</span>', esc_html__( 'No sales tax', 'producerkit' ) );
	}
}

/**
 * What a quote asks for up front, until there are payments to show instead.
 */
function render_terms( array $commission ): void {
	$split = Payments\split_price( $commission );

	if ( $split['later'] <= 0 || ( 'quoted' !== $commission['status'] && null !== Payments\state( $commission ) ) ) {
		return;
	}

	printf(
		'<br><span style="color:#646970;font-size:12px;">%s</span>',
		esc_html(
			$split['now'] > 0
				/* translators: %s: amount of money. */
				? sprintf( __( '%s up front', 'producerkit' ), Deposits\money( $split['now'] ) )
				: __( 'Nothing up front', 'producerkit' )
		)
	);
}

/**
 * What has been paid, and what the maker can do about it.
 */
function render_payment( array $commission ): void {
	$state = Payments\state( $commission );

	// A quote says what accepting it would cost, which nobody owes yet.
	if ( null === $state || 'quoted' === $commission['status'] ) {
		return;
	}

	$parts = array_filter(
		[
			'now'   => $state['now'],
			'later' => $state['later'],
		]
	);
	$which = PaymentParts\outstanding( $state );
	?>
	<div style="margin-top:.4em;font-size:12px;">
		<?php
		foreach ( $parts as $name => $part ) {
			// "Not paid" would read as a debt while the piece is being made.
			$waits = 'later' === $name && PaymentParts\DUE === $part['status'] && '' === $part['pay_url'] && 'complete' !== $commission['status'];
			$label = $waits ? __( 'due when finished', 'producerkit' ) : PaymentParts\staff_label( $part );

			echo esc_html(
				count( $parts ) > 1
					? PaymentParts\staff_line( $name, $part, $label )
					: sprintf(
						/* translators: 1: amount of money, 2: how it stands, such as "not paid" or "paid online". */
						__( 'Payment of %1$s: %2$s', 'producerkit' ),
						$part['amount'],
						$label
					)
			);
			PaymentParts\render_shop_link( $part );
			echo '<br>';
		}

		if ( '' !== $which ) {
			if ( '' !== $state['problem'] ) {
				printf(
					'<span style="color:#b32d2e;">%s</span> %s<br>',
					esc_html__( 'Not asked for online:', 'producerkit' ),
					esc_html( $state['problem'] )
				);
			}

			PaymentParts\render_actions( $state[ $which ], "commissions/{$commission['id']}/payment", (string) $commission['email'], [ 'which' => $which ] );
		}
		?>
	</div>
	<?php
}

/** What the button says: "Add to Portfolio", "Add to Mounts". */
function add_label(): string {
	/* translators: %s: what this trade calls its catalog, e.g. "Portfolio". */
	return sprintf( __( 'Add to %s', 'producerkit' ), ProductGrid\label() );
}

/**
 * A finished piece can go in the catalog, or already has.
 */
function render_portfolio( array $commission ): void {
	if ( 'complete' !== $commission['status'] ) {
		return;
	}

	$work = Portfolio\work( $commission );

	if ( null !== $work ) {
		$url   = current_user_can( 'edit_post', $work->ID ) ? (string) get_edit_post_link( $work ) : '';
		$title = get_the_title( $work );
		$label = '' !== $title ? $title : __( '(no title)', 'producerkit' );
		$state = get_post_status_object( (string) get_post_status( $work ) );
		?>
		<p style="margin:.5em 0 0;">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: what this trade calls its catalog, e.g. "Portfolio". */
					__( 'In your %s:', 'producerkit' ),
					ProductGrid\label()
				)
			) . ' ';

			if ( '' !== $url ) {
				printf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
			} else {
				echo esc_html( $label );
			}

			if ( $state && 'publish' !== $state->name ) {
				echo ' (' . esc_html( $state->label ) . ')';
			}
			?>
		</p>
		<?php
		return;
	}

	if ( ! can_add_to_portfolio( $commission ) ) {
		return;
	}
	?>
	<p style="margin:.5em 0 0;">
		<button type="button" class="button pkit-add-work">
			<?php echo esc_html( add_label() ); ?>
		</button>
	</p>
	<?php
}

/**
 * Whether a request has the button above: it is finished, nothing has been
 * started from it, and this person may.
 */
function can_add_to_portfolio( array $commission ): bool {
	return 'complete' === $commission['status']
		&& Portfolio\makes_work()
		&& Portfolio\may_add()
		&& null === Portfolio\work( $commission );
}

/**
 * Inline handler. Talks to the same REST routes a client would, so the
 * transition table is the single authority on what is allowed.
 */
function render_script(): void {
	$config = [
		'root'  => esc_url_raw( rest_url( 'producerkit/v1/commissions' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		'money' => Deposits\currency_symbol(),
		'i18n'  => [
			'needPrice' => __( 'Enter a price before sending the quote.', 'producerkit' ),
			'saving'    => __( 'Saving…', 'producerkit' ),
			'saved'     => __( 'Saved.', 'producerkit' ),
			'failed'    => __( 'Could not save:', 'producerkit' ),
			/* translators: %s: amount of money. */
			'allNow'    => __( '%s when they accept', 'producerkit' ),
			/* translators: %s: amount of money. */
			'allLater'  => __( '%s when the piece is finished', 'producerkit' ),
			/* translators: 1: amount of money, 2: amount of money. */
			'split'     => __( '%1$s when they accept, %2$s when the piece is finished', 'producerkit' ),
			'tooMuch'   => __( 'That is more than the price.', 'producerkit' ),
			'noUndo'    => __( 'Delete the files sent with this request? They cannot be brought back.', 'producerkit' ),
		],
	];
	?>
	<script>
	( function () {
		var cfg = <?php echo wp_json_encode( $config ); ?>;
		var out = document.getElementById( 'pkit-commission-status' );

		function say( msg, isError ) {
			out.textContent = msg;
			out.style.color = isError ? '#d63638' : '#2271b1';
		}

		function post( url, body, done, method, failed ) {
			say( cfg.i18n.saving, false );
			fetch( url, {
				method: method || 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify( body || {} )
			} )
				.then( function ( r ) {
					return r.json().then( function ( data ) {
						return { ok: r.ok, data: data };
					} );
				} )
				.then( function ( res ) {
					if ( ! res.ok ) {
						say( cfg.i18n.failed + ' ' + ( res.data && res.data.message ? res.data.message : '' ), true );
						if ( failed ) { failed(); }
						return;
					}
					say( cfg.i18n.saved, false );
					done( res.data );
				} )
				.catch( function () {
					say( cfg.i18n.failed, true );
					if ( failed ) { failed(); }
				} );
		}

		// What the two boxes come to, so a slip shows before the customer sees it.
		function showSplit( form ) {
			var out = form.querySelector( '.pkit-split' );
			var deposit = form.querySelector( '.pkit-deposit' ).value;
			var percent = form.querySelector( '.pkit-deposit-kind' ).value === 'percent';
			var total = Math.round( parseFloat( form.querySelector( '.pkit-price' ).value ) * 100 );
			// In whole cents and in this order, as the server does it, so the two agree.
			var now = '' === deposit ? total : Math.round( percent ? total * deposit / 100 : deposit * 100 );

			function money( cents ) {
				return cfg.money + ( cents / 100 ).toLocaleString( 'en-US', { minimumFractionDigits: 2 } );
			}

			if ( ! ( total > 0 ) || ! ( now >= 0 ) ) {
				out.textContent = '';
			} else if ( now > total ) {
				out.textContent = cfg.i18n.tooMuch;
			} else if ( now === total ) {
				out.textContent = cfg.i18n.allNow.replace( '%s', money( total ) );
			} else if ( now === 0 ) {
				out.textContent = cfg.i18n.allLater.replace( '%s', money( total ) );
			} else {
				out.textContent = cfg.i18n.split.replace( '%1$s', money( now ) ).replace( '%2$s', money( total - now ) );
			}
			out.style.color = now > total ? '#d63638' : '';
		}

		document.querySelectorAll( '.pkit-quote-form' ).forEach( function ( form ) {
			form.addEventListener( 'input', function () { showSplit( form ); } );
			showSplit( form );
		} );

		document.addEventListener( 'click', function ( e ) {
			var row = e.target.closest( '[data-commission]' );
			if ( ! row ) { return; }
			var id = row.getAttribute( 'data-commission' );

			if ( e.target.classList.contains( 'pkit-send-quote' ) ) {
				var price = row.querySelector( '.pkit-price' ).value;
				var date = row.querySelector( '.pkit-date' ).value;
				if ( ! price || parseFloat( price ) <= 0 ) {
					say( cfg.i18n.needPrice, true );
					return;
				}
				var rounds = row.querySelector( '.pkit-revisions' ).value;
				var quote = {
					price: price,
					estimated_date: date,
					scope: row.querySelector( '.pkit-scope' ).value,
					revisions: '' === rounds ? null : parseInt( rounds, 10 ),
					usage_rights: row.querySelector( '.pkit-usage' ).value,
					maker_note: row.querySelector( '.pkit-note' ).value
				};
				// Only there in a shop that charges tax.
				var tax = row.querySelector( '.pkit-charge-tax' );
				if ( tax ) {
					quote.charge_tax = tax.checked;
				}
				var deposit = row.querySelector( '.pkit-deposit' ).value;
				if ( '' !== deposit ) {
					quote.deposit = deposit;
					quote.deposit_kind = row.querySelector( '.pkit-deposit-kind' ).value;
				}
				post( cfg.root + '/' + id + '/quote', quote, function () {
					window.location.reload();
				} );
			}

			if ( e.target.classList.contains( 'pkit-delete-files' ) && window.confirm( cfg.i18n.noUndo ) ) {
				post( cfg.root + '/' + id + '/files', {}, function () {
					window.location.reload();
				}, 'DELETE' );
			}

			if ( e.target.classList.contains( 'pkit-add-work' ) ) {
				// Pressed twice, it would start two drafts.
				var button = e.target;
				button.disabled = true;
				post( cfg.root + '/' + id + '/product', {}, function ( work ) {
					window.location.href = work.edit_url;
				}, 'POST', function () {
					button.disabled = false;
				} );
			}

			if ( e.target.classList.contains( 'pkit-set-status' ) ) {
				post( cfg.root + '/' + id + '/status', { status: e.target.getAttribute( 'data-status' ) }, function () {
					window.location.reload();
				} );
			}
		} );
	} )();
	</script>
	<?php
}
