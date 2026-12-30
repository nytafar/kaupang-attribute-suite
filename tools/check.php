<?php
/**
 * Runnable check for Kaupang Attribute Suite: loading (README "Load map"), registration, cross-context hooks, the
 * admin foreign-screen rule and, when kaupang-assets is active, the storefront budget. Read-only: its one write
 * (the autoload migration) runs inside a rolled-back transaction. Exits non-zero on failure.
 *
 *   sudo -u <sysuser> wp --path=/var/www/<site>/htdocs \
 *     eval-file wp-content/plugins/kaupang-attribute-suite/tools/check.php
 *
 * Feature checks stay separate: tools/check-attribute-archives.php, check-gtin-links.php, check-archived-variations.php, check-origin-schema.php
 * (staging only, writes a fixture product).
 *
 * i18n (kaupang-docs#50): the source is English and the Norwegian comes from languages/; under nb_NO every string
 * comes out as it did before the source became English, under en_US none of it is Norwegian.
 *
 * No declare(strict_types=1): `wp eval-file` evals the source. $GLOBALS, not `global`: eval-file runs inside a method.
 */

PHP_SAPI === 'cli' || exit;
defined('ABSPATH') || exit;

use Kaupang\AttributeSuite\Front\OriginPages;
use Kaupang\AttributeSuite\Origins\Assortment;
use Kaupang\AttributeSuite\Origins\Field;
use Kaupang\AttributeSuite\Origins\Origin;
use Kaupang\AttributeSuite\Origins\Pages;
use Kaupang\AttributeSuite\Origins\Slugs;
use Kaupang\AttributeSuite\Origins\Status;
use Kaupang\AttributeSuite\Plugin;
use Kaupang\AttributeSuite\Rewrites;
use Kaupang\AttributeSuite\Store\Sales;

$GLOBALS['kas_check_fails'] = 0;
$GLOBALS['kas_check_count'] = 0;

function kas_check($name, $ok, $detail = '') {
    $GLOBALS['kas_check_count']++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . (!$ok && $detail !== '' ? " -- {$detail}" : '') . "\n";
    $GLOBALS['kas_check_fails'] += $ok ? 0 : 1;
}

/** Plugin files included so far, relative to the plugin dir. */
function kas_check_included() {
    $dir = KAUPANG_ATTRIBUTE_SUITE_DIR;
    $out = array();
    foreach (get_included_files() as $file) {
        if (strpos($file, $dir) === 0) {
            $out[] = substr($file, strlen($dir));
        }
    }
    return $out;
}

echo "Kaupang Attribute Suite check\n";

if (!class_exists('Kaupang\AttributeSuite\Plugin', false)) {
    echo "  FAIL not booted (plugin inactive, or WooCommerce missing)\n";
    exit(1);
}

// ── Boot: what registers, and nothing else. Runs first: later checks load the rest. ──
$included = kas_check_included();
$kas_boot = array('kaupang-attribute-suite.php', 'includes/functions.php', 'includes/Plugin.php', 'includes/Registration.php', 'includes/Origins/Field.php', 'languages/kaupang-attribute-suite-nb_NO.l10n.php');
$kas_more = array_diff($included, $kas_boot, array('tools/check.php'));
kas_check('boot loads the front, the hooks and what registers', $kas_more === array(), implode(', ', $kas_more));
$kas_missing = array_filter(array('origin', 'get_attribute_page', 'get_cached_attribute_page', 'build_origin_struct', 'origin_status', 'format_sold_period', 'render_origin_sheet',
    'enqueue_origin_sheet_assets', 'render_origin_products', 'load_template', 'gtin14', 'gtin_target'), static function ($name) { return !function_exists('kaupang_attribute_suite_' . $name); });
kas_check('the functions other code calls are there', $kas_missing === array(), implode(', ', $kas_missing));

// ── Registration on init, every context ──
kas_check('attribute_page CPT + origin taxonomies registered', post_type_exists('attribute_page') && taxonomy_exists('origin_country') && taxonomy_exists('certification'));
$meta = get_registered_meta_keys('post', 'attribute_page');
kas_check('origin meta registered for REST', isset($meta['taste_profile'], $meta['altitude'], $meta['region']) && !empty($meta['taste_profile']['show_in_rest']));
kas_check('meta sanitizer runs (core, any context)', sanitize_meta('taste_profile', array('acidity' => 12, 'nope' => 3), 'post', 'attribute_page') === array('acidity' => 10));
kas_check('certification term meta registered', isset(get_registered_meta_keys('term', 'certification')['icon_svg_id']));
$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered('kaupang-attribute-suite/origin-starter');
kas_check('starter pattern registered, content read from its file', $pattern && strpos((string) $pattern['content'], 'wp:columns') !== false);
// #6: rules as a flush would write them now. The taxonomies register before the CPT, so its catch-all
// (`opprinnelser/[^/]+/([^/]+)/?$`, an attachment) can't take /opprinnelser/land/<country>/.
$kas_fresh_rules = $GLOBALS['wp_rewrite']->rewrite_rules();
$kas_route = static function ($path) use ($kas_fresh_rules) {
    foreach ($kas_fresh_rules as $match => $query) {
        if (preg_match('#^' . $match . '#', $path)) {
            return $query;
        }
    }
    return '';
};
kas_check('/opprinnelser/land/<country>/ routes to origin_country, not the CPT (#6)', strpos($kas_route('opprinnelser/land/peru/'), 'index.php?origin_country=') === 0, $kas_route('opprinnelser/land/peru/'));
kas_check('/opprinnelser/sertifiseringer/<term>/ routes to certification', strpos($kas_route('opprinnelser/sertifiseringer/organic/'), 'index.php?certification=') === 0, $kas_route('opprinnelser/sertifiseringer/organic/'));
kas_check('/opprinnelser/<slug>/ still routes to the attribute page', strpos($kas_route('opprinnelser/peru-qori-inti/'), 'index.php?attribute_page=') === 0, $kas_route('opprinnelser/peru-qori-inti/'));
do_action('rest_api_init');
kas_check('REST: attribute_page route registered', isset(rest_get_server()->get_routes()['/wp/v2/attribute_page']));

