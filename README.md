# Dates

Dates for a WordPress site: what "last 30 days" means in UTC, the site's own
timezone and formats for showing a date back, and a clock tests can stop.

## What it does

A reports screen needs the same handful of things every time — what "last 30
days" means in UTC, the equivalent window before it to compare against, the
buckets to plot, and the site's timezone and format for showing a date back.

Getting that right by hand means remembering that WordPress stores UTC and
displays local, that a range is half-open or a row lands in two months at
once, and that "3 days ago" needs the exact date in a tooltip. This does all
of it in one place, against one clock a test can freeze.

## Features

* Turn a preset — this month, last quarter — into a start and end in UTC, in the site's timezone
* Get the matching period before it, for a comparison figure
* Build the WHERE clause and its bound parameters from a range, for a datetime column or one of Unix seconds
* Cut a range into the hours, days, weeks or months a chart draws, in the site's timezone
* Show a date in the site's timezone and format, or say "3 days ago" with the exact moment underneath
* Say "3 days ago" in the visitor's browser instead, so a cached page stays right
* Say a run of days as shortly as it can be said: "9–15 Nov 2026"
* Add days, weeks, months or years the way a person counts them: 31 January and a month is 28 February
* Keep a plain calendar day — an expiry, a cut-off — checked, compared with the site's today and shown without slipping a day west of UTC
* Read a date somebody typed strictly, and a period an API client asked for
* Freeze, move and reset the clock in tests — the one every package reads

## Installation

```bash
composer require sugarcommerce/dates
```

## Quick start

The window a report is showing, and the one before it:

```php
use SugarCommerce\Dates\Models\Preset;

$range    = Preset::Last30Days->range( null, wp_timezone() );
$previous = $range->previous();

// where_prepared() writes %s placeholders for $wpdb; where() writes :from
// and :to for PDO.
[ $where, $params ] = $range->where_prepared( 'date_created' );

$sales = $wpdb->get_var(
	$wpdb->prepare( "SELECT SUM(total) FROM {$table} WHERE {$where}", $params )
);
```

`Preset::options()` gives the whole list, labelled in the site's language, for
a dropdown.

## Whose midnight

A period is two UTC moments, but "today" is somebody's day. Left alone the
days are UTC's. Pass a timezone, and the day its week starts on, and every
boundary is that zone's midnight — a day the clocks change is 23 or 25 hours
long — while the range still prints UTC for the query:

```php
$today = Preset::Today->range( null, wp_timezone(), Site::week_starts() );

// A preset slug, or two dates somebody picked, the same way.
$range = Preset::resolve( $slug, $from, $to, null, wp_timezone(), Site::week_starts() );

// The last seven whole days, today included.
$week = Range::last_days( 7, null, wp_timezone() );
```

Ends are exclusive, so `>= from AND < to` is always right, and "last 30 days"
is thirty complete days — `Last30DaysToDate` includes today.

## Unix-time columns

A column of integers needs saying so. SQLite reads a bare number as a Julian
day and sorts every integer before every string, so a query written for a
datetime column silently matches nothing:

```php
[ $where, $bindings ] = $range->where_epoch( 'date_created' );           // :from and :to as ints
[ $where, $params ]   = $range->where_prepared( 'date_created', true );  // %d, for $wpdb
[ $sql, $bindings ]   = $range->series_query( 'orders', 'date_created', Interval::Day, epoch: true );
```

The keys come out the same as for a text column, so `fill()` works on either.
On MySQL the epoch form goes through `FROM_UNIXTIME()`, which uses the session
time zone: set it to UTC.

## Buckets for a chart

`Buckets` cuts a range into the pieces a chart draws, in the site's timezone:
hours for a day, days for a fortnight, numbered weeks for a month, then
months, quarters and years. Weeks start on the site's first day of the week,
the hour the clocks go back is on the axis once, and the names come through
`wp_date()`, so they are translated.

```php
use SugarCommerce\Dates\Buckets;

$buckets = Buckets::for_range( $range );   // size, keys, labels, titles, starts
$index   = array_flip( $buckets['keys'] );
$length  = Buckets::slot_length( $range ); // 13, or 16 for a zone off the hour

foreach ( $rows as $row ) {  // SELECT SUBSTR( date_created, 1, {$length} ) AS slot, ...
	$at = $index[ Buckets::key( Buckets::slot_time( $row->slot ), $buckets['size'] ) ] ?? null;
}
```

`Interval` is the other way to group, in SQL and in UTC:
`$range->series_query()` with `$range->fill()`. A quarter there is keyed by
its first month (`2026-04`), and the SQL groups by that too.

## Showing a date

