<?php
/**
 * Calendar arithmetic tests.
 *
 * @package   SugarCommerce\Dates
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.1.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Dates\Calendar;

/**
 * Month ends, leap days and the zone the calendar is counted in.
 */
final class CalendarTest extends TestCase {

	/**
	 * A stored UTC date moved by each unit.
	 *
	 * @param string $from     Stored UTC date.
	 * @param int    $amount   How many.
	 * @param string $unit     The unit.
	 * @param string $expected The result, as `Y-m-d H:i:s`.
	 */
	#[DataProvider( 'sums' )]
	public function test_add( string $from, int $amount, string $unit, string $expected ): void {
		$date = Calendar::add( $from, $amount, $unit );

		$this->assertNotNull( $date );
		$this->assertSame( $expected, $date->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 'UTC', $date->getTimezone()->getName() );
	}

	/**
	 * @return array<string, array{0: string, 1: int, 2: string, 3: string}>
	 */
	public static function sums(): array {
		return array(
			'a day'                    => array( '2026-07-15 14:30:00', 1, 'day', '2026-07-16 14:30:00' ),
			'days across a month'      => array( '2026-01-30 09:00:00', 3, 'days', '2026-02-02 09:00:00' ),
			'weeks'                    => array( '2026-07-15 14:30:00', 2, 'weeks', '2026-07-29 14:30:00' ),
			'a month'                  => array( '2026-07-15 14:30:00', 1, 'month', '2026-08-15 14:30:00' ),
			'31 Jan + 1 month'         => array( '2026-01-31 10:00:00', 1, 'month', '2026-02-28 10:00:00' ),
			'31 Jan + 1 month, leap'   => array( '2028-01-31 10:00:00', 1, 'month', '2028-02-29 10:00:00' ),
			'31 Jan + 2 months'        => array( '2026-01-31 10:00:00', 2, 'months', '2026-03-31 10:00:00' ),
			'31 Mar + 1 month'         => array( '2026-03-31 00:00:00', 1, 'month', '2026-04-30 00:00:00' ),
			'across a year'            => array( '2026-11-30 00:00:00', 3, 'months', '2027-02-28 00:00:00' ),
			'31 Mar - 1 month'         => array( '2026-03-31 00:00:00', -1, 'month', '2026-02-28 00:00:00' ),
			'back across a year'       => array( '2026-01-15 00:00:00', -2, 'months', '2025-11-15 00:00:00' ),
			'29 Feb + 1 year'          => array( '2028-02-29 12:00:00', 1, 'year', '2029-02-28 12:00:00' ),
			'29 Feb + 4 years'         => array( '2028-02-29 12:00:00', 4, 'years', '2032-02-29 12:00:00' ),
			'a year back'              => array( '2026-07-15 00:00:00', -1, 'year', '2025-07-15 00:00:00' ),
			'nothing'                  => array( '2026-07-15 14:30:00', 0, 'month', '2026-07-15 14:30:00' ),
			'unit in capitals'         => array( '2026-07-15 14:30:00', 1, ' Months ', '2026-08-15 14:30:00' ),
			'a date with no time'      => array( '2026-01-31', 1, 'month', '2026-02-28 00:00:00' ),
		);
	}

	/**
	 * Nonsense is null, never a date somewhere else.
	 */
	public function test_nonsense_is_null(): void {
		$this->assertNull( Calendar::add( 'not a date', 1, 'day' ) );
		$this->assertNull( Calendar::add( '', 1, 'day' ) );
		$this->assertNull( Calendar::add( '0000-00-00 00:00:00', 1, 'day' ) );
		$this->assertNull( Calendar::add( '2026-07-15', 1, 'fortnight' ) );
		$this->assertNull( Calendar::add( '2026-07-15', 1, 'hour' ) );
		$this->assertNull( Calendar::add( '2026-07-15', 1, '' ) );
		$this->assertNull( Calendar::add( '2026-07-15', PHP_INT_MAX, 'year' ) );
		$this->assertNull( Calendar::add( '2026-07-15', PHP_INT_MIN, 'day' ) );
		$this->assertNull( Calendar::add( '2026-07-15', 1000000, 'year' ), 'Past the year 9999.' );
		$this->assertNull( Calendar::add( '2026-07-15', -3000, 'years' ), 'Before the year 1.' );
	}

	/**
	 * An object is counted in its own zone, and comes back in it.
	 */
	public function test_an_object_keeps_its_zone(): void {
		$sydney = new \DateTimeImmutable( '2026-01-31 10:30:00', new \DateTimeZone( 'Australia/Sydney' ) );
		$date   = Calendar::add( $sydney, 1, 'month' );

		$this->assertSame( '2026-02-28 10:30:00', $date?->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 'Australia/Sydney', $date?->getTimezone()->getName() );

		$mutable = new \DateTime( '2026-01-31 10:30:00', new \DateTimeZone( 'UTC' ) );
		$this->assertSame( '2026-02-28', Calendar::add( $mutable, 1, 'month' )?->format( 'Y-m-d' ) );
		$this->assertSame( '2026-01-31', $mutable->format( 'Y-m-d' ), 'The date passed in was changed.' );
	}

	/**
	 * Whose calendar decides the month end.
	 *
	 * 23:30 UTC on 31 January is 10:30 on 1 February in Sydney: a month on
	 * is 28 February in UTC and 1 March in Sydney.
	 */
	public function test_the_zone_named_is_the_calendar_counted(): void {
		$this->assertSame( '2026-02-28 23:30', Calendar::add( '2026-01-31 23:30:00', 1, 'month' )?->format( 'Y-m-d H:i' ) );

		$sydney = Calendar::add( '2026-01-31 23:30:00', 1, 'month', 'Australia/Sydney' );

		$this->assertSame( '2026-03-01 10:30', $sydney?->format( 'Y-m-d H:i' ) );
		$this->assertSame( 'Australia/Sydney', $sydney?->getTimezone()->getName() );

		$this->assertSame( 'UTC', Calendar::add( '2026-01-31', 1, 'day', "Not/A\0Zone" )?->getTimezone()->getName() );
	}

	/**
	 * A day is a calendar day: the time of day is kept across the clocks
	 * going forward, so that day is 23 hours long.
	 */
	public function test_a_day_keeps_the_time_across_daylight_saving(): void {
		$before = new \DateTimeImmutable( '2026-03-28 12:00:00', new \DateTimeZone( 'Europe/Dublin' ) );
		$after  = Calendar::add( $before, 1, 'day' );

		$this->assertSame( '2026-03-29 12:00:00', $after?->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 23 * 3600, $after?->getTimestamp() - $before->getTimestamp() );
	}
}
