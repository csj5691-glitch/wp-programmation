=== CSJ Programmation ===
Contributors: Klodd65
Tags: events, calendar, schedule, shortcode, widget
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.9.37
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage meeting schedules in a MySQL table with an admin form, shortcodes and a widget. Shows Eastern and Paris times, and nothing when empty.

== Description ==

This plugin creates an empty MySQL table on activation (`{prefix}programmation_evenements`) and adds a **Programmation** admin page to add, edit and delete events. It uses the WordPress `DB_NAME`, `DB_USER`, `DB_PASSWORD` and `DB_HOST` constants through `$wpdb`: no database credentials are stored in the plugin.

Fields: meeting name, start date and time, end date and time (Eastern), topic, type (Normal, Atélier, Service, Groupe de travail, Activité), room (physique, vidéoconférence, hybride), link. Visitor local time is shown on request via a button. An event may end on a different day.

Shortcodes:

* `[programmation_form]` — add form on a page.
* `[programmation]` — full events table.
* `[programmation_en_cours]` — current event (renders **nothing** when there is none). Optional `heading="..."` attribute: large centred `<h2>` on the first line of the card.

`[programmation_form]` attributes: `access="admin"` (default), `access="logged"`, `access="public"`, `title`, `button`.

`[programmation]` filters: `type="service"`, `type="normal"`, `jour="2026-12-24"`, `jour="2026-12"`, `reunion="souper"`.

A **Programmation** widget is also available: table, current event or form, with optional filters.

An optional **sharing** setting adds buttons to copy the link, post to Facebook or X, send by e-mail, or download a calendar file (`.ics`) for each event. Buttons appear in the table, in the current-event block and under the whole schedule. Nothing is sent to an external service: the buttons are plain links. No extra database table is used; a single setting is stored in `wp_options`.

Each event also gets a **Votre heure** (your time) value. The browser detects the reader's timezone with the native `Intl` API and stores only its IANA name (for example `America/Vancouver`) in a first-party cookie. When that cookie is available, the cell shows the local time with its abbreviation (for example `17:00 PST` instead of `20:00 EST`). When cookies are refused, JavaScript is disabled or the timezone is unknown, the cell keeps the **Eastern time** instead. No IP lookup, no external service, no data sent anywhere. The Eastern and Paris columns always remain readable.

= What makes this plugin different =

* **Three time zones at a glance**: Eastern, Paris and the reader's own local time, all calculated automatically, including daylight saving changes.
* **Privacy-friendly fallback**: local time is used only when the visitor's browser can store a one-year, first-party timezone cookie; otherwise the universal time stays Eastern.
* **Conditional display**: shortcodes produce no text, row or invented value when the database is empty or no meeting is in progress.
* **Optional local import**: if a data file is placed in the plugin folder, an import button appears in the admin. The file is not shipped with the plugin.
* **Three entry points**: admin page, shortcode form and widget, all feeding the same table.

== Installation ==

1. Upload the ZIP via Plugins → Add New → Upload Plugin.
2. Activate the plugin.
3. Open the **Programmation** menu to enter events.
4. Add `[programmation]` or `[programmation_form]` to a page, or use the widget.

== FAQ ==

= How do I add the form to a page? =
Open the page, switch to Text/Code mode (or use a Shortcode block), enter `[programmation_form]`, then publish.

= How is the local time chosen? =
The browser reads its own timezone with `Intl` and saves it in a first-party cookie named `wpprog_tz` (one year, `SameSite=Lax`). The cookie contains only a timezone name. If the cookie cannot be stored, the plugin displays Eastern time for that event instead. Nothing is sent to a server and no geolocation is used.

= How do I enable the share buttons? =
Open the Programmation admin page and check **Partage**, then save. The buttons are added to `[programmation]`, `[programmation_en_cours]` and the widget.

= How do I add the widget? =
Appearance → Widgets, drag **Programmation** into a sidebar, choose the display and save.

= Where is the data stored? =
In the MySQL table `{prefix}programmation_evenements`, visible in phpMyAdmin. Deactivation keeps the data; deleting the plugin drops the table.

= Do I need to create a MySQL password? =
No. The plugin uses the constants provided by WordPress through `$wpdb`.

= How do I import events in bulk? =
Place a `programmation-import-data.php` file in the plugin folder. The import button then appears in the **Programmation** menu. Import is repeatable without duplicates. Remove the file after importing.

= How do I create a shortcode or a widget? =
A shortcode is registered with `add_shortcode()` and its callback returns an HTML string. A widget is registered with `widgets_init` and a class extending `WP_Widget` (`__construct`, `widget`, `form`, `update`). See `wp-programmation.php` and `class-widget.php`.

