# Parish Core 15.2.4 review

Reviewed on 16 September 2026. The updated installation package is `parish-core.zip`.

This release includes the earlier Catholic readings repair and the additional fixes below. The review found reproducible bugs and security weaknesses, fixed them, and added regression coverage. It is not a guarantee that every possible bug or vulnerability has been eliminated.

Version 15.2.4 switches all seven Catholic endpoints from the Greenberry host to `https://api-feed.churchify.org/api/v1/`. Both supplied hosts published matching endpoint paths and query-key authentication in their API documentation. The Churchify daily readings endpoint returned the expected HTTP 401 without a key. The existing API-key setting and free/local integrations are unchanged. The 22 readings checks were rerun for this URL change; the wider integration/build results below describe the preceding 15.2.3 review.

Files changed specifically for 15.2.4: `includes/class-parish-readings.php`, `parish-core.php`, `README.md`, `readme.txt`, `package.json`, `package-lock.json`, `SECURITY_REVIEW.md`, and `parish-core.zip`.

## Fixes

| Area | Result |
| --- | --- |
| Catholic readings and shortcodes | Overdue Catholic readings refresh when requested, even when their cron event has failed to run. A successful fetch immediately changes the shortcode cache key. Failed fetches retain the last successful content and record useful diagnostics. Automatic retries are throttled and simultaneous requests use a lock. The Mass Reading Details URL is corrected. |
| Readings cron | Missing endpoint jobs repair themselves. Twice Daily uses two daily jobs, obsolete jobs are removed, and four/six-hour schedules start at the next interval. Manual fetch and scheduling failures are reported accurately. |
| Mass Times permissions | Publishing requires publishing capability. Updating, cancelling, restoring, and deleting a Mass Time checks permission for that specific post. Authors cannot modify another author's Mass Times; contributors cannot publish through the custom API. |
| Parish-wide settings | About Parish, slider settings, and legacy schedule writes require `edit_others_posts`. Feast synchronisation also requires publishing capability. Relevant menu permissions match these restrictions. |
| Public content | Password-protected content is excluded from public shortcode, slider, event-block, and Mass schedule queries. Public slider preview no longer includes disabled slide definitions. Block bindings reject unregistered metadata, fields unavailable in REST view context, and inaccessible posts. |
| Embeds | Every iframe is parsed and checked against the trusted host list. Multiple iframes, uppercase attributes, and unquoted attributes cannot bypass the host check. The existing HTML attribute allowlist remains enforced. |
| Request validation | Non-object JSON write bodies and malformed Mass fields receive validation errors. Invalid dates, reversed/oversized schedule ranges, and out-of-range calendar requests are rejected. Feast sync is limited to 12 months. |
| Mass schedules | Local times are parsed in the WordPress timezone. Recurrence respects its start and inclusive end date. Daily dates remain unique at the autumn clock change; fortnightly schedules keep their week parity through spring. February 29 yearly events do not shift into March. Partial updates preserve title details. |
| Old schedule API | Obsolete template creation/update and override creation routes return HTTP 410 with a migration message. They previously called missing methods or wrote data unused by the current scheduler. The shipped admin uses `/parish/v1/mass-times`. Custom clients using those obsolete write routes must migrate. |
| Startup and uninstall | Readings and slider label setup runs at `init` to avoid premature translation loading. Uninstall clears endpoint diagnostics, locks, and scheduled jobs, while retaining parish posts. |
| Development dependencies | Updated WordPress build tools and patched dependency overrides; rebuilt editor assets. The npm audit went from 72 reported vulnerabilities to zero. These are development dependencies, excluded from the installation ZIP. |

Permission and validation changes follow WordPress's [custom endpoint guidance](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/) and [capability checks](https://developer.wordpress.org/reference/functions/current_user_can/). Embed inspection uses the [WordPress HTML Tag Processor](https://developer.wordpress.org/reference/classes/wp_html_tag_processor/).

## Verification

- **22/22 readings regression checks passed:** actual WordPress hooks, shortcodes, and cron functions, with isolated HTTP/options/transients. Covers all seven Catholic endpoints, stale cache recovery, failures, retry/lock behaviour, credentials, and scheduling.
- **25/25 integration checks passed:** activated plugin in a disposable WordPress 7.1 installation using PHP 8.4.3, SQLite Database Integration, and the Europe/Dublin timezone. Covers real REST dispatch, administrator/editor/author/contributor permissions, protected content, embeds, malformed requests, recurrence, registered admin dependencies, and uninstall.
- **104 PHP files and 15 shipped JavaScript files passed syntax checks.** `git diff --check` passed.
- Production build passed with Node 24.21.0 and `@wordpress/scripts` 35.0.0. The development engine requirement is recorded in `package.json`.
- **`npm audit`: 0 known vulnerabilities** at review time. This checks the npm dependency tree; it is not a security certification of the PHP plugin or hosting environment.
- The ZIP passed integrity checks. Its **127 files match the current workspace**. It contains no `node_modules`, tests, site configuration, or hidden files.

