# Affiliate Notice

WordPress plugin that shows an affiliate disclosure **only in posts that really contain affiliate links** — no rules by categories, one text per language.

## Why

Typical disclosure plugins attach the notice by categories. On a multilingual site (Polylang, WPML) that means a rule per language with a full list of translated categories, and any new category silently stays without a notice. This plugin looks at the links in the content instead.

**Works with** [URL Shortify](https://wordpress.org/plugins/url-shortify/) and **URL Shortify (Premium)** by KaizenCoders — short links are detected automatically.

**Live example:** [Best Antidetect Browsers](https://dieg.info/en/articles-en/best-antidetect-browsers-free-paid/) on [dieg.info](https://dieg.info/en/) (EN, RU, PT with Polylang).

**Tested with themes:** Storefront (Automattic), Reboot (WPShop), REHub (Wpsoul), including child themes.

## What counts as an affiliate link

- a [URL Shortify](https://wordpress.org/plugins/url-shortify/) short link (`/goto/…`), read from its links table — new links work automatically;
- a link to an affiliate domain from the settings (subdomains included);
- a link with `rel="sponsored"`;
- a direct link to a URL Shortify destination — shows the notice and is reported as an error by `wp aff-notice scan`.

## Where the notice is shown

- single posts, pages, any custom post type, WooCommerce products;
- WordPress list pages: blog page, categories, tags, custom taxonomies, author and date archives, post type archives, search results;
- WooCommerce: shop, product categories, product tags, attribute pages.
- the front page — only with the "Front page" option (off by default); when on, the notice is always shown there.

On a list page the notice is shown at the top when an affiliate link is in the category / tag / author description, in a manual excerpt of a listed post or in the buy button of an external product. Sidebar and menu links are ignored.

The block is fully visible (no `display:none`, no spoiler) and marked `data-nosnippet`: indexed, but not used as the search result snippet. Classes: `aff-notice`, `affiliate-disclosure`.

## Features

- a text for every site language (Polylang, WPML or the site language), chosen from a drop-down list; built-in examples in English, Spanish, Portuguese, Russian and Ukrainian; any other language gets the English text;
- before / after the content or only via `[aff_notice]`;
- per-post override: auto, always, never;
- custom CSS;
- `wp aff-notice scan [--all]` and `wp aff-notice archives`;
- admin UI in English, Russian, Ukrainian; the plugin name is never translated;
- updates from GitHub releases in the WordPress admin (`Update URI`).

## Install

Download `aff-notice.zip` from [Releases](https://github.com/darkfire13/dieg-aff-notice/releases), then Plugins → Add New → Upload Plugin. Settings → Affiliate Notice.

Requires WordPress 6.5+, PHP 8.1+.

## Translations

`languages/*.po` are the source. Build after editing:

```
wp i18n make-pot . languages/aff-notice.pot
wp i18n make-mo languages
wp i18n make-php languages
```

## Release

Push a tag `vX.Y.Z` (same as `Version:` in `aff-notice.php`); GitHub Actions builds `aff-notice.zip` and attaches it to the release. Sites see the update within 12 hours.

## Author

Dmytro Yakovenko — [dieg.info](https://dieg.info/en/about-us/)

## License

GPLv2 or later.
