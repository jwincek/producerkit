<?php
/**
 * Dates and times as the owner typed them.
 *
 * An event's start, its doors and a pickup date are stored as the time on the
 * owner's own clock, with no zone attached: "2027-01-15T18:30" means half past
 * six where they are. PHP's strtotime() takes a bare time like that as UTC,
 * and wp_date() then moves it into the site's zone, so west of Greenwich the
 * pair prints a pickup date as the day before.
 */

declare(strict_types=1);

namespace ProducerKit\Core\LocalTime;

defined( 'ABSPATH' ) || exit;

/**
 * Read a stored local date or time. Null when there is nothing readable.
 */
function parse( string $value ): ?\DateTimeImmutable {
	$value = trim( $value );

	if ( '' === $value ) {
		return null;
	}

	try {
		return new \DateTimeImmutable( $value, wp_timezone() );
	} catch ( \Exception $e ) {
		return null;
	}
}

/**
 * Format a stored local date or time.
 *
 * Empty when there is nothing readable, so a caller never prints 1970.
 *
 * @param string $value  As stored: "2027-01-15" or "2027-01-15T18:30".
 * @param string $format A date() format, usually the site's own.
 */
function format( string $value, string $format ): string {
	$moment = parse( $value );

	return $moment ? (string) wp_date( $format, $moment->getTimestamp() ) : '';
}

/**
 * A time of day such as "13:00", in the format chosen under Settings → General.
 */
function clock( string $time ): string {
	// A day with no change of clocks.
	return format( '2000-01-01T' . $time, (string) get_option( 'time_format' ) );
}
