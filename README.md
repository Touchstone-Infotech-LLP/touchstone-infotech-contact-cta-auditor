# LeadGuard - Website Contact & CTA Auditor

A free, lightweight WordPress plugin by [Touchstone Infotech](https://www.touchstoneinfotech.com/) for auditing publicly rendered contact and call-to-action links.

**Version 1.0.3 — submitted for WordPress.org review; not yet approved.**

## Features

- Phone, email and number-based WhatsApp link validation and approved-contact matching.
- Likely CTA checks, including confirmed same-origin HTTP 404/410 responses.
- Manual and weekly scans of public pages, posts and WooCommerce products.
- Configurable email report recipients, severity filters, local history and CSV export.
- No telemetry, registration or external API. The scanner does not modify website content.

## Installation

Requires WordPress 6.5+ and PHP 7.4+. Package only the `leadguard-website-contact-cta-auditor/` directory as a ZIP and upload it via Plugins > Add New > Upload Plugin. Activate, configure approved contact details and run a scan. Back up before upgrades; do not uninstall an older copy just to upgrade.

```sh
zip -r leadguard-1.0.3.zip leadguard-website-contact-cta-auditor/
```

The directory readme contains full installation, privacy and FAQ details. See [the plugin readme](leadguard-website-contact-cta-auditor/readme.txt).

## Development and testing

```sh
find leadguard-website-contact-cta-auditor -name '*.php' -exec php -l {} \;
node --check leadguard-website-contact-cta-auditor/assets/admin.js
php tests/scanner-test.php
python3 tests/sql-filter-test.py
```

The standalone tests use WordPress stubs and SQLite predicates, not a live WordPress or MySQL instance. Run WordPress Plugin Check and staging integration tests before shipping. `Tested up to` metadata requires real compatibility verification.

## Limitations

The audit checks server-rendered HTML anchors and likely English-language CTAs, not JavaScript-only widgets, actual form submissions, inbox ownership or external targets. The health score is not a guarantee that all enquiries reach the business.

## Support and license

Report ordinary bugs via Issues. Report suspected security vulnerabilities privately to support@touchstoneinfotech.com. Licensed GPL v2 or later; see [LICENSE.txt](leadguard-website-contact-cta-auditor/LICENSE.txt).
