# Touchstone Infotech Contact & CTA Auditor

A free, lightweight WordPress plugin by [Touchstone Infotech](https://www.touchstoneinfotech.com/) for auditing publicly rendered contact and call-to-action links.

**Version 1.0.5 — published on WordPress.org.**

[Download from WordPress.org](https://wordpress.org/plugins/touchstone-infotech-contact-cta-auditor/) · [Screenshots](https://wordpress.org/plugins/touchstone-infotech-contact-cta-auditor/#screenshots) · [Support forum](https://wordpress.org/support/plugin/touchstone-infotech-contact-cta-auditor/)

![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/touchstone-infotech-contact-cta-auditor) ![License: GPL v2 or later](https://img.shields.io/badge/License-GPL%20v2%2B-blue) ![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB3)

## Features

- Phone, email and number-based WhatsApp link validation and approved-contact matching.
- Likely CTA checks, including confirmed same-origin HTTP 404/410 responses.
- Manual and weekly scans of public pages, posts and WooCommerce products.
- Configurable email report recipients, severity filters, local history and CSV export.
- No telemetry, registration or external API. The scanner does not modify website content.

## Installation

Install the official release from **Plugins > Add New Plugin** in WordPress. Search for **Touchstone Infotech Contact & CTA Auditor**, install and activate it. Alternatively, [download it from WordPress.org](https://wordpress.org/plugins/touchstone-infotech-contact-cta-auditor/).

For a manual build from this repository:

Requires WordPress 6.5+ and PHP 7.4+. Package only the `touchstone-infotech-contact-cta-auditor/` directory as a ZIP and upload it via Plugins > Add New > Upload Plugin. Activate, configure approved contact details and run a scan. Back up before upgrades. Finish active scans and deactivate the prior-name plugin before activating this one. Do not uninstall the old copy while retaining shared scan data; both versions use the same internal storage and hooks.

```sh
zip -r touchstone-infotech-contact-cta-auditor-1.0.5.zip touchstone-infotech-contact-cta-auditor/
```

The directory readme contains full installation, privacy and FAQ details. See [the plugin readme](touchstone-infotech-contact-cta-auditor/readme.txt).

## Screenshots

View the four published plugin screenshots in the [WordPress.org listing](https://wordpress.org/plugins/touchstone-infotech-contact-cta-auditor/#screenshots): dashboard, detailed audit findings, approved contact settings and scan history.

## Development and testing

```sh
find touchstone-infotech-contact-cta-auditor -name '*.php' -exec php -l {} \;
node --check touchstone-infotech-contact-cta-auditor/assets/admin.js
php tests/scanner-test.php
python3 tests/sql-filter-test.py
```

The standalone tests use WordPress stubs and SQLite predicates, not a live WordPress or MySQL instance. Run WordPress Plugin Check and staging integration tests before shipping. `Tested up to` metadata requires real compatibility verification.

## Limitations

The audit checks server-rendered HTML anchors and likely English-language CTAs, not JavaScript-only widgets, actual form submissions, inbox ownership or external targets. The health score is not a guarantee that all enquiries reach the business.

## Support and license

Report ordinary bugs via Issues. Report suspected security vulnerabilities privately to support@touchstoneinfotech.com. Licensed GPL v2 or later; see [LICENSE.txt](touchstone-infotech-contact-cta-auditor/LICENSE.txt).
