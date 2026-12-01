# Parish Core

A comprehensive parish management system for Catholic parishes built for WordPress.

**Version:** 15.6.2
**Requires WordPress:** 6.6+
**Requires PHP:** 8.2+
**License:** GPL v2 or later

## Description

Parish Core is a feature-rich WordPress plugin designed specifically for Catholic parishes. It provides a complete content management system for managing church schedules, clergy, events, sacraments, and more.

## Features

### Custom Post Types

The plugin registers the following custom post types for managing parish content:

| Post Type | Description |
| --------- | ----------- |
| **Churches** | Manage multiple churches within a parish |
| **Mass Times** | Configure recurring Mass schedules with flexible recurrence rules |
| **Clergy** | Staff profiles for priests, deacons, and parish staff |
| **Events** | Parish events with date/time management |
| **Baptisms** | Baptism scheduling and records |
| **Weddings** | Wedding scheduling and management |
| **Death Notices** | Memorial notices and obituaries |
| **Groups** | Parish groups and ministries |
| **Galleries** | Photo galleries for parish events |
| **History** | Parish history entries |
| **Newsletters** | Parish newsletter management |
| **Prayers** | Prayer resources |
| **Reflections** | Spiritual reflections and meditations |
| **Schools** | Associated school information |
| **Services** | Parish services information |
| **Cemetery** | Cemetery plot and records management |

### Schedule System

- Intelligent Mass schedule generator with recurrence rules
- Support for weekly, monthly, and custom schedules
- Exception handling for holidays and special occasions
- Automatic schedule caching for optimal performance
- Shortcode integration for frontend display

### Block Editor Integration

- Full Block Editor (Gutenberg) support
- Block Bindings for dynamic content
- Custom meta field support
- REST API integration

### Newsletter Designer

1. Enable **Newsletter Designer** in **Parish → Settings → Features**. Keep **Newsletters** enabled too.
2. Add a newsletter and fill the parish masthead, the two columns, and the footer using Gutenberg blocks. The post title above the sheet is used to identify the issue in WordPress.
3. Open **Newsletter Designer** in the editor toolbar and choose **Direct Print**. The current edits print on A4 landscape with 12 mm margins and a clear gutter between the two columns. The centre fold guide appears on screen only. The footer sits at the bottom of a single-sheet issue. Long issues can run onto additional sheets.
4. Choose **Save as Template** to turn the current layout into a template draft. Open **Newsletter Templates** from the designer sidebar to edit a template, duplicate it, or create a newsletter draft from it.
5. Editors and administrators can choose **Default template for new newsletters** and save it from the same sidebar. **Add New Newsletter** starts with the current saved content of that template. Select **A4 starter layout** to restore the built-in layout.

Open an older issue to edit or print its existing layout.

### Certificates

1. Enable **Certificates** under **Parish → Settings → Features**.
2. Administrators, editors and contributors can use **Parish → Certificates**. The page has Create, Templates, Issued certificates and Settings tabs; there is no priest-account setup.
3. Open **Parish → Certificates** with an administrator, editor or contributor account. Three editable starters are installed automatically: **Birth and Baptismal Certificate**, **Certificate of Marriage**, and **Notification of Marriage**. All use portrait A4 and contain the fields from the supplied examples. The notification includes a return acknowledgement and both parish stamp areas.
4. Open the **Settings** tab to set the parish name, diocese, office address, signature label and seal label. These default to the site’s parish settings.
5. Choose **Create certificate**, enter the register details and create it. The issue date defaults to today in the WordPress timezone. When retaining records, open the saved PDF to check and print, or download it. When delete-after-email is selected, use the PDF attachment in the office mailbox instead. The paper copy has space for a handwritten signature and parish seal.

To customise a template, choose **Edit template**. Edit its wording and tables in Gutenberg; open the **Certificate fields** toolbar button to change inputs, required fields, A4 orientation or the automatic signature/seal footer. Place a token such as `{{full_name}}` in a paragraph or table cell where the entered value should appear. The editor flags undefined tokens and duplicate field keys. Save before using **Preview saved template PDF**. Supported blocks include paragraphs, headings, tables, lists, columns, groups, quotes, separators and spacers. The green and gold print frame is shared; the PDF preview shows the final print layout.

The private archive is searchable by certificate title and the person’s name. **Create a corrected copy** prefills saved details and creates a separate record using the current template. Issued certificates retain their original wording, values, stationery, orientation, issuing user and timestamp even after a template changes. Old issued certificate records remain printable. The former public forms, submission endpoint, shortcodes and Turnstile setup have been removed; existing stored submissions are retained in the database rather than deleted. The internal feature and storage keys keep their legacy names for upgrade compatibility.

PDFs are generated on demand behind authenticated `wp-admin` actions with capability and nonce checks. They are not saved in the public uploads directory. Gutenberg’s template REST endpoints are restricted to administrators, editors and contributors; issued records have no REST endpoint.

To build an installable ZIP with the PDF library, run `npm run plugin-zip` (Composer and PHP DOM/Mbstring are required). Run the certificate integration checks only on a disposable WordPress installation with `PARISH_REVIEW_TEST_SITE` enabled: `php tests/certificates-regression.php /path/to/wordpress`. An optional second path writes sample PDFs for print-layout review.

