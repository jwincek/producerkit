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

if ( ! function_exists( 'simple_spam_shield_check' ) ) {
	/**
	 * @param array<string, mixed> $fields
	 * @return true|\WP_Error
	 */
	function simple_spam_shield_check( array $fields, string $context = 'custom' ) {
		SpamGuardHandoffTest::$asked[] = [ $fields, $context ];

		return SpamGuardHandoffTest::$answer ?? true;
	}
}
