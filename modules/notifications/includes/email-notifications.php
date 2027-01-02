<?php
/**
 * Email notification handlers.
 *
 * Listens to existing plugin hooks and sends email to the site admin.
 * All notifications are filterable:
 *
 *   - 'pkit_notify_recipients'            → array of email addresses
 *   - 'pkit_notify_rsvp_added'            → bool, false to suppress
 *   - 'pkit_notify_rsvp_cancelled'        → bool, false to suppress
 *   - 'pkit_notify_location_status_changed'  → bool, false to suppress
 *   - 'pkit_notify_availability_expired'  → bool, false to suppress (default: suppressed)
 */

declare(strict_types=1);

namespace ProducerKit\Notifications\Email;

use ProducerKit\Core\EventTimes;
use ProducerKit\Core\Locations;
use ProducerKit\EventManager\RSVPResponse;

defined( 'ABSPATH' ) || exit;

/* ───────────────────────────────────────────────
 * Helpers
 * ─────────────────────────────────────────────── */

/**
 * Get the notification recipients.
 *
 * Defaults to the site admin email. Filterable to add
 * additional addresses (e.g., a farm partner).
 *
 * @return string[]
 */
function get_recipients(): array {
	$admin_email = get_option( 'admin_email' );
	$recipients  = [ $admin_email ];

	/** @var string[] */
	return apply_filters( 'pkit_notify_recipients', $recipients );
}

/**
 * Convert HTML email body to a plain-text alternative.
 *
 * Handles links, paragraphs, line breaks, and table rows
 * so the fallback is readable in text-only clients.
 */
function to_plain_text( string $html ): string {
	$text = $html;
	// Convert links to "text (url)" format.
	$text = preg_replace( '/<a[^>]+href="([^"]*)"[^>]*>([^<]*)<\/a>/', '$2 ($1)', $text );
	// Cells in a row would otherwise run together: "Walnut Bowl$40.00".
	$text = preg_replace( '/<\/td>\s*<td[^>]*>/', ' — ', $text );
	// Convert block-level closers to line breaks.
	$text = preg_replace( '/<\/p>/', "\n\n", $text );
	$text = preg_replace( '/<\/tr>/', "\n", $text );
	$text = preg_replace( '/<br\s*\/?>/', "\n", $text );
	$text = preg_replace( '/<hr[^>]*>/', "\n---\n", $text );
	// Strip remaining tags and decode entities.
	$text = wp_strip_all_tags( $text );
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	// A link shown as its own address only needs saying once. After decoding,
	// because an ampersand is escaped differently in the two places.
	$text = preg_replace( '~(https?://\S+) \(\1\)~', '$1', $text );
	// Collapse excessive whitespace.
	$text = preg_replace( '/\n{3,}/', "\n\n", $text );
	return trim( $text );
}

/**
 * One paragraph of an email, from plain text.
 */
function paragraph( string $text ): string {
	return '<p>' . str_replace( "\n", '<br>', esc_html( $text ) ) . '</p>';
}

/**
 * A sentence, then a link on a line of its own.
 */
function paragraph_with_link( string $text, string $url ): string {
	return '<p>' . esc_html( $text ) . '<br><a href="' . esc_url( $url ) . '" style="color:#065f46;">' . esc_html( $url ) . '</a></p>';
}

/**
 * Send an HTML email with a plain-text fallback.
 *
 * @param string   $subject
 * @param string   $body    HTML body content (will be wrapped).
 * @param string[] $to      Recipients. Defaults to get_recipients().
 */
