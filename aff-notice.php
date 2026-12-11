<?php
/**
 * Plugin Name: Affiliate Notice
 * Description: Adds an affiliate disclosure to posts that contain affiliate links (URL Shortify short links, listed domains, rel="sponsored"). Works with URL Shortify and URL Shortify (Premium) by KaizenCoders. A separate text for each language (Polylang, WPML or the site language).
 * Version: 1.5.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Plugin URI: https://github.com/darkfire13/dieg-aff-notice
 * Author: Dmytro Yakovenko
 * Author URI: https://github.com/darkfire13
 * Update URI: https://github.com/darkfire13/dieg-aff-notice
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: aff-notice
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

final class Aff_Notice
{
    const OPT = 'aff_notice';
    const META = '_aff_notice';          // '' = auto, 'always', 'never'
    const SLUGS_CACHE = 'aff_notice_slugs';
    const NAME = 'Affiliate Notice';     // never translated: the same name in every admin language
    const SLUG = 'aff-notice';
    const REPO = 'darkfire13/dieg-aff-notice';
    const DEFAULT_LANG = 'en';

    /** Built-in examples: shown in settings and used until a text is saved. */
    const BUILTIN = [
        'en' => ['name' => 'English', 'text' => '<strong>Disclosure:</strong> This page contains affiliate links. If you buy through them, we may earn a small commission at no extra cost to you. This doesn\'t change our recommendations.'],
        'es' => ['name' => 'Español', 'text' => '<strong>Aviso:</strong> esta página contiene enlaces de afiliado. Si compras a través de ellos, podemos recibir una pequeña comisión sin ningún coste adicional para ti. Esto no cambia nuestras recomendaciones.'],
        'pt' => ['name' => 'Português', 'text' => '<strong>Aviso:</strong> esta página contém links de afiliados. Se você comprar através deles, podemos receber uma pequena comissão sem nenhum custo adicional para você. Isso não muda nossas recomendações.'],
        'ru' => ['name' => 'Русский', 'text' => '<strong>Примечание:</strong> на этой странице есть партнерские ссылки. Если вы оплатите услугу по ним, мы можем получить небольшую комиссию без дополнительных затрат с вашей стороны. На наши рекомендации это не влияет.'],
        'uk' => ['name' => 'Українська', 'text' => '<strong>Примітка:</strong> на цій сторінці є партнерські посилання. Якщо ви оплатите послугу за ними, ми можемо отримати невелику комісію без додаткових витрат з вашого боку. На наші рекомендації це не впливає.'],
    ];

    private static bool $shown = false;
    private static int $depth = 0;       // nesting of the_content (shortcodes may call it inside the content)

    public static function init(): void
    {
        add_action('init', [self::class, 'load_textdomain']);
        add_action('init', [self::class, 'register']);   // admin form and REST API (/wp/v2/settings, key aff_notice)
        add_filter('the_content', [self::class, 'depth_in'], PHP_INT_MIN);
        add_filter('the_content', [self::class, 'filter_content'], 99);
        add_filter('the_content', [self::class, 'depth_out'], PHP_INT_MAX);
        add_shortcode('aff_notice', [self::class, 'shortcode']);
        add_action('wp_head', [self::class, 'css']);
        add_action('woocommerce_archive_description', [self::class, 'archive_before'], 5);
        add_action('woocommerce_after_shop_loop', [self::class, 'archive_after'], 50);
        add_action('loop_start', [self::class, 'loop_start']);
        add_action('loop_end', [self::class, 'loop_end']);
        if (is_admin()) {
            add_action('admin_menu', [self::class, 'menu']);
            add_action('add_meta_boxes', [self::class, 'meta_box']);
            add_action('save_post', [self::class, 'save_meta'], 10, 2);
            add_filter('plugin_action_links_' . plugin_basename(__FILE__), [self::class, 'action_links']);
            add_filter('plugin_row_meta', [self::class, 'row_meta'], 10, 2);
        }
        add_filter('plugins_api', [self::class, 'plugins_api'], 10, 3);
        add_filter('update_plugins_github.com', [self::class, 'check_update'], 10, 3);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('aff-notice', 'Aff_Notice_CLI');
        }
    }

    public static function load_textdomain(): void
    {
        load_plugin_textdomain('aff-notice', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public static function settings_url(): string
    {
        return admin_url('options-general.php?page=aff-notice');
    }

    public static function action_links(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(self::settings_url()) . '">' . esc_html__('Settings', 'aff-notice') . '</a>');
        return $links;
    }

    /* ---------- details and updates from GitHub ---------- */

    /** "View details" link when WordPress did not add it itself (no update data yet). */
    public static function row_meta(array $meta, string $file): array
    {
        if ($file !== plugin_basename(__FILE__) || !current_user_can('install_plugins')) {
            return $meta;
        }
        $updates = get_site_transient('update_plugins');
        if (isset($updates->response[$file]->slug) || isset($updates->no_update[$file]->slug)) {
            return $meta; // WordPress shows its own "View details" link
        }
        $url = self_admin_url('plugin-install.php?tab=plugin-information&plugin=' . self::SLUG . '&TB_iframe=true&width=600&height=550');
        $meta[] = sprintf(
            '<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s" data-title="%s">%s</a>',
            esc_url($url),
            esc_attr(sprintf(__('More information about %s'), self::NAME)),
            esc_attr(self::NAME),
            esc_html__('View details')
        );
        return $meta;
    }

    /** Latest GitHub release: ['version','url','package'] or null. Cached for 12 hours. */
    public static function release(): ?array
    {
        $c = get_site_transient('aff_notice_release');
        if (is_array($c)) {
            return !empty($c['version']) ? $c : null;
        }
        $r = wp_remote_get('https://api.github.com/repos/' . self::REPO . '/releases/latest', [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'WordPress/' . self::SLUG],
        ]);
        $j = is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200 ? null : json_decode(wp_remote_retrieve_body($r), true);
        $out = [];
        if (!empty($j['tag_name'])) {
            foreach ($j['assets'] ?? [] as $a) {
                if (($a['name'] ?? '') === self::SLUG . '.zip') {
                    $out = [
                        'version' => ltrim($j['tag_name'], 'vV'),
                        'url'     => $j['html_url'],
                        'package' => $a['browser_download_url'],
                        'date'    => $j['published_at'] ?? '',
                        'notes'   => (string) ($j['body'] ?? ''),
                    ];
                    break;
                }
            }
        }
        set_site_transient('aff_notice_release', $out, $out ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
        return $out ?: null;
    }

    /** Update check for "Update URI: https://github.com/…" (WordPress 5.8+). */
    public static function check_update($update, array $data, string $file)
    {
        if ($file !== plugin_basename(__FILE__)) {
            return $update;
        }
        $rel = self::release();
        return [
            'id'           => 'github.com/' . self::REPO,
            'slug'         => self::SLUG,
            'version'      => $rel['version'] ?? $data['Version'],
            'url'          => 'https://github.com/' . self::REPO,
            'package'      => $rel['package'] ?? '',
            'requires_php' => $data['RequiresPHP'] ?? '',
        ];
    }

    /** Contents of the "View details" window, built from readme.txt. */
    public static function plugins_api($res, $action, $args)
    {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== self::SLUG) {
            return $res;
        }
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $d = get_plugin_data(__FILE__, false, false);
        $readme = self::readme();
        $rel = self::release();
        return (object) [
            'name'          => self::NAME,
            'slug'          => self::SLUG,
            'version'       => $rel['version'] ?? $d['Version'],
            'author'        => '<a href="' . esc_url($d['AuthorURI']) . '">' . esc_html($d['Author']) . '</a>',
            'homepage'      => $d['PluginURI'],
            'requires'      => $d['RequiresWP'],
            'requires_php'  => $d['RequiresPHP'],
            'tested'        => $readme['tested'],
            'last_updated'  => $rel['date'] ?? '',
            'download_link' => $rel['package'] ?? '',
            'sections'      => $readme['sections'],
            'banners'       => [],
        ];
    }

    /** Minimal readme.txt parser: "Tested up to" and sections as HTML. */
    public static function readme(): array
    {
        $txt = (string) @file_get_contents(__DIR__ . '/readme.txt');
        $out = ['tested' => '', 'sections' => []];
        if (preg_match('/^Tested up to:\s*(.+)$/mi', $txt, $m)) {
            $out['tested'] = trim($m[1]);
        }
        $parts = preg_split('/^== ([^=].*?) ==\s*$/m', $txt, -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($i = 1; $i + 1 < count($parts); $i += 2) {
            $key = sanitize_key(str_replace(' ', '_', strtolower($parts[$i])));
            $key = $key === 'frequently_asked_questions' ? 'faq' : $key;
            $html = '';
            foreach (preg_split('/\n\s*\n/', trim($parts[$i + 1])) as $block) {
                $block = trim($block);
                if ($block === '') {
                    continue;
                }
                $block = preg_replace('/`([^`]+)`/', '<code>$1</code>', esc_html($block));
                $block = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $block);
                if (preg_match('/^=\s*(.+?)\s*=$/', $block, $h)) {
                    $html .= '<h4>' . $h[1] . '</h4>';
                } elseif (preg_match('/^[*-]\s/', $block)) {
                    $html .= '<ul><li>' . implode('</li><li>', array_map(fn($l) => preg_replace('/^[*-]\s+/', '', trim($l)), explode("\n", $block))) . '</li></ul>';
                } else {
                    $html .= '<p>' . nl2br($block) . '</p>';
                }
            }
            $out['sections'][$key] = $html;
        }
        return $out;
    }

    /* ---------- settings ---------- */

    public static function defaults(): array
    {
        return [
            'texts'      => [],                       // language code => HTML
            'position'   => 'before',                 // before | after | none (shortcode only)
            'post_types' => ['post'],
            'hosts'      => '',                       // external affiliate domains, one per line
            'shortify'   => 1,                        // URL Shortify links are affiliate links
            'archives'   => 1,                        // lists: categories, tags, taxonomies, WooCommerce shop…
            'front'      => 0,                        // front page: off = never, on = always
            'css'        => ".aff-notice{margin:0 0 1.5em;padding:.75em 1em;border-left:4px solid #c9d3df;background:#f5f7fa;font-size:.85em;line-height:1.5;color:#555}\n.aff-notice p{margin:0}",
        ];
    }

    const OLD_CSS = ".aff-notice{margin:0 0 1.5em;padding:.75em 1em;border-left:4px solid #c9d3df;background:#f5f7fa;font-size:.9em;line-height:1.5;color:#333}\n.aff-notice p{margin:0}";

    public static function opt(): array
    {
        $o = get_option(self::OPT, []);
        $o = array_merge(self::defaults(), is_array($o) ? $o : []);
        if (str_replace("\r\n", "\n", (string) $o['css']) === self::OLD_CSS) {
            $o['css'] = self::defaults()['css']; // untouched 1.x default -> new default
        }
        return $o;
    }

    /** Site languages: code => name. Without a multilingual plugin — the site locale language. */
    public static function languages(): array
    {
        if (function_exists('pll_languages_list')) {
            $codes = pll_languages_list(['fields' => 'slug']);
            $names = pll_languages_list(['fields' => 'name']);
            if ($codes) {
                return array_combine($codes, $names);
            }
        }
        if (has_filter('wpml_active_languages')) {
            $l = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
            if ($l) {
                return array_map(fn($x) => $x['native_name'] ?? $x['code'], $l);
            }
        }
        $code = self::locale_lang();
        return [$code => self::BUILTIN[$code]['name'] ?? $code];
    }

    /** Language code of the site locale: es_ES -> es. */
    public static function locale_lang(): string
    {
        return strtolower(substr((string) get_locale(), 0, 2)) ?: 'en';
    }

    /** Main language of the site: Polylang, WPML or the site locale. */
    public static function main_lang(): string
    {
        $l = function_exists('pll_default_language') ? (string) pll_default_language() : '';
        $l = $l ?: (string) apply_filters('wpml_default_language', '');
        return $l ?: self::locale_lang();
    }

    /** Text for a language: saved text, then the built-in example. */
    public static function text_for(string $lang): string
    {
        $saved = trim((string) (self::opt()['texts'][$lang] ?? ''));
        return $saved !== '' ? $saved : (self::BUILTIN[$lang]['text'] ?? '');
    }

    public static function current_lang(int $post_id = 0): string
    {
        if (function_exists('pll_get_post_language') && $post_id) {
            $l = pll_get_post_language($post_id);
            if ($l) {
                return $l;
            }
        }
        if (function_exists('pll_current_language')) {
            $l = pll_current_language();
            if ($l) {
                return $l;
            }
        }
        if (defined('ICL_LANGUAGE_CODE')) {
            return ICL_LANGUAGE_CODE;
        }
        return self::locale_lang();
    }

    /* ---------- affiliate link detection ---------- */

    /** Active URL Shortify slugs (goto/xxx), cached for 1 hour. */
    public static function shortify_slugs(): array
    {
        $c = get_transient(self::SLUGS_CACHE);
        if (is_array($c)) {
            return $c;
        }
        global $wpdb;
        $t = $wpdb->prefix . 'kc_us_links';
        $slugs = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
            $slugs = $wpdb->get_col("SELECT LOWER(TRIM(BOTH '/' FROM slug)) FROM `$t` WHERE status = 1");
        }
        set_transient(self::SLUGS_CACHE, $slugs, HOUR_IN_SECONDS);
        return $slugs;
    }

    /** URL Shortify destinations — a direct link to one of them bypasses the short link (an error). */
    public static function shortify_targets(): array
    {
        $c = get_transient(self::SLUGS_CACHE . '_t');
        if (is_array($c)) {
            return $c;
        }
        global $wpdb;
        $t = $wpdb->prefix . 'kc_us_links';
        $r = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
            $r = $wpdb->get_results("SELECT slug, url FROM `$t` WHERE status = 1", ARRAY_A) ?: [];
        }
        set_transient(self::SLUGS_CACHE . '_t', $r, HOUR_IN_SECONDS);
        return $r;
    }

    /**
     * URL Shortify destinations that look like affiliate URLs. Skipped: the site itself and
     * plain pages like https://example.com or https://example.com/en (a retired offer often
     * redirects to the author's own site — a normal link there is not an affiliate link).
     */
    public static function affiliate_targets(string $home): array
    {
        $out = [];
        foreach (self::shortify_targets() as $t) {
            $p = wp_parse_url(trim((string) $t['url']));
            $host = strtolower($p['host'] ?? '');
            if ($host === '' || $host === $home || $host === 'www.' . $home) {
                continue;
            }
            $depth = count(array_filter(explode('/', $p['path'] ?? '')));
            if (empty($p['query']) && $depth < 2) {
                continue;
            }
            $out[] = rtrim(preg_replace('/#.*$/', '', trim($t['url'])), '/');
        }
        return array_values(array_unique($out));
    }

    /** The link is the destination itself (with or without trailing slash, extra query or fragment). */
    public static function same_target(string $href, string $target): bool
    {
        $href = preg_replace('/#.*$/', '', $href);
        if (stripos($href, $target) !== 0) {
            return false;
        }
        $rest = substr($href, strlen($target));
        return $rest === '' || $rest === '/' || in_array($rest[0], ['?', '&'], true) || str_starts_with($rest, '/?');
    }

    /**
     * Affiliate links in HTML: [['href'=>…, 'why'=>shortify|host|sponsored|direct], …]
     */
    public static function find_links(string $html): array
    {
        if (stripos($html, '<a ') === false) {
            return [];
        }
        $o = self::opt();
        $home = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $hosts = array_filter(array_map(fn($h) => strtolower(trim($h)), preg_split('/[\s,]+/', (string) $o['hosts'])));
        $slugs = $o['shortify'] ? self::shortify_slugs() : [];
        $targets = $o['shortify'] ? null : [];
        $found = [];

        preg_match_all('/<a\s[^>]*>/i', $html, $m);
        foreach ($m[0] as $tag) {
            if (!preg_match('/\shref\s*=\s*(["\'])(.*?)\1/i', $tag, $h)) {
                continue;
            }
            $href = html_entity_decode(trim($h[2]));
            $why = null;
            if (preg_match('/\srel\s*=\s*(["\'])[^"\']*\bsponsored\b/i', $tag)) {
                $why = 'sponsored';
            }
            $p = wp_parse_url($href);
            $host = strtolower($p['host'] ?? '');
            if (!$why && $host && $hosts) {
                foreach ($hosts as $ah) {
                    if ($host === $ah || str_ends_with($host, '.' . $ah)) {
                        $why = 'host';
                        break;
                    }
                }
            }
            if (!$why && $slugs && ($host === '' || $host === $home || $host === 'www.' . $home)) {
                $path = strtolower(trim($p['path'] ?? '', '/'));
                if ($path !== '' && in_array($path, $slugs, true)) {
                    $why = 'shortify';
                }
            }
            if (!$why && $host && $host !== $home && $o['shortify']) {
                $targets ??= self::affiliate_targets($home);
                foreach ($targets as $t) {
                    if (self::same_target($href, $t)) {
                        $why = 'direct';
                        break;
                    }
                }
            }
            if ($why) {
                $found[] = ['href' => $href, 'why' => $why];
            }
        }
        return $found;
    }

    /* ---------- output ---------- */

    public static function should_show(WP_Post $post, string $content): bool
    {
        $o = self::opt();
        if (!in_array($post->post_type, (array) $o['post_types'], true)) {
            return false;
        }
        $mode = get_post_meta($post->ID, self::META, true);
        if ($mode === 'never') {
            return false;
        }
        if ($mode === 'always') {
            return true;
        }
        return (bool) self::find_links($content);
    }

    public static function box(int $post_id): string
    {
        $o = self::opt();
        $text = self::text_for(self::current_lang($post_id));
        if ($text === '') {
            $text = self::text_for(self::DEFAULT_LANG); // any other language: English
        }
        if ($text === '') {
            return '';
        }
        // data-nosnippet: indexed and visible, but never used as the search result snippet
        return '<div class="aff-notice affiliate-disclosure" role="note" data-nosnippet>' . wpautop(wp_kses_post($text)) . '</div>';
    }

    /* ---------- lists: blog page, archives, search, WooCommerce shop ---------- */

    /** A list page: blog page, category, tag, taxonomy, author, date, post type archive, search, WooCommerce shop. */
    public static function is_list(): bool
    {
        return !is_admin() && !is_feed() && !is_singular() && (is_home() || is_archive() || is_search())
            && !empty(self::opt()['archives']);
    }

    /**
     * HTML shown on the list page that can hold affiliate links: term or author description,
     * shop page text, manual excerpts of listed posts and the buy-button URL of external products.
     * Sidebar and menu links are not counted, otherwise the notice would be on every page.
     */
    public static function list_html(array $posts, $obj = null): string
    {
        $types = (array) self::opt()['post_types'];
        $html = '';
        if ($obj instanceof WP_Term) {
            $html .= (string) $obj->description;
        } elseif ($obj instanceof WP_User) {
            $html .= (string) get_the_author_meta('description', $obj->ID);
        }
        if (function_exists('is_shop') && function_exists('wc_get_page_id') && is_shop()) {
            $html .= (string) get_post_field('post_content', wc_get_page_id('shop'));
        }
        foreach ($posts as $p) {
            if (!$p instanceof WP_Post || !in_array($p->post_type, $types, true)) {
                continue;
            }
            $html .= ' ' . $p->post_excerpt;
            if ($p->post_type === 'product') {
                $url = (string) get_post_meta($p->ID, '_product_url', true);
                if ($url !== '') {
                    $html .= ' <a href="' . esc_url($url) . '">';
                }
            }
        }
        return $html;
    }

    private static function list_render(string $where): void
    {
        if (self::$shown || is_singular() || self::opt()['position'] !== $where) {
            return;
        }
        if (is_front_page()) {           // latest posts on the front page
            if (empty(self::opt()['front'])) {
                return;
            }
        } else {
            global $wp_query;
            if (!self::is_list() || !self::find_links(self::list_html((array) $wp_query->posts, get_queried_object()))) {
                return;
            }
        }
        $box = self::box(0);
        if ($box !== '') {
            self::$shown = true;
            echo $box;
        }
    }

    public static function archive_before(): void
    {
        self::list_render('before');
    }

    public static function archive_after(): void
    {
        self::list_render('after');
    }

    public static function loop_start($q): void
    {
        if ($q instanceof WP_Query && $q->is_main_query()) {
            self::list_render('before');
        }
    }

    public static function loop_end($q): void
    {
        if ($q instanceof WP_Query && $q->is_main_query()) {
            self::list_render('after');
        }
    }

    public static function depth_in($content)
    {
        self::$depth++;
        return $content;
    }

    public static function depth_out($content)
    {
        self::$depth = max(0, self::$depth - 1);
        return $content;
    }

    public static function filter_content(string $content): string
    {
        // only the top-level content of the page, not a the_content call made by a shortcode inside it
        // not while the theme or SEO plugins build an excerpt / description from the content
        if (doing_filter('get_the_excerpt') || doing_filter('wp_trim_excerpt') || doing_action('wp_head')) {
            return $content;
        }
        if (self::$shown || self::$depth !== 1 || !is_singular() || !in_the_loop() || !is_main_query()) {
            return $content;
        }
        $post = get_post();
        if (!$post || has_shortcode($post->post_content, 'aff_notice')) {
            return $content;
        }
        $pos = self::opt()['position'];
        if ($pos === 'none') {
            return $content;
        }
        if (is_front_page()) {           // static front page: the "Front page" option decides
            if (empty(self::opt()['front']) || get_post_meta($post->ID, self::META, true) === 'never') {
                return $content;
            }
        } elseif (!self::should_show($post, $content)) {
            return $content;
        }
        $box = self::box($post->ID);
        if ($box === '') {
            return $content;
        }
        self::$shown = true;
        return $pos === 'after' ? $content . $box : $box . $content;
    }

    public static function shortcode(): string
    {
        $post = get_post();
        if (!$post || self::$shown) {
            return '';
        }
        if (get_post_meta($post->ID, self::META, true) === 'never') {
            return '';
        }
        self::$shown = true;
        return self::box($post->ID);
    }

    public static function css(): void
    {
        if (!is_singular() && !self::is_list() && !is_front_page()) {
            return;
        }
        $css = trim((string) self::opt()['css']);
        if ($css !== '') {
            echo '<style id="aff-notice-css">' . wp_strip_all_tags($css) . "</style>\n";
        }
    }

    /* ---------- admin ---------- */

    public static function menu(): void
    {
        add_options_page(
            self::NAME,
            self::NAME,
            'manage_options',
            'aff-notice',
            [self::class, 'page']
        );
    }

    public static function register(): void
    {
        register_setting('aff_notice', self::OPT, [
            'type'              => 'object',
            'default'           => self::defaults(),
            'sanitize_callback' => [self::class, 'sanitize'],
            'show_in_rest'      => [
                'schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'texts'      => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                        'position'   => ['type' => 'string', 'enum' => ['before', 'after', 'none']],
                        'post_types' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'hosts'      => ['type' => 'string'],
                        'shortify'   => ['type' => 'integer'],
                        'archives'   => ['type' => 'integer'],
                        'front'      => ['type' => 'integer'],
                        'css'        => ['type' => 'string'],
                    ],
                ],
            ],
        ]);
    }

    public static function sanitize($in): array
    {
        $d = self::defaults();
        $out = ['texts' => []];
        foreach ((array) ($in['texts'] ?? []) as $k => $v) {
            $out['texts'][sanitize_key($k)] = wp_kses_post((string) $v);
        }
        $out['position'] = in_array($in['position'] ?? '', ['before', 'after', 'none'], true) ? $in['position'] : $d['position'];
        $out['post_types'] = array_values(array_map('sanitize_key', (array) ($in['post_types'] ?? [])));
        $out['hosts'] = implode("\n", array_filter(array_map(
            fn($h) => preg_replace('/[^a-z0-9.\-]/', '', strtolower(trim($h))),
            preg_split('/[\s,]+/', (string) ($in['hosts'] ?? ''))
        )));
        $out['shortify'] = empty($in['shortify']) ? 0 : 1;
        $out['archives'] = empty($in['archives']) ? 0 : 1;
        $out['front'] = empty($in['front']) ? 0 : 1;
        $out['css'] = str_replace("\r\n", "\n", wp_strip_all_tags((string) ($in['css'] ?? '')));
        delete_transient(self::SLUGS_CACHE);
        delete_transient(self::SLUGS_CACHE . '_t');
        return $out;
    }

    public static function page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $o = self::opt();
        $langs = self::languages();
        $types = get_post_types(['public' => true], 'objects');
        unset($types['attachment']);
        $n = self::OPT;
        $fields = [];
        foreach ($langs + array_map(fn($b) => $b['name'], self::BUILTIN) as $code => $name) {
            $fields[$code] = $code === self::DEFAULT_LANG ? "$name ($code, default)" : "$name ($code)";
        }
        $current = self::main_lang();
        $current = isset($fields[$current]) ? $current : self::DEFAULT_LANG;
        $positions = [
            'before' => __('Before the content', 'aff-notice'),
            'after'  => __('After the content', 'aff-notice'),
            'none'   => __('Shortcode only', 'aff-notice'),
        ];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(self::NAME); ?></h1>
            <p><?php echo wp_kses_post(__('The notice is shown in posts that contain an affiliate link: a URL Shortify short link, a link to one of the domains below or a link with <code>rel="sponsored"</code>. In a post you can force the notice on or off (the “Affiliate Notice” box in the sidebar). The <code>[aff_notice]</code> shortcode places the notice where you need it.', 'aff-notice')); ?></p>
            <form method="post" action="options.php">
                <?php settings_fields('aff_notice'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="aff-notice-lang"><?php esc_html_e('Notice text', 'aff-notice'); ?></label></th>
                        <td>
                                <p><select id="aff-notice-lang">
                                    <?php foreach ($fields as $code => $label): ?>
                                        <option value="<?php echo esc_attr($code); ?>" <?php selected($code, $current); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select></p>
                            <?php foreach ($fields as $code => $label): ?>
                                <textarea name="<?php echo $n; ?>[texts][<?php echo esc_attr($code); ?>]" data-lang="<?php echo esc_attr($code); ?>" rows="4" class="large-text aff-notice-text"<?php echo $code === $current ? '' : ' hidden'; ?>><?php echo esc_textarea(self::text_for($code)); ?></textarea>
                            <?php endforeach; ?>
                                <p class="description"><?php esc_html_e('The list contains the site languages (Polylang, WPML or the site language) and built-in examples. A language without its own text gets the English (default) text.', 'aff-notice'); ?></p>
                                <script>
                                    document.getElementById('aff-notice-lang').addEventListener('change', function (e) {
                                        document.querySelectorAll('.aff-notice-text').forEach(function (t) {
                                            t.hidden = t.dataset.lang !== e.target.value;
                                        });
                                    });
                                </script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Position', 'aff-notice'); ?></th>
                        <td><select name="<?php echo $n; ?>[position]">
                                <?php foreach ($positions as $k => $l): ?>
                                    <option value="<?php echo esc_attr($k); ?>" <?php selected($o['position'], $k); ?>><?php echo esc_html($l); ?></option>
                                <?php endforeach; ?>
                            </select></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Post types', 'aff-notice'); ?></th>
                        <td><?php foreach ($types as $t): ?>
                                <label style="margin-right:1em"><input type="checkbox" name="<?php echo $n; ?>[post_types][]" value="<?php echo esc_attr($t->name); ?>" <?php checked(in_array($t->name, (array) $o['post_types'], true)); ?>> <?php echo esc_html($t->labels->singular_name); ?></label>
                            <?php endforeach; ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Front page', 'aff-notice'); ?></th>
                        <td><label><input type="checkbox" name="<?php echo $n; ?>[front]" value="1" <?php checked($o['front']); ?>> <?php esc_html_e('Show on the front page', 'aff-notice'); ?></label>
                            <p class="description"><?php esc_html_e('Off: never shown on the front page. On: always shown there, whatever links the page has.', 'aff-notice'); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('List pages', 'aff-notice'); ?></th>
                        <td><label><input type="checkbox" name="<?php echo $n; ?>[archives]" value="1" <?php checked($o['archives']); ?>> <?php esc_html_e('Show on list pages: blog page, categories, tags, other taxonomies, authors, dates, search results, WooCommerce shop, product categories, tags and attributes', 'aff-notice'); ?></label>
                            <p class="description"><?php esc_html_e('Shown when an affiliate link is in the description of the category, tag or author, in a manual excerpt of a listed post or in the buy button of an external product.', 'aff-notice'); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row">URL Shortify</th>
                        <td><label><input type="checkbox" name="<?php echo $n; ?>[shortify]" value="1" <?php checked($o['shortify']); ?>> <?php esc_html_e('Treat URL Shortify short links as affiliate links', 'aff-notice'); ?></label></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Affiliate domains', 'aff-notice'); ?></th>
                        <td><textarea name="<?php echo $n; ?>[hosts]" rows="3" class="regular-text"><?php echo esc_textarea($o['hosts']); ?></textarea>
                            <p class="description"><?php esc_html_e('One per line, subdomains included.', 'aff-notice'); ?></p></td>
                    </tr>
                    <tr>
                        <th scope="row">CSS</th>
                        <td><textarea name="<?php echo $n; ?>[css]" rows="4" class="large-text code"><?php echo esc_textarea($o['css']); ?></textarea></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <h2><?php esc_html_e('Check', 'aff-notice'); ?></h2>
            <p><?php echo wp_kses_post(__('Posts with affiliate links and links that bypass URL Shortify: <code>wp aff-notice scan</code>.', 'aff-notice')); ?></p>
        </div>
        <?php
    }

    public static function meta_box(): void
    {
        foreach ((array) self::opt()['post_types'] as $pt) {
            add_meta_box('aff-notice', self::NAME, [self::class, 'meta_box_html'], $pt, 'side', 'low');
        }
    }

    public static function meta_box_html(WP_Post $post): void
    {
        $v = get_post_meta($post->ID, self::META, true);
        wp_nonce_field('aff_notice_meta', 'aff_notice_nonce');
        $modes = [
            ''       => __('Auto (by links)', 'aff-notice'),
            'always' => __('Always show', 'aff-notice'),
            'never'  => __('Never show', 'aff-notice'),
        ];
        echo '<select name="aff_notice_mode" style="width:100%">';
        foreach ($modes as $k => $l) {
            printf('<option value="%s"%s>%s</option>', esc_attr($k), selected($v, $k, false), esc_html($l));
        }
        echo '</select>';
        if (current_user_can('manage_options')) {
            printf('<p><a href="%s">%s</a></p>', esc_url(self::settings_url()), esc_html__('Notice text', 'aff-notice'));
        }
    }

    public static function save_meta(int $post_id, WP_Post $post): void
    {
        if (!isset($_POST['aff_notice_nonce']) || !wp_verify_nonce($_POST['aff_notice_nonce'], 'aff_notice_meta')
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $v = sanitize_key($_POST['aff_notice_mode'] ?? '');
        if (in_array($v, ['always', 'never'], true)) {
            update_post_meta($post_id, self::META, $v);
        } else {
            delete_post_meta($post_id, self::META);
        }
    }
}

