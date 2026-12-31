<?php
/**
 * Shared substrate for public submissions.
 *
 * Three features accept input from anonymous visitors — event RSVPs,
 * pre-orders, and commission requests. They differ completely
 * in what they store and mean, but the guard rails in front of them are the
 * same: hash the IP, trip a honeypot, ask the spam plugin, issue a token.
 *
 * Those had grown three separate implementations, one of which hashed IPs
 * with bare md5(). Collecting them here makes the guarantees uniform and
 * gives a new request type somewhere to start from.
 *
 * Storage-specific concerns deliberately stay with each feature: how many
 * submissions count as too many, and how those are counted, depend on the
 * table doing the counting.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Requests;

defined( 'ABSPATH' ) || exit;

/**
 * Hash an IP address for storage.
 *
 * Salted with wp_salt( 'auth' ) so a stored hash cannot be reversed by
 * running the (small) IPv4 space through a plain digest. The salt is
 * per-site, so hashes are not comparable across installs either.
 */
function hash_ip( string $ip ): string {
	return hash( 'sha256', $ip . wp_salt( 'auth' ) );
}

/**
 * The client IP.
 *
 * REMOTE_ADDR only, deliberately: forwarding headers are attacker-controlled
 * unless a known proxy is in front, and trusting them would let one visitor
 * evade every rate limit by varying a header. Sites behind a real proxy can
 * correct this through the filter.
 */
