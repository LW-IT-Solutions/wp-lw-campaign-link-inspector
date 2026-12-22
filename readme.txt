=== LW Campaign Link Inspector ===
Contributors: lwitsolutions
Tags: analytics, campaign, utm, links, marketing
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check UTM campaign links in stored posts, pages and other content. No tracking, account, external requests or automatic link changes.

== Description ==

LW Campaign Link Inspector finds questionable campaign parameters in saved anchor links.
Open Tools > Campaign Links, select the content types and scan all content at once.
Every finding names the content item, the link position and link text, the check and a short fix,
with an edit link that opens in a new tab.

UTM parameters (utm_source, utm_medium, utm_campaign, utm_term, utm_content and others) are tags in a
link address that analytics tools use to attribute visits to a campaign.

Checks:

* Likely broken: possible personal data or secrets in the address, a second "?" or an "&" without "?",
  HTML entities such as "&amp;amp;" in the address, malformed percent encoding, campaign parameters
  in the fragment, repeated or empty campaign parameters.
* Naming to review: unknown utm_ names (possible typos, with a suggestion), whitespace, parameter
  name capitalization, uppercase source or medium, campaign links to the same site.
* Recommendation or scope: missing source, medium or campaign, a medium that matches none of the
  medium rules of the GA4 default channel groups, and items that were only partly inspected.

Findings are review prompts, not proof of incorrect attribution, delivery to Google Analytics or legal compliance.

Report features:

* Scan all content with a progress bar, Stop and Continue, or read one batch of ten items at a time.
* Summary tiles, a ring chart of all links read, a bar chart per check and a progress strip per batch.
* Filter by text, group or check, sort by content order, severity or title.
* "Check again" re-reads the batch of a row after a correction.
* "Check campaign links" in the row actions of the post and page lists checks a single item.
* CSV export of the rows that match the current filter.

The plugin does not render shortcodes, dynamic blocks, menus, reusable block references
or page-builder metadata. It reads stored HTML anchor tags. Content types with an editor
that the administrator can edit are offered; posts and pages are selected by default.
Drafts, pending, scheduled and private content are included unless the option is cleared.
Each request processes ten items. Each item is limited to 2 MB, 5,000 anchors and 100 finding
rows for resource safety. An incomplete item is explicitly reported.
The list is read live; concurrent content changes can affect pagination.
Other plugins can filter the queried content list.

= Privacy =

No external requests, telemetry, cookies, visitor tracking or remote libraries
are introduced by this plugin. No report, setting, content copy or scheduled task
is stored. Reports are returned to the requesting administrator's browser.
CSV export is created locally in that browser. Report URLs omit query values,
credentials and fragments; parameter names, URL paths, link texts and content titles
stay visible and may still be sensitive.
Existing WordPress access/server logs and other plugins are outside this plugin's control.

= Interpretation =

Same-host UTM links need review, not automatic removal. According to Google's documentation
(linked below), a campaign change alone does not start a new GA4 session. Source, medium and campaign are a
recommended consistent set, not a claim that every possible campaign needs all three.
The channel check compares only the medium (and the email, SMS and Firebase sources) with the
GA4 default channel group rules; GA4 also classifies by its own lists of search, social, video and
shopping sites, which the plugin does not know.
Potential sensitive-data checks are heuristic and not exhaustive.

Google Analytics Help, article 11080067: https://support.google.com/analytics/answer/11080067
Google Analytics Help, article 11242841: https://support.google.com/analytics/answer/11242841
Google Analytics Help, article 10917952 (campaign URL parameters): https://support.google.com/analytics/answer/10917952
Google Analytics Help, article 9756891 (default channel groups): https://support.google.com/analytics/answer/9756891

== Installation ==

1. Upload the lw-campaign-link-inspector folder to wp-content/plugins, or install the ZIP.
2. Activate LW Campaign Link Inspector. There are no settings.

= How to use =

1. Go to Tools > Campaign Links (administrators only), or select "Scan links" on the Plugins screen.
2. Choose the content types and whether drafts and other unpublished content are included.
3. Click "Scan all content". The scan reads ten items per request until the end of the list. "Stop" pauses it; "Continue scan" resumes it.
4. Review the findings: "Likely broken", "Naming to review" or "Recommendation or scope". Each row names the content item, the link position and text, the check and a fix.
5. Use "Edit content" to fix a link by hand in the editor (a new tab opens), then click "Check again" in the row.
6. Optional: "Export findings as CSV" saves the rows that match the current filter in your browser.

To check a single post or page, use "Check campaign links" in its row actions in the post or page list.

== Frequently Asked Questions ==

= Does it change or visit my links? =