New certificates embed a snapshot of the site logo (falling back to the Parish logo
or site icon). In **Certificates → Settings**, email to the parish office is on by
default; the office address defaults to the Parish email. Each issue form can
switch emailing off unless delete-after-email is enabled. The optional deletion
setting is off by default and does not bulk-delete existing records. After
WordPress accepts an email, it permanently removes that issued record and its
fields; attachments are temporary, private files removed after each send attempt.
A failed email keeps the record and offers a retry. WordPress accepting mail does
not confirm inbox delivery; mail logs, mailbox copies and hosting backups are
outside this plugin's retention control.


### Liturgical Features

- Daily readings integration
- Feast day calendar integration
- Rosary scheduling and content
- Liturgical calendar support

The liturgical and rosary shortcodes use the authenticated Catholic Readings API at
`https://catholic-readings-api.greenberry.workers.dev/api/v1/`. Configure the existing
Readings API key in Parish Core settings. `[liturgical_day]`, `[liturgical_week]`,
`[rosary_days]`, `[rosary_today]`, `[rosary_full]`, `[rosary_week]` and
`[rosary_series]` use the API calendar and seasonal schedules. Old calculated
caches are ignored automatically. If current API data is unavailable, the plugin
shows an unavailable message rather than calculating a replacement calendar.

`[feast_day_details]`, the feast slider, dashboard and optional event imports also
use the same authenticated HTTPS Catholic API. No shortcode or sync setting
changes are needed. Existing imported events are preserved. The Worker caches a
validated general-en calendar month centrally and serves daily/monthly data;
WordPress no longer contacts the old calendar provider directly. The provider
connection from the Worker remains HTTP because that source has no working HTTPS
listener; this change does not provide encryption for that upstream connection.


Expired or missing reading/calendar data queues a deduplicated WP-Cron refresh.
Rendering uses saved readings immediately; liturgical data from another date and
legacy calculated data remain hidden until a current API response is available.
Manual Fetch actions still refresh immediately. Keep WP-Cron or a hosting-provided
cron runner enabled so queued work can run. Large saved API responses are excluded
from WordPress's autoloaded options on the next admin visit after upgrading.


### Admin Features

- Intuitive admin interface
- Taxonomy filters for easy content organization
- Custom admin color schemes
- Bulk editing support

### Shortcodes

The plugin provides shortcodes for embedding content:

- `[church_schedule]` - Display church Mass schedules
- `[parish_events]` - Show upcoming events
- `[parish_clergy]` - Display clergy directory
- Rosary-related shortcodes

### REST API

Full REST API support for:

- All custom post types
- Schedule generation
- Meta field access
- Third-party integrations

## Installation

1. Upload the `parish-core` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Navigate to the Parish Core settings to configure features
4. Start creating content using the new post types

## Requirements

- WordPress 6.6 or higher
- PHP 8.2 or higher
- MySQL 5.7+ or MariaDB 10.3+

## Performance

Parish Core is optimized for production use:

- **Query Optimization:** Uses `update_post_meta_cache()` to prevent N+1 database queries
- **Transient Caching:** Expensive shortcode operations are cached for 5 minutes
- **Conditional Asset Loading:** CSS/JS only loads on pages that need it
- **Efficient Database Queries:** Paginated queries with sensible limits

## Security

The plugin follows WordPress security best practices:

- All user inputs are sanitized using `sanitize_text_field()`, `sanitize_textarea_field()`, etc.
- All outputs are escaped using `esc_html()`, `esc_attr()`, `esc_url()`, etc.
- REST API endpoints use proper permission callbacks
- Nonce verification for all form submissions
- Capability checks before sensitive operations
- Direct file access prevention

## Development

Install Composer locally to build the upload ZIP. `npm run plugin-zip` installs the locked PDF dependency and includes it in the ZIP. PDF generation requires PHP’s DOM and Mbstring extensions.

### Directory Structure

```text
parish-core/
├── assets/
│   ├── css/           # Frontend and admin stylesheets
│   └── js/            # Frontend and admin scripts
├── includes/
│   ├── cpt/
│   │   ├── modules/   # CPT definitions (one folder per type)
│   │   ├── class-parish-cpt-registry.php
│   │   ├── class-parish-meta-registry.php
│   │   └── class-parish-cpt-templates.php
│   ├── schedule/      # Schedule generation system
│   └── *.php          # Core plugin classes
├── languages/         # Translation files
└── parish-core.php    # Main plugin file
```

### Adding a New Post Type

1. Create a new folder in `includes/cpt/modules/your-type/`
2. Add `post-type.php` returning an array with `post_type`, `args`, and optional `feature`
3. Optionally add `tax.php` for custom taxonomies
4. The CPT Registry will auto-discover and register your post type

### Hooks & Filters

The plugin provides various hooks for customization:

```php
// Modify schedule generation arguments
add_filter( 'parish_schedule_args', 'your_function' );

// Hook into cache clearing
add_action( 'parish_schedule_cache_cleared', 'your_function' );
```

## Changelog

### 15.6.2

- Route feast-day displays and calendar imports through the authenticated HTTPS Catholic API.
- Retain the existing shortcode, slider, dashboard and event-sync behavior.
- Validate current feast dates and replace legacy direct-provider caches.

### 8.9.0

- Performance optimizations: N+1 query fixes and transient caching
- Enhanced shortcode caching with automatic invalidation
- Code cleanup and removal of deprecated properties
- Security audit and hardening
- Production-ready release

## Support

For support and feature requests, please visit [https://greenberry.ie](https://greenberry.ie).

## License

Parish Core is licensed under the GPL v2 or later.

```text
This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.
```
