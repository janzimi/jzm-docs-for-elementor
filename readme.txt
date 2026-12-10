=== JZM Docs for Elementor ===
Contributors: janzimi
Tags: elementor, documents, file manager, pdf, short links
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Document list widget for Elementor with an uploads file manager, /docs/ short links, file-type icons, and automatic PDF digital signature parsing.

== Description ==

**JZM Docs for Elementor** is a lightweight, self-hosted document publishing toolkit for Elementor. Built for schools, public institutions, and organizations that regularly publish official orders, regulations, reports, and digitally signed PDF documents.

= Key Features =

* **Document List Widget for Elementor (`jzmdocs_list`):** Clean repeater-based document lists with customizable alignment, spacing, separators, custom image support, and responsive hover/tap tooltips.
* **Built-in Icon Set (`janzimi-icons`):** 21 crisp icons covering 7 file categories (Digitally Signed Certificate, PDF, Word, Excel, PowerPoint, Archive, Generic File) in 3 visual styles (Folded Corner, Outline, Solid Badge) with per-type color customization.
* **Sandboxed File Manager:** Manage folders and documents directly inside `wp-content/uploads` from the WordPress admin menu or inside the Elementor editor. Supports drag-and-drop uploads, batch move/delete, filename transliteration, click counters, and page-usage tracking.
* **Clean Short Links (`/docs/`):** Serve documents from a short, stable URL (e.g., `https://example.com/docs/policy.pdf`) that stays valid even when you reorganize subfolders inside your document directory. Uses HTTP `ETag`, `304 Not Modified`, `HEAD`, and `Range` streaming in 64 KB chunks for low server load.
* **Automatic PDF Digital Signature Parsing:** Extracts signer details (signing date, CN, title/OU, organization, and certificate serial number) from embedded PKCS#7 / X.509 PDF signatures and populates the tooltip automatically.
* **Dashboard Summary Widget:** Shows total files and storage size, signed/unsigned PDF counts, unused documents, and top downloads (last 7 days and all time) with hourly transient caching.
* **Optional Media Library Protection:** Disabled by default. When enabled, restricts the standard WordPress Media Library to images so editors upload heavy PDFs and archives through the File Manager instead of bloating `wp_posts` and `wp_postmeta`.

= Requirements =

* WordPress 6.0 or higher
* PHP 7.4 or higher (tested up to PHP 8.5)
* [Elementor](https://wordpress.org/plugins/elementor/) active
* PHP `openssl` extension (optional, required for PDF digital signature parsing)

== Installation ==

1. Install and activate **Elementor** if it is not already active.
2. Upload the `jzm-docs-for-elementor` folder to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
3. Activate **JZM Docs for Elementor**.
4. Complete the one-screen **Quick Start** setup (storage folder inside `wp-content/uploads`, short link prefix, icon style preset, and PDF signature parsing), or skip to **File Manager → Settings**.
5. Open any page in Elementor, drag the **Document List** widget onto the canvas, and click **Select / Upload File** to attach documents.

== Frequently Asked Questions ==

= How do /docs/ short links work? Do I need to create a folder or edit .htaccess? =

No. The plugin never creates folders, symlinks, or `.htaccess` rules in the WordPress root directory. Short links are intercepted cleanly in PHP on early `init` and streamed directly from `wp-content/uploads` with `ETag`, `304 Not Modified`, `Cache-Control`, and `Range` support.

= Why does a /docs/ short link return a 404 error? =

Make sure pretty permalinks are enabled under **Settings → Permalinks** (any structure other than "Plain") so WordPress handles non-existent file paths. If you use a full-page caching plugin or Nginx static rules, note that the plugin sets `DONOTCACHEPAGE` on short-link responses; ensure your web server passes `/docs/` requests through to PHP/WordPress. You can also click **Sync /docs/ Short Links** on the plugin settings page to rebuild the index.

= What happens to short links if I move a file to another subfolder? =

When you move or rename files through the plugin's File Manager, the short-link mapping updates automatically so previously published `/docs/...` links keep working without breaking external reports.

= How does PDF digital signature parsing work? =

When you upload or select a PDF in the File Manager, the plugin reads the embedded PKCS#7 / X.509 signature structure (scanning only slices of large files to keep memory usage low) and formats the result using your template (default: `{date}; {cn} {ou} {o}; certificate {cert}`). Parsed results are cached in WordPress transients for 7 days and indexed for the Dashboard widget.

= Does the plugin validate cryptographic trust chains for PDF signatures? =

No. The parser extracts and displays certificate metadata embedded in the PDF for informational tooltips. Formal cryptographic verification should still be performed by the end user's PDF viewer or dedicated verification software.

= Are my uploaded files deleted if I uninstall the plugin? =

No. Uninstalling the plugin removes all plugin options and transients from the database, while leaving all documents stored inside `wp-content/uploads` untouched.

= Does the plugin block uploads to the WordPress Media Library by default? =

No. Media Library protection is disabled by default on new installations and can be enabled optionally in the Quick Start screen or plugin settings.

== Screenshots ==

1. Document List widget in Elementor with automatic PDF digital signature detection and hover tooltips.
2. Sandboxed File Manager inside wp-content/uploads with sidebar inspector, short links, and usage tracking.
3. Global settings page with interactive live preview and file-type icon matrix.
4. WordPress Dashboard summary widget with top downloads and signature statistics.

== Changelog ==

= 3.2.1 =
* Added WordPress nonce verification (`jzmdocs_track_click`) to the public click-tracking AJAX endpoint.

= 3.2.0 =
* Full internationalization (i18n) ready for WordPress.org language packs (`translate.wordpress.org`).
* Added `uninstall.php` for clean removal of plugin options and transients (including multisite).
* Added `DONOTCACHEPAGE` header guard for full-page cache compatibility on `/docs/` short links.
* Hardened code for WordPress.org Plugin Check (PCP) and PHP 8.5 compliance.

= 3.1.0 =
* Added single-screen Quick Start onboarding on fresh installations.
* Added WordPress Dashboard summary widget with 7-day and all-time top downloads.
* Added lightweight PDF signature index (`jzmdocs_sig_index`) to avoid on-the-fly parsing in the Dashboard.
* Improved File Manager sidebar layout with fixed action buttons and keyboard shortcuts (`Enter`, `F2`, `Delete`).

= 3.0.0 =
* Rebranded to JZM Docs for Elementor (`jzmdocs_` prefix) with strict `wp-content/uploads` sandboxing.
* Replaced root directory redirects with an internal PHP short-link streamer (`ETag`, `304`, `HEAD`, `Range`).
* Improved PDF signature parser for large files and PHP 8.5 strict typing.

== Upgrade Notice ==

= 3.2.1 =
Security hardening: added nonce verification to the frontend click-tracking AJAX endpoint.