<?php
/**
 * Calendar day tests.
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
use SugarCommerce\Dates\Clock;
use SugarCommerce\Dates\Timestamp;

/**
 * A `Y-m-d` with no time: read strictly, held against the site's calendar,
 * and shown without slipping a day.
 */
final class CalendarDayTest extends TestCase {

	/**
	 * Put the stubbed site and the clock back.
	 */
	protected function setUp(): void {
		du_reset_globals();
		Clock::reset();
	}

	/**
	 * And again.
	 */
	protected function tearDown(): void {
		du_reset_globals();
		Clock::reset();
	}

	/**
	 * What normalise() makes of a value.
	 *
	 * @param mixed       $value    What was sent.
	 * @param string|null $expected The day, '' or null.
	 */
	#[DataProvider( 'typed' )]
	public function test_normalise( mixed $value, ?string $expected ): void {
		$this->assertSame( $expected, Calendar::normalise( $value ) );
	}

	/**
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function typed(): array {
		return array(
			'a day'             => array( '2027-03-31', '2027-03-31' ),
			'space around'      => array( " 2027-03-31\n", '2027-03-31' ),
			'leap day'          => array( '2028-02-29', '2028-02-29' ),
			'empty'             => array( '', '' ),
			'only space'        => array( '   ', '' ),
			'null'              => array( null, '' ),
			'30 February'       => array( '2027-02-30', null ),
			'29 Feb, no leap'   => array( '2027-02-29', null ),
			'month 13'          => array( '2027-13-01', null ),
			'unpadded'          => array( '2027-3-5', null ),
			'next friday'       => array( 'next friday', null ),
			'with a time'       => array( '2027-03-31 10:00:00', null ),
			'zero date'         => array( '0000-00-00', null ),
			'an integer'        => array( 20270331, null ),
			'false'             => array( false, null ),
			'an array'          => array( array( '2027-03-31' ), null ),
			'a DateTime object' => array( new \DateTimeImmutable( '2027-03-31' ), null ),
		);
	}

	/**
	 * Today is the site's, east and west of UTC.
	 *
	 * 02:00 UTC on 15 July is still the 14th in New York and already the
	 * 15th in Sydney; 22:00 UTC is the 16th in Sydney.
	 */
	public function test_today_is_the_site_calendar(): void {
		$early = Clock::frozen( '2026-07-15 02:00:00' );
		$late  = Clock::frozen( '2026-07-15 22:00:00' );

		$this->assertSame( '2026-07-15', Calendar::today( $early ), 'London, BST.' );

		$GLOBALS['du_options']['timezone'] = 'America/New_York';
		$this->assertSame( '2026-07-14', Calendar::today( $early ) );
		$this->assertSame( '2026-07-15', Calendar::today( $late ) );

		$GLOBALS['du_options']['timezone'] = 'Australia/Sydney';
		$this->assertSame( '2026-07-15', Calendar::today( $early ) );
		$this->assertSame( '2026-07-16', Calendar::today( $late ) );

		$GLOBALS['du_options']['timezone'] = '-05:00';
		$this->assertSame( '2026-07-14', Calendar::today( $early ), 'A bare offset.' );
	}

	/**
	 * With no clock passed, today follows the frozen real one.
	 */
	public function test_today_reads_the_frozen_clock(): void {
		Clock::freeze( '2028-02-29 12:00:00' );

		$this->assertSame( '2028-02-29', Calendar::today() );

		Clock::advance( 12 * 3600 );
		$this->assertSame( '2028-03-01', Calendar::today() );
	}

	/**
	 * A day is over from the site's next midnight, not UTC's.
	 */
	public function test_has_passed(): void {
		Clock::freeze( '2026-07-15 02:00:00' );

		$this->assertTrue( Calendar::has_passed( '2026-07-14' ) );
		$this->assertFalse( Calendar::has_passed( '2026-07-15' ), 'Today has not passed.' );
		$this->assertFalse( Calendar::has_passed( '2026-07-16' ) );

		// Still the 14th in Los Angeles, so the 14th is not over yet.
		$GLOBALS['du_options']['timezone'] = 'America/Los_Angeles';
		$this->assertFalse( Calendar::has_passed( '2026-07-14' ) );
		$this->assertTrue( Calendar::has_passed( '2026-07-13' ) );

		// The 15th is over in Sydney at 22:00 UTC.
		$late = Clock::frozen( '2026-07-15 22:00:00' );

		$GLOBALS['du_options']['timezone'] = 'Australia/Sydney';
		$this->assertTrue( Calendar::has_passed( '2026-07-15', $late ) );
		$this->assertFalse( Calendar::has_passed( '2026-07-16', $late ) );
	}

	/**
	 * No date and nonsense are never over.
	 */
	public function test_nothing_has_not_passed(): void {
		Clock::freeze( '2026-07-15 12:00:00' );

		$this->assertFalse( Calendar::has_passed( '' ) );
		$this->assertFalse( Calendar::has_passed( '0000-00-00' ) );
		$this->assertFalse( Calendar::has_passed( '2026-02-30' ) );
		$this->assertFalse( Calendar::has_passed( 'last year' ) );
	}

