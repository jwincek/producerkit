<?php
/**
 * When an event is, when it is over, and how to say so.
 *
 * Most events are an evening. An exhibition is a month, and for that month it
 * is neither upcoming in the plain sense nor past, so nothing here asks only
 * when an event starts.
 */

declare(strict_types=1);

namespace ProducerKit\Core\EventTimes;

use ProducerKit\Core\LocalTime;

defined( 'ABSPATH' ) || exit;

const START = '_pkit_start_datetime';
const END   = '_pkit_end_datetime';

/**
 * What the editor saves when a date is chosen and a time is not: the first
 * minute of the day to start, the last to end. Neither is a time anybody
 * picked, so neither is shown.
 */
const NO_START_TIME = '00:00';
const NO_END_TIME   = '23:59';

/**
 * The moment an event is over.
 *
 * With no end given, that is midnight at the close of the day it starts: a
 * talk at seven is still on at five past. An end typed before the start can't
 * be right, so the event is over once it has started.
 *
 * upcoming_query() and past_query() are this same rule in SQL. Change one and
 * the lists disagree with everything else.
 */
function ends_at( int $event_id ): ?\DateTimeImmutable {
	$start = LocalTime\parse( (string) get_post_meta( $event_id, START, true ) );
	$end   = LocalTime\parse( (string) get_post_meta( $event_id, END, true ) );

	if ( ! $start ) {
		return null;
	}

	return $end ? max( $start, $end ) : $start->modify( 'tomorrow' );
}

/**
 * Whether an event has finished. One with no start date never has.
 */
function is_over( int $event_id ): bool {
	$ends = ends_at( $event_id );

	return null !== $ends && $ends <= current_datetime();
}

/**
 * Meta query for events that aren't over: on now, or still to come.
 *
 * The "starts" clause is named so that a query can be ordered by it.
 *
 * @return array<int|string, mixed>
 */
function upcoming_query(): array {
	return [
		'relation' => 'AND',
		'starts'   => has_start(),
		[
			'relation' => 'OR',
			compare( START, '>', now() ),
			compare( END, '>', now() ),
			[
				'relation' => 'AND',
				compare( START, '>=', today() ),
				has_no_end(),
			],
		],
	];
}

/**
 * Meta query for events that are over. Everything upcoming_query() leaves out,
 * apart from events with no start date, which are in neither.
 *
 * @return array<int|string, mixed>
 */
function past_query(): array {
	return [
		'relation' => 'AND',
		'starts'   => has_start(),
		compare( START, '<=', now() ),
		[
			'relation' => 'OR',
			compare( END, '<=', now() ),
			[
				'relation' => 'AND',
				compare( START, '<', today() ),
				has_no_end(),
			],
		],
	];
}

/**
 * How to say when an event is.
 *
 * `date` and `time` go together on a card. An event of several days has no
 * `time`: its first morning and last evening are not hours anybody can visit
 * by, and "10:00 am – 5:00 pm" under a month of dates reads as though they
 * were. `starts` and `ends` give both in full, for the event's own page, and
 * are empty unless it runs for days.
 *
 * @param string $start As stored, e.g. "2027-01-09T18:00:00".
 * @param string $end   As stored, or empty.
 * @return array{date: string, time: string, starts: string, ends: string}
 */
function describe( string $start, string $end ): array {
	$from = LocalTime\parse( $start );
	$to   = LocalTime\parse( $end );
	$when = [
		'date'   => '',
		'time'   => '',
		'starts' => '',
		'ends'   => '',
	];

	if ( ! $from ) {
		return $when;
	}

	if ( $to && $to <= $from ) {
		$to = null;
	}

	if ( $to && runs_for_days( $from, $to ) ) {
		$when['date']   = date_range( $from, $to );
		$when['starts'] = in_full( $from, NO_START_TIME );
		$when['ends']   = in_full( $to, NO_END_TIME );

		return $when;
	}

	$when['date'] = is_this_year( $from )
		/* translators: Date of an event this year, such as "Saturday, January 9". See https://www.php.net/manual/datetime.format.php. */
		? on( $from, __( 'l, F j', 'producerkit' ) )
		: on( $from, full_date_format() );

	$when['time'] = implode(
		' – ',
		array_filter( [ time_of( $from, NO_START_TIME ), $to ? time_of( $to, NO_END_TIME ) : '' ] )
	);

	return $when;
}

/**
 * When an event is, on one line and for reading later: "Saturday, January 9,
 * 2027, 6:00 pm – 9:00 pm". An email is still in the inbox next year, so the
 * year is always there, unlike on a card.
 */
