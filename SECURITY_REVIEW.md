# Parish Core 15.6.2 security review

Reviewed 30 November 2026. This is a source review and disposable-site test result,
not independent certification or a live-host penetration test.

## Confirmed issue and repair

Versions through 15.6.0 put `Parish_Core::get_settings()` into the browser's
`parishCore` configuration on Parish admin screens. That included the unmasked
readings API key. Staff able to open those screens could read the key even when
the settings REST endpoint was restricted to administrators. The affected secret
is the Catholic Readings API key; this configuration does not contain Cloudflare
account credentials.

15.6.1 removes that configuration field entirely. The shipped screen modules do
not consume it; they use their existing permission-checked REST endpoints. The
server-side key and masked settings response retain their established behavior.
A new integration check reproduces the exposure on the previous source and passes
with this change for administrator, editor, author and contributor screens.
Consider rotating affected readings keys, especially if users who had access to
those screens should not know the API credential. Rotation must coordinate the
Worker's accepted keys and the WordPress sites using them; this review did not
change credentials on production sites.

## Verified controls

- Certificate capabilities allow administrators, editors and contributors, as
  requested. These roles are trusted with certificate records and delivery
  settings. Authors, subscribers and anonymous visitors are denied.
- Certificate template REST reads/writes/revisions enforce certificate access.
  Issued records have no REST endpoint and are private, nonpublic post records.
- Certificate settings, issuing, emailing and starter-template actions require
  the appropriate capability, POST method and action nonce. PDF actions require
  capability and a resource/action-specific nonce. Direct handler tests reject
  unauthorized users, invalid nonces and GET settings writes.
- Input fields have allowlisted types, required/length/date/email checks and
  escaped merge values. Printed body markup is allowlisted. PDF rendering
  disables remote resources, PHP and JavaScript and allows embedded image data.
- Email attachments now live inside random private 0700 directories and are
  created with 0600 permissions. Known WordPress, uploads and server document
  roots are rejected as temporary locations. File permissions and writes must
  succeed. Temporary files/directories are removed after normal send attempts.
- Mail failure retains the private issued record. Delete-after-email is opt-in
  and requires mail acceptance first. Delivery locking and a sent marker guard
  ordinary concurrent sends and deletion retries. Tests cover successful sends,
  failed sends, concurrency, deletion failure and retry without resending.
- Existing REST permission, protected-content, request-validation, recurrence,
  embed and API-key masking/preservation checks pass.

## Validation

- 27/27 broader WordPress security integration checks passed, including the new
  admin-JavaScript credential regression.
- Certificate permission/REST/PDF, menu and email/retention suites passed.
- Certificate action authorization/CSRF checks passed against actual WordPress
  handlers. No certificate action executed during those denial tests.
- 39/39 readings regression checks and four WordPress performance checks passed.
- Composer audit of runtime PHP dependencies reported zero advisories or
  abandoned dependencies. npm audit reported zero known vulnerabilities; npm
  development dependencies are excluded from the installable ZIP.
- Outgoing certificate email was intercepted in tests. No real mailboxes were
  contacted. Live SMTP delivery and hosting configuration were not audited.

Run these only against a disposable site whose configuration explicitly defines
`PARISH_REVIEW_TEST_SITE` as true:

```sh
php tests/security-regression.php /path/to/disposable/wordpress
php tests/certificate-security-regression.php /path/to/disposable/wordpress
php tests/certificates-regression.php /path/to/disposable/wordpress
php tests/certificate-delivery-regression.php /path/to/disposable/wordpress
php tests/certificate-menu-regression.php /path/to/disposable/wordpress
```

The broader security suite exercises uninstall. Never run it on a live site.

## Remaining limitations

15.6.2 sends all WordPress feast-day requests and event imports to the authenticated
HTTPS Catholic API. The plugin no longer contacts the calendar provider directly.
The Worker fetches the fixed public `general-en` calendar over HTTP, validates and
caches complete months, and never forwards client credentials to that provider.
Redirects and oversized/malformed responses are rejected; failures retain matching
cached data. The upstream HTTP leg still lacks transport confidentiality and
integrity. Schema validation cannot detect a plausible but falsified calendar;
a compatible HTTPS source would be required to remove that remaining limitation.

WordPress mail acceptance does not confirm inbox delivery. The plugin does not
provide end-to-end encryption for PDF attachments. Mail-server security,
recipient mailbox access, mail logs and hosting backups remain outside the
plugin's controls. Delete-after-email removes the plugin's site record and
normal temporary attachment; it does not establish GDPR compliance or erase
copies held by other systems.

Compromised WordPress administrator accounts, other plugins, themes and hosting
may access the same database/filesystem. This review does not cover that wider
installation, traffic-level abuse testing or every supported version of PHP
and WordPress. Tests passed on the available disposable WordPress/PHP setup.