	/**
	 * The earlier of two days.
	 *
	 * @param string|null $first    The first.
	 * @param string      $second   The second.
	 * @param string      $expected The earlier.
	 */
	#[DataProvider( 'pairs' )]
	public function test_earlier( ?string $first, string $second, string $expected ): void {
		$this->assertSame( $expected, Calendar::earlier( $first, $second ) );
	}

	/**
	 * @return array<string, array{0: string|null, 1: string, 2: string}>
	 */
	public static function pairs(): array {
		return array(
			'first earlier'         => array( '2027-01-10', '2027-03-31', '2027-01-10' ),
			'second earlier'        => array( '2027-05-01', '2027-03-31', '2027-03-31' ),
			'the same'              => array( '2027-03-31', '2027-03-31', '2027-03-31' ),
			'first with a time'     => array( '2027-05-01 00:00:00', '2027-03-31', '2027-03-31' ),
			'time, same day'        => array( '2027-03-31 23:59:59', '2027-03-31', '2027-03-31' ),
			'across a year'         => array( '2026-12-31', '2027-01-01', '2026-12-31' ),
			'null'                  => array( null, '2027-03-31', '2027-03-31' ),
			'empty'                 => array( '', '2027-03-31', '2027-03-31' ),
			'zero date'             => array( '0000-00-00', '2027-03-31', '2027-03-31' ),
			'zero datetime'         => array( '0000-00-00 00:00:00', '2027-03-31', '2027-03-31' ),
			'leap day'              => array( '2028-02-29', '2028-03-01', '2028-02-29' ),
		);
	}

	/**
	 * A day is shown as itself whichever side of UTC the site is.
	 *
	 * Read as a moment in the site's zone, 31 March would come out as
	 * 30 March in New York.
	 */
	public function test_format_keeps_the_day(): void {
		foreach ( array( 'UTC', 'America/New_York', 'Pacific/Pago_Pago', 'Australia/Sydney', 'Pacific/Kiritimati' ) as $zone ) {
			$GLOBALS['du_options']['timezone'] = $zone;

			$this->assertSame( 'March 31, 2027', Calendar::format( '2027-03-31' ), $zone );
			$this->assertSame( '2028-02-29', Calendar::format( '2028-02-29', 'Y-m-d' ), $zone );
		}
	}

	/**
	 * The site's format, or the one given.
	 */
	public function test_format_uses_the_format(): void {
		$GLOBALS['du_options']['date_format'] = 'd/m/Y';

		$this->assertSame( '31/03/2027', Calendar::format( '2027-03-31' ) );
		$this->assertSame( '31 Mar', Calendar::format( '2027-03-31', 'j M' ) );

		unset( $GLOBALS['du_options']['date_format'] );
		$this->assertSame( 'March 31, 2027', Calendar::format( '2027-03-31' ), 'No setting.' );
	}

	/**
	 * No date or nonsense shows as nothing.
	 */
	public function test_format_of_nothing_is_empty(): void {
		$this->assertSame( '', Calendar::format( '' ) );
		$this->assertSame( '', Calendar::format( '0000-00-00' ) );
		$this->assertSame( '', Calendar::format( '2027-02-30' ) );
		$this->assertSame( '', Calendar::format( 'tomorrow' ) );
	}

	/**
	 * A day, written as one and nothing else.
	 */
	public function test_is_day(): void {
		$this->assertTrue( Calendar::is_day( '2026-10-01' ) );
		$this->assertTrue( Calendar::is_day( '2028-02-29' ) );

		foreach ( array( '', '2026-02-30', '2026-13-01', '0000-00-00', '2026-10-1', ' 2026-10-01', "2026-10-01\n", '2026-10-01 10:00:00', 'today' ) as $not ) {
			$this->assertFalse( Calendar::is_day( $not ), $not );
		}
	}

	/**
	 * The day out of a moment, as it is written.
	 */
	public function test_day_of(): void {
		$this->assertSame( '2026-10-01', Calendar::day_of( '2026-10-01' ) );
		$this->assertSame( '2026-10-01', Calendar::day_of( '2026-10-01 23:30:00' ) );
		$this->assertSame( '2026-10-01', Calendar::day_of( '2026-10-01T23:30:00Z' ) );

		foreach ( array( '', '0000-00-00 00:00:00', '2026-02-30 10:00:00', '2026-10-011', 'yesterday' ) as $not ) {
			$this->assertSame( '', Calendar::day_of( $not ), $not );
		}
	}

	/**
	 * A moment as a date column holds one.
	 */
	public function test_is_sql(): void {
		$this->assertTrue( Timestamp::is_sql( '2026-10-01 00:00:00' ) );
		$this->assertTrue( Timestamp::is_sql( '2026-10-01 23:59:59' ) );

		foreach ( array( '', '2026-10-01', '2026-10-01T10:00:00', '2026-10-01 24:00:00', '2026-10-01 10:60:00', '2026-02-30 10:00:00', "2026-10-01 10:00:00\n", '0000-00-00 00:00:00' ) as $not ) {
			$this->assertFalse( Timestamp::is_sql( $not ), $not );
		}
	}
}