function in_words( int $event_id ): string {
	$from = LocalTime\parse( (string) get_post_meta( $event_id, START, true ) );
	$when = describe(
		(string) get_post_meta( $event_id, START, true ),
		(string) get_post_meta( $event_id, END, true )
	);

	if ( ! $from ) {
		return '';
	}

	return '' !== $when['starts']
		? "{$when['starts']} – {$when['ends']}"
		: implode( ', ', array_filter( [ on( $from, full_date_format() ), $when['time'] ] ) );
}

/**
 * The dates alone, short enough for a table: "Jan 9 – Feb 6, 2027".
 */
function short_dates( string $start, string $end ): string {
	$from = LocalTime\parse( $start );
	$to   = LocalTime\parse( $end );

	if ( ! $from ) {
		return '';
	}

	/* translators: Short date in a table, such as "Jan 9, 2027". See https://www.php.net/manual/datetime.format.php. */
	$with_year = __( 'M j, Y', 'producerkit' );

	if ( ! $to || $to <= $from || ! runs_for_days( $from, $to ) ) {
		return on( $from, $with_year );
	}

	/* translators: Short date without its year, such as "Jan 9". See https://www.php.net/manual/datetime.format.php. */
	$first = $from->format( 'Y' ) === $to->format( 'Y' ) ? __( 'M j', 'producerkit' ) : $with_year;

	return on( $from, $first ) . ' – ' . on( $to, $with_year );
}

/**
 * Whether this is more than one sitting.
 *
 * A party from eight until one ends on another date and is still one evening,
 * so an end before six in the morning belongs to the night before.
 */
function runs_for_days( \DateTimeImmutable $from, \DateTimeImmutable $to ): bool {
	return $to->modify( '-6 hours' )->format( 'Y-m-d' ) > $from->format( 'Y-m-d' );
}

/**
 * "January 9 – February 6", with a year only where it is needed.
 */
function date_range( \DateTimeImmutable $from, \DateTimeImmutable $to ): string {
	/* translators: First or last day of an event this year, such as "January 9". See https://www.php.net/manual/datetime.format.php. */
	$day = __( 'F j', 'producerkit' );
	/* translators: First or last day of an event in another year, such as "January 9, 2027". See https://www.php.net/manual/datetime.format.php. */
	$with_year = __( 'F j, Y', 'producerkit' );

	$same_year = $from->format( 'Y' ) === $to->format( 'Y' );

	return on( $from, $same_year ? $day : $with_year )
		. ' – '
		. on( $to, $same_year && is_this_year( $to ) ? $day : $with_year );
}

/**
 * Date and time together: "Saturday, January 9, 2027, 6:00 pm".
 */
function in_full( \DateTimeImmutable $moment, string $unset ): string {
	return implode( ', ', array_filter( [ on( $moment, full_date_format() ), time_of( $moment, $unset ) ] ) );
}

function full_date_format(): string {
	/* translators: Date of an event with its year, such as "Saturday, January 9, 2027". See https://www.php.net/manual/datetime.format.php. */
	return __( 'l, F j, Y', 'producerkit' );
}

/**
 * The time in the site's own format, or nothing if none was chosen.
 */
function time_of( \DateTimeImmutable $moment, string $unset ): string {
	return $unset === $moment->format( 'H:i' ) ? '' : on( $moment, (string) get_option( 'time_format' ) );
}

function on( \DateTimeImmutable $moment, string $format ): string {
	return (string) wp_date( $format, $moment->getTimestamp() );
}

function is_this_year( \DateTimeImmutable $moment ): bool {
	return current_time( 'Y' ) === $moment->format( 'Y' );
}

/**
 * Now, as events are stored: the owner's clock, with no zone attached.
 */
function now(): string {
	return current_time( 'mysql' );
}

function today(): string {
	return current_time( 'Y-m-d' ) . ' 00:00:00';
}

/** @return array<string, string> */
function has_start(): array {
	return [
		'key'     => START,
		'value'   => '',
		'compare' => '!=',
	];
}

/** @return array<int|string, mixed> */
function has_no_end(): array {
	return [
		'relation' => 'OR',
		[
			'key'     => END,
			'compare' => 'NOT EXISTS',
		],
		[
			'key'   => END,
			'value' => '',
		],
	];
}

/** @return array<string, string> */
function compare( string $key, string $operator, string $moment ): array {
	return [
		'key'     => $key,
		'value'   => $moment,
		'compare' => $operator,
		'type'    => 'DATETIME',
	];
}
