<?php
/**
 * Stands in for Onsite Spam Guard, which the test site does not have.
 *
 * Only loaded by the tests that need it, and those come after RequestsTest in
 * the alphabet, because that one tests a site without the plugin and a function
 * cannot be taken away again. It says yes to everything, until a test tells it
 * otherwise.
 *
 * @see simple_spam_shield_check() in onsite-spam-guard/includes/api.php
 */

declare(strict_types=1);

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-ins, kept together so they can be read together.

/** What the stand-in was asked, and what it should say next. */
final class SpamGuardStandIn {

	/** @var list<array{0: array<string, mixed>, 1: string}> */
	public static array $asked = [];

	/** Null lets everything through. */
	public static ?WP_Error $answer = null;

	public static function reset(): void {
		self::$asked  = [];
		self::$answer = null;
	}
}

if ( ! function_exists( 'simple_spam_shield_check' ) ) {
	/**
	 * @param array<string, mixed> $fields
	 * @return true|\WP_Error
	 */
	function simple_spam_shield_check( array $fields, string $context = 'custom' ) {
		SpamGuardStandIn::$asked[] = [ $fields, $context ];

		return SpamGuardStandIn::$answer ?? true;
	}
}

if ( ! function_exists( 'simple_spam_shield_field_markup' ) ) {
	/**
	 * @see \Simple_Spam_Shield\Core\Assets::field_markup()
	 */
	function simple_spam_shield_field_markup(): string {
		return '<div class="onsite-spam-guard-hp-wrap" aria-hidden="true"><label for="ossg_1a2b3c">Website</label><input type="text" name="ossg_1a2b3c" id="ossg_1a2b3c" value="" tabindex="-1" autocomplete="off"></div>'
			. '<input type="hidden" name="simple_spam_shield_form_loaded" value="1798749669.abc">'
			. '<input type="hidden" name="simple_spam_shield_behavioral_data" value="">';
	}
}
