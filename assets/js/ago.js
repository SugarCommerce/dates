/**
 * "3 days ago", said in the visitor's browser: the script module
 * `sugarcommerce-dates-ago` (SugarCommerce\Dates\Ago).
 *
 * The server writes every date as the date ("27 Oct 2026"), in a `<time>`
 * with the moment in `datetime` (Ago::html()); one marked `data-ago` is
 * said here as how long ago it was, in the site's language
 * (Intl.RelativeTimeFormat): "just now", "yesterday", "2 weeks ago",
 * "3 months ago". Worked out here, against the visitor's clock, so a page
 * a cache kept does not go on saying "today". A year or more ago -- or past
 * the days `data-ago` names (`data-ago="30"`) -- the date stands; so it
 * does without this script.
 *
 * No imports, so a block's editor script can bundle it too and the editor
 * shows what the site will (editor.js).
 */

const MINUTE = 60;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

/**
 * How long ago is said at all: under a year. Past that, "1 year ago"
 * says less than the date does.
 */
const CUT_OFF = 365 * DAY;

let siteLocale = null;

/**
 * The site's language, as the server said it (Ago::data()), else the
 * page's.
 *
 * @param {Document} doc The page.
 * @return {string|undefined} A language tag, or undefined for the browser's.
 */
function locale( doc ) {
	if ( siteLocale !== null ) {
		return siteLocale || undefined;
	}

	// The module's data (Ago::data()), whatever prefix its id has.
	const data = doc.querySelector(
		'script[id^="wp-script-module-data-"][id$="dates-ago"]'
	);

	try {
		siteLocale = JSON.parse( data?.textContent || '{}' ).locale || '';
	} catch {
		siteLocale = '';
	}

	siteLocale = siteLocale || doc.documentElement.lang || '';

	return siteLocale || undefined;
}

/**
 * A relative time formatter, in a language if the browser knows it.
 *
 * @param {string|undefined} language A language tag.
 * @return {Intl.RelativeTimeFormat} The formatter.
 */
function formatter( language ) {
	try {
		return new Intl.RelativeTimeFormat( language, { numeric: 'auto' } );
	} catch {
		return new Intl.RelativeTimeFormat( undefined, { numeric: 'auto' } );
	}
}

/**
 * How long ago a moment was, in words.
 *
 * Whole units, rounded down, as people count them: "3 days ago" until
 * the seventh day, then weeks, then months from the thirtieth day. A
 * moment ahead of the clock (a visitor's clock a little slow) is now.
 *
 * @param {number}           when     The moment, in milliseconds.
 * @param {number}           now      Now, in milliseconds.
 * @param {string|undefined} language A language tag.
 * @param {number}           [upTo]   How long ago is said at all, in seconds (a year).
 * @return {string} The words; '' when it was that long ago or more.
 */
export function ago( when, now, language, upTo = CUT_OFF ) {
	const seconds = Math.max( 0, Math.floor( ( now - when ) / 1000 ) );

	if ( seconds >= upTo ) {
		return '';
	}

	const say = formatter( language );

	if ( seconds < MINUTE ) {
		return say.format( 0, 'second' );
	}

	if ( seconds < HOUR ) {
		return say.format( -Math.floor( seconds / MINUTE ), 'minute' );
	}

	if ( seconds < DAY ) {
		return say.format( -Math.floor( seconds / HOUR ), 'hour' );
	}

	const days = Math.floor( seconds / DAY );

	if ( days < 7 ) {
		return say.format( -days, 'day' );
	}

	if ( days < 30 ) {
		return say.format( -Math.floor( days / 7 ), 'week' );
	}

	return say.format( -Math.max( 1, Math.floor( days / 30.4375 ) ), 'month' );
}

/**
 * Say how long ago each marked date in some part of a page was.
 *
 * Safe to run again on the same dates, and on rows added later: it writes
 * only what changed. A date past its cut-off keeps the date the server
 * wrote.
 *
 * @param {Element|Document} root Where to look.
 */
export function freshen( root ) {
	const language = locale( document );
	const now = Date.now();

	root.querySelectorAll( 'time[data-ago]' ).forEach( ( time ) => {
		const when = Date.parse( time.dateTime );

		if ( Number.isNaN( when ) ) {
			return;
		}

		// `data-ago="30"`: said for thirty days, then the date.
		const days = Number( time.dataset.ago );
		const words = ago(
			when,
			now,
			language,
			days > 0 ? days * DAY : CUT_OFF
		);

		if ( words && time.textContent !== words ) {
			time.textContent = words;
		}
	} );
}
