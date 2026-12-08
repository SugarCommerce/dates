<?php
/**
 * "3 days ago", said in the visitor's browser.
 *
 * @package   SugarCommerce\Dates
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Dates;

use SugarCommerce\Plugin\Assets;

/**
 * A date on a page a cache may keep: the server writes the date itself
 * ("27 Oct 2026", Site::format()) in a `<time>` with the moment in
 * `datetime` and the date and time on hover (self::html()); one marked
 * `data-ago` is said as how long ago by the script module
 * (`assets/js/ago.js`: `freshen( root )`, `ago( when, now, language )`), in
 * the site's language and against the visitor's clock, so a page kept for a
 * week does not say "today" all week. Without the script, and past a year
 * (or the days `data-ago` names), the date stands.
 *
 *     Ago::register();
 *     wp_register_script_module( 'my-plugin-list', $url, [ Ago::id() ] );
 *
 *     echo Ago::html( $row->date_created );
 *
 *     // In the module:
 *     import { freshen } from 'sugarcommerce-dates-ago';
 *     freshen( document );
 *
 * Unlike Site::relative(), which words it on the server, nothing here is
 * worked out when the page is drawn.
 *
 * @since 1.0.0
 */
final class Ago {

	/**
	 * Whether the module's data filter is in.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * The module's id for this copy of the package: `sugarcommerce-dates-ago`
	 * unprefixed, so two plugins' prefixed copies register two.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function id(): string {
		return Assets::handle( __NAMESPACE__, 'dates-ago' );
	}

	/**
	 * Register the module, and tell it the site's language. Safe on every
	 * request; it costs nothing until a module that imports it is enqueued.
	 *
	 * @return string Its id.
	 * @since 1.0.0
	 */
	public static function register(): string {
		$id  = self::id();
		$url = Assets::url( __FILE__, 'js/ago.js' );

		if ( null !== $url && function_exists( 'wp_register_script_module' ) ) {
			$path = Assets::path( __FILE__, 'js/ago.js' );

			wp_register_script_module( $id, $url, [], null !== $path && is_file( $path ) ? (string) filemtime( $path ) : false );
		}

		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_filter( 'script_module_data_' . $id, [ self::class, 'data' ] );
		}

		return $id;
	}

	/**
	 * What the script is told: the site's language, as a browser names one
	 * (`en-GB`).
	 *
	 * @param mixed $data What it is told already.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function data( $data = [] ): array {
		$data           = (array) $data;
		$data['locale'] = str_replace( '_', '-', function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US' );

		return $data;
	}

	/**
	 * A stored date as a `<time>`: the date in the site's format, the moment
	 * in `datetime`, the date and time on hover.
	 *
	 * @param mixed                $value A stored UTC datetime (`Y-m-d H:i:s`).
	 * @param array<string, mixed> $args  {
	 *     @type string   $class  The element's class. ''.
	 *     @type bool|int $ago    Whether the script says how long ago: true for under a year,
	 *                            a number of days for under that, false for never. True.
	 *     @type string   $format The date's format; the site's when null. Null.
	 * }
	 *
	 * @return string Markup, escaped; '' for no date.
	 * @since 1.0.0
	 */
	public static function html( mixed $value, array $args = [] ): string {
		if ( ! is_string( $value ) || Timestamp::is_empty( $value ) ) {
			return '';
		}

		$class  = (string) ( $args['class'] ?? '' );
		$ago    = $args['ago'] ?? true;
		$format = isset( $args['format'] ) ? (string) $args['format'] : null;
		$date   = Site::format( $value, $format );

		if ( '' === $date ) {
			return '';
		}

		$mark = match ( true ) {
			is_int( $ago ) && $ago > 0 => ' data-ago="' . $ago . '"',
			true === $ago              => ' data-ago',
			default                    => '',
		};

		return sprintf(
			'<time%1$s datetime="%2$s" title="%3$s"%4$s>%5$s</time>',
			'' !== $class ? ' class="' . esc_attr( $class ) . '"' : '',
			esc_attr( Timestamp::iso( $value ) ),
			esc_attr( Site::format_datetime( $value ) ),
			$mark,
			esc_html( $date )
		);
	}
}