No. It reads saved content only and does not request the link targets.

= Does it work without Google Analytics? =

Yes. It requires no Google account or Google API.

= Can a clean report guarantee correct tracking? =

No. Dynamic links, runtime tracking and the analytics platform are outside the scan.

= Why is a lowercase/uppercase difference reported? =

Google Analytics treats campaign values with different capitalization as different values, so "Newsletter" and "newsletter" appear as two sources.

= Which content types are scanned? =

Content types with an editor that the administrator can edit, for example posts, pages, synced patterns and products. Media, templates and navigation menus are not scanned.

= What does uninstalling remove? =

The plugin creates no database records or files at runtime. Removing the plugin
files is sufficient; manually downloaded CSV files remain wherever they were saved.

== Screenshots ==

1. Scan report under Tools > Campaign Links: tiles, ring chart, findings by check and the progress strip after scanning all content.
2. Findings table: content item with status and actions, link position and text, address without query values, UTM field matrix, the check and a fix.

== Changelog ==

= 0.5.0 =
* "Scan all content" reads every batch in sequence with a progress bar; "Stop" pauses and "Continue scan" resumes. "Read next batch" still reads ten items at a time.
* The report combines all batches read on the page: tiles, ring chart, bar chart, table and CSV.
* Content types and unpublished content can be selected; all content types with an editor are offered.
* New checks: wrong separator ("?" twice or "&" without "?"), HTML entity in the address, unknown utm_ names with a suggestion, and a medium that matches no GA4 default channel group.
* "www." and the bare domain count as the same host for the same-host check.
* Every finding has a short fix; a new section "Checks and how to fix them" lists all checks.
* Rows show the link text, content type, status, "View" and "Check again"; "Edit content" opens a new tab, so the report stays open.
* Report addresses keep parameter names and separators and omit only the values.
* Sorting, "Reset filters", paging of 100 rows, help tabs, keyboard: Escape stops a running scan.
* "Check campaign links" row action in post and page lists, "Scan links" on the Plugins screen.
* Clear messages for expired security tokens, missing permissions and network errors, with "Try again".
* CSV export: all rows matching the filter, more columns (batch, type, status, link text, group, fix, edit URL), file name with site and date.
* Titles with HTML entities are shown as plain text; items without title are named "(no title)".
* Accessibility and design: better contrast of the yellow color, logical CSS properties for right-to-left languages, high-contrast mode, print layout, table caption.
* Requires WordPress 6.5 (HTML API for the link text). Tested up to WordPress 7.2.

= 0.4.0 =
* Renamed to LW Campaign Link Inspector (slug and text domain lw-campaign-link-inspector).
* The placeholders "[unparseable URL]" and "[values omitted]" in report URLs are translatable.
* The "Items" range of a batch counts every item read, also those skipped for missing edit rights.
* Readme: usage instructions, tested up to WordPress 7.1.

= 0.3.1 =
* The fact chips, "Scope, limits and privacy", the empty state, the confirmation and the scan progress strip share one width, so their right edges line up.

= 0.3.0 =
* New ring chart "Links in this batch": links without findings and links by their most serious group, with tooltips on hover and keyboard focus; selecting a part filters the table.
* Every finding shows a field matrix for utm_source, utm_medium, utm_campaign, utm_term and utm_content (set, empty, missing, to review). Only states are shown, never values.
* Filter field above the table with highlighted matches in titles and addresses, group chips with counts and the "/" shortcut.
* New "Scan progress" strip: one column per batch read on the page, colored by findings; selecting a column reads that batch again. Nothing is saved.
* Numbers count up, the empty state has an illustration and a batch without findings shows a short confirmation. With reduced motion everything appears at once.
* Addresses in the report break only after "/", "?", "&" or "=" and all have the same code style.
* The checks, the data that is read and the CSV export are unchanged.

= 0.2.0 =
* The report opens with summary tiles for the batch: content items, links, links with findings and incomplete scans.
* New chart "Findings by check" with the count per check; selecting a check filters the table.
* Every finding carries a short colored label of its check, followed by the full explanation.
* Clear empty, loading, success and error states with WordPress admin notices.
* Scope, limits and privacy are in an expandable section; the key facts are shown as short badges.
* On narrow screens the table turns into stacked cards and the buttons are at least 40 px high.
* The checks, the content that is read and the CSV export are unchanged.

= 0.1.1 =
* Changelog wording.

= 0.1.0 =
* First release: read-only checks of campaign links in posts and pages, batch report and local CSV export.

== Upgrade Notice ==

= 0.5.0 =
Scan all content in one run, new checks for wrong separators, HTML entities, typos and GA4 channels. Requires WordPress 6.5.
