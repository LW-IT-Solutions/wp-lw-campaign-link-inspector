# LW Campaign Link Inspector

Inspect campaign links in stored WordPress posts and pages. No tracking, account, external requests or automatic link changes.

- Repeated, empty or oddly capitalized UTM parameters, whitespace, malformed percent encoding
- Missing source, medium or campaign, same-host campaign links, parameters in the fragment
- Possible email addresses or sensitive parameter names
- Unknown utm_ names (typos), wrong separators, HTML entities in the address, media without a GA4 default channel
- Scan all content with progress, stop and continue; query values are omitted from the report; CSV export

Tools > Campaign Links. Requires WordPress 6.5 and PHP 7.4. Details in [readme.txt](readme.txt).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