// ── Cross-context events: registered in every context ──
foreach (array(
    array('wp_loaded', 'Plugin', 'flushRewrites'), array('woocommerce_attribute_updated', 'Rewrites', 'queue'),
    array('woocommerce_update_product', 'Origins\Assortment', 'flush'), array('woocommerce_update_product_variation', 'Origins\Assortment', 'flush'),
    array('transition_post_status', 'Origins\Assortment', 'onStatus'), array('set_object_terms', 'Origins\Assortment', 'onTerms'), array('edited_term', 'Origins\Slugs', 'record'),
) as list($hook, $class, $method)) {
    kas_check("{$hook} reaches {$class}::{$method}() from any context", has_action($hook, array('Kaupang\AttributeSuite\\' . $class, $method)) !== false);
}
kas_check('version check never on a storefront hook', has_action('wp_loaded', array(Rewrites::class, 'onVersion')) === false && has_action('init', array(Rewrites::class, 'onVersion')) === false);

// ── Autoload: the version marker's migration, rolled back ──
$wpdb   = $GLOBALS['wpdb'];
$option = 'kaupang_attribute_suite_rewrite_version';
$flush_caches = static function () use ($option) {
    foreach (array($option, 'alloptions', 'notoptions', 'kaupang_attribute_suite_flush_rewrite_rules') as $key) {
        wp_cache_delete($key, 'options');
    }
};
$now = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
echo '  info ' . $option . ' autoload now: ' . var_export($now, true) . " (a pre-2.4 row moves off on the next wp-admin page load)\n";
$wpdb->query('START TRANSACTION');
$wpdb->replace($wpdb->options, array('option_name' => $option, 'option_value' => KAUPANG_ATTRIBUTE_SUITE_VERSION, 'autoload' => 'on'));
$flush_caches();
Rewrites::onVersion();
$migrated = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
$wpdb->query('ROLLBACK');
$flush_caches();
kas_check('admin_init routine moves an autoloaded version row off autoload', in_array($migrated, array('off', 'no', 'auto-off'), true), (string) $migrated);

// ── Lazy loaders: the module loads on the hook and its callbacks run in the same pass ──
$terms = taxonomy_exists('pa_opprinnelse') && is_taxonomy_viewable('pa_opprinnelse')
    ? get_terms(array('taxonomy' => 'pa_opprinnelse', 'number' => 1, 'hide_empty' => false)) : array();
if ($terms && !is_wp_error($terms)) {
    // The storefront main query of an attribute term archive, routed as a request would be.
    $_SERVER['REQUEST_URI'] = (string) wp_parse_url(get_term_link($terms[0]), PHP_URL_PATH);
    unset($_SERVER['PATH_INFO']);
    $GLOBALS['wp']->query_vars = array();
    $GLOBALS['wp']->parse_request();
    $GLOBALS['wp']->query_posts();
    kas_check('archived: loads on an attribute term archive main query and filters it (' . $_SERVER['REQUEST_URI'] . ')',
        is_tax('pa_opprinnelse') && strpos($GLOBALS['wp_query']->request, 'kasv') !== false);
} else {
    echo "  skip attribute term archive: pa_opprinnelse has no archives on this site\n";
}
$query = new WP_Query(array(
    'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true,
    'kaupang_attribute_suite_active_term' => array('pa_opprinnelse', 'kaupang-check-none'),
));
kas_check('archived: a query with the active-term var is filtered (origin product counts)', strpos($query->request, 'kasv') !== false);

