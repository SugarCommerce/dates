/**
 * assets/js/ago.js in a jsdom page: how long ago in whole units, a year's
 * cut-off or the one a date names, the site's language from the module's
 * data, and freshen() writing only the dates it may.
 */
import { describe, expect, it, vi } from 'vitest';
import { ago, freshen } from '../../assets/js/ago.js';

const NOW = Date.parse( '2026-12-09T12:00:00Z' );
const DAY = 24 * 60 * 60 * 1000;

describe( 'ago', () => {
	it( 'says whole units, as people count them', () => {
		expect( ago( NOW - 20 * 1000, NOW, 'en' ) ).toBe( 'now' );
		expect( ago( NOW - 5 * 60 * 1000, NOW, 'en' ) ).toBe( '5 minutes ago' );
		expect( ago( NOW - 3 * 60 * 60 * 1000, NOW, 'en' ) ).toBe(
			'3 hours ago'
		);
		expect( ago( NOW - DAY, NOW, 'en' ) ).toBe( 'yesterday' );
		expect( ago( NOW - 6 * DAY, NOW, 'en' ) ).toBe( '6 days ago' );
		expect( ago( NOW - 15 * DAY, NOW, 'en' ) ).toBe( '2 weeks ago' );
		expect( ago( NOW - 95 * DAY, NOW, 'en' ) ).toBe( '3 months ago' );
	} );

	it( 'says nothing past its cut-off: a year, or the one asked for', () => {
		expect( ago( NOW - 365 * DAY, NOW, 'en' ) ).toBe( '' );
		expect( ago( NOW - 364 * DAY, NOW, 'en' ) ).not.toBe( '' );
		expect( ago( NOW - 10 * DAY, NOW, 'en', 7 * 24 * 60 * 60 ) ).toBe( '' );
	} );

	it( 'takes a moment ahead of the clock as now', () => {
		expect( ago( NOW + 60 * 1000, NOW, 'en' ) ).toBe( 'now' );
	} );
} );

describe( 'freshen', () => {
	it( 'words the marked dates in the site’s language, and leaves the rest', () => {
		vi.useFakeTimers( { now: NOW, toFake: [ 'Date' ] } );

		document.head.innerHTML =
			'<script type="application/json" id="wp-script-module-data-sugarcommerce-dates-ago">{"locale":"de-DE"}</script>';
		document.body.innerHTML = [
			'<time data-ago datetime="2026-12-06T12:00:00Z">6 Dec 2026</time>',
			'<time data-ago="2" datetime="2026-12-06T12:00:00Z">6 Dec 2026</time>',
			'<time data-ago datetime="2025-01-01T00:00:00Z">1 Jan 2025</time>',
			'<time datetime="2026-12-08T12:00:00Z">8 Dec 2026</time>',
			'<time data-ago datetime="not a date">Someday</time>',
		].join( '' );

		freshen( document );

		const said = Array.from(
			document.querySelectorAll( 'time' ),
			( time ) => time.textContent
		);

		vi.useRealTimers();

		expect( said ).toEqual( [
			'vor 3 Tagen',
			'6 Dec 2026',
			'1 Jan 2025',
			'8 Dec 2026',
			'Someday',
		] );
	} );
} );