= Where are the plugin assets? =
Directory images such as the icon and banner are not part of the plugin ZIP. They are uploaded separately to the WordPress.org SVN `assets` directory after approval, as required by the directory guidelines.

== Copyright ==

CSJ Programmation © 2026 Klodd65. All source files (PHP, CSS, JavaScript, translation files and documentation) are part of this work and are released under the GNU General Public License v2 or later.

== Changelog ==

= 1.9.37 =
* Added: optional background image URL for the current-event card (widget setting and `background` attribute of `[programmation_en_cours]`), with a light overlay so the text stays readable; kept across automatic refreshes.

= 1.9.36 =
* Added: the current-event card (widget and `[programmation_en_cours]`) refreshes itself every minute, so the next event appears automatically when the current one ends, without reloading the page.
* Added: `csj-programmation/v1/current` REST route used by the refresh script (public event data, no-cache headers).

= 1.9.35 =
* Change: new `csj_programmation_current_heading` filter lets a companion plugin set the large centred `<h2>` heading of the current-event card (widget and `[programmation_en_cours]`); the heading is no longer bold.

= 1.9.34 =
* Change: optional `heading` attribute on `[programmation_en_cours]` renders a large centred `<h2>` as the first line of the current-event card; the Schedule widget in "Current event" mode uses its Title field for this heading.

= 1.9.33 =
* Change: the current-event card ([programmation_en_cours] shortcode and Schedule widget in "Current event" mode) now shows the event date above the time, in the same font, converted to the visitor timezone.

= 1.9.32 =
* Change: front-end stylesheet provides the date line above the time in the current-event card, with the same font as the time.
* Change: visitor timezone conversion also applies to the event date (evening meetings can fall on the next day in Europe).

= 1.9.31 =
* Plugin Check: documented the interpolated table name in the front-end edit existence check (the %i placeholder requires WordPress 6.2 and the plugin supports 5.8).

= 1.9.30 =
* Plugin Check: replaced the concatenated SQL string in the front-end edit check with a prepared statement using a table variable, removing two "PreparedSQL.NotPrepared" errors.

= 1.9.29 =
* Change: plugin classes are renamed with a CSJ_ prefix, so a leftover copy of an older version can no longer cause a "Cannot redeclare class" fatal error.
* Fix: other copies of the plugin still active in wp-content/plugins are deactivated automatically on activation and on upgrade.

= 1.9.28 =
* Fix: activating the plugin no longer fails when a leftover copy of CSJ Programmation is still installed and active; the duplicate copy is automatically deactivated during activation.

= 1.9.27 =
* Fix: removed an incorrect duplicate-copy check that could stop the plugin from loading (the activation hook was then never registered, so no database table was created).
* Note: if activation fails with "Cannot redeclare class WP_Programmation", an old copy of the plugin is still present in wp-content/plugins; delete the extra folder.

= 1.9.26 =
* Fix: the duplicate-copy guard now also detects an older copy of the plugin that has no guard, so activating the new version no longer triggers a fatal error while an old folder is still active.

= 1.9.25 =
* Fix: activation no longer fails with "Cannot redeclare class WP_Programmation" when an old copy of the plugin is still present; only one copy of the code is loaded.

= 1.9.24 =
* Plugin Check: updated "Tested up to" to 7.2 and documented intentional legacy database queries.

= 1.9.23 =
* Added copyright notices to all source files (PHP, CSS, JavaScript, translations and documentation).

= 1.9.22 =
* Front-end form: simplified action selector to "Add event" / "Edit event".

= 1.9.21 =
* Front-end form: added action selector (Add event / Edit event) with event picker for logged-in users.

= 1.9.20 =
* Form: added Address field above Room name for in-person and hybrid events.

= 1.9.19 =
* Form: conditional room fields - In person shows room name, Videoconference shows link, Hybrid shows both.