$fixture = null;
foreach (wc_get_products(array('type' => 'variable', 'status' => 'publish', 'limit' => 50)) as $candidate) {
    $attrs = $candidate->get_variation_attributes();
    if (!empty($attrs['pa_opprinnelse'])) {
        foreach ($candidate->get_children() as $child) {
            if (Pages::published((string) get_post_meta($child, 'attribute_pa_opprinnelse', true))) {
                $fixture = $candidate;
                break 2;
            }
        }
    }
}
if ($fixture) {
    // Same filter WC_AJAX::get_variation (wc-ajax=get_variation) and quick views run.
    $data   = $fixture->get_available_variations();
    $origin = array_filter($data, static function ($v) { return !empty($v['wc_ras_origin']['slug']); });
    kas_check('variations: the origin is named, for its card, on ' . $fixture->get_slug(), $origin !== array() && array_keys(reset($origin)['wc_ras_origin']) === array('slug', 'name'));
    kas_check('variations: every one is described', array_filter($data, static function ($v) { return trim((string) $v['variation_description']) === ''; }) === array());
    kas_check('variations: threshold keeps origin products client-side', apply_filters('woocommerce_ajax_variation_threshold', 1, $fixture) >= count($fixture->get_children()));
} else {
    echo "  skip variation data: no published variable product with a pa_opprinnelse attribute page\n";
}
kas_check('variation JS template swap only for the variation template', Plugin::variationTemplate('x', 'cart/cart.php') === 'x'
    && (!apply_filters('kaupang/attribute-suite/enable_inline_variation_description', false)
        || Plugin::variationTemplate('x', 'single-product/add-to-cart/variation.php') === KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/variation-no-description.php'));

// ── Origins: status, canonical URL, index, strip, purge (kaupang-docs origins-architecture-2026-11-20.md §9) ──
if (taxonomy_exists('pa_opprinnelse')) {
    Sales::forget();
    $kas_sales  = Sales::all();
    $kas_terms  = get_terms(array('taxonomy' => 'pa_opprinnelse', 'hide_empty' => false));
    $kas_by     = array('active' => array(), 'former' => array(), 'unsold' => array());
    $kas_wrong  = array();
    foreach ($kas_terms as $kas_term) {
        $kas_status = Status::of($kas_term->slug);
        $kas_want   = Assortment::count($kas_term->slug) > 0 ? 'active' : (isset($kas_sales[$kas_term->slug]) ? 'former' : 'unsold');
        if ($kas_status['state'] !== $kas_want) {
            $kas_wrong[] = "{$kas_term->slug}={$kas_status['state']}";
        }
        $kas_by[$kas_status['state']][] = $kas_term;
    }
    kas_check('origin status follows the rule for every term (active = products, former = sold before)', $kas_wrong === array(), implode(', ', $kas_wrong));
    $kas_unsold = Status::of('kaupang-check-none');
    kas_check('unsold: an origin with no products and no sales', 'unsold' === $kas_unsold['state'] && null === $kas_unsold['last_sold']);
    if ($kas_by['former']) {
        $kas_f = Status::of($kas_by['former'][0]->slug);
        kas_check('former: ' . $kas_by['former'][0]->slug . ' has a sold period (' . Status::period($kas_f) . ')',
            $kas_f['first_sold'] && $kas_f['last_sold'] >= $kas_f['first_sold'] && Status::period($kas_f) !== '');
    } else {
        echo "  skip former origin: none on this site\n";
    }
    foreach (Slugs::now() as $kas_old => $kas_new) {
        kas_check("previous slug {$kas_old} folds into {$kas_new}", !isset($kas_sales[$kas_old]));
    }
    $kas_page_of = static function ($term) {
        return Pages::published($term->slug);
    };

    // Term archive: 301 to a published page; former without one → index; otherwise stays.
    $kas_cases = array('page' => null, 'former-nopage' => null, 'active-nopage' => null);
    foreach ($kas_terms as $kas_term) {
        $kas_state = Status::of($kas_term->slug)['state'];
        $kas_key   = $kas_page_of($kas_term) ? 'page' : $kas_state . '-nopage';
        if (array_key_exists($kas_key, $kas_cases) && null === $kas_cases[$kas_key]) {
            $kas_cases[$kas_key] = $kas_term;
        }
    }
    $kas_want = array(
        'page'          => static function ($t) use ($kas_page_of) { return get_permalink($kas_page_of($t)); },
        'former-nopage' => static function () { return get_post_type_archive_link('attribute_page'); },
        'active-nopage' => static function () { return ''; },
    );
    foreach ($kas_cases as $kas_key => $kas_term) {
        if (!$kas_term) {
            echo "  skip term archive redirect ({$kas_key}): no such origin here\n";
            continue;
        }
        $kas_url = OriginPages::home($kas_term->slug);
        kas_check("term archive {$kas_term->slug} ({$kas_key}) → " . ($kas_url === '' ? 'stays (200)' : $kas_url), $kas_url === (string) $kas_want[$kas_key]($kas_term));
    }
    kas_check('term archive redirect on template_redirect', has_action('template_redirect', array(Plugin::class, 'redirect')) !== false);

    // Index: active as cards, former newest first, unsold never.
    $kas_index  = Status::index();
    $kas_slugs  = static function ($entries) { return array_map(static function ($e) { return $e['term']->slug; }, $entries); };
    $kas_bySlug = static function ($terms) { return array_map(static function ($t) { return $t->slug; }, $terms); };
    kas_check('index «I sortimentet» = the active origins (' . count($kas_index['active']) . ')', $kas_slugs($kas_index['active']) === $kas_bySlug($kas_by['active']));
    $kas_fs = $kas_slugs($kas_index['former']);
    sort($kas_fs);
    $kas_fw = $kas_bySlug($kas_by['former']);
    sort($kas_fw);
    $kas_last = array_map(static function ($e) { return $e['status']['last_sold']; }, $kas_index['former']);
    $kas_sorted = $kas_last;
    rsort($kas_sorted);
    kas_check('index «Tidligere» = the former origins, newest last sale first (' . count($kas_index['former']) . ')', $kas_fs === $kas_fw && $kas_last === $kas_sorted);
    kas_check('index never lists an unsold origin', !array_intersect($kas_bySlug($kas_by['unsold']), array_merge($kas_slugs($kas_index['active']), $kas_fs)));
    kas_check('index title is the plugin\'s «Origins» (filterable)', apply_filters('post_type_archive_title', 'x', 'attribute_page') === __('Origins', 'kaupang-attribute-suite'));

    // Strip: exactly the counted products, each linking with the origin preselected on variable products.
    if ($kas_by['active']) {
        $kas_slug  = $kas_by['active'][0]->slug;
        $kas_items = Assortment::strip($kas_slug);
        $kas_links = array_filter($kas_items, static function ($i) use ($kas_slug) {
            return !$i['product'] instanceof WC_Product_Variable || strpos($i['url'], 'attribute_pa_opprinnelse=' . $kas_slug) !== false;
        });
        kas_check("strip for {$kas_slug} lists exactly origin_product_count() products (" . count($kas_items) . ')',
            count($kas_items) === Assortment::count($kas_slug) && count($kas_links) === count($kas_items));
        $kas_hidden = array_filter($kas_items, static function ($i) { return 'hidden' === $i['product']->get_catalog_visibility() || 'search' === $i['product']->get_catalog_visibility(); });
        kas_check('strip and count leave catalog-hidden products out', $kas_hidden === array());
        ob_start();
        kaupang_attribute_suite_render_origin_products(array('slug' => $kas_slug, 'status' => Status::of($kas_slug)));
        $kas_html = ob_get_clean();
        kas_check('active origin page renders the product strip', preg_match_all('/<li[\s>]/', $kas_html) === count($kas_items) && strpos($kas_html, 'wc-ras-origin-products') !== false);
    }
    if ($kas_by['former']) {
        ob_start();
        kaupang_attribute_suite_render_origin_products(array('slug' => $kas_by['former'][0]->slug, 'status' => Status::of($kas_by['former'][0]->slug)));
        $kas_html = ob_get_clean();
        kas_check('former origin page renders the status line, no strip', strpos($kas_html, 'wc-ras-origin-status former') !== false && strpos($kas_html, '<li>') === false);
    }
    ob_start();
    kaupang_attribute_suite_render_origin_products(array('slug' => 'kaupang-check-none', 'status' => $kas_unsold));
    kas_check('unsold origin page renders nothing there', trim(ob_get_clean()) === '');
    kas_check('strip on origin_single_before_content', has_action('kaupang/attribute-suite/origin_single_before_content', 'kaupang_attribute_suite_render_origin_products') !== false);

    // Page cache: a count flush queues the origin; its page, term archive and the index purge at shutdown.
    if ($kas_cases['page']) {
        $kas_slug = $kas_cases['page']->slug;
        $kas_urls = array();
        $kas_purged = static function ($urls) use (&$kas_urls) { $kas_urls = $urls; };
        $kas_nginx = $GLOBALS['nginx_purger'] ?? null;
        $GLOBALS['nginx_purger'] = null; // the check clears nothing
        add_action('kaupang/attribute-suite/purge_origin_urls', $kas_purged);
        Assortment::flush(0, array($kas_slug, $kas_slug));
        $kas_waits = $kas_urls === array() && has_action('shutdown', array(Assortment::class, 'purge')) !== false;
        Assortment::purge();
        remove_action('kaupang/attribute-suite/purge_origin_urls', $kas_purged);
        $GLOBALS['nginx_purger'] = $kas_nginx;
        $kas_want = array(get_post_type_archive_link('attribute_page'), get_permalink($kas_page_of($kas_cases['page'])));
        if (is_taxonomy_viewable('pa_opprinnelse')) {
            $kas_want[] = get_term_link($kas_cases['page']);
        }
        kas_check('a changed product clears its origin\'s addresses once, when the request ends', $kas_waits && $kas_urls === $kas_want, wp_json_encode($kas_urls));
    }

    // Previous slugs: a rename records the old slug, renaming back takes it off. Writes a term: not on production.
    if ('production' === wp_get_environment_type()) {
        echo "  skip rename fixture: environment is production (it writes a term)\n";
    } else {
        $kas_fixture = wp_insert_term('kaupang check origin', 'pa_opprinnelse', array('slug' => 'kaupang-check-origin-a'));
        if (is_wp_error($kas_fixture)) {
            kas_check('rename fixture term created', false, $kas_fixture->get_error_message());
        } else {
            $kas_id = (int) $kas_fixture['term_id'];
            wp_update_term($kas_id, 'pa_opprinnelse', array('slug' => 'kaupang-check-origin-b'));
            $kas_after = get_term_meta($kas_id, 'previous_slugs', false);
            wp_update_term($kas_id, 'pa_opprinnelse', array('slug' => 'kaupang-check-origin-a'));
            $kas_back = get_term_meta($kas_id, 'previous_slugs', false);
            wp_delete_term($kas_id, 'pa_opprinnelse');
            kas_check('rename records the old slug in previous_slugs', $kas_after === array('kaupang-check-origin-a'), wp_json_encode($kas_after));
            kas_check('renaming back takes the slug off it again (keeps the other)', $kas_back === array('kaupang-check-origin-b'), wp_json_encode($kas_back));
        }
    }
} else {
    echo "  skip origins: pa_opprinnelse doesn't exist here\n";
}

// ── What a page says once it is out, and only then; the edit screen; Quick Edit. Writes a page and a term: not on production. ──
if ('production' === wp_get_environment_type()) {
    echo "  skip page and term fixtures: environment is production\n";
} else {
    $kas_uid  = get_current_user_id();
    $kas_slug = 'kaupang-check-side';
    wp_set_current_user((int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0));
    $kas_term = wp_insert_term('kaupang check side', 'pa_opprinnelse', array('slug' => $kas_slug));
    $kas_id   = (int) ($kas_term['term_id'] ?? 0);
    $kas_page = wp_insert_post(array('post_type' => 'attribute_page', 'post_title' => 'Check', 'post_name' => $kas_slug, 'post_status' => 'draft'));
    try {
        $kas_find = static function ($slug = null) use ($kas_slug) { return array((bool) kaupang_attribute_suite_origin($slug ?? $kas_slug), (bool) Pages::any($slug ?? $kas_slug)); };
        $kas_seen = array('draft' => $kas_find());
        wp_update_post(array('ID' => $kas_page, 'post_status' => 'publish'));
        $kas_seen['published'] = $kas_find();
        wp_update_post(array('ID' => $kas_page, 'post_name' => $kas_slug . '-2'));
        $kas_seen['the old slug'] = $kas_find();
        $kas_seen['the new slug'] = $kas_find($kas_slug . '-2');
        wp_update_post(array('ID' => $kas_page, 'post_name' => $kas_slug, 'post_status' => 'private'));
        $kas_seen['private'] = $kas_find();
        wp_trash_post($kas_page);
        $kas_seen['trash'] = $kas_find();
        kas_check('an origin has a page while it is published, under the slug it has now', $kas_seen === array('draft' => array(false, true), 'published' => array(true, true), 'the old slug' => array(false, false),
            'the new slug' => array(true, true), 'private' => array(false, true), 'trash' => array(false, false)), wp_json_encode($kas_seen));
        $kas_image = wp_insert_post(array('post_type' => 'attachment', 'post_title' => 'Check', 'post_name' => $kas_slug, 'post_status' => 'inherit', 'post_mime_type' => 'image/png'));
        kas_check('an image with the slug is no page', $kas_find() === array(false, false));
        wp_delete_post($kas_image, true);

        // The edit screen: what each input sends is what is stored, and an emptied one is taken away.
        wp_untrash_post($kas_page);
        Plugin::admin(); // CLI is not wp-admin
        require_once ABSPATH . 'wp-admin/includes/admin.php';
        ob_start();
        do_action('add_meta_boxes_attribute_page', get_post($kas_page));
        do_action('edit_form_after_title', get_post($kas_page));
        foreach (array('normal', 'side') as $kas_context) {
            do_meta_boxes('attribute_page', $kas_context, get_post($kas_page));
        }
        $kas_html = ob_get_clean();
        preg_match_all('/name="kaupang_attribute_suite_origin\[([a-z_]+)\]/', $kas_html, $kas_names);
        $kas_fields = array_map(static function ($f) { return $f->value; }, Field::cases());
        kas_check('every fact has its input on the edit screen', array_diff($kas_fields, $kas_names[1]) === array(), implode(', ', array_diff($kas_fields, $kas_names[1])));
        preg_match('/name="kaupang_attribute_suite_origin_meta_nonce" value="(\w+)"/', $kas_html, $kas_nonce);
        $kas_send = static function (array $sent) use ($kas_page, $kas_nonce) {
            $_POST = wp_slash(array('kaupang_attribute_suite_origin' => $sent, 'kaupang_attribute_suite_origin_meta_nonce' => $kas_nonce[1] ?? ''));
            wp_update_post(array('ID' => $kas_page));
            $_POST = array();
            return array_filter(array_map(static function ($f) use ($kas_page) { return get_post_meta($kas_page, $f->value, true); }, array_combine(array_column(Field::cases(), 'value'), Field::cases())), static function ($v) { return $v !== ''; });
        };
        $kas_full = array('region' => 'A "b" \\ c', 'smak' => 'Mango', 'variety' => 'Criollo', 'producer_type' => 'cooperative', 'producer_count' => '45', 'fermentation_type' => 'mixed', 'fermentation_days' => '6',
            'fermentation_method' => 'Trays', 'drying_method' => 'Sun', 'taste_profile' => array('acidity' => '6', 'sweetness' => '', 'body' => '99'), 'altitude' => array('min' => '1200', 'max' => '', 'unit' => 'm'), 'id_archivo' => 'GT-1');
        $kas_got = $kas_send($kas_full);
        kas_check('the edit screen stores each fact, cleaned', $kas_got == array_replace($kas_full, array('taste_profile' => array('acidity' => 6, 'body' => 10), 'altitude' => array('min' => 1200, 'unit' => 'm'))), wp_json_encode($kas_got));
        $kas_got = $kas_send(array('producer_type' => 'nonsense') + array_map(static function ($v) { return is_array($v) ? array_fill_keys(array_keys($v), '') : ''; }, $kas_full));
        kas_check('an emptied fact is taken away', $kas_got === array(), wp_json_encode($kas_got));

        // Quick Edit through WordPress' own handler. The list shows a description without its tags.
        wp_update_term($kas_id, 'pa_opprinnelse', array('description' => 'Kept <em>as</em> written'));
        $kas_quick = static function (array $sent) use ($kas_id) {
            $_POST = $_REQUEST = array('action' => 'inline-save-tax', 'taxonomy' => 'pa_opprinnelse', 'tax_ID' => $kas_id, 'name' => 'kaupang check side', 'slug' => 'kaupang-check-side', '_inline_edit' => wp_create_nonce('taxinlineeditnonce')) + $sent;
            $die = static function () { return static function () { throw new RuntimeException('die'); }; };
            add_filter('wp_die_ajax_handler', $die, 99); add_filter('wp_die_handler', $die, 99);
            ob_start();
            try { do_action('wp_ajax_inline-save-tax'); } catch (RuntimeException $e) { unset($e); }
            remove_filter('wp_die_ajax_handler', $die, 99); remove_filter('wp_die_handler', $die, 99); remove_all_filters('pre_term_description', 1);
            $_POST = $_REQUEST = array();
            return array(get_term($kas_id)->description, ob_get_clean());
        };
        require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
        add_action('wp_ajax_inline-save-tax', 'wp_ajax_inline_save_tax', 1);
        list($kas_text, $kas_row) = $kas_quick(array());
        kas_check('Quick Edit without the field leaves the description', $kas_text === 'Kept <em>as</em> written', $kas_text);
        kas_check('the row holds the description as it is stored', strpos($kas_row, 'data-term-description="' . esc_attr('Kept <em>as</em> written') . '"') !== false, substr($kas_row, 0, 200));
        list($kas_text) = $kas_quick(array('kaupang_attribute_suite_description' => wp_slash("New \"text\" & <strong>more</strong>")));
        kas_check('Quick Edit saves the description from the form', html_entity_decode($kas_text) === 'New "text" & <strong>more</strong>', $kas_text);
    } finally {
        $_POST = $_REQUEST = array();
        wp_delete_post($kas_page, true);
        wp_delete_term($kas_id, 'pa_opprinnelse');
        wp_set_current_user($kas_uid);
    }
}

// ── i18n (kaupang-docs#50): English in the code, the Norwegian from languages/ ───────────────────────────────────
// The before-list: every string the plugin showed in Norwegian before its source became English, English source
// (plural: the singular; with a context: "context\x04source") => the Norwegian as it was (kaupang-docs
// kaupang-languages/research/before-list-2026-12-15.md), and the English sources the catalogue translated already.
// Under nb_NO each must come out exactly so; under en_US as its English source, with no Norwegian left. A new string
// goes in this table and in languages/ (README, "Translations").
$kas_before = array(
    'Taste'                                                                                                             => 'Smak',
    'Enabled'                                                                                                           => 'Aktivert',
    'Archived'                                                                                                          => 'Arkivert',
    'Hide archived (%d)'                                                                                                => 'Skjul arkiverte (%d)',
    'Show archived (%d)'                                                                                                => 'Vis arkiverte (%d)',
    'Acidity'                                                                                                           => 'Syre',
    'Sweetness'                                                                                                         => 'Sødme',
    'Bitterness'                                                                                                        => 'Bitter',
    'Body'                                                                                                              => 'Kropp',
    'Fruit'                                                                                                             => 'Frukt',
    'Floral'                                                                                                            => 'Blomst',
    'Earth'                                                                                                             => 'Jord',
    'Spice'                                                                                                             => 'Krydder',
    'Centralised'                                                                                                       => 'Sentralisert',
    'Decentralised'                                                                                                     => 'Desentralisert',
    'Single estate'                                                                                                     => 'Én gård',
    'Family farm'                                                                                                       => 'Familiegård',
    'Cooperative'                                                                                                       => 'Kooperativ',
    'Social enterprise'                                                                                                 => 'Sosial virksomhet',
    'Smallholders'                                                                                                      => 'Småbønder',
    'Mixed'                                                                                                             => 'Blandet',
    'Origin — 3-column start'                                                                                           => 'Opprinnelse — 3-kolonne-start',
    'Starter template for an origin page: producers, place, craft. Edit freely.'                                        => 'Startmal for opprinnelsesside: produsenter, sted, håndverk. Rediger fritt.',
    'Choose certification icon'                                                                                         => 'Velg sertifiserings-ikon',
    'Use this icon'                                                                                                     => 'Bruk dette ikonet',
    'Choose icon'                                                                                                       => 'Velg ikon',
    'Change icon'                                                                                                       => 'Bytt ikon',
    'Remove icon'                                                                                                       => 'Fjern ikon',
    'Icon'                                                                                                              => 'Ikon',
    'SVG recommended. The icon shows in the modal, on the CPT page and on archive cards — not on product cards.'        => 'SVG anbefales. Ikonet vises på modal, CPT-side og arkivkort — ikke på produktkort.',
    'Origin: Cultivation'                                                                                               => 'Opprinnelse: Cultivation',
    'Origin: People & Producers'                                                                                        => 'Opprinnelse: People & Producers',
    'Origin: Post-harvest'                                                                                              => 'Opprinnelse: Post-harvest',
    'Origin: Flavour'                                                                                                   => 'Opprinnelse: Flavour',
    'Origin: References'                                                                                                => 'Opprinnelse: Referanser',
    '0–10, blank = not rated'                                                                                           => '0–10, blank = ikke vurdert',
    'Free-text notes are edited in the "Taste" field in the main box above.'                                            => 'Frihåndsnotater redigeres i feltet "Smak" i hovedboksen ovenfor.',
    'from %s'                                                                                                           => 'fra %s',
    'Origins'                                                                                                           => 'Opprinnelser',
    'The producers'                                                                                                     => 'Produsentene',
    'The place'                                                                                                         => 'Stedet',
    'The craft'                                                                                                         => 'Håndverket',
    'Who grows the cacao? The cooperative, the family, the social enterprise. Write about the people behind the beans.' => 'Hvem dyrker kakaoen? Kooperativet, familien, den sosiale virksomheten. Skriv om menneskene bak bønnene.',
    'Where is the origin? Climate, soil, landscape, altitude. The place the flavour comes from.'                        => 'Hvor ligger opprinnelsen? Klima, jordsmonn, landskap, høyde. Det stedet smaken kommer fra.',
    'How are the beans processed? Fermentation, drying, local tradition. What makes this very origin distinct.'         => 'Hvordan behandles bønnene? Fermentering, tørking, lokal tradisjon. Det som gjør akkurat denne opprinnelsen distinkt.',
    'Learn more'                                                                                                        => 'Lær mer',
    'In the range'                                                                                                      => 'I sortimentet',
    'Earlier'                                                                                                           => 'Tidligere',
    'No origins published yet.'                                                                                         => 'Ingen opprinnelser publisert enda.',
    'Close'                                                                                                             => 'Lukk',
    'Altitude'                                                                                                          => 'Høyde',
    'Producers'                                                                                                         => 'Produsenter',
    'Fermentation'                                                                                                      => 'Fermentering',
    'Drying'                                                                                                            => 'Tørking',
    'Taste profile'                                                                                                     => 'Smaksprofil',
    'See the full page →'                                                                                               => 'Se hele siden →',
    'Not in the range now · sold %s'                                                                                    => 'Ikke i sortimentet nå · solgt %s',
    'Not in the range now'                                                                                              => 'Ikke i sortimentet nå',
    'Producers and cultivation'                                                                                         => 'Produsenter og dyrking',
    'Variety:'                                                                                                          => 'Varietet:',
    'After harvest'                                                                                                     => 'Etter innhøsting',
    'Tasting notes'                                                                                                     => 'Smaksnotater',
    '%d producer'                                                                                                       => [ '%d produsent', '%d produsenter' ],
    '%d day'                                                                                                            => [ '%d dag', '%d dager' ],
    'Used in %d chocolate'                                                                                              => [ 'Brukes i %d sjokolade', 'Brukes i %d sjokolader' ],
    'origin field label' . "\x04" . 'Variety'                                                                           => 'Varietet',
    'm a.s.l.'                                                                                                          => 'moh',
    'Add New'                                                                                                           => 'Legg til ny',
    'Add New Attribute Page'                                                                                            => 'Legg til ny attributtside',
    'Add New on Toolbar' . "\x04" . 'Attribute Page'                                                                    => 'Attributtside',
    'Attribute Properties'                                                                                              => 'Attributtegenskaper',
    'Attribute Term'                                                                                                    => 'Attributtbegrep',
    'Attribute Type'                                                                                                    => 'Attributttype',
    'Create Rich Content Page'                                                                                          => 'Lag en side med rikt innhold',
    'Edit Attribute Page'                                                                                               => 'Rediger attributtside',
    'Edit Rich Content'                                                                                                 => 'Rediger rikt innhold',
    'Edit the rich content page for this attribute term using the block editor.'                                        => 'Rediger siden med rikt innhold for denne attributtermen ved hjelp av blokkredigereren.',
    'New Attribute Page'                                                                                                => 'Ny attributtside',
    'No attribute pages found in Trash.'                                                                                => 'Ingen attributtsider funnet i papirkurven.',
    'No attribute pages found.'                                                                                         => 'Ingen attributtsider funnet.',
    'No rich content page exists for this attribute term. Click to create one.'                                         => 'Det finnes ingen innholdsrik side for dette attributtermen. Klikk for å opprette en.',
    'Overrides the "Featured Image" phrase' . "\x04" . 'Attribute Image'                                                => 'Attributtbilde',
    'Overrides the "Remove featured image" phrase' . "\x04" . 'Remove attribute image'                                  => 'Fjern attributtbilde',
    'Overrides the "Set featured image" phrase' . "\x04" . 'Set attribute image'                                        => 'Angi attributtbilde',
    'Overrides the "Use as featured image" phrase' . "\x04" . 'Use as attribute image'                                  => 'Bruk som attributtbilde',
    'Parent Attribute Pages:'                                                                                           => 'Overordnede attributtsider:',
    'Post type general name' . "\x04" . 'Attribute Pages'                                                               => 'Attributtsider',
    'Post type singular name' . "\x04" . 'Attribute Page'                                                               => 'Attributtside',
    'Region'                                                                                                            => 'Region',
    'Rich Content'                                                                                                      => 'Rikt innhold',
    'Search Attribute Pages'                                                                                            => 'Søk etter attributtsider',
    'The region for this attribute (e.g., geographical location)'                                                       => 'Regionen for dette attributtet (f.eks. geografisk plassering)',
    'The taste profile for this attribute'                                                                              => 'Smaksprofilen for denne egenskapen',
    'View Attribute Page'                                                                                               => 'Vis attributtside',
);
// English that shows in English under nb_NO too (admin labels and REST descriptions without a translation): not in the
// table, and not translated.
$kas_english = array(
    'Kaupang Attribute Suite',
    'Add new certification',
    'Add new country',
    'Admin Menu text' . "\x04" . 'Attribute Suite',
    'All Pages',
    'All certifications',
    'All countries',
    'Altitude max',
    'Altitude min',
    'Archive ID',
    'Cacao variety, e.g. Chuncho, Criollo, Trinitario.',
    'Certifications',
    'Countries',
    'Create',
    'Description',
    'Drying method',
    'Edit',
    'Edit certification',
    'Edit country',
    'External archive identifier (e.g., Silva GT-047).',
    'Fermentation days',
    'Fermentation method',
    'Fermentation type',
    'Leave blank if not applicable — the line is hidden when missing.',
    'New certification name',
    'New country name',
    'No certifications found.',
    'No countries found.',
    'No rich content page exists. Click to create one.',
    'Producer',
    'Producer count',
    'Producer type',
    'Search certifications',
    'Search countries',
    'Short free-text description (e.g., "3-tier cascade wooden boxes").',
    'Short free-text description (e.g., "Sun-dried on raised beds").',
    'Taxonomy general name' . "\x04" . 'Certifications',
    'Taxonomy general name' . "\x04" . 'Countries',
    'Taxonomy singular name' . "\x04" . 'Certification',
    'Taxonomy singular name' . "\x04" . 'Country',
    'Unit',
    'Update certification',
    'Update country',
    'Variety',
    'View certification',
    'View country',
    'sold period month' . "\x04" . 'M Y',
    '— Select —',
);
$kas_domain = 'kaupang-attribute-suite';
$kas_norsk  = static function ($s) { return (bool) preg_match('/[æøåÆØÅ]/u', $s); };
$kas_plural = array();
foreach ($kas_before as $en => $nb) {
    if (is_array($nb)) {
        $kas_plural[$en] = $nb;
    }
}

// Every gettext msgid of this domain in the shipped PHP; no Norwegian left in a PHP string literal or inline HTML.
$kas_msgids = array();
$kas_files  = array_merge(array(KAUPANG_ATTRIBUTE_SUITE_DIR . 'kaupang-attribute-suite.php'), glob(KAUPANG_ATTRIBUTE_SUITE_DIR . 'includes/*.php'), glob(KAUPANG_ATTRIBUTE_SUITE_DIR . 'includes/*/*.php'), glob(KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/*.php'), glob(KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/*/*.php'));
$kas_q      = "'((?:[^'\\\\]|\\\\.)*)'";
foreach ($kas_files as $file) {
    $src = (string) file_get_contents($file);
    preg_match_all("#\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*{$kas_q}\s*,\s*'{$kas_domain}'#", $src, $mm);
    $kas_msgids = array_merge($kas_msgids, array_map('stripslashes', $mm[1]));
    preg_match_all("#\b(?:_x|_ex|esc_html_x|esc_attr_x)\(\s*{$kas_q}\s*,\s*{$kas_q}\s*,\s*'{$kas_domain}'#", $src, $mm, PREG_SET_ORDER);
    foreach ($mm as $m) {
        $kas_msgids[] = stripslashes($m[2]) . "\x04" . stripslashes($m[1]);
    }
    preg_match_all("#\b_n\(\s*{$kas_q}\s*,\s*{$kas_q}\s*,[^;]*?'{$kas_domain}'#s", $src, $mm, PREG_SET_ORDER);
    foreach ($mm as $m) {
        $kas_msgids[] = stripslashes($m[1]);
        kas_check("_n «{$m[1]}» has the plural of the table", isset($kas_plural[stripslashes($m[1])]) || in_array(stripslashes($m[1]), $kas_english, true));
    }
    foreach (token_get_all($src) as $t) {
        if (is_array($t) && in_array($t[0], array(T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML, T_ENCAPSED_AND_WHITESPACE), true) && $kas_norsk($t[1])) {
            kas_check(basename($file) . ":{$t[2]} has no Norwegian in the code", false, trim($t[1]));
        }
    }
}
$kas_loose = array_diff(array_unique($kas_msgids), array_keys($kas_before), $kas_english);
kas_check('every gettext string in the code is in the before-list or English already', array() === $kas_loose, implode(' | ', $kas_loose));

// The JS: no Norwegian in its code (comments aside); its strings come from PHP, its fallbacks are the English sources.
foreach (glob(KAUPANG_ATTRIBUTE_SUITE_DIR . 'assets/js/*.js') as $file) {
    $code = preg_replace('#/\*.*?\*/|(?<![:\'"`\\\\])//[^\n]*#s', '', (string) file_get_contents($file));
    $left = array();
    foreach ($kas_before as $en => $nb) {
        foreach ((array) $nb as $one) {
            if ($one !== $en && $one !== 'Region' && preg_match('#[\'"`]' . preg_quote($one, '#') . '[\'"`]#u', $code)) {
                $left[] = $one;
            }
        }
    }
    kas_check(basename($file) . ' has no Norwegian in its code', !$kas_norsk($code) && !$left, implode(' | ', $left));
}

// The compiled catalogues say what the table says, and translate nothing else.
$kas_lang = KAUPANG_ATTRIBUTE_SUITE_DIR . 'languages/' . $kas_domain . '-nb_NO';
$kas_mo   = new MO();
$kas_php  = is_readable("{$kas_lang}.l10n.php") ? (include "{$kas_lang}.l10n.php") : array();
kas_check('languages/ holds the .pot and the nb_NO .po, .mo and .l10n.php', $kas_mo->import_from_file("{$kas_lang}.mo") && is_readable("{$kas_lang}.po") && is_readable(KAUPANG_ATTRIBUTE_SUITE_DIR . "languages/{$kas_domain}.pot"));
$kas_wrong = array();
foreach ($kas_before as $en => $nb) {
    $from_mo  = isset($kas_mo->entries[$en]) ? $kas_mo->entries[$en]->translations : array();
    $from_php = isset($kas_php['messages'][$en]) ? explode("\0", $kas_php['messages'][$en]) : array();
    if ($from_mo !== (array) $nb || $from_php !== (array) $nb) {
        $kas_wrong[] = str_replace("\x04", ' | ', $en);
    }
}
kas_check('the nb_NO .mo and .l10n.php translate every string of the table as the table says', array() === $kas_wrong, implode(' / ', $kas_wrong));
$kas_extra = array_diff(array_keys(array_filter(isset($kas_php['messages']) ? $kas_php['messages'] : array())), array_keys($kas_before));
kas_check('the catalogue translates nothing that is not in the table', array() === $kas_extra, implode(' | ', $kas_extra));

/** What a request in $locale shows: the table, and the labels as the code builds them. */
$kas_shows = static function ($locale) use ($kas_before, $kas_domain) {
    switch_to_locale($locale);
    $out = array();
    foreach ($kas_before as $en => $nb) {
        if (is_array($nb)) {
            $out["_n( {$en}, 1 )"] = _n($en, $en . '/plural', 1, $kas_domain);
            continue;
        }
        if (strpos($en, "\x04") !== false) {
            list($ctx, $msg) = explode("\x04", $en, 2);
            $out["_x( {$msg}, {$ctx} )"] = _x($msg, $ctx, $kas_domain);
            continue;
        }
        $out["__( {$en} )"] = __($en, $kas_domain);
    }
    foreach (Field::axes() as $key => $label) {
        $out["taste axis {$key}"] = $label;
    }
    foreach (Field::FermentationType->choices() as $key => $label) {
        $out["fermentation type {$key}"] = $label;
    }
    $out['altitude suffix']  = trim(str_replace('1200', '', Origin::altitude(array('min' => 1200, 'unit' => 'm'))));
    $out['origin index title'] = Plugin::indexTitle('', 'attribute_page');
    $out['fermentation days'] = str_replace('1', '%d', Origin::fermentation(null, 1));
    restore_current_locale();
    return $out;
};
$kas_flat = array();
foreach ($kas_before as $en => $nb) {
    $kas_flat[is_array($nb) ? $en : (strpos($en, "\x04") !== false ? substr($en, strpos($en, "\x04") + 1) : $en)] = is_array($nb) ? $nb[0] : $nb;
}
$kas_en  = $kas_shows('en_US');
$kas_nb  = $kas_shows('nb_NO');
$kas_bad = array();
foreach ($kas_nb as $where => $text) {
    $source = isset($kas_en[$where]) ? $kas_en[$where] : '';
    if (!isset($kas_flat[$source])) {
        $kas_bad[] = "{$where}: «{$source}» is not in the before-list";
    } elseif ($kas_flat[$source] !== $text) {
        $kas_bad[] = "{$where}: nb_NO «{$text}», before «{$kas_flat[$source]}»";
    }
    if ($kas_norsk($source) || ($source === $kas_flat[$source] && $source !== 'Region')) {
        $kas_bad[] = "{$where}: en_US «{$source}» is Norwegian";
    }
}
// The plurals' second form, under both locales.
foreach ($kas_plural as $en => $nb) {
    switch_to_locale('nb_NO');
    $many = _n($en, 'x', 2, $kas_domain);
    restore_current_locale();
    if ($many !== $nb[1]) {
        $kas_bad[] = "_n( {$en}, 2 ): nb_NO «{$many}», before «{$nb[1]}»";
    }
}
kas_check('under nb_NO all ' . (count($kas_nb) + count($kas_plural)) . ' strings come out as before, under en_US in English', array() === $kas_bad, "\n       " . implode("\n       ", $kas_bad));

// Storefront budget, measured by kaupang-assets' signed guest probe when it is there.
if (class_exists('WP_CLI') && is_array(WP_CLI::get_runner()->find_command_to_run(array('kaupang-assets', 'audit')))) {
    $audit = WP_CLI::runcommand('kaupang-assets audit --plugins=kaupang-attribute-suite --budget', array('return' => 'all', 'exit_error' => false));
    echo $audit->stdout . "\n";
    kas_check('kaupang-assets audit --budget', $audit->return_code === 0, trim($audit->stderr));
} else {
    echo "  skip storefront budget: `wp kaupang-assets audit` is not available here\n";
}

$n = $GLOBALS['kas_check_count'];
$f = $GLOBALS['kas_check_fails'];
echo $f === 0 ? "all {$n} passed\n" : "{$f} of {$n} failed\n";
if ($f > 0) {
    exit(1);
}