function get_client_ip(): string {
	$ip = isset( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: '0.0.0.0';

	/**
	 * Filters the client IP used for rate limiting and hashing.
	 *
	 * @param string $ip The address from REMOTE_ADDR.
	 */
	return (string) apply_filters( 'pkit_client_ip', $ip );
}

/**
 * Issue an opaque token for a public request.
 *
 * Used to let a guest reach their own submission without an account, so it
 * has to be unguessable rather than merely unique.
 */
function issue_token(): string {
	return wp_generate_password( 32, false );
}

/**
 * Whether something is behind a password this visitor has not given.
 *
 * It is not there for them, so nothing can be booked or ordered from it: the
 * answer, and the email after it, would say what the password is for. Whoever
 * can edit it can still take a booking on somebody's behalf.
 */
function is_locked( \WP_Post $post ): bool {
	return post_password_required( $post ) && ! current_user_can( 'edit_post', $post->ID );
}

/**
 * Whether a honeypot field was filled in.
 *
 * The field is hidden from people and irresistible to naive bots, so any
 * value at all means "not a person".
 */
function honeypot_tripped( mixed $value ): bool {
	return '' !== trim( (string) $value );
}

/**
 * The hidden field names Onsite Spam Guard looks for.
 *
 * Its public contract, not our choice of names. Anything it is not handed it
 * looks for in $_POST, which is empty for a JSON REST body, so a caller that
 * takes JSON has to forward these or the guard evaluates a blank submission.
 *
 * The first is a trap box, and forwarding is not enough for that one: it is
 * called something different on every site, so that a bot cannot learn to skip
 * it, and only the plugin knows what. A form with the plugin's fields in it
 * should be sent form-encoded, and the trap left out of what is forwarded when
 * it did not arrive under this name, so that the plugin looks for itself.
 *
 * @return string[]
 */
function spam_guard_fields(): array {
	return [
		'simple_spam_shield_website_url',
		'simple_spam_shield_form_loaded',
		'simple_spam_shield_behavioral_data',
	];
}

/**
 * Give one of our forms a name on Onsite Spam Guard's settings page, where the
 * owner can set its limits apart from every other form's.
 *
 * @param string                     $context  What check_spam() calls the form.
 * @param callable(): string         $label    Asked for when the page is drawn,
 *                                             once translations are loaded.
 * @param array<string, int|float>   $defaults Limits that suit this form better
 *                                             than the plugin's own, which are
 *                                             meant for comments. Whatever the
 *                                             owner has set still wins.
 */
function name_spam_form( string $context, callable $label, array $defaults = [] ): void {
	add_filter(
		'simple_spam_shield_contexts',
		static function ( mixed $contexts ) use ( $context, $label, $defaults ): array {
			$contexts             = is_array( $contexts ) ? $contexts : [];
			$contexts[ $context ] = [
				'label'    => $label(),
				'defaults' => $defaults,
			];

			return $contexts;
		}
	);
}

/**
 * Print the plugin's hidden fields inside a form.
 *
 * Its trap box is hidden by its own stylesheet, which it leaves out when its
 * owner has switched protection off, though it still gives out the box. A
 * customer then saw an empty field called "Website". It goes in a box of ours,
 * which is out of sight either way.
 *
 * Its ids are left out, being the same on every form, when a page can have a
 * dozen events on it. It finds its fields by name.
 */
function print_spam_guard_fields(): void {
	if ( ! function_exists( 'simple_spam_shield_field_markup' ) ) {
		return;
	}

	echo '<div class="pkit-unseen" aria-hidden="true">';
	echo wp_kses(
		simple_spam_shield_field_markup(),
		[
			'div'   => [
				'class'       => true,
				'aria-hidden' => true,
			],
			'label' => [],
			'input' => [
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'tabindex'     => true,
				'autocomplete' => true,
			],
		]
	);
	echo '</div>';
}

/**
 * The same fields as REST arguments, for a route that takes the form.
 *
 * @return array<string, array<string, string>>
 */
function spam_guard_args(): array {
	return array_fill_keys( spam_guard_fields(), [ 'type' => 'string' ] );
}

/**
 * The ones that came with a request.
 *
 * One that did not come is left out, not passed on as blank: a blank trap box
 * is a person, and a missing one is the plugin's to go and find.
 *
 * @return array<string, string>
 */
function sent_spam_guard_fields( \WP_REST_Request $request ): array {
	$sent = [];

	foreach ( spam_guard_fields() as $field ) {
		$value = $request->get_param( $field );
		if ( null !== $value ) {
			$sent[ $field ] = (string) $value;
		}
	}

	return $sent;
}

/**
 * What to show the plugin: what somebody wrote, who they say they are, and
 * whatever of its own came back with it.
 *
 * @param string               $content Everything they wrote, as they wrote it.
 *                                      Cleaned up first, it has lost the links
 *                                      that give it away.
 * @param array<string, mixed> $data    The submission, with its name, its email
 *                                      and what sent_spam_guard_fields() gave.
 * @return array<string, string>
 */
function spam_fields( string $content, array $data ): array {
	return [
		'content' => $content,
		'author'  => (string) ( $data['name'] ?? '' ),
		'email'   => (string) ( $data['email'] ?? '' ),
	] + array_map( 'strval', array_intersect_key( $data, array_flip( spam_guard_fields() ) ) );
}

/**
 * Ask Onsite Spam Guard about a submission, if it is installed.
 *
 * Ask it last, once there is nothing left to send back to be put right. It
 * remembers what it has passed and refuses to see it again for a minute, so
 * somebody who fixed a wrong date and pressed Send again would be told they
 * were repeating themselves.
 *
 * Degrades to "allow" when the plugin is absent — the honeypot and the rate
 * limiter still apply, and failing closed would take the form offline on any
 * site that has not installed it.
 *
 * @param array<string, mixed> $fields  From spam_fields().
 * @param string               $context A name for the form. Every plugin's forms
 *                                      share one list, so it starts with pkit_.
 * @return true|\WP_Error
 */
function check_spam( array $fields, string $context ): bool|\WP_Error {
	if ( ! function_exists( 'simple_spam_shield_check' ) ) {
		return true;
	}

	// Signature is ( array $fields, string $context ) and it answers with
	// true or a WP_Error — never false.
	$result = simple_spam_shield_check( $fields, $context );

	return is_wp_error( $result ) ? $result : true;
}
