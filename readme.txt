=== Parish Core ===
Contributors: greenberry
Tags: parish, catholic, church, mass times, events, liturgical
Requires at least: 6.6
Tested up to: 6.7
Requires PHP: 8.2
Stable tag: 15.6.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A comprehensive parish management system for Catholic parishes.

== Description ==

Parish Core provides a complete solution for managing your Catholic parish website.

**Dashboard Features:**

* Welcome banner with parish logo
* Today's Mass Times widget
* This Week's Mass Schedule (7-day grid with today highlighted)
* Today's Mass Readings (First Reading, Psalm, Gospel)
* Liturgical calendar panel (season, feast day, color)
* Content Overview with clickable stats and "Add" links
* Recent Newsletters sidebar widget
* Upcoming Events list
* Quick Actions (customizable)
* Resources links
* Developed by Greenberry footer

**About Parish Editor:**

* Parish identity (name, description, logo, banner)
* Contact information (address, phone, email, office hours)
* Diocese information with link
* Social media links (Facebook, YouTube, Livestream)
* Clergy & Staff management
* Dashboard Resources management
* Quick Actions customization

**Mass Times Scheduler:**

* Visual 7-day grid scheduler
* Support for multiple churches
* Recurring patterns (weekly, first/last of month)
* Livestream integration with URL
* Notes per mass
* Active/inactive toggle

**Events Calendar:**

* Month calendar view with navigation
* Click day to add event
* Click event to edit
* Event types (parish, sacrament, feast)
* Color-coded events
* Location and description fields

**Settings (Admin Only):**

* Feature toggles for all 15 modules
* Admin Color Scheme customization (8 color options)
* Reset colors to defaults
* Shortcode Reference with attributes

**Readings API Page:**

* API key configuration
* All 7 endpoints listed
* Individual Fetch buttons per endpoint
* Fetch All Readings button
* Shortcode reference

**Custom Post Types (12 total):**

* Death Notices, Baptism Notices, Wedding Notices
* Churches, Schools, Cemeteries
* Parish Groups, Newsletters, News
* Gallery, Reflections, Prayers

**Shortcodes with Attributes:**

* [parish_mass_times] - day, church_id, show_livestream, format (daily/weekly/simple)
* [parish_events] - limit, type, month, year, past
* [parish_reflection] - Latest reflection
* [parish_churches] - List all churches
* [parish_clergy] - Staff/clergy list
* [parish_contact] - Contact information
* [parish_prayers] - limit, orderby
* [daily_readings] - Today's readings
* [mass_reading_details] - Detailed readings
* [feast_day_details] - Feast day info
* [sunday_homily] - Sunday homily
* [saint_of_the_day] - Today's saint
* [next_sunday_reading] - Next Sunday

**Role-Based Access:**

* Editors: Dashboard, About Parish, Mass Times, Events, CPTs
* Admins: All above plus Settings, Readings API, Feature Toggles

== Installation ==

1. Upload `parish-core` folder to `/wp-content/plugins/`
2. Activate the plugin
3. Go to Parish > Settings to configure features and colors
4. Go to Parish > About Parish to set up parish information
5. Add churches first (needed for mass times/events)
6. Configure mass times and events
7. Use shortcodes in your pages

== Changelog ==

= 15.6.2 =
* Route all feast-day requests and calendar imports through the authenticated Catholic API over HTTPS.
* Preserve existing feast shortcodes, dashboard, slider, imported events and sync settings.
* Reject wrong-date feast responses and ignore legacy direct-provider caches.

= 15.6.1 =
* Remove raw settings and the readings API key from browser-side admin configuration.
* Isolate emailed PDF attachments in private temporary directories outside known web roots.
* Add regression coverage for staff-page credential exposure, certificate action authorization and CSRF checks.

= 15.6.0 =
* Use the site logo on certificate PDFs instead of the cross.
* Share certificate access with administrators, editors and contributors; remove priest-account setup.
* Refine the certificate workspace and add a Settings tab for email, retention and stationery.
* Email PDF attachments to the parish office by default, with a per-certificate override.
* Optional delete-after-email removes the issued record only after mail transport accepts the attachment; failed sends retain a retryable record.

= 15.5.5 =
* Use the Catholic API's direct Worker hostname for server-to-server requests so domain-level Bot Fight Mode cannot challenge WordPress hosts.
* Existing API keys, endpoints and cached data remain compatible.

