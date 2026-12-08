/**
 * The block editor's half of "3 days ago": a "Dates" setting for a block
 * that shows when something was written, and a ref that says the dates in
 * a server-drawn preview as the site will (ago.js).
 *
 * Source for a block's own build to import -- wp-scripts resolves the
 * `@wordpress/*` packages to the editor's -- not a script of its own:
 *
 *     import { DatesControl, useFreshDates } from '…/sugarcommerce/dates/assets/js/editor';
 *
 * The words are the caller's (`labels`), in its own text domain; English
 * when left out.
 */
import { SelectControl } from '@wordpress/components';
import { useRefEffect } from '@wordpress/compose';
import { dateI18n, getSettings } from '@wordpress/date';
import { createElement } from '@wordpress/element';

import { freshen } from './ago.js';

/** The words, unless the caller gives its own. `%s` is an example date. */
export const LABELS = {
	label: 'Dates',
	ago: 'How long ago (3 days ago)',
	date: 'The date (%s)',
	none: 'Don’t show',
	help: 'Worked out when the page is seen, so it stays right. After a year, the date shows instead.',
};

/**
 * Some days ago, in the site's date format: the example beside "The date".
 *
 * @param {number} days How many days ago (3).
 * @return {string} The date.
 */
export function exampleDate( days = 3 ) {
	return dateI18n(
		getSettings().formats.date,
		new Date( Date.now() - days * 24 * 60 * 60 * 1000 )
	);
}

/**
 * The Dates choice: `ago`, `date` or `none`.
 *
 * @param {Object}                   props           The props.
 * @param {string}                   props.value     `ago`, `date` or `none`.
 * @param {(choice: string) => void} props.onChange  Given the new choice.
 * @param {Object}                   [props.labels]  The words (LABELS); `date` has `%s` for the example.
 * @param {string[]}                 [props.choices] Which choices to offer, in order (all three).
 * @return {Element} The control.
 */
export function DatesControl( {
	value,
	onChange,
	labels = {},
	choices = [ 'ago', 'date', 'none' ],
} ) {
	const words = { ...LABELS, ...labels };

	return createElement( SelectControl, {
		__next40pxDefaultSize: true,
		__nextHasNoMarginBottom: true,
		label: words.label,
		value,
		options: choices.map( ( choice ) => ( {
			value: choice,
			label:
				'date' === choice
					? words.date.replace( '%s', exampleDate() )
					: words[ choice ],
		} ) ),
		help: 'ago' === value && words.help ? words.help : undefined,
		onChange,
	} );
}

/**
 * A ref for whatever holds a server's drawing: "how long ago" said there
 * as on the site, and again each time the drawing changes.
 *
 * @return {(node: HTMLElement|null) => void} The ref.
 */
export function useFreshDates() {
	return useRefEffect( ( node ) => {
		const view = node.ownerDocument.defaultView;
		const observer = new view.MutationObserver( () => freshen( node ) );

		observer.observe( node, { childList: true, subtree: true } );
		freshen( node );

		return () => observer.disconnect();
	}, [] );
}
