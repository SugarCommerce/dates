<?php
/**
 * Timestamp parsing and formatting.
 *
 * @package   SugarCommerce\Dates
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates;

/**
 * Reading and writing the timestamps an application stores.
 *
 * **Everything here is UTC.** Storing local times is the single most
 * expensive date mistake available: the value is ambiguous twice a year
 * when clocks go back, unorderable across a daylight-saving boundary,
 * and meaningless once the server moves or the business opens in a
 * second country. Store UTC, convert on the way out.
 *
 * @since 1.0.0
 */
final readonly class Timestamp {

	/**
	 * The format SQL-ish databases use, and the one worth storing.
	 */
	public const string SQL = 'Y-m-d H:i:s';

	/**
	 * ISO 8601, for APIs and JSON.
	 */
	public const string ISO = 'Y-m-d\TH:i:sP';

	/**
	 * Date only.
	 */
	public const string DATE = 'Y-m-d';

	/**
	 * Seconds in a day, as WordPress's DAY_IN_SECONDS: here so the class
	 * needs no WordPress to count in days.
	 */
	private const int DAY = 86400;

	/**
	 * Parse a stored timestamp as UTC.
	 *
	 * Bare date-time strings carry no zone, so a naive parse applies the
	 * server's — which silently shifts every value when the server moves
	 * or its configuration changes. UTC is assumed explicitly unless the
	 * string says otherwise -- whatever `date_default_timezone_set()` was
	 * last called with, which is the difference from `strtotime()`.
	 *
	 * The zero date, in any of its spellings (`0000-00-00`, with a time,
	 * with fractions of a second), means "no date" and is null. PHP reads
	 * `0000-00-00` as 30 November of the year minus one, which made a
	 * "never expires" column read as long expired.
	 *
	 * Lenient by design: anything `DateTimeImmutable` accepts is read,
	 * relative phrases such as `tomorrow` included. For a date typed by a
	 * person, use the strict {@see self::from_date()}.
	 *
	 * A string only. A Unix timestamp is an integer and goes through
	 * {@see self::at()} or {@see self::to_sql()}; digits in a string are
	 * read as a date (`'20260715'`) or not at all.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Stored value.
	 *
	 * @return \DateTimeImmutable|null Null when unparseable.
	 */
	public static function parse( string $value ): ?\DateTimeImmutable {
		$value = trim( $value );

		if ( '' === $value || str_starts_with( $value, '0000-00-00' ) ) {
			return null;
		}

		try {
			// A string with its own offset or zone keeps it; a bare one
			// is read as UTC rather than as server-local.
			$date = new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception ) {
			return null;
		}

		return $date->setTimezone( new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Parse to a Unix timestamp.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Stored value.
	 *
	 * @return int|null
	 */
	public static function to_unix( string $value ): ?int {
		return self::parse( $value )?->getTimestamp();
	}

	/**
	 * The current UTC time in storage format.
	 *
	 * @since 1.0.0
	 *
	 * @param Clock|null $clock Source of now.
	 *
	 * @return string
	 */
	public static function now( ?Clock $clock = null ): string {
		return ( $clock ?? new Clock() )->utc()->format( self::SQL );
	}

	/**
	 * The UTC moment so long before now, in storage format.
	 *
	 * The edge of a window a query or a clear-out compares a datetime
	 * column with -- "the last 30 days", "older than 90 days" -- in place of
	 * `gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )` written out
	 * where it is needed, which reads the real clock and so cannot be
	 * frozen by a test.
	 *
	 *   Timestamp::ago( 12 * HOUR_IN_SECONDS );  // '2026-07-15 02:30:00'
	 *
	 * For whole days, days_ago( 30 ) reads better.
	 *
	 * @since 1.0.0
	 *
	 * @param int        $seconds How long before now. Below nought is now.
	 * @param Clock|null $clock   Source of now.
	 *
	 * @return string
	 */
	public static function ago( int $seconds, ?Clock $clock = null ): string {
		return self::at( ( $clock ?? new Clock() )->now() - max( 0, $seconds ) );
	}

	/**
	 * The UTC moment so many days before now, in storage format: ago()
	 * counted in days, for "the last 30 days" and "older than 90 days".
	 *
	 *   Timestamp::days_ago( 30 );   // '2026-06-15 14:30:00'
	 *
	 * @since 1.0.0
	 *
	 * @param int        $days  How many days before now. Below nought is now.
	 * @param Clock|null $clock Source of now.
	 *
	 * @return string
	 */
	public static function days_ago( int $days, ?Clock $clock = null ): string {
		return self::ago( $days * self::DAY, $clock );
	}

	/**
	 * The UTC moment so long after now, in storage format: ago(), looking
	 * the other way.
	 *
	 * When something ends -- a rule that expires in an hour, a link good
	 * for a day -- or the far edge of a window that must take in this very
	 * second, in place of `gmdate( 'Y-m-d H:i:s', time() + $seconds )`
	 * written out where it is needed.
	 *
	 *   Timestamp::from_now( HOUR_IN_SECONDS );  // '2026-07-15 15:30:00'
	 *
	 * @since 1.0.0
	 *
	 * @param int        $seconds How long after now. Below nought is now.
	 * @param Clock|null $clock   Source of now.
	 *
	 * @return string
	 */
	public static function from_now( int $seconds, ?Clock $clock = null ): string {
		return self::at( ( $clock ?? new Clock() )->now() + max( 0, $seconds ) );
	}

	/**
	 * Format a stored timestamp for display in a timezone.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value    Stored UTC value.
	 * @param string $format   PHP date format.
	 * @param string $timezone Target timezone.
	 *
	 * @return string Empty when unparseable.
	 */
	public static function format( string $value, string $format = self::SQL, string $timezone = 'UTC' ): string {
		$date = self::parse( $value );

		if ( null === $date ) {
			return '';
		}

		return $date->setTimezone( self::zone( $timezone ) )->format( $format );
	}

	/**
	 * Convert to ISO 8601, for an API response.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Stored UTC value.
	 *
	 * @return string Empty when unparseable.
	 */
	public static function iso( string $value ): string {
		return self::format( $value, self::ISO );
	}

	/**
	 * Whether a stored timestamp is in the past.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $value Stored UTC value.
	 * @param Clock|null $clock Source of now.
	 *
	 * @return bool False when unparseable, so a bad value never reads as
	 *              expired.
	 */
	public static function is_past( string $value, ?Clock $clock = null ): bool {
		$unix = self::to_unix( $value );

		return null !== $unix && $unix < ( $clock ?? new Clock() )->now();
	}

	/**
	 * Whether a stored timestamp is in the future.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $value Stored UTC value.
	 * @param Clock|null $clock Source of now.
	 *
	 * @return bool
	 */
	public static function is_future( string $value, ?Clock $clock = null ): bool {
		$unix = self::to_unix( $value );

		return null !== $unix && $unix > ( $clock ?? new Clock() )->now();
	}

	/* ─── Typed dates ───────────────────────────────────────────────── */

	/**
	 * Midnight at the start of a typed `Y-m-d` date, as Unix time.
	 *
	 * Strict, because a date typed into a form by hand is exactly where a
	 * lenient parse does damage. `DateTimeImmutable` reads `2026-02-30` as
	 * 2 March and "next friday" as whatever Friday comes next, and neither
	 * is an error a person would see -- the value is quietly a different
	 * day. So the parse is round-tripped: a date that does not print back
	 * as what was typed is no date at all.
	 *
	 *   Timestamp::from_date( '2026-07-15' );                  // 1784073600
	 *   Timestamp::from_date( '2026-07-15', 'Europe/Dublin' ); // an hour earlier
	 *   Timestamp::from_date( '2026-02-30' );                  // null
	 *
	 * @since 1.0.0
	 *
	 * @param string $value    A date as `YYYY-MM-DD`. Surrounding space is
	 *                         ignored.
	 * @param string $timezone The zone whose midnight is meant. An unknown
	 *                         zone is read as UTC, as format() does.
	 *
	 * @return int|null Null when the value is not a real calendar date.
	 */
	public static function from_date( string $value, string $timezone = 'UTC' ): ?int {
		return self::day( $value, $timezone )?->getTimestamp();
	}

	/**
	 * Whether a value is a moment written as a date column holds one,
	 * `2026-10-01 14:30:00`, and one the calendar has.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value What was given.
	 *
	 * @return bool
	 */
	public static function is_sql( string $value ): bool {
		return 1 === preg_match( '/^(\S+) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $value, $parts ) && Calendar::is_day( $parts[1] );
	}

	/**
	 * The last second of a typed `Y-m-d` date, as Unix time.
	 *
	 * For an inclusive "until 31 March": a deadline stored as midnight at
	 * the start of the day ends a day early. Computed as the next midnight
	 * less one second and not as start + 86399, because a day in a zone
	 * with daylight saving is 23 or 25 hours long twice a year.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value    A date as `YYYY-MM-DD`.
	 * @param string $timezone The zone whose day is meant.
	 *
	 * @return int|null Null when the value is not a real calendar date.
	 */
	public static function end_of_day( string $value, string $timezone = 'UTC' ): ?int {
		$day = self::day( $value, $timezone );

		// Set back to midnight: where the clocks go forward at midnight that
		// day starts at 01:00, and a day added to it is 01:00 of the next.
		return null === $day ? null : $day->modify( '+1 day' )->setTime( 0, 0 )->getTimestamp() - 1;
	}

	/**
	 * A typed `Y-m-d` date as the UTC datetime to store, in one step.
	 *
	 * What a date input's value becomes on its way into a datetime column:
	 * the first second of the day, or -- for an inclusive "until the 5th"
	 * -- the last. Strict as {@see self::from_date()} is, so anything that
	 * is not a real day, or not a string or number at all, is `$empty`.
	 *
	 *   Timestamp::date_to_sql( '2026-07-15' );          // '2026-07-15 00:00:00'
	 *   Timestamp::date_to_sql( '2026-07-15', 'end' );   // '2026-07-15 23:59:59'
	 *   Timestamp::date_to_sql( '2026-02-30' );          // '0000-00-00 00:00:00'
	 *   Timestamp::date_to_sql( $typed, 'end', '', 'Europe/Dublin' );
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $date     What was typed or submitted.
	 * @param string $edge     `start` for the first second of the day, `end`
	 *                         for the last. Anything else is `start`.
	 * @param string $empty    What to answer for no date. The zero date by
	 *                         default, which is what a datetime column that
	 *                         cannot be null holds for one.
	 * @param string $timezone The zone whose day is meant.
	 *
	 * @return string `Y-m-d H:i:s` in UTC, or `$empty`.
	 */
	public static function date_to_sql( mixed $date, string $edge = 'start', string $empty = self::ZERO, string $timezone = 'UTC' ): string {
		$date = is_scalar( $date ) ? (string) $date : '';
		$unix = 'end' === $edge ? self::end_of_day( $date, $timezone ) : self::from_date( $date, $timezone );

		return null === $unix ? $empty : self::at( $unix );
	}

	/**
	 * A date written the way a language writes one: "5. Oktober 2026".
	 *
	 * The long date style, without a time, from ICU. For a WordPress
	 * screen {@see Site::format()} is the one to use -- it follows the
	 * site's own format and translations; this is for a locale that is not
	 * the site's, such as a buyer's.
	 *
	 * Needs ext-intl. Without it -- or for a locale ICU cannot format --
	 * the fallback format is used, which defaults to ISO 8601 because
	 * every reader can parse that, whatever language they read.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $timestamp Unix time.
	 * @param string $locale    Locale tag, `pt-BR` or `pt_BR`.
	 * @param string $timezone  Zone to show the date in.
	 * @param string $fallback  PHP date format used without intl.
	 *
	 * @return string
	 */
	public static function format_localized( int $timestamp, string $locale, string $timezone = 'UTC', string $fallback = self::DATE ): string {
		$zone = self::zone( $timezone );

		if ( class_exists( \IntlDateFormatter::class ) ) {
			try {
				$formatter = new \IntlDateFormatter(
					str_replace( '-', '_', trim( $locale ) ),
					\IntlDateFormatter::LONG,
					\IntlDateFormatter::NONE,
					$zone->getName()
				);
				$formatted = $formatter->format( $timestamp );

				if ( false !== $formatted && '' !== $formatted ) {
					return $formatted;
				}
			} catch ( \Throwable ) {
				// An unusable locale falls through to the plain format.
				unset( $formatter );
			}
		}

		return ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone )->format( $fallback );
	}

	/**
	 * A typed date as midnight in a zone, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value    `YYYY-MM-DD`.
	 * @param string $timezone Zone name.
	 *
	 * @return \DateTimeImmutable|null
	 */
	private static function day( string $value, string $timezone ): ?\DateTimeImmutable {
		$value = trim( $value );
		$date  = \DateTimeImmutable::createFromFormat( '!' . self::DATE, $value, self::zone( $timezone ) );

		return false !== $date && $date->format( self::DATE ) === $value ? $date : null;
	}

	/**
	 * A timezone by name, UTC when the name is not one.
	 *
	 * The name is often a visitor's own, so every way it can be wrong is
	 * UTC. A null byte in it is a ValueError rather than an Exception, and
	 * slipped past a catch of Exception alone as a fatal error.
	 *
	 * @since 1.0.0
	 *
	 * @param string $timezone Zone name.
	 *
	 * @return \DateTimeZone
	 */
	private static function zone( string $timezone ): \DateTimeZone {
		try {
			return new \DateTimeZone( $timezone );
		} catch ( \Exception | \ValueError ) {
			return new \DateTimeZone( 'UTC' );
		}
	}

	/**
	 * The zero date: what MySQL and WordPress write for "no date".
	 *
	 * @since 1.0.0
	 */
	public const string ZERO = '0000-00-00 00:00:00';

	/**
	 * A Unix timestamp, formatted.
	 *
	 * For the timestamps code has as integers -- `time() + $ttl`, a token's
	 * `exp`, what an API sent -- where format() would want a string first.
	 *
	 *   Timestamp::at( time() + 3600 );                          // '2026-08-01 14:00:00'
	 *   Timestamp::at( $expires, 'j M Y H:i T', 'Europe/Dublin' );
	 *
	 * @since 1.0.0
	 *
	 * @param int    $unix     Seconds since the epoch.
	 * @param string $format   PHP date format.
	 * @param string $timezone Target timezone; an unknown one falls back to UTC.
	 *
	 * @return string
	 */
	public static function at( int $unix, string $format = self::SQL, string $timezone = 'UTC' ): string {
		return ( new \DateTimeImmutable( '@' . $unix ) )->setTimezone( self::zone( $timezone ) )->format( $format );
	}

	/**
	 * Whether a value holds no date.
	 *
	 * Null, an empty string and the zero date -- with or without its time,
	 * because a date column's is `0000-00-00` -- are all "no date". The
	 * zero date is the one that catches people: it is a non-empty string,
	 * so `empty()` says there is a date, and strtotime() turns it into
	 * November of the year minus one.
	 *
	 * By type: a string is a stored or typed date, and holds one unless it
	 * is blank or the zero date (whether it can be READ is parse()'s
	 * question -- `'banana'` is not empty, it is wrong). An integer is a
	 * Unix timestamp, and nought or less is no date: nothing this is for
	 * happened in 1970. A DateTime always holds a date. Anything else --
	 * null, a boolean, a float, an array -- holds none.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value A stored or submitted value.
	 *
	 * @return bool
	 */
	public static function is_empty( mixed $value ): bool {
		if ( $value instanceof \DateTimeInterface ) {
			return false;
		}

		if ( is_int( $value ) ) {
			return $value <= 0;
		}

		if ( ! is_string( $value ) ) {
			return true;
		}

		$value = trim( $value );

		return '' === $value || str_starts_with( $value, '0000-00-00' );
	}

	/**
	 * Whatever code has to hand, as the UTC datetime to store.
	 *
	 * A DateTime of any zone, a Unix timestamp as an integer, or a string
	 * parse() can read -- `2026-07-15 14:30:00`, an ISO 8601 date with its
	 * offset, `tomorrow`. Null for anything that holds no date
	 * ({@see self::is_empty()}) and for anything that is not one; what
	 * "no date" is written as -- null, the zero date -- is the caller's to
	 * say.
	 *
	 * Only an integer is a timestamp. Digits in a string are read as a date,
	 * as they always were: `'20260715'` is the fifteenth of July.
	 *
	 *   Timestamp::to_sql( new DateTime( '2026-07-15 15:30', $dublin ) ); // '2026-07-15 14:30:00'
	 *   Timestamp::to_sql( 1784125800 );                                  // '2026-07-15 14:30:00'
	 *   Timestamp::to_sql( '0000-00-00 00:00:00' ) ?? Timestamp::ZERO;
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value The moment.
	 *
	 * @return string|null `Y-m-d H:i:s` in UTC, or null.
	 */
	public static function to_sql( mixed $value ): ?string {
		if ( self::is_empty( $value ) ) {
			return null;
		}

		if ( $value instanceof \DateTimeInterface ) {
			return self::at( $value->getTimestamp() );
		}

		if ( is_int( $value ) ) {
			return self::at( $value );
		}

		return self::parse( (string) $value )?->format( self::SQL );
	}

	/**
	 * Whatever code has to hand, as a datetime column keeps it.
	 *
	 * {@see self::to_sql()}, with "no date" written as `$empty` (the zero
	 * date by default, what a datetime column that cannot be null holds)
	 * rather than null, and MySQL's `CURRENT_TIMESTAMP` -- in any case --
	 * passed through as itself, because a database layer writes that
	 * unquoted and it means "now" at the moment of the write.
	 *
	 *   Timestamp::to_column( '2026-07-15T15:30:00+01:00' ); // '2026-07-15 14:30:00'
	 *   Timestamp::to_column( 'banana' );                    // '0000-00-00 00:00:00'
	 *   Timestamp::to_column( 'current_timestamp' );         // 'CURRENT_TIMESTAMP'
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $value The moment.
	 * @param string $empty What to answer for no date, or for one that
	 *                      cannot be read.
	 *
	 * @return string `Y-m-d H:i:s` in UTC, `CURRENT_TIMESTAMP`, or `$empty`.
	 */
	public static function to_column( mixed $value, string $empty = self::ZERO ): string {
		if ( is_string( $value ) && 'CURRENT_TIMESTAMP' === strtoupper( $value ) ) {
			return 'CURRENT_TIMESTAMP';
		}

		return self::to_sql( $value ) ?? $empty;
	}
}