= 15.5.4 =
* Consolidated certificate screens under one Parish > Certificates menu entry.
* Templates, issued certificates, stationery and access settings are reached inside Certificates.
* Keep certificate menus grouped when menu flattening is enabled and preserve priest-only permissions.

= 15.5.3 =
* Refresh expired readings in background jobs instead of blocking frontend and dashboard renders.
* Load only the active Parish admin screen module and remove the duplicate app bootstrap.
* Avoid autoloading large saved API responses and deduplicate overlapping refresh jobs.
* Skip pagination count queries in event blocks that do not display pagination.
* Back off briefly after calendar source failures instead of retrying for every visitor.

= 15.5.2 =
* Removed obsolete calendar calculations, compatibility handlers and duplicate Rosary Today renderer.
* Dashboard and slider use the same Catholic API calendar as liturgical shortcodes.
* Updated readings admin messages and rosary API dependency status.

= 15.5.1 =
* Liturgical day, week and rosary schedules now use the authenticated Catholic Readings API.
* Removed local calendar calculations and invalidate previously calculated caches on upgrade.
* Liturgical shortcodes validate dated API responses and share the existing readings API key.

= 15.5.0 =
* Replaced the Forms and Certs module with private parish certificates.
* Added priest-account access selection, Gutenberg template fields and searchable issued certificates.
* Added portrait A4 baptism, marriage and marriage-notification starters based on the supplied examples.
* Added immutable certificate snapshots, corrected copies and private PDF printing/downloads.
* Removed public forms, submissions, shortcodes, email actions and Turnstile configuration.

= 15.4.0 =
* Added Parish Forms and Certs with private certificate templates, shared stationery, PDF printing and email.
* Added public form shortcodes with Cloudflare Turnstile and a private office inbox.

= 15.3.3 =
* Added built-in print margins, a bottom-aligned newsletter footer, and a screen-only centre fold guide.

= 15.3.2 =
* Added a shared default template for new newsletters.
* Moved Newsletter Templates access to the Gutenberg sidebar and shortened the feature settings grid.

= 15.3.1 =
* Updated the plugin version for WordPress uploads.

= 15.3.0 =
* Added the opt-in Newsletter Designer with a landscape A4 Gutenberg layout, Direct Print and reusable newsletter templates.
* Fixed feature settings saves overwriting the configured readings API key with a masked value.
* Fixed one-off Mass Time cleanup across daylight-saving changes.
* Updated the JavaScript development tools to address dependency advisories.

= 15.2.4 =
* Switched the Catholic readings API base URL to https://api-feed.churchify.org/api/v1/.

= 15.2.3 =
* Enforced publishing and per-post permissions for Mass Times and parish-wide settings.
* Prevented protected content and disabled slider drafts from appearing in public output.
* Hardened iframe validation and rejected malformed REST payloads and calendar dates.
* Fixed local Mass times and recurring schedules across daylight-saving changes and leap years.
* Updated development dependencies, rebuilt editor assets, and completed uninstall cleanup.

= 15.2.2 =
* Fixed Catholic readings refreshes, stale shortcode caches, and the Mass Reading Details URL.
* Repaired missing endpoint cron jobs and twice-daily scheduling.
* Preserved the last successful reading on failures and added fetch diagnostics and retry controls.

= 2.2.0 =
* Added Today's Mass Times widget to dashboard
* Added This Week's Mass Schedule grid to dashboard
* Added Mass Readings card (First Reading, Psalm, Gospel) to dashboard
* Moved Liturgical panel to sidebar
* Added Recent Newsletters widget to sidebar
* Made Content Overview stats clickable with Add links
* Added Admin Color Scheme customization (8 colors)
* Added dedicated Readings API page with Fetch buttons
* Added Shortcode Reference panel with all attributes
* Added Prayers custom post type
* Added shortcode filters (day, church_id, format, type, month, year)
* Added Greenberry footer branding
* Fixed quick action default icons
* Improved responsive design

= 2.0.0 =
* Complete rewrite with React admin interface
* New dashboard with widgets
* About Parish editor
* Mass Times scheduler
* Events Calendar
* Feature toggles
* Liturgical calendar integration

= 1.0.0 =
* Initial release