function send( string $subject, string $body, array $to = [] ): bool {
	$to_owner = empty( $to );

	if ( $to_owner ) {
		$to = get_recipients();
	}

	if ( empty( $to ) ) {
		return false;
	}

	$site_name    = get_bloginfo( 'name' );
	$full_subject = '[' . $site_name . '] ' . $subject;

	$html = '<!DOCTYPE html><html><body style="font-family:-apple-system,BlinkMacSystemFont,sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;">';
	// The site's own name, unadorned. This carried a carrot until 2.3.0, which
	// went out on every email the plugin sent — to a potter's customers, an
	// author's readers and a band's mailing list alike.
	$html .= '<h2 style="color:#065f46;margin-top:0;">' . esc_html( $site_name ) . '</h2>';
	$html .= $body;
	$html .= '<hr style="border:none;border-top:1px solid #e5e7eb;margin:24px 0 12px;">';
	// A customer has never heard of this plugin. They have heard of the site.
	$html .= '<p style="font-size:12px;color:#6b7280;">' . (
		$to_owner
			? esc_html__( 'This is an automated notification from the ProducerKit plugin.', 'producerkit' )
			: '<a href="' . esc_url( home_url( '/' ) ) . '" style="color:inherit;">' . esc_html( untrailingslashit( home_url() ) ) . '</a>'
	) . '</p>';
	$html .= '</body></html>';

	$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

	// Set a plain-text alternative for email clients that prefer it
	// and to improve deliverability with spam filters.
	$plain_text   = to_plain_text( $body );
	$set_alt_body = function ( \PHPMailer\PHPMailer\PHPMailer $phpmailer ) use ( $plain_text ): void {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own public property.
		$phpmailer->AltBody = $plain_text;
	};

	add_action( 'phpmailer_init', $set_alt_body );
	$result = wp_mail( $to, $full_subject, $html, $headers );
	remove_action( 'phpmailer_init', $set_alt_body );

	return $result;
}

/* ───────────────────────────────────────────────
 * RSVP Added
 * ─────────────────────────────────────────────── */

/* ── New RSVP → the guest ──────────────────────────
 *
 * This did not exist. Every notification in this file went to the site admin,
 * so a visitor RSVP'd, saw a message on the page, and received nothing — no
 * record, no event date, and no way back to a booking they could then never
 * cancel once the tab was closed.
 */

add_action( 'pkit_rsvp_added', __NAMESPACE__ . '\\confirm_rsvp', 10, 2 );

function confirm_rsvp( array $rsvp, int $event_id ): void {
	// The honeypot's fake-success receipt has id 0 and was never stored.
	if ( 0 === (int) ( $rsvp['id'] ?? 0 ) ) {
		return;
	}

	$email = (string) ( $rsvp['email'] ?? '' );
	if ( ! is_email( $email ) ) {
		// Email is optional on the form, so this is a normal path, not an
		// error — that guest simply has no way to cancel remotely.
		return;
	}

	if ( ! apply_filters( 'pkit_notify_rsvp_confirmation', true, $rsvp, $event_id ) ) {
		return;
	}

	// As plain text, because the subject is: "Ink &#038; Paper" in an inbox.
	$title = html_entity_decode( get_the_title( $event_id ), ENT_QUOTES, 'UTF-8' );
	$party = (int) ( $rsvp['party_size'] ?? 1 );

	$body = '<p>' . sprintf(
		/* translators: 1: guest name, 2: event title. */
		esc_html__( 'Thanks %1$s — you are on the list for %2$s.', 'producerkit' ),
		esc_html( (string) $rsvp['name'] ),
		'<strong>' . esc_html( $title ) . '</strong>'
	) . '</p>';

	$when = EventTimes\in_words( $event_id );
	if ( '' !== $when ) {
		$body .= paragraph( $when );
	}

	// Only one the event's own page would show.
	$location = Locations\for_event( $event_id );
	if ( $location ) {
		$body .= paragraph( implode( ', ', array_filter( [ $location->post_title, (string) get_post_meta( $location->ID, '_pkit_address', true ) ] ) ) );
	}

	/* translators: %d: number of people in the party. */
	$body .= paragraph( sprintf( _n( 'Party of %d.', 'Party of %d.', $party, 'producerkit' ), $party ) );

	$body .= paragraph_with_link( __( 'Everything about the event:', 'producerkit' ), (string) get_permalink( $event_id ) );
	$body .= paragraph_with_link(
		__( 'Plans change — you can cancel here, which gives your place back to someone else:', 'producerkit' ),
		RSVPResponse\url_for( (string) $rsvp['token'] )
	);

	$sent = send(
		sprintf(
			/* translators: %s: event title. */
			__( 'You are booked for %s', 'producerkit' ),
			$title
		),
		$body,
		[ $email ]
	);

	rsvp_was_confirmed( (int) $rsvp['id'], $sent );
}

/**
 * Whether a guest's confirmation went off, for what the page tells them next.
 *
 * Only for a booking made in this request. An owner can suppress the email for
 * some events and not others, and a server can fail to send it, so nothing
 * else knows.
 *
 * @param bool|null $sent Given once, by confirm_rsvp().
 */