```php
use SugarCommerce\Dates\Site;

echo Site::format( $order->date_created );          // in the site's timezone and format
echo Site::format_datetime( $order->date_created ); // the date and the time
echo Site::format_unix( $charge->created );          // a Unix time, the same way
echo Site::format_unix( $next, Site::datetime_format() ); // with the time
echo Site::relative_html( $order->date_created );   // <span title="the exact moment">3 days ago</span>
echo Site::span( $range->start(), $last_day );      // "9–15 Nov 2026", "30 Nov – 6 Dec 2026"
echo Site::duration( time() - $started );           // "3 months"
```

`Site::relative()` and `Site::duration()` pick a whole translated phrase for
each unit and count, because "3 weeks ago" cannot be translated as "%s ago".
By default they count whole units, say "just now" under a minute, and give a
date past thirty days, through `wp_date()` in the site's timezone and
language. A screen that has always used `human_time_diff()` can
keep its wording with `Site::relative( $value, null, Site::LIKE_WORDPRESS )`.

A moment somebody types -- an `<input type="datetime-local">` -- is in the
site's time, and goes in and out through the site's timezone:

```php
$field_value = Site::input( $collection->date_starts );         // '2026-12-01T09:00'
$stored      = Site::from_input( $_POST['starts'] ?? '', null ); // '2026-12-01 09:00:00' (UTC), or null
```

`from_input()` is strict: a date, a time to the minute or the second, a `T`
or a space between, and a real day (`2026-02-30T09:00` is empty).

`Site::relative()` is the one relative-time renderer of the SugarCommerce
packages: tables' list dates and flyouts' activity feed call it rather than
keeping their own. `Relative::delta()` and `Relative::parts()` are its
arithmetic, for an application that words the phrase itself.

## Said in the browser

`Site::relative()` words a date when the page is drawn, so a page a cache
keeps says "today" for as long as it is kept. On a storefront, write the
date and let the visitor's browser say how long ago it was: `Ago::html()`
draws a `<time>` with the date in the site's format, the moment in
`datetime` and the date and time on hover, and the script module
`assets/js/ago.js` (`Ago::register()`, id `sugarcommerce-dates-ago`
unprefixed, no dependencies) says "3 days ago" in its place, in the site's
language (`Intl.RelativeTimeFormat`), against the visitor's clock. Past a
year -- or the days `ago` names -- and without the script, the date stands.

```php
use SugarCommerce\Dates\Ago;

echo Ago::html( $review->date_created );                            // "3 days ago" under a year
echo Ago::html( $review->date_created, [ 'ago' => 30 ] );          // under thirty days
echo Ago::html( $review->date_created, [ 'ago' => false, 'class' => 'myshop-date' ] ); // always the date

wp_register_script_module( 'my-plugin-reviews', plugins_url( 'reviews.js', __FILE__ ), [ Ago::register() ] );
```

```js
// reviews.js
import { freshen } from 'sugarcommerce-dates-ago';

freshen( document ); // and again on rows added later; it writes only what changed
```

`ago( when, now, language, upTo )` is the wording on its own. A block's
editor script can bundle the module and `assets/js/editor.js` from source
-- they import nothing but the editor's own packages -- for the editor to
say dates as the site will: `DatesControl` is a "Dates" setting (`ago`,
`date`, `none`, the words a `labels` prop in the block's own text domain,
English otherwise; `choices` to offer fewer), and `useFreshDates()` a ref
that words a server-drawn preview's dates each time it changes.

## A period asked for by API

A REST route or an ability that reports on a period takes a named `period`,
or a `start` and an `end` of the caller's own. `input_schema()` describes them
and `parse_input()` reads them strictly — a client that asked for the wrong
thing is told, where `resolve()` quietly falls back for a person at a screen:

```php
$args  = Preset::input_schema( Preset::Last30Days ) + $my_other_args;
$asked = Preset::parse_input( $request->get_params(), Preset::Last30Days, 'myplugin' );

if ( is_wp_error( $asked ) ) {
	return $asked; // myplugin_bad_period or myplugin_bad_date, status 400
}

$range = Preset::resolve( $asked['preset'], $asked['start'], $asked['end'], null, wp_timezone() );
```

## Dates somebody typed

`Timestamp::parse()` is lenient — it reads `tomorrow` — and is for stored
values. A date from a form goes through the strict ones, which answer null for
anything that is not a real day (`2026-02-30`, `2026-7-5`, `next friday`):

```php
$stored = Timestamp::date_to_sql( $_POST['end'], 'end' ); // '2026-07-15 23:59:59', or the zero date
$starts = Timestamp::from_date( $_POST['start'], 'Europe/Dublin' );
```

A value on its way into a datetime column -- a DateTime, an integer timestamp,
any string `parse()` reads -- goes through `Timestamp::to_column()`: UTC
`Y-m-d H:i:s`, the zero date (or the `$empty` you pass) for no date or an
unreadable one, and `CURRENT_TIMESTAMP` kept as itself for the database to
fill in.