To rerun the readings suite, supply a downloaded WordPress core directory:

```sh
php tests/readings-regression.php /path/to/wordpress-core
```

The integration suite requires a disposable WordPress installation with Parish Core active and `PARISH_REVIEW_TEST_SITE` defined as `true` in its configuration. It exercises uninstall and must never run against a real parish site:

```sh
php tests/security-regression.php /path/to/disposable/wordpress
npm ci --ignore-scripts
npm run build
npm audit
npm run plugin-zip
```

Use a Node version supported by `package.json`; Node 24 was used for the build.

## Exact files updated

Paths below are relative to the `Greenberry_Parish_Core` directory. The table includes both the original readings repair and this broader review.

| File | Change |
| --- | --- |
| `parish-core.php` | Release version, iframe validation, date helpers, recurrence sanitisation. |
| `includes/class-parish-readings.php` | Original readings refresh, cache, failure diagnostics, fetch lock, URL, and cron repairs; Churchify API base URL in 15.2.4. |
| `assets/js/parish-core-admin-readings.js` | Original admin fetch diagnostics and failure reporting; retained in this release. |
| `includes/class-parish-rest-api.php` | Readings responses, capability checks, validation, Mass updates, public preview, schedule filtering, and obsolete-route handling. |
| `includes/class-parish-admin-ui.php` | Menu capability checks. |
| `includes/class-parish-auto-title.php` | Local-time parsing for Mass titles. |
| `includes/class-parish-block-bindings.php` | Metadata registration, visibility, and value checks. |
| `includes/class-parish-core.php` | Deferred readings initialisation. |
| `includes/class-parish-feast-days.php` | Sync capability, date/range validation, bounds, and cron timezone. |
| `includes/class-parish-shortcodes.php` | Password-protected content filtering and cache versioning. |
| `includes/class-parish-slider.php` | Password-protected content filtering and deferred label setup. |
| `includes/cpt/modules/events/block.php` | Protected event filtering. |
| `includes/cpt/modules/events/calendar-block.php` | Protected event filtering. |
| `includes/cpt/modules/events/list-block.php` | Protected event/church filtering. |
| `includes/cpt/modules/events/sacrament-block.php` | Protected event filtering. |
| `includes/schedule/class-parish-schedule-generator.php` | Local times, recurrence/date bounds, protected Mass filtering, and stored recurrence sanitisation. |
| `uninstall.php` | Endpoint data and cron cleanup. |
| `package.json` | Version, patched build dependencies, supported Node versions, and packaging file list. |
| `package-lock.json` | Resolved development dependency updates. |
| `build/editor-blocks.js` | Rebuilt production editor bundle. |
| `build/editor-blocks.asset.php` | Rebuilt editor dependency/version metadata. |
| `README.md` | Release version. |
| `readme.txt` | Release metadata, requirements, and changelog. |
| `tests/readings-regression.php` | Added during the original readings repair; retained. |
| `tests/security-regression.php` | Added integration regression suite. |
| `SECURITY_REVIEW.md` | This review and exact file list. |
| `parish-core.zip` | Rebuilt installation package, version 15.2.4. |

Existing edits in `includes/cpt/modules/newsletter/post-type.php` and `includes/cpt/modules/newsletter/template.php` were preserved byte-for-byte. They are included in the current-workspace ZIP but were not changed by this review.

## Limits and live-site checks

The free calendar integration still uses `http://calapi.inadiutorium.cz` as its first source. The HTTPS connection failed from this environment, so changing it to HTTPS-only would have risked breaking that working integration. This remains an unencrypted external dependency. A working HTTPS endpoint or replacement provider is needed to remove that limitation. Catholic API credentials are not sent to the free calendar provider.

Authenticated Catholic API calls, hosting cron configuration, theme/other-plugin compatibility, and full-page/CDN cache behaviour were not tested on the live parish site. Outbound HTTP and email were blocked in the disposable integration installation. The Browser tool reported no available browser, so visual admin/editor checks could not be completed. Only the stated PHP/WordPress/database environment was exercised; the complete supported version matrix was not tested.

After installing the ZIP, check Fetch Now for each Catholic endpoint and its Last Fetched/Last Attempt result, then view the corresponding shortcode pages after clearing any full-page cache. Confirm a later scheduled fetch occurs and review the admin/editor screens with the site's theme and other plugins active.

Package SHA-256: `52688d1a5efb34d5c4ebbf9b975e5b1945ad88294a998eebd88a6658b1f879b1`.
