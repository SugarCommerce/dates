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