The edge of a window a datetime column is compared with -- the last 30 days,
older than 90 -- is `Timestamp::days_ago( 30 )` (or `Timestamp::ago( $seconds )`): UTC storage
format, read from `Clock`, so a test can freeze it. When something ends -- a rule that
expires in an hour -- is `Timestamp::from_now( $seconds )`, the same looking
the other way.

The zero date in any spelling is no date: `parse()`, `to_unix()` and
`to_sql()` answer null, and `Timestamp::is_empty()` says so. A string with no
zone is read as UTC whatever `date_default_timezone_set()` was last given.

## A month from now

PHP's `modify( '+1 month' )` takes 31 January to 3 March. A renewal or an expiry wants 28 February -- the same day of
the month, or the last day of a shorter one -- and `Calendar::add()` gives it:

```php
use SugarCommerce\Dates\Calendar;

Calendar::add( '2026-01-31 10:00:00', 1, 'month' );         // 2026-02-28 10:00:00 UTC
Calendar::add( '2028-02-29', 1, 'year' );                   // 2029-02-28
Calendar::add( '2026-03-31', -1, 'month' );                 // 2026-02-28
Calendar::add( $order_date, 1, 'year', wp_timezone_string() )
    ?->setTimezone( new DateTimeZone( 'UTC' ) )
    ->format( Timestamp::SQL );                              // to store
```

The units are `day`, `week`, `month` and `year`, singular or plural. Days and weeks are calendar days, the time of day
kept across a daylight-saving change. A string is read as UTC, an object counted in its own zone, or name the zone
whose calendar decides the month end -- 23:30 UTC on 31 January is already 1 February in Sydney. Nonsense, an unknown
unit or a year past 9999 is null.

## A day, not a moment

An expiry or a cut-off is often a `Y-m-d` with no time: the last day something is allowed. Held against the UTC clock
it ends hours early or late, and shown through `Site::format()` -- which reads a UTC moment -- 31 March is 30 March
anywhere west of Greenwich. `Calendar` keeps it a day:

```php
$date = Calendar::normalise( $_POST['expires'] ?? '' ); // '2027-03-31', '' for none, null for 2027-02-30

if ( null !== $date && Calendar::has_passed( $date ) ) { /* over on the site's calendar, from its midnight */ }

$expires = Calendar::earlier( $permission->access_expires, $date ); // cap a worked-out expiry
echo Calendar::format( $date );                                    // 'March 31, 2027' in every timezone
echo Calendar::today();                                            // the site's today, read from Clock

Calendar::is_day( '2026-02-30' );          // false: written as a day, and not one
Calendar::day_of( '2026-10-01 23:30:00' ); // '2026-10-01', '' for the zero date
Timestamp::is_sql( '2026-10-01 23:30:00' ); // true: a moment as a date column holds one
```

## Freezing the clock

Everything here that asks the time reads `Clock`. Pass a frozen one to a
single call, or freeze the clock every package reads — for the code a test
cannot hand a clock to, such as a signed link minted deep inside a request:

```php
use SugarCommerce\Dates\Clock;

Preset::ThisMonth->range( Clock::frozen( '2026-01-31 23:59:59' ) );

Clock::freeze( '2026-07-15 12:00:00' ); // or a Unix time
Clock::advance( 61 );                   // and leave it stopped there
Clock::time();                          // time(), unless frozen
Clock::reset();                         // in tearDown()
```

`Clock::use( callable )` reads another source, asked every time. A clock given
a moment of its own always wins over a frozen one. Each plugin that bundles
this library under its own prefix has its own clock, so freezing it in one
plugin's tests leaves the rest on real time.

## Layout

* `src/Clock.php`, `Timestamp.php`, `Calendar.php`, `Site.php`, `Relative.php` and `Buckets.php`:
  the frozen-able clock, stored UTC times, adding months to them and plain calendar days, what the admin
  is shown, "3 minutes ago" and how a period is cut up for a chart.
* `src/Models/`: data shapes. `Range.php` is a from/to pair (end exclusive),
  `Preset.php` the date picker's named periods and `Interval.php` the grain a
  report is grouped by.
* `src/Ago.php` and `assets/js/ago.js`: "3 days ago" said in the browser;
  `assets/js/editor.js` its block editor half.
* `tests/` (PHPUnit, `composer test`) and `tests/js/` (Vitest, `npm run
  test:js`).

## Security

* A table, column or placeholder prefix put into SQL is checked against a plain
  identifier pattern and refused otherwise; values are always bound.
* A huge or reversed range from a request never runs away: buckets stop at 400
  for a chart and 20,000 for `Range::fill()`, `last_days()` is clamped, and two
  dates given backwards are swapped.
* A date typed by a person is strict: `2026-02-30` and "next friday" are not
  dates, and `parse_input()` answers a bad one with a 400.
* A zone name a visitor sends -- unknown, a path, a null byte -- reads as UTC,
  never as a fatal error.
* The zero date is no date, so "never expires" never reads as expired.
* `Site::relative_html()` escapes both the text and the title.

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
