# JZM Docs for Elementor

[Русская версия (README.md)](README.md)

A lightweight, self-hosted WordPress plugin for publishing documents in **Elementor**: a Document List widget, built-in file-type icon set, sandboxed `wp-content/uploads` file manager, stable `/docs/` short links, and automatic PDF digital signature parsing.

Built for schools, public institutions, and organizations that regularly publish official orders, policies, reports, and digitally signed PDF documents.

## Features

* **Elementor Document List Widget (`jzmdocs_list`):** Repeater-based document lists with an inline file picker, customizable alignment, spacing, separators, custom images, and responsive hover/tap tooltips.
* **Built-in Icon Set (`janzimi-icons`):** 21 vector icons across 7 file categories (Digitally Signed Certificate, PDF, Word, Excel, PowerPoint, Archive, Generic File) in 3 visual styles (`-st-rib`, `-st-rou`, `-st-sol`) with per-type color customization.
* **Sandboxed File Manager (`wp-content/uploads`):** Drag-and-drop uploads with MIME whitelist validation, folder creation, batch move and delete, filename transliteration with original title preservation, search, click counters, page-usage tracking, and keyboard shortcuts (`Enter`, `F2`, `Delete`).
* **Clean `/docs/` Short Links Without Root Edits:** An early `init` PHP streamer serves files directly without redirects, root directories, or `.htaccess` changes in `ABSPATH`. Supports `ETag`, `304 Not Modified`, `Cache-Control`, `HEAD`, 64 KB `Range` streaming, and `DONOTCACHEPAGE`. Links stay intact when moving files between subfolders.
* **Automatic PDF Digital Signature Parsing (PKCS#7 / X.509):** Extracts signing date, signer name (`CN`), title/unit (`title`/`OU`), organization (`O`), and certificate serial number using a customizable template. Large PDFs are scanned in slices and cached in transients for 7 days.
* **WordPress Dashboard Summary Widget:** Hourly-cached overview of total files and storage size, signed/unsigned PDF counts, unused documents, `/docs/` status, and top 5 downloads (last 7 days and all time).
* **Quick Start Screen & Optional Media Library Protection:** One-screen onboarding on fresh installs. Restricting the standard WordPress Media Library to images is disabled by default and can be enabled optionally.
* **Internationalization & Clean Uninstall:** English default strings with complete Russian (`ru_RU`) translation; `uninstall.php` removes all plugin options and transients while leaving uploaded files untouched.

## Requirements

* WordPress 6.0+ (tested up to 7.1)
* PHP 7.4+ (compatible with PHP 8.5)
* Active [Elementor](https://wordpress.org/plugins/elementor/) plugin
* PHP `openssl` extension (optional, required for PDF digital signature parsing)
* Pretty permalinks enabled (*Settings → Permalinks*, any option other than "Plain") for `/docs/` short links

## Installation

1. Install and activate **Elementor**.
2. Download the release archive `jzm-docs-for-elementor.zip` and upload it under *Plugins → Add New → Upload Plugin* (or extract the `jzm-docs-for-elementor` folder into `/wp-content/plugins/`).
3. Activate **JZM Docs for Elementor**.
4. Complete the **Quick Start** setup (document folder inside `wp-content/uploads`, short-link prefix, icon style preset, and PDF signature parsing) or skip to *File Manager → Settings*.
5. Drag the **Document List** widget onto an Elementor page and click **Select / Upload File** to attach documents.

## FAQ

* **Do I need to create a `/docs/` folder in the WordPress root?** No, short links are handled cleanly in PHP and streamed from `wp-content/uploads`.
* **Are uploaded documents deleted on uninstall?** No, `uninstall.php` removes only database options and transients while keeping all files in `wp-content/uploads`.
* **Does the plugin validate cryptographic certificate chains?** No, the parser extracts embedded certificate metadata for informational tooltips.

## Repositories

* GitHub: https://github.com/janzimi/jzm-docs-for-elementor
* GitVerse: https://gitverse.ru/1oblivka/jzm-docs-for-elementor

## License

Licensed under the [GPLv2 or later](LICENSE).