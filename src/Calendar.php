<?php
/**
 * Calendar arithmetic.
 *
 * @package   SugarCommerce\Dates
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates;

/**
 * Adding days, weeks, months and years the way a person counts them.
 *
 * A licence bought on 31 January for a month runs to 28 February -- not to
 * 3 March, which is what PHP's `modify( '+1 month' )` and `strtotime()`
 * say, because they roll 31 February over into the next month. A renewal,
 * an expiry or a trial end that drifts by three days a year is a support
 * ticket; this clamps to the last day of the shorter month instead.
 *
 * **The calendar is counted in a timezone.** Whether it is still 31
 * January depends on where you are: 23:30 UTC on the 31st is already 1
 * February in Sydney. A date passed as an object is counted in its own
 * zone; a stored string is read as UTC, as {@see Timestamp::parse()}
 * reads it. Name a zone to count in that zone's calendar instead -- the
 * site's, for a customer-facing date.
 *
 * **A calendar day on its own** -- a `Y-m-d` with no time, such as the
 * last day a download may be taken -- is a day, not a moment. normalise()
 * reads one strictly, today() and has_passed() hold it against the site's
 * calendar, earlier() picks between two, and format() shows one without
 * moving it to the day before west of UTC.
 *
 * @since 1.1.0
 */
