=== Eventzura ===
Contributors: mujahidwp
Tags: events, calendar, event calendar, recurring events, rsvp
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast events calendar with recurring events, RSVP and iCal. No ads, no account, no external requests.

== Description ==

Eventzura is an events calendar for sites that want the essentials to simply work: create events, show them in a month calendar or a list, repeat them, and let people register.

Everything below is in the free plugin. There are no ads in your dashboard, no account to create and nothing is loaded from other servers.

= Events =

* Start and end date and time, or all-day and multi-day events.
* Venue and address, an online event link, cost, organizer and a "more information" link.
* Event categories.
* Uses the normal WordPress editor, featured image and excerpt.

= Recurring events =

* Repeat daily, weekly (on the weekdays you pick), monthly or yearly.
* Monthly on the same day ("the 15th") or the same weekday ("the second Tuesday", "the last Friday").
* Every 2 weeks, every 3 months and so on.
* End never, on a date, or after a number of times.
* Skip single dates, for example holidays.
* A recurring event is one page, not hundreds of near-identical pages.

= Calendar =

* Month calendar and a list of upcoming events. Visitors can switch between them.
* Category filter.
* Add it with the **Events Calendar** block or the `[eventzura]` shortcode.
* Works without JavaScript; with JavaScript, changing the month does not reload the page.
* On phones the month becomes a simple list of days.
* Keyboard and screen reader friendly.

= Event pages =

* A details card with date, place, cost and organizer.
* "Add to Google Calendar" and ".ics" download (Apple Calendar, Outlook).
* Optional "Show on map" link.
* Event structured data (schema.org) for search engines.
* An iCal feed visitors can subscribe to.

= Registration (RSVP) =

* Switch it on per event. Visitors enter their name, email and the number of people.
* Optional limit of places per date, with "places left".
* Confirmation email with a link to cancel.
* All registrations in one screen, with search and CSV export.
* Spam protection without a CAPTCHA.
* Works with the WordPress personal data export and erase tools.

= Switching from The Events Calendar? =

Eventzura can copy your events from The Events Calendar: titles, text, images, dates, venues, organizers, costs and categories. Your original events are not changed, so you can try Eventzura without risk.

= Light and private =

* One small style sheet and one small script, loaded only on pages that show the calendar or an event.
* Dates are stored in their own indexed table, so calendars stay fast with thousands of dates.
* No external services. The only links to other sites are the ones your visitors click (Google Calendar, map).

== Installation ==

1. Install and activate Eventzura.
2. Go to **Events → Add Event**, fill in the "Event details" box and publish.
3. Add the **Events Calendar** block or the `[eventzura]` shortcode to a page.

== Frequently Asked Questions ==

= How do I show the calendar? =

Add the "Events Calendar" block to a page, or the shortcode `[eventzura]`. Options: `[eventzura view="list" limit="5" category="music" switcher="no"]`.

Your events are also listed automatically at `yoursite.com/events/`. You can change that address under Events → Settings.

= Are recurring events really free? =

Yes. Daily, weekly, monthly and yearly patterns, intervals, end dates and skipped dates are all included.

= How far ahead are recurring events shown? =

Two years, and that window moves forward every day.

= Which time zone is used? =

The time zone of your site (Settings → General). A 19:00 event stays at 19:00 when daylight saving time changes.

= Does it send data to other servers? =

No. Eventzura makes no requests to other servers. The "Add to Google Calendar" and "Show on map" buttons are ordinary links that only open when a visitor clicks them.

= Can I sell tickets? =

Not in this version. RSVP registrations are free. You can put a link to your ticket shop in the "More information link" field.

= What happens to my events if I delete the plugin? =

Nothing, unless you switch on "Also delete all events, registrations and settings" under Events → Settings.

= Can I import from The Events Calendar? =

Yes. If Eventzura finds events from The Events Calendar, an "Import events" button appears under Events → Settings.

== Screenshots ==

1. The month calendar.
2. The list of upcoming events.
3. An event page with the details card and the registration form.
4. The "Event details" box with recurring options.
5. Registrations with CSV export.
6. Settings.

== Changelog ==

= 1.0.1 =
* Security: the RSVP form checks its nonce before reading any other field.
* Security: an existing registration can no longer be changed by sending the form again with the same email address. The owner gets their details and cancel link by email instead.
* Privacy: password-protected events are left out of the iCal feed, and their place, description, RSVP form and schema data stay hidden until the password is entered.
* Database: the attendee count query uses one placeholder per event ID.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.1 =
Security and privacy fixes for RSVP and password-protected events.

= 1.0.0 =
Initial release.
