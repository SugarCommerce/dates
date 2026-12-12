<?php
/**
 * "3 days ago" in the browser: the module and the markup it reads.
 *
 * @package SugarCommerce\Dates
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates\Tests;

use SugarCommerce\Dates\Ago;
use PHPUnit\Framework\TestCase;

/**
 * The server writes the date and the script words it: the module is
 * registered once with nothing to import and told the site's language, and
 * a stored date becomes a `<time>` with the moment, the exact date and time
 * on hover and the mark the script looks for.
 */
final class AgoTest extends TestCase {

	/**
	 * Put the stubbed site back.
	 */
	protected function setUp(): void {
		du_reset_globals();
	}

	public function test_the_module_is_registered_with_no_imports_and_told_the_language(): void {
		$this->assertSame( 'sugarcommerce-dates-ago', Ago::register() );
		Ago::register();

		$module = $GLOBALS['du_wp']['modules']['sugarcommerce-dates-ago'];

		$this->assertStringEndsWith( '/dates/assets/js/ago.js', $module['src'] );
		$this->assertSame( array(), $module['deps'] );

		$hooked = array_filter( $GLOBALS['du_wp']['filters'], static fn( array $filter ): bool => 'script_module_data_sugarcommerce-dates-ago' === $filter[0] );

		$this->assertCount( 1, $hooked );
		$this->assertSame( array(
			'kept' => 1,
			'locale' => 'en-GB',
		), Ago::data( array( 'kept' => 1 ) ) );
	}

	public function test_a_date_is_a_time_the_script_can_word(): void {
		$html = Ago::html( '2026-03-01 14:30:00', array( 'class' => 'when' ) );

		$this->assertSame( '<time class="when" datetime="2026-03-01T14:30:00+00:00" title="March 1, 2026 2:30 pm" data-ago>March 1, 2026</time>', $html );
	}

	public function test_a_cut_off_in_days_a_format_or_no_wording(): void {
		$this->assertStringContainsString( ' data-ago="30">', Ago::html( '2026-03-01 14:30:00', array( 'ago' => 30 ) ) );
		$this->assertStringContainsString( '>1 Mar 2026<', Ago::html( '2026-03-01 14:30:00', array( 'format' => 'j M Y' ) ) );
		$this->assertStringNotContainsString( 'data-ago', Ago::html( '2026-03-01 14:30:00', array( 'ago' => false ) ) );
	}

	public function test_no_date_is_nothing(): void {
		$this->assertSame( '', Ago::html( '' ) );
		$this->assertSame( '', Ago::html( '0000-00-00 00:00:00' ) );
		$this->assertSame( '', Ago::html( null ) );
	}
}