= 1.9.18 =
* Made the separator between current and next event thicker and more visible (#1b6b5c).

= 1.9.17 =
* Added a 75% horizontal separator between the current event and the next event in the current-event shortcode and widget.

= 1.9.16 =
* Meeting links are active only from 15 minutes before the event start until the event ends.

= 1.9.15 =
* Current event shortcode/widget now also shows the next upcoming event in the same block.

= 1.9.14 =
* Internationalization: all user-facing strings now use gettext with the `csj-programmation` text domain.
* Added `languages/csj-programmation.pot` and French translation (`fr_FR`).

= 1.9.12 =
* Database cleanup: legacy Eastern/Paris columns are migrated to UTC and removed from the table schema.

= 1.9.11 =
* The front-end JavaScript is now loaded with the `defer` attribute.

= 1.9.10 =
* Fixed initialization with LiteSpeed Cache: the opt-in button now loads on window load instead of DOMContentLoaded.

= 1.9.9 =
* UTC time is now shown alone by default. After opt-in, the same cell is replaced by the visitor's local time.

= 1.9.8 =
* Uses a new opt-in cookie name (`wpprog_tz_optin`) so cookies set automatically by older versions do not count as consent.

= 1.9.7 =
* Removed the Paris time column. The table now shows UTC time; visitor local time is opt-in via a button.

= 1.9.6 =
* Added UTC datetime columns `debut_utc` and `fin_utc`, populated automatically.

= 1.9.5 =
* Removed the Paris time column. Visitor local time is now opt-in: a button stores the timezone cookie and converts the cells.

= 1.9.4 =
* Added merged datetime columns `debut_est`, `fin_est`, `debut_paris`, `fin_paris`. Existing data is migrated automatically.

= 1.9.3 =
* Times are now stored with seconds (HH:MM:SS) in `heure_est`, `heure_est_fin`, `heure_paris` and `heure_paris_fin`.

= 1.9.2 =
* Storage split: `heure_est` and `heure_paris` now hold only the start time; end times are stored in `heure_est_fin` and `heure_paris_fin`. Existing data is migrated automatically.

= 1.9.1 =
* Type and room are now chosen from lists: type offers Normal, Atélier, Service, Groupe de travail and Activité; room offers Physique, Vidéoconférence and Hybride. No default room is pre-filled.

= 1.9.0 =
* The admin form and `[programmation_form]` now have explicit start date/time and end date/time fields. Events can span multiple days.
* Existing events keep their dates and times; a nullable end-date column is added automatically and the current-event check, local time conversion and `.ics` export use it.

= 1.8.1 =
* Security: the front-end form no longer trusts a submitted access level. The allowed level is bound to the server-generated nonce, then checked again with the matching capability or login requirement.
* Removed directory icon and banner images from the plugin ZIP; they are uploaded separately to the WordPress.org SVN `assets` directory.

= 1.8.0 =
* "Votre heure" now falls back to Eastern time when the visitor's timezone cookie is unavailable, and shows the local time with its zone abbreviation (for example `PST`) when the cookie is stored. Detection stays automatic and uses only the browser's native `Intl` API.

= 1.7.0 =
* Added optional share buttons for each event and for the whole table: copy link, Facebook, X, e-mail and `.ics` calendar download. Enabled from the Programmation admin page. No external request and no additional database table.

= 1.6.0 =
* Added the reader's local time: the table and the current-event block now show "Votre heure", converted in the browser with `Intl` (works for Vancouver, Paris, Toronto, or any timezone).

= 1.5.1 =
* Plugin Check fixes: escaped output, sanitized nonce input and removed the discouraged `load_plugin_textdomain()` call.

= 1.5.0 =
* Simplified name: `CSJ Programmation`. No event data is included in the public plugin.
* Optional local import via a data file placed in the plugin folder, with no MySQL credentials to enter.

= 1.4.0 =
* Distinctive name, translation domain loaded and stricter form field sanitization.

= 1.3.0 =
* **Programmation** widget with table / current / form display and optional filters.

= 1.2.0 =
* MySQL table and import button via `$wpdb`.

= 1.1.0 =
* `[programmation_form]` shortcode with access control and anti-spam field.

= 1.0.0 =
* Initial release: empty MySQL table, admin form, shortcodes.

== Upgrade Notice ==

= 1.9.6 =
UTC datetime columns are added and populated automatically. Update recommended.

= 1.9.4 =
Merged datetime columns are added and populated automatically. Update recommended.

= 1.9.3 =
Times are now stored with seconds. Existing events are migrated automatically. Update recommended.

= 1.9.2 =
The time columns are split into start and end times; existing events are migrated automatically. Update recommended.

= 1.9.1 =
The type and room fields are now drop-down lists, with no default room pre-filled. Update recommended.

= 1.9.0 =
The forms now include separate start and end dates/times. Existing events are preserved and upgraded automatically. Update recommended.

= 1.8.1 =
Security fix for the front-end form and removal of directory images from the plugin ZIP. Update recommended.

= 1.8.0 =
Visitors without a timezone cookie now see Eastern time instead of an empty "Votre heure" cell. Update recommended.

= 1.6.0 =
Events are now displayed in the visitor's own timezone in addition to Eastern and Paris. Update recommended.

= 1.5.1 =
Plugin Check compatibility fixes. Update recommended.

= 1.5.0 =
Generic public release: the name becomes `CSJ Programmation` and no private data is bundled. Update recommended.
