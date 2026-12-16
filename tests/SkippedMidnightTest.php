<?php
/**
 * The day whose midnight the clocks skip.
 *
 * @package SugarCommerce\Dates
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates\Tests;

use SugarCommerce\Dates\Buckets;
use SugarCommerce\Dates\Clock;
use SugarCommerce\Dates\Models\Interval;
use SugarCommerce\Dates\Models\Preset;
use SugarCommerce\Dates\Models\Range;
use SugarCommerce\Dates\Timestamp;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Chile, Egypt, Cuba and Lebanon put the clocks forward at midnight, so
 * that day starts at 01:00. The days either side of it still start at
 * 00:00, and the day itself is a whole one.
 *
 * Sunday 7 September 2025 in Santiago runs from 04:00 UTC to 03:00 UTC on
 * the Monday.
 */
final class SkippedMidnightTest extends TestCase {

	/**
	 * Santiago.
	 *
	 * @return DateTimeZone
	 */
	private function zone(): DateTimeZone {
		return new DateTimeZone( 'America/Santiago' );
	}

	/**
	 * "Until the 7th" is until the end of the 7th, not an hour into the 8th.
	 *
	 * @param string $day  The day.
	 * @param string $zone The zone.
	 */
	#[DataProvider( 'days' )]
	public function test_the_day_ends_with_the_day( string $day, string $zone ): void {
		$this->assertSame( $day . ' 01:00:00', Timestamp::at( (int) Timestamp::from_date( $day, $zone ), Timestamp::SQL, $zone ), 'the day starts at one' );
		$this->assertSame( $day . ' 23:59:59', Timestamp::at( (int) Timestamp::end_of_day( $day, $zone ), Timestamp::SQL, $zone ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function days(): array {
		return array(
			'Santiago' => array( '2025-09-07', 'America/Santiago' ),
			'Cairo'    => array( '2025-04-25', 'Africa/Cairo' ),
			'Havana'   => array( '2025-03-09', 'America/Havana' ),
			'Beirut'   => array( '2025-03-30', 'Asia/Beirut' ),
		);
	}

	/**
	 * Dates somebody picked: the last day is counted whole.
	 *
	 * @param string $from  The first day.
	 * @param string $to    The last day.
	 * @param string $start The start, in UTC.
	 * @param string $end   The end, in UTC.
	 */
	#[DataProvider( 'picked' )]
	public function test_picked_dates_hold_the_whole_of_the_last_day( string $from, string $to, string $start, string $end ): void {
		$range = Preset::resolve( Preset::CUSTOM, $from, $to, null, $this->zone() );

		$this->assertSame( array( $start, $end ), $range->to_array() );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function picked(): array {
		return array(
			'that day'            => array( '2025-09-07', '2025-09-07', '2025-09-07 04:00:00', '2025-09-08 03:00:00' ),
			'ending on it'        => array( '2025-09-01', '2025-09-07', '2025-09-01 04:00:00', '2025-09-08 03:00:00' ),
			'ending the day before' => array( '2025-09-01', '2025-09-06', '2025-09-01 04:00:00', '2025-09-07 04:00:00' ),
			'starting on it'      => array( '2025-09-07', '2025-09-09', '2025-09-07 04:00:00', '2025-09-10 03:00:00' ),
		);
	}

	/**
	 * The named periods, asked for on the day.
	 *
	 * @param Preset $preset The period.
	 * @param string $start  The start, in UTC.
	 * @param string $end    The end, in UTC.
	 */
	#[DataProvider( 'periods' )]
	public function test_named_periods_start_and_end_at_midnight( Preset $preset, string $start, string $end ): void {
		$range = $preset->range( Clock::frozen( '2025-09-07 15:00:00' ), $this->zone() );

		$this->assertSame( array( $start, $end ), $range->to_array() );
	}

	/**
	 * @return array<string, array{0: Preset, 1: string, 2: string}>
	 */
	public static function periods(): array {
		return array(
			'today'               => array( Preset::Today, '2025-09-07 04:00:00', '2025-09-08 03:00:00' ),
			'yesterday'           => array( Preset::Yesterday, '2025-09-06 04:00:00', '2025-09-07 04:00:00' ),
			'the last seven days' => array( Preset::Last7Days, '2025-08-31 04:00:00', '2025-09-07 04:00:00' ),
			'this week'           => array( Preset::ThisWeek, '2025-09-01 04:00:00', '2025-09-08 03:00:00' ),
			'this month'          => array( Preset::ThisMonth, '2025-09-01 04:00:00', '2025-10-01 03:00:00' ),
		);
	}

	public function test_the_last_few_days_start_and_end_at_midnight(): void {
		$on    = Range::last_days( 3, Clock::frozen( '2025-09-07 15:00:00' ), $this->zone() );
		$after = Range::last_days( 2, Clock::frozen( '2025-09-07 02:00:00' ), $this->zone() );

		$this->assertSame( array( '2025-09-05 04:00:00', '2025-09-08 03:00:00' ), $on->to_array() );
		$this->assertSame( array( '2025-09-05 04:00:00', '2025-09-07 04:00:00' ), $after->to_array(), 'the day before ends as the day starts' );
	}

	/**
	 * Every bucket after it starts at its own midnight, not at one o'clock.
	 */
	public function test_the_days_of_a_chart_start_at_midnight(): void {
		$range   = Preset::resolve( Preset::CUSTOM, '2025-09-06', '2025-09-09', null, $this->zone() );
		$buckets = Buckets::for_range( $range, $this->zone(), 1, Interval::Day );

		$this->assertSame( array( '2025-09-06', '2025-09-07', '2025-09-08', '2025-09-09' ), $buckets['keys'] );
		$this->assertSame(
			array( '2025-09-06 04:00:00', '2025-09-07 04:00:00', '2025-09-08 03:00:00', '2025-09-09 03:00:00' ),
			array_map( static fn( int $at ): string => Timestamp::at( $at ), $buckets['starts'] )
		);
	}

	public function test_a_chart_that_ends_the_day_before_has_no_bucket_for_it(): void {
		$range   = Preset::resolve( Preset::CUSTOM, '2025-09-04', '2025-09-06', null, $this->zone() );
		$buckets = Buckets::for_range( $range, $this->zone(), 1 );

		$this->assertSame( array( '2025-09-04', '2025-09-05', '2025-09-06' ), $buckets['keys'] );
	}
}