function rsvp_was_confirmed( int $rsvp_id, ?bool $sent = null ): bool {
	static $confirmed = [];

	if ( null !== $sent ) {
		$confirmed[ $rsvp_id ] = $sent;
	}

	return $confirmed[ $rsvp_id ] ?? false;
}

add_action(
	'pkit_rsvp_added',
	function ( array $rsvp, int $event_id ): void {
		/** Allow suppressing this notification. */
		if ( ! apply_filters( 'pkit_notify_rsvp_added', true, $rsvp, $event_id ) ) {
			return;
		}

		$event = get_post( $event_id );
		if ( ! $event ) {
			return;
		}

		$event_title = $event->post_title;
		$name        = esc_html( $rsvp['name'] ?? 'Someone' );
		$party_size  = (int) ( $rsvp['party_size'] ?? 1 );
		$note        = esc_html( $rsvp['note'] ?? '' );
		$email       = esc_html( $rsvp['email'] ?? '' );

		// Get current headcount.
		$headcount = 0;
		$cap       = 0;
		if ( function_exists( 'ProducerKit\\EventManager\\RSVP\\get_headcount' ) ) {
			$headcount = \ProducerKit\EventManager\RSVP\get_headcount( $event_id );
			$cap       = (int) get_post_meta( $event_id, '_pkit_rsvp_cap', true );
		}

		$subject = 'New RSVP: ' . $name . ' → ' . $event_title;

		$body  = '<p><strong>' . $name . '</strong> just RSVP\'d for <strong>' . esc_html( $event_title ) . '</strong>.</p>';
		$body .= '<table style="border-collapse:collapse;width:100%;margin:12px 0;">';
		$body .= '<tr><td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;color:#4b5563;">Party size</td>';
		$body .= '<td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;"><strong>' . $party_size . ' ' . ( $party_size === 1 ? 'person' : 'people' ) . '</strong></td></tr>';

		if ( $email ) {
			$body .= '<tr><td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;color:#4b5563;">Email</td>';
			$body .= '<td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;">' . $email . '</td></tr>';
		}

		if ( $note ) {
			$body .= '<tr><td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;color:#4b5563;">Note</td>';
			$body .= '<td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;">' . $note . '</td></tr>';
		}

		$body .= '<tr><td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;color:#4b5563;">Total headcount</td>';
		$body .= '<td style="padding:6px 12px;border-bottom:1px solid #f3f4f6;"><strong>' . $headcount . '</strong>';
		if ( $cap > 0 ) {
			$body     .= ' / ' . $cap;
			$remaining = $cap - $headcount;
			if ( $remaining <= 0 ) {
				$body .= ' <span style="color:#991b1b;font-weight:600;">FULL</span>';
			} elseif ( $remaining <= 5 ) {
				$body .= ' <span style="color:#92400e;">(' . esc_html( \ProducerKit\EventManager\RSVP\spots_text( $remaining ) ) . ')</span>';
			}
		}
		$body .= '</td></tr>';
		$body .= '</table>';

		// Written out, because get_edit_post_link() gives nothing to somebody who
		// may not edit the event, and that is who has just booked.
		$body .= '<p><a href="' . esc_url( admin_url( "post.php?post={$event_id}&action=edit" ) ) . '" style="color:#065f46;">View event in admin →</a></p>';

		send( $subject, $body );
	},
	10,
	2
);

/* ───────────────────────────────────────────────
 * RSVP Cancelled
 * ─────────────────────────────────────────────── */

