=== Touchstone Infotech Contact & CTA Auditor ===
Contributors: touchstone6788
Tags: broken links, website audit, contact links, whatsapp, seo
Requires at least: 6.5
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find broken contact links, invalid phone numbers, WhatsApp links and CTA issues with automated website scans, email alerts and audit reports.

== Description ==

Contact & CTA Auditor helps website owners find contact and call-to-action issues before they interfere with business enquiries. It audits public HTML returned by your own website, including server-rendered headers and footers. It does not change any website content.

= About the Developer =

Developed and maintained by [Touchstone Infotech](https://www.touchstoneinfotech.com/).

= Features =

* Check phone, email and number-based WhatsApp link formats.
* Compare contact details against multiple approved numbers and email addresses.
* Flag likely CTA links with placeholder targets, staging hosts and confirmed same-origin HTTP 404/410 responses.
* Optionally flag pages without a valid direct contact link for manual review.
* Audit public published pages, posts and WooCommerce products.
* Start scans manually or use weekly WordPress Cron scheduling.
* Send email report summaries to the WordPress administrator or up to ten custom recipients, after every completed scan or only when new critical or warning findings appear.
* Review page-level findings with clickable critical and warning filters, edit links, scan coverage, a contact-health indicator and the five most recent scan runs.
* Export a CSV report with spreadsheet formula-injection protection.
* Free, no registration, no telemetry and no external API.

= How scanning works =

Contact & CTA Auditor fetches the public permalink of each eligible post, page or product on your site's origin using WordPress's safe HTTP API. It scans HTML anchors, including server-rendered navigation, header and footer links. It checks likely CTA destinations using safe same-origin HEAD requests, with no automatic redirects or action/query links other than simple numeric post permalinks. It does not request external destinations. The scanner attempts one page per worker invocation and can continue with WP-Cron when the admin page is closed.

Scan rules work on HTML output rather than page-builder-specific storage. Gutenberg, Elementor, Divi, WPBakery and WooCommerce output is in scope when links are present in returned HTML. Specific builder versions and dynamic widgets require site-level compatibility testing.

= Privacy =

Scan settings and reports are stored in the WordPress database. Reports may include publicly displayed contact details and link targets. URL query strings and fragments are omitted from displayed findings; page permalinks are recorded as returned by WordPress. No data is sent to Touchstone Infotech or any analytics service. The plugin makes same-origin requests to your public website and sends report summaries through your configured WordPress mail transport to the administrator email address or the custom addresses you explicitly configure. Recipients receive individual plain-text summaries and a login-protected report link; the full CSV remains in the admin area. Weekly scanning and notifications can be disabled in settings. Uninstall removes stored reports and settings by default; an option allows retention.

= Limitations =

* The scan excludes drafts, private and password-protected content, archives, external sites and custom post types other than products.
* A valid format does not establish number ownership, WhatsApp registration, email delivery or actual enquiry conversion. Phone matching normalizes punctuation but does not infer country codes; add approved local and international variants if needed.
* JavaScript-only links, dynamically injected widgets, form submission and popup behavior are not tested. Placeholder targets are warnings, not confirmed failures; recognized interface controls are excluded from CTA checks. CTA detection uses English keywords and explicit CTA class names. Generic button classes alone do not identify a business CTA.
* Each page is limited to 2 MiB of HTML, 4,000 anchors and eight unique same-origin CTA probes. Unverified targets are counted separately. External destinations, query actions, redirects, blocked or timed-out HEAD requests and soft 404s are not confirmed broken links. Large or unreachable pages are shown as incomplete or failed.
* A repeated header or footer issue can appear on many pages. The edit link opens the post; shared templates must be edited in the relevant theme or page builder.
* Contact health is the share of scanned pages without critical or warning findings in the checks performed, not a guarantee that every link works.
* Weekly scan timing depends on WP-Cron and website traffic. Loopback blocking, authentication, caching, firewalls or mail configuration can affect results. Mail acceptance does not guarantee delivery.
* Activate separately on each multisite site; network-wide activation is not supported.

== Installation ==

1. Upload the ZIP in Plugins > Add New > Upload Plugin, or install from the directory after approval.
2. Activate Contact & CTA Auditor.
3. Open Contact & CTA Auditor > Settings. Enter approved phone numbers, WhatsApp numbers and email addresses, one per line. Optionally configure report recipients and frequency. Save changes.
4. Open Overview and click Run website scan. Keep the page open for faster processing; WP-Cron can continue in the background.
5. Review Page findings. Fix links in your page, shared header/footer template or page builder and scan again.

== Frequently Asked Questions ==

= Will it fix my website automatically? =

No. Contact & CTA Auditor reports issues and provides page editing links. It never edits published content.

= Does it work without approved contact details? =

Yes. Empty lists enable format checks only for the corresponding contact type. Enter approved values to detect mismatches.

= Can I use it with page builders? =

It is builder-independent for server-rendered anchor links. Client-side-only links and widgets need manual review.

= Why are some CTAs unverified? =

For safety and resource control, the scanner checks only a bounded number of same-origin destinations, excludes action URLs, does not follow CTA redirects, and treats uncertain HTTP outcomes as unverified.

= How can I get help? =

Use the WordPress.org support forum after publication, or email support@touchstoneinfotech.com.

== Screenshots ==

1. Website contact health dashboard showing scan results, critical issues and warnings.
2. Detailed audit findings with severity filters and page-level issue reporting.
3. Configure approved phone numbers, email addresses and WhatsApp contact details.
4. Review previous scan results and website contact health history.

== Changelog ==

= 1.0.5 =
* Update the WordPress compatibility declaration for the 7.2 release; no functional changes.

= 1.0.4 =
* Rename the plugin and translation domain to the Touchstone Infotech brand for directory review.
* Preserve existing scan settings, reports and audit functionality.

= 1.0.3 =
* Add custom report recipients and a choice of new-issue or every-completed-scan report delivery.
* Add clickable severity cards and server-side severity filters with consistent pagination.
* Validate recipient addresses, send individually, avoid retaining recipient lists in new scan snapshots, and strengthen URL and CSV safety checks.

= 1.0.2 =
* Exclude recognized popup, lightbox, navigation and shopping interface controls from CTA warnings while retaining direct contact link checks.
* Count fragment and script-based CTA destinations as unverified; distinguish affected scanned pages from finding occurrences.
* Prepare database table identifiers with WordPress identifier placeholders and document necessary uncached queries.
* Prefix uninstall variables and clarify translator comments.

= 1.0.1 =
* Align plugin text domain, directory and main file with the submission slug.
* Add translator comments to formatted strings and complete readme metadata.

= 1.0.0 =
* Initial release candidate: contact and CTA audit rules, local reports, weekly scans, email alerts and CSV export.