final readonly class Calendar {

	/**
	 * The units add() knows, against how many months or days one is.
	 *
	 * @since 1.1.0
	 *
	 * @var array<string, array{0: string, 1: int}>
	 */
	private const array UNITS = array(
		'day'   => array( 'days', 1 ),
		'week'  => array( 'days', 7 ),
		'month' => array( 'months', 1 ),
		'year'  => array( 'months', 12 ),
	);

	/**
	 * The most of any unit added at once: well past any calendar a shop
	 * keeps, and far from an integer overflow.
	 *
	 * @since 1.1.0
	 */
	private const int MAX_AMOUNT = 1000000;

	/**
	 * A date moved on (or back) by days, weeks, months or years.
	 *
	 *   Calendar::add( '2026-01-31 10:00:00', 1, 'month' );   // 2026-02-28 10:00:00 UTC
	 *   Calendar::add( '2028-01-31', 1, 'month' );            // 2028-02-29, a leap year
	 *   Calendar::add( '2028-02-29', 1, 'year' );             // 2029-02-28
	 *   Calendar::add( '2026-03-31', -1, 'month' );           // 2026-02-28
	 *   Calendar::add( $order_date, 1, 'year', wp_timezone_string() );
	 *
	 * Months and years land on the same day of the month, or the last day
	 * of a month too short to have it. Days and weeks are calendar days:
	 * the time of day is kept across a daylight-saving change, so a day is
	 * 23 or 25 hours twice a year. A time of day the clocks skip in the new
	 * date moves forward an hour, as PHP moves it.
	 *
	 * @since 1.1.0
	 *
	 * @param \DateTimeInterface|string $date     The date to move: an object, or a
	 *                                            stored UTC string as Timestamp reads.
	 * @param int                       $amount   How many units; below nought goes back.
	 * @param string                    $unit     'day', 'week', 'month' or 'year',
	 *                                            singular or plural, in any case.
	 * @param string|null               $timezone The zone whose calendar is counted;
	 *                                            null for the date's own (UTC for a
	 *                                            string). An unknown zone is UTC.
	 *
	 * @return \DateTimeImmutable|null The new date, in the zone it was counted in.
	 *                                 Null for a string that is no date, a unit not
	 *                                 above, more than a million units, or a year
	 *                                 outside 1 to 9999.
	 */
	public static function add( \DateTimeInterface|string $date, int $amount, string $unit, ?string $timezone = null ): ?\DateTimeImmutable {
		$unit = rtrim( strtolower( trim( $unit ) ), 's' );

		if ( ! isset( self::UNITS[ $unit ] ) || abs( $amount ) > self::MAX_AMOUNT ) {
			return null;
		}

		$from = is_string( $date ) ? Timestamp::parse( $date ) : \DateTimeImmutable::createFromInterface( $date );

		if ( null === $from ) {
			return null;
		}

		if ( null !== $timezone ) {
			$from = $from->setTimezone( self::zone( $timezone ) );
		}

		[ $kind, $size ] = self::UNITS[ $unit ];

		$moved = 'days' === $kind
			? $from->modify( sprintf( '%+d days', $amount * $size ) )
			: self::add_months( $from, $amount * $size );

		$year = (int) $moved->format( 'Y' );

		return $year >= 1 && $year <= 9999 ? $moved : null;
	}

	/**
	 * A calendar day somebody typed or sent, checked strictly.
	 *
	 * For a date with no time of day -- an expiry, a cut-off -- taken
	 * from a form, a REST field or meta. Strict, as
	 * {@see Timestamp::from_date()} is: `2027-02-30` is not quietly
	 * 2 March, and "next friday" is not whatever Friday comes next. Blank
	 * is told apart from wrong, so a caller can clear a value on one and
	 * refuse the other.
	 *
	 *   Calendar::normalise( ' 2027-03-31 ' ); // '2027-03-31'
	 *   Calendar::normalise( '' );             // '' -- no date
	 *   Calendar::normalise( null );           // ''
	 *   Calendar::normalise( '2027-02-30' );   // null -- not a day
	 *   Calendar::normalise( 20270331 );       // null -- not a string
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $value `YYYY-MM-DD`, surrounding space ignored; empty
	 *                     or null for no date.
	 *
	 * @return string|null The date, '' for none, or null when it is not a
	 *                     real calendar day or not a string at all.
	 */
	public static function normalise( mixed $value ): ?string {
		if ( null === $value ) {
			return '';
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		return null === Timestamp::from_date( $value ) ? null : $value;
	}

	/**
	 * Whether a value is a day the calendar has, written `YYYY-MM-DD` and
	 * nothing else.
	 *
	 * For a value that has to be one already -- a column, a query's
	 * argument. What somebody typed goes through {@see self::normalise()},
	 * which forgives the space around it and tells blank from wrong.
	 *
	 *   Calendar::is_day( '2026-10-01' );          // true
	 *   Calendar::is_day( '2026-02-30' );          // false
	 *   Calendar::is_day( '2026-10-01 10:00:00' ); // false
	 *
	 * @since 1.1.0
	 *
	 * @param string $value What was given.
	 *
	 * @return bool
	 */
	public static function is_day( string $value ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * The day a stored date or moment is on, as it is written: no timezone
	 * is applied.
	 *
	 *   Calendar::day_of( '2026-10-01 23:30:00' ); // '2026-10-01'
	 *   Calendar::day_of( '0000-00-00 00:00:00' ); // ''
	 *
	 * @since 1.1.0
	 *
	 * @param string $date A day, or a moment that starts with one.
	 *
	 * @return string `Y-m-d`; '' for anything else, the zero date included.
	 */
	public static function day_of( string $date ): string {
		$day = substr( $date, 0, 10 );

		return self::is_day( $day ) && 1 !== preg_match( '/^\d/', substr( $date, 10 ) ) ? $day : '';
	}

	/**
	 * Today's date on the site's calendar.
	 *
	 * The site's timezone, not UTC's and not the server's: at 20:00 on
	 * 14 July in New York it is already 15 July in UTC, and a day that
	 * ends "today" must not end five hours early. Read from {@see Clock},
	 * so a test can stop it.
	 *
	 *   Calendar::today();                                   // '2026-07-15'
	 *   Calendar::today( Clock::frozen( '2026-07-15 02:00:00' ) );
	 *
	 * @since 1.1.0
	 *
	 * @param Clock|null $clock Source of now; null for the real clock.
	 *
	 * @return string `Y-m-d`.
	 */
	public static function today( ?Clock $clock = null ): string {
		return ( $clock ?? new Clock() )->local( Site::timezone() )->format( 'Y-m-d' );
	}

	/**
	 * Whether a calendar day is over on the site's calendar.
	 *
	 * The day itself still counts: a date of today has not passed until
	 * the site's midnight. Days compare as text, `Y-m-d` sorting the way
	 * the calendar does.
	 *
	 *   Calendar::has_passed( '2026-07-14' ); // true on the 15th
	 *   Calendar::has_passed( '2026-07-15' ); // false all of the 15th
	 *
	 * @since 1.1.0
	 *
	 * @param string     $date  `Y-m-d`.
	 * @param Clock|null $clock Source of now; null for the real clock.
	 *
	 * @return bool True from the day after the date. False for '' or a
	 *              value that is no date, so a bad value never reads as
	 *              over.
	 */
	public static function has_passed( string $date, ?Clock $clock = null ): bool {
		$date = self::normalise( $date );

		return null !== $date && '' !== $date && $date < self::today( $clock );
	}

	/**
	 * The earlier of two calendar days.
	 *
	 * For capping a date already worked out -- an expiry counted from the
	 * purchase -- at a fixed one. The first may be a stored datetime; only
	 * its day is compared. Blank, null or the zero date is no date, so the
	 * second wins.
	 *
	 *   Calendar::earlier( '2027-05-01 00:00:00', '2027-03-31' ); // '2027-03-31'
	 *   Calendar::earlier( '2027-01-10', '2027-03-31' );          // '2027-01-10'
	 *   Calendar::earlier( null, '2027-03-31' );                  // '2027-03-31'
	 *   Calendar::earlier( '0000-00-00 00:00:00', '2027-03-31' ); // '2027-03-31'
	 *
	 * @since 1.1.0
	 *
	 * @param string|null $first  `Y-m-d`, a time after it ignored; or empty.
	 * @param string      $second `Y-m-d`.
	 *
	 * @return string `Y-m-d`.
	 */
	public static function earlier( ?string $first, string $second ): string {
		$first = substr( (string) $first, 0, 10 );

		if ( '' === $first || str_starts_with( $first, '0000' ) ) {
			return $second;
		}

		return min( $first, $second );
	}

	/**
	 * A calendar day in the site's date format.
	 *
	 * Read and written in UTC, because the value is a day and not a moment.
	 * {@see Site::format()} reads its value as a UTC moment and shows it in
	 * the site's zone, which is right for an order placed at 23:00 UTC and
	 * wrong here: the UTC midnight of 31 March is still 30 March anywhere
	 * west of Greenwich. Month and day names are translated, through
	 * wp_date().
	 *
	 *   Calendar::format( '2027-03-31' );          // 'March 31, 2027'
	 *   Calendar::format( '2027-03-31', 'j M' );   // '31 Mar'
	 *
	 * @since 1.1.0
	 *
	 * @param string      $date   `Y-m-d`.
	 * @param string|null $format A date format, or null for the site's.
	 *
	 * @return string The day, or '' for none or a value that is no date.
	 */
	public static function format( string $date, ?string $format = null ): string {
		$unix = Timestamp::from_date( $date );

		if ( null === $unix ) {
			return '';
		}

		$format ??= (string) get_option( 'date_format', 'F j, Y' );

		return (string) wp_date( $format, $unix, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Months added, the day clamped to the end of a shorter month.
	 *
	 * @since 1.1.0
	 *
	 * @param \DateTimeImmutable $from   The date.
	 * @param int                $months How many months; below nought goes back.
	 *
	 * @return \DateTimeImmutable
	 */
	private static function add_months( \DateTimeImmutable $from, int $months ): \DateTimeImmutable {
		// Counted from year 0, month 0, so going back across a year is the
		// same sum as going forward.
		$index = ( (int) $from->format( 'Y' ) * 12 ) + (int) $from->format( 'n' ) - 1 + $months;
		$year  = intdiv( $index, 12 );
		$month = ( $index % 12 ) + 1;

		// The first of the month always exists; its length says how far
		// the day can go.
		$first = $from->setDate( $year, $month, 1 );
		$day   = min( (int) $from->format( 'j' ), (int) $first->format( 't' ) );

		return $from->setDate( $year, $month, $day );
	}

	/**
	 * A timezone by name, UTC when the name is not one.
	 *
	 * A null byte in a name is a ValueError rather than an Exception, so
	 * both are caught, as Timestamp does.
	 *
	 * @since 1.1.0
	 *
	 * @param string $timezone The name.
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
}