add_action(
	'pkit_rsvp_cancelled',
	function ( array $rsvp, int $event_id ): void {
		if ( ! apply_filters( 'pkit_notify_rsvp_cancelled', true, $rsvp, $event_id ) ) {
			return;
		}

		$event = get_post( $event_id );
		if ( ! $event ) {
			return;
		}

		$event_title = $event->post_title;
		$name        = esc_html( $rsvp['name'] ?? 'Someone' );
		$party_size  = (int) ( $rsvp['party_size'] ?? 1 );

		$headcount = 0;
		$cap       = 0;
		if ( function_exists( 'ProducerKit\\EventManager\\RSVP\\get_headcount' ) ) {
			$headcount = \ProducerKit\EventManager\RSVP\get_headcount( $event_id );
			$cap       = (int) get_post_meta( $event_id, '_pkit_rsvp_cap', true );
		}

		$subject = 'RSVP Cancelled: ' . $name . ' → ' . $event_title;

		$body  = '<p><strong>' . $name . '</strong> cancelled their RSVP for <strong>' . esc_html( $event_title ) . '</strong>';
		$body .= ' (' . $party_size . ' ' . ( $party_size === 1 ? 'person' : 'people' ) . ').</p>';
		$body .= '<p>Updated headcount: <strong>' . $headcount . '</strong>';
		if ( $cap > 0 ) {
			$remaining = $cap - $headcount;
			$body     .= ' / ' . $cap;
			if ( $remaining > 0 ) {
				$body .= ' <span style="color:#065f46;">(' . $remaining . ' ' . ( $remaining === 1 ? 'spot' : 'spots' ) . ' now available)</span>';
			}
		}
		$body .= '</p>';

		send( $subject, $body );
	},
	10,
	2
);

/* ───────────────────────────────────────────────
 * Location Status Changed
 * ─────────────────────────────────────────────── */

add_action(
	'pkit_location_status_changed',
	function ( int $location_id, bool $is_open, string $status_message ): void {
		if ( ! apply_filters( 'pkit_notify_location_status_changed', true, $location_id, $is_open, $status_message ) ) {
			return;
		}

		// Rate limit: skip if this location was already notified within 5 minutes.
		// Prevents email floods from repeated toggles (testing, accidents, etc.).
		$transient_key = 'pkit_location_notified_' . $location_id;
		if ( get_transient( $transient_key ) ) {
			return;
		}
		set_transient( $transient_key, true, 5 * MINUTE_IN_SECONDS );

		$location = get_post( $location_id );
		if ( ! $location ) {
			return;
		}

		$location_name = $location->post_title;
		$status_label  = $is_open ? 'OPEN' : 'CLOSED';
		$status_color  = $is_open ? '#065f46' : '#991b1b';
		$status_bg     = $is_open ? '#d1fae5' : '#fee2e2';

		$subject = $location_name . ' is now ' . $status_label;

		$body  = '<p><strong>' . esc_html( $location_name ) . '</strong> was just toggled to:</p>';
		$body .= '<p style="display:inline-block;padding:6px 16px;border-radius:6px;font-weight:700;font-size:18px;';
		$body .= 'background:' . $status_bg . ';color:' . $status_color . ';">';
		$body .= $status_label . '</p>';

		if ( $status_message ) {
			$body .= '<p>Status message: <em>' . esc_html( $status_message ) . '</em></p>';
		}

		// Include who made the change, if available (REST API calls are authenticated).
		$user = wp_get_current_user();
		if ( $user && $user->ID ) {
			$body .= '<p style="color:#4b5563;font-size:13px;">Toggled by ' . esc_html( $user->display_name ) . ' at ' . esc_html( current_time( 'M j, Y g:i A' ) ) . '</p>';
		} else {
			$body .= '<p style="color:#4b5563;font-size:13px;">Toggled at ' . esc_html( current_time( 'M j, Y g:i A' ) ) . '</p>';
		}

		send( $subject, $body );
	},
	10,
	3
);

/* ───────────────────────────────────────────────
 * Availability Rows Expired (daily summary)
 *
 * Suppressed by default — this is routine database cleanup
 * that requires no operator action. Enable via filter:
 *
 *   add_filter( 'pkit_notify_availability_expired', '__return_true' );
 * ─────────────────────────────────────────────── */

add_action(
	'pkit_availability_expired_purged',
	function ( int $count ): void {
		if ( ! apply_filters( 'pkit_notify_availability_expired', false, $count ) ) {
			return;
		}

		$subject = $count . ' expired availability ' . ( $count === 1 ? 'entry' : 'entries' ) . ' cleaned up';

		$body  = '<p>The daily cleanup removed <strong>' . $count . '</strong> expired availability ';
		$body .= ( $count === 1 ? 'entry' : 'entries' ) . ' from the database.</p>';
		$body .= '<p>These were rows with an expiration date in the past. The availability board was already hiding them — this just cleans up the database.</p>';
		$body .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=producerkit-availability' ) ) . '" style="color:#065f46;">View current availability →</a></p>';

		send( $subject, $body );
	},
	10,
	1
);