if (defined('WP_CLI') && WP_CLI) {
    class Aff_Notice_CLI
    {
        /**
         * Lists posts with affiliate links: where the notice is shown and which links bypass URL Shortify.
         *
         * ## OPTIONS
         * [--all]
         * : Print every link, not only the per-post summary.
         */
        public function scan($args, $assoc): void
        {
            $o = Aff_Notice::opt();
            $q = new WP_Query([
                'post_type' => (array) $o['post_types'], 'post_status' => 'publish',
                'posts_per_page' => -1, 'no_found_rows' => true, 'lang' => '',
            ]);
            $rows = [];
            $shown = $direct = 0;
            foreach ($q->posts as $p) {
                $links = Aff_Notice::find_links(apply_filters('the_content', $p->post_content));
                $mode = get_post_meta($p->ID, Aff_Notice::META, true);
                if (!$links && $mode !== 'always') {
                    continue;
                }
                $show = $mode !== 'never';
                $shown += $show ? 1 : 0;
                $why = array_count_values(array_column($links, 'why'));
                $direct += $why['direct'] ?? 0;
                $rows[] = [
                    'url'   => get_permalink($p),
                    'lang'  => Aff_Notice::current_lang($p->ID),
                    'show'  => $show ? 'yes' : 'no',
                    'mode'  => $mode ?: 'auto',
                    'links' => implode(' ', array_map(fn($k, $v) => "$k:$v", array_keys($why), $why)),
                ];
                if (!empty($assoc['all'])) {
                    foreach ($links as $l) {
                        WP_CLI::log("  {$l['why']}\t{$l['href']}");
                    }
                }
            }
            WP_CLI\Utils\format_items('table', $rows, ['url', 'lang', 'show', 'mode', 'links']);
            WP_CLI::log("Notice: $shown posts. Links bypassing URL Shortify (direct): $direct.");
        }

        /**
         * Lists category, tag and taxonomy pages (incl. WooCommerce product categories and attributes) that get the notice.
         * Checks the term description and up to 200 posts of the term.
         *
         * @subcommand archives
         */
        public function archives($args, $assoc): void
        {
            $types = (array) Aff_Notice::opt()['post_types'];
            $rows = [];
            foreach (get_taxonomies(['public' => true], 'objects') as $tax) {
                if (!array_intersect((array) $tax->object_type, $types)) {
                    continue;
                }
                $terms = get_terms(['taxonomy' => $tax->name, 'hide_empty' => true, 'lang' => '']);
                foreach (is_array($terms) ? $terms : [] as $t) {
                    $posts = get_posts([
                        'post_type' => array_values(array_intersect((array) $tax->object_type, $types)),
                        'numberposts' => 200, 'tax_query' => [['taxonomy' => $tax->name, 'terms' => $t->term_id]],
                        'lang' => '', 'suppress_filters' => false,
                    ]);
                    $links = Aff_Notice::find_links(Aff_Notice::list_html($posts, $t));
                    if (!$links) {
                        continue;
                    }
                    $rows[] = [
                        'url'   => get_term_link($t),
                        'lang'  => function_exists('pll_get_term_language') ? (string) pll_get_term_language($t->term_id) : '',
                        'links' => count($links),
                    ];
                }
            }
            WP_CLI\Utils\format_items('table', $rows, ['url', 'lang', 'links']);
            WP_CLI::log('List pages with the notice: ' . count($rows) . '.');
        }
    }
}

Aff_Notice::init();
