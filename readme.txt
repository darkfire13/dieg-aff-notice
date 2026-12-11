=== Affiliate Notice ===
Contributors: darkfire13
Tags: affiliate, disclosure, ftc, url shortify, polylang
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows an affiliate disclosure only in posts that really contain affiliate links. One text per language, no rules by category.

== Description ==

Most disclosure plugins attach the notice by categories or tags. On a multilingual site this means a separate rule for every language with a full list of translated categories, and every new category is silently left without a notice.

Affiliate Notice looks at the content instead. The notice is shown when a post contains an affiliate link:

* a short link of URL Shortify (`/goto/…` or any other prefix), read directly from its links table, so new links are picked up automatically;
* a link to one of the affiliate domains from the settings (subdomains included);
* a link with `rel="sponsored"`.

A direct link to a URL Shortify destination (bypassing the short link) also shows the notice and is reported by `wp aff-notice scan` as an error to fix.

Where the notice is shown:

* single posts, pages and any custom post type, including WooCommerce products;
* list pages of WordPress: blog page, categories, tags, custom taxonomies, author and date archives, post type archives, search results;
* WooCommerce: shop page, product categories, product tags and attribute pages.
* the front page — only when the "Front page" option is on (off by default); then the notice is always shown there.

On a list page the notice appears at the top of the list when an affiliate link is in the description of the category, tag or author, in a manual excerpt of a listed post or in the buy button of an external product. Links in the sidebar and menus are not counted.

The notice is a normal visible block (no `display:none`, no spoiler) marked with `data-nosnippet`: search engines index it, but do not use it as the page description in search results. CSS classes: `aff-notice` and `affiliate-disclosure`.

= Compatibility =

* Tested with themes: Storefront (Automattic), Reboot (WPShop), REHub (Wpsoul), including child themes.
* [URL Shortify](https://wordpress.org/plugins/url-shortify/) and URL Shortify (Premium) by KaizenCoders — short links are detected automatically, no setup needed.
* Polylang (with Polylang for WooCommerce), WPML or a single-language site.
* WooCommerce: products, shop, product categories, tags and attributes, external (affiliate) products.

= Live example =

The notice in action on a multilingual site (EN, RU, PT): [Best Antidetect Browsers](https://dieg.info/en/articles-en/best-antidetect-browsers-free-paid/).

Other features:

* a text for every site language (Polylang, WPML or the site language), chosen from a drop-down list; built-in examples in English, Spanish, Portuguese, Russian and Ukrainian; any other language gets the English text;
* position before or after the content, or only where the `[aff_notice]` shortcode is placed;
* per-post override: auto, always show, never show;
* your own CSS, light default style;
* WP-CLI: `wp aff-notice scan [--all]` lists posts with affiliate links, `wp aff-notice archives` lists category, tag and attribute pages with the notice;
* admin interface in English, Russian and Ukrainian; the plugin name stays "Affiliate Notice" in every language, so it is easy to find;
* updates from GitHub releases right in the WordPress admin.

= Author =

Dmytro Yakovenko — [dieg.info](https://dieg.info/en/about-us/)

== Installation ==

1. Download `aff-notice.zip` from the latest release: https://github.com/darkfire13/dieg-aff-notice/releases
2. Plugins → Add New → Upload Plugin, choose the zip and activate.
3. Settings → Affiliate Notice: enter the notice text for each language and your affiliate domains.
4. Check the result: `wp aff-notice scan`.

== Frequently Asked Questions ==

= Does it slow down the site? =

No. One regular expression over the post HTML on single pages; URL Shortify links are cached for an hour.

= What if a post has no affiliate links but needs the notice? =

Choose "Always show" in the Affiliate Notice box of the post editor.

== Changelog ==

= 1.5.0 =
* Tested with Storefront, Reboot and REHub themes (and their child themes); the notice no longer depends on how a theme builds excerpts.
* Settings available in the REST API (`/wp/v2/settings`, key `aff_notice`) for sites managed without WP-CLI.

= 1.4.1 =
* Fix: no notice when the theme built an excerpt from the content before showing the post (the notice went into the excerpt).

= 1.4.0 =
* New built-in notice texts (EN, ES, PT-BR, RU, UK) on behalf of the site ("we").
* "Front page" option: off by default (no notice on the front page), on — always shown there.

= 1.3.0 =
* Notice on list pages: blog page, categories, tags, taxonomies, authors, dates, search, WooCommerce shop, product categories, tags and attributes.
* `data-nosnippet` and the `affiliate-disclosure` class; smaller muted default style (0.85em, #555).
* WP-CLI: `wp aff-notice archives`.

= 1.2.0 =
* Plugin name is no longer translated.
* Notice texts: one field with a language drop-down instead of a field per language.
* "View details" window and updates from GitHub releases.
* No affiliate domains by default.

= 1.1.0 =
* English interface with Russian and Ukrainian translations.
* Settings link in the plugin list.

= 1.0.0 =
* First version.
