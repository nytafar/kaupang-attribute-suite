<?php
/**
 * Origin module — frontend enqueue + template fallback.
 *
 * Owns:
 *   - CPT stylesheet enqueue (origin.css) on CPT archive, CPT single,
 *     origin_country archive, certification archive. No product-page
 *     styling — theme owns that in this pass.
 *   - Product-page origin-modal enqueue (deferred opener; modal + radar code imported on first open) + render hook.
 *   - Public inline render of the same card for other callers
 *     (kaupang_attribute_suite_render_origin_sheet()).
 *   - Template-include fallback so CPT archive/single use plugin
 *     templates when the theme does not override.
 *
 * Variation description enrichment is handled by
 * variation-improvements.php, which builds the HTML via
 * templates/parts/variation-description.php — not here.
 *
 * @package Kaupang\AttributeSuite
 */

defined('ABSPATH') || exit;

/**
 * Enqueue origin stylesheet on CPT contexts only. Product pages intentionally
 * omitted — variation description enrichment is theme-styled.
 */
function kaupang_attribute_suite_origin_enqueue_styles() {
    $should_load = is_post_type_archive('attribute_page')
        || is_singular('attribute_page')
        || is_tax('origin_country')
        || is_tax('certification');

    if (!$should_load) {
        return;
    }

    $css_path = KAUPANG_ATTRIBUTE_SUITE_DIR . 'assets/css/origin.css';
    $css_ver  = KAUPANG_ATTRIBUTE_SUITE_VERSION . '.' . (file_exists($css_path) ? filemtime($css_path) : 0);

    wp_enqueue_style(
        'wc-ras-origin',
        KAUPANG_ATTRIBUTE_SUITE_URL . 'assets/css/origin.css',
        array(),
        $css_ver
    );
}
add_action('wp_enqueue_scripts', 'kaupang_attribute_suite_origin_enqueue_styles');

function kaupang_attribute_suite_origin_product_has_attribute_pages($product) {
    if (!$product instanceof WC_Product || !$product->is_type('variable')) {
        return false;
    }

    $default_attrs = method_exists($product, 'get_default_attributes')
        ? $product->get_default_attributes()
        : array();
    $default_slug = isset($default_attrs['pa_opprinnelse']) ? (string) $default_attrs['pa_opprinnelse'] : '';

    if ($default_slug !== '' && kaupang_attribute_suite_get_cached_attribute_page($default_slug)) {
        return true;
    }

    foreach ($product->get_children() as $variation_id) {
        if (kaupang_attribute_suite_get_attribute_page_for_variation($variation_id)) {
            return true;
        }
    }

    return false;
}

/**
 * Origin structs of a Mix and Match container's children, in child order, one per origin.
 *
 * A child counts when it is a variation whose pa_opprinnelse term has an attribute page. Their rows' "Lær mer"
 * carries data-origin-slug (variation-improvements.php) and opens the modal on that origin; the opener gets this
 * list as window.wcRasOriginModal.origins, since there is no variations form to read it from.
 *
 * @param WC_Product $product Mix and Match product.
 * @return array[] wc_ras_origin structs (may be empty).
 */
function kaupang_attribute_suite_origin_mnm_origins($product) {
    static $memo = array();
    $id = $product->get_id();
    if (isset($memo[$id])) {
        return $memo[$id];
    }
    $out = array();
    if (method_exists($product, 'get_child_items')) {
        foreach ($product->get_child_items() as $child_item) {
            $child = is_object($child_item) && method_exists($child_item, 'get_product') ? $child_item->get_product() : null;
            if (!$child || !$child->is_type('variation')) {
                continue;
            }
            $page = kaupang_attribute_suite_get_attribute_page_for_variation($child->get_id());
            $struct = $page ? kaupang_attribute_suite_build_origin_struct($page) : null;
            if ($struct && !empty($struct['slug']) && !isset($out[$struct['slug']])) {
                $out[$struct['slug']] = $struct;
            }
        }
    }
    return $memo[$id] = array_values($out);
}

/**
 * The origins a product page lists without a variations form: a Mix and Match product's children, or what a site's
 * own bundle offers through the filter. Their CTAs carry data-open-origin-modal and data-origin-slug.
 *
 * @param WC_Product $product
 * @return array[] wc_ras_origin structs (may be empty).
 */
function kaupang_attribute_suite_origin_list($product) {
    if ($product->is_type('variable')) {
        return array();
    }
    if ($product->is_type('mix-and-match')) {
        return kaupang_attribute_suite_origin_mnm_origins($product);
    }
    static $memo = array();
    if (isset($memo[$product->get_id()])) {
        return $memo[$product->get_id()];
    }
    $out = array();
    foreach (kaupang_attribute_suite_origin_modal_slugs($product) as $slug) {
        $page = kaupang_attribute_suite_get_cached_attribute_page($slug);
        if ($page) {
            $out[] = kaupang_attribute_suite_build_origin_struct($page);
        }
    }
    return $memo[$product->get_id()] = array_values(array_filter($out));
}

/**
 * Product-page guard used by both modal enqueue and modal render.
 *
 * Returns the WC_Product when the current request is a product page for a
 * variable product whose variations include the `pa_opprinnelse` attribute,
 * or for a product with an origin list (kaupang_attribute_suite_origin_list()).
 * Returns null otherwise, letting callers bail cheaply.
 *
 * @return WC_Product|null
 */
function kaupang_attribute_suite_origin_modal_product() {
    if (!function_exists('is_product') || !is_product()) {
        return null;
    }
    global $product;
    $candidate = $product instanceof WC_Product ? $product : wc_get_product(get_the_ID());
    if (!$candidate) {
        return null;
    }
    if (!$candidate->is_type('variable')) {
        return kaupang_attribute_suite_origin_list($candidate) ? $candidate : null;
    }
    $attrs = $candidate->get_variation_attributes();
    if (empty($attrs['pa_opprinnelse'])) {
        return null;
    }
    if (!kaupang_attribute_suite_origin_product_has_attribute_pages($candidate)) {
        return null;
    }
    return $candidate;
}

/**
 * Resolve the initial origin to seed the server-rendered modal card.
 *
 * Strategy:
 *   1. Use the product's default pa_opprinnelse attribute if set.
 *   2. Otherwise, walk children and take the first variation whose
 *      attribute_page exists.
 *
 * The modal card is hydrated client-side on `found_variation`, so the
 * seed only matters for no-JS users (who go to CPT-single anyway) and
 * for avoiding an initial empty-shell flash on JS users.
 *
 * @param WC_Product $product Variable product.
 * @return array|null wc_ras_origin struct or null.
 */
function kaupang_attribute_suite_origin_modal_initial_origin($product) {
    $origins = kaupang_attribute_suite_origin_list($product);
    if ($origins) {
        return $origins[0];
    }

    $default_attrs = method_exists($product, 'get_default_attributes')
        ? $product->get_default_attributes()
        : array();
    $default_slug = isset($default_attrs['pa_opprinnelse']) ? (string) $default_attrs['pa_opprinnelse'] : '';

    if ($default_slug !== '') {
        $page = kaupang_attribute_suite_get_cached_attribute_page($default_slug);
        if ($page) {
            return kaupang_attribute_suite_build_origin_struct($page);
        }
    }

    foreach ($product->get_children() as $variation_id) {
        $page = kaupang_attribute_suite_get_attribute_page_for_variation($variation_id);
        if ($page) {
            return kaupang_attribute_suite_build_origin_struct($page);
        }
    }
    return null;
}

/**
 * Public: enqueue what an origin card needs, for callers rendering one outside the product page.
 *
 * The card's stylesheet (handle `wc-ras-origin-modal`, which also carries the inline variant). No
 * script: the inline card is static (the radar is server-rendered SVG) and the modal's script only
 * wires the product page's dialog. Idempotent; loads nothing unless called.
 */
function kaupang_attribute_suite_enqueue_origin_sheet_assets() {
    $css_path = KAUPANG_ATTRIBUTE_SUITE_DIR . 'assets/css/origin-modal.css';
    $css_ver  = KAUPANG_ATTRIBUTE_SUITE_VERSION . '.' . (file_exists($css_path) ? filemtime($css_path) : 0);

    wp_enqueue_style(
        'wc-ras-origin-modal',
        KAUPANG_ATTRIBUTE_SUITE_URL . 'assets/css/origin-modal.css',
        array(),
        $css_ver
    );
}

/**
 * Public: the rich origin card inline, without the dialog chrome.
 *
 * Same template as the product page's modal (`parts/origin-modal.php`, theme-overridable), rendered
 * as `<section class="wc-ras-origin-modal wc-ras-origin-modal--inline">`: no close button, handle or
 * origin strip, no dialog role, not picked up by origin-modal.js. Enqueues the card's stylesheet
 * (call kaupang_attribute_suite_enqueue_origin_sheet_assets() before wp_head to keep it in <head>).
 *
 * @param array $origin wc_ras_origin struct (kaupang_attribute_suite_build_origin_struct()).
 * @param array $args   Extra variables for a theme's template override.
 * @return string HTML, or '' for an empty struct.
 */
function kaupang_attribute_suite_render_origin_sheet(array $origin, array $args = array()) {
    if (!$origin) {
        return '';
    }
    kaupang_attribute_suite_enqueue_origin_sheet_assets();
    return kaupang_attribute_suite_load_template('parts/origin-modal', array_merge($args, array(
        'origin' => $origin,
        'inline' => true,
    )));
}

/**
 * Product pages with pa_opprinnelse variations: the modal stylesheet and a small deferred opener. The opener imports
 * the modal code (origin-modal.js, an ES module) and the radar on first open, so pages pay for neither until then.
 */
function kaupang_attribute_suite_origin_enqueue_modal_assets() {
    $product = kaupang_attribute_suite_origin_modal_product();
    if (!$product) {
        return;
    }
    $origins = kaupang_attribute_suite_origin_list($product);

    kaupang_attribute_suite_enqueue_origin_sheet_assets();

    $asset = static function ($rel) {
        $path = KAUPANG_ATTRIBUTE_SUITE_DIR . $rel;
        $ver  = KAUPANG_ATTRIBUTE_SUITE_VERSION . '.' . (file_exists($path) ? filemtime($path) : 0);
        return array(KAUPANG_ATTRIBUTE_SUITE_URL . $rel, $ver);
    };
    list($opener, $opener_ver) = $asset('assets/js/origin-modal-opener.js');
    list($modal, $modal_ver)   = $asset('assets/js/origin-modal.js');
    list($radar, $radar_ver)   = $asset('assets/js/origin-radar.js');

    wp_enqueue_script(
        'wc-ras-origin-modal',
        $opener,
        $origins ? array('jquery') : array('jquery', 'wc-add-to-cart-variation'),
        $opener_ver,
        array('in_footer' => true, 'strategy' => 'defer')
    );
    wp_add_inline_script('wc-ras-origin-modal', sprintf(
        'window.wcRasTasteAxes=%s;window.wcRasOriginModal=%s;',
        wp_json_encode(kaupang_attribute_suite_taste_axes()),
        wp_json_encode(array_merge(array(
            'modal' => add_query_arg('ver', $modal_ver, $modal),
            'radar' => add_query_arg('ver', $radar_ver, $radar),
        ), $origins ? array('origins' => $origins) : array()))
    ), 'before');
}
add_action('wp_enqueue_scripts', 'kaupang_attribute_suite_origin_enqueue_modal_assets', 20);

/**
 * Inject the modal shell as the first child of
 * `.woocommerce-product-gallery__wrapper` by prepending it to the main
 * gallery image HTML — the only filter that fires inside the gallery.
 * origin-modal.js hoists the dialog to `.woocommerce-product-gallery`
 * on init: inside the wrapper it would sit in FlexSlider's translated,
 * overflow-hidden slide track and paint under the main image. Desktop
 * `dialog.show()` then overlays the gallery (position:relative in WC
 * core); mobile `showModal()` pulls to the top layer regardless.
 *
 * Idempotent: static flag guards against the filter firing for gallery
 * thumbnails too (in WC cores that route those through the same
 * filter).
 *
 * @param string $html         Thumbnail HTML from wc_get_gallery_image_html().
 * @param int    $thumbnail_id Attachment ID of the main image.
 * @return string
 */
function kaupang_attribute_suite_origin_prepend_modal($html, $thumbnail_id) {
    static $rendered = false;
    if ($rendered) {
        return $html;
    }
    $product = kaupang_attribute_suite_origin_modal_product();
    if (!$product) {
        return $html;
    }
    $rendered = true;

    $modal = kaupang_attribute_suite_load_template('parts/origin-modal', array(
        'origin' => kaupang_attribute_suite_origin_modal_initial_origin($product),
    ));

    return $modal . $html;
}
add_filter('woocommerce_single_product_image_thumbnail_html', 'kaupang_attribute_suite_origin_prepend_modal', 10, 2);

/**
 * Fall back to plugin templates when the active theme does not provide
 * archive/single templates for the attribute_page CPT.
 *
 * Theme override order (first match wins):
 *   1. {theme}/single-attribute_page.php / archive-attribute_page.php
 *   2. {plugin}/templates/single-attribute_page.php / archive-attribute_page.php
 *
 * @param string $template Original template path resolved by WP.
 * @return string
 */
function kaupang_attribute_suite_origin_template_include($template) {
    if (is_singular('attribute_page')) {
        $theme_hit = locate_template(array('single-attribute_page.php'));
        if ($theme_hit) {
            return $theme_hit;
        }
        $plugin_template = KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/single-attribute_page.php';
        if (file_exists($plugin_template)) {
            return $plugin_template;
        }
    }

    if (is_post_type_archive('attribute_page')) {
        $theme_hit = locate_template(array('archive-attribute_page.php'));
        if ($theme_hit) {
            return $theme_hit;
        }
        $plugin_template = KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/archive-attribute_page.php';
        if (file_exists($plugin_template)) {
            return $plugin_template;
        }
    }

    return $template;
}
add_filter('template_include', 'kaupang_attribute_suite_origin_template_include', 20);

/**
 * The products of an origin as the strip shows them: per product the name, the image, the price of the variations
 * with this origin ("fra" when they differ), and a link that preselects the origin on a variable product
 * (`?attribute_pa_opprinnelse=<slug>`, fase 4). Same product set as kaupang_attribute_suite_origin_product_count().
 *
 * @param string $slug pa_opprinnelse term slug.
 * @return array<int,array{product:WC_Product, url:string, price_html:string}>
 */
function kaupang_attribute_suite_origin_strip_items($slug) {
    $items = array();
    $ids   = kaupang_attribute_suite_origin_product_ids($slug);
    if (!$ids) {
        return $items;
    }
    _prime_post_caches($ids);
    foreach ($ids as $id) {
        $product = wc_get_product($id);
        if (!$product) {
            continue;
        }
        $url = (string) get_permalink($id);
        if ($product instanceof WC_Product_Variable) {
            $prices = array();
            foreach ($product->get_children() as $child_id) {
                $variation = wc_get_product($child_id);
                if (!$variation || 'publish' !== $variation->get_status() || '' === (string) $variation->get_price()) {
                    continue;
                }
                $attributes = $variation->get_variation_attributes(); // '' = "any"
                $value      = isset($attributes['attribute_pa_opprinnelse']) ? (string) $attributes['attribute_pa_opprinnelse'] : '';
                if ($value !== '' && $value !== $slug) {
                    continue;
                }
                $prices[] = (float) wc_get_price_to_display($variation);
            }
            $prices = array_unique($prices);
            sort($prices);
            if (!$prices) {
                $price_html = $product->get_price_html();
            } elseif (count($prices) > 1) {
                /* translators: %s: lowest price */
                $price_html = sprintf(__('fra %s', 'kaupang-attribute-suite'), wc_price($prices[0]));
            } else {
                $price_html = wc_price($prices[0]);
            }
            $url = add_query_arg('attribute_pa_opprinnelse', $slug, $url);
        } else {
            $price_html = $product->get_price_html();
        }
        $items[] = array('product' => $product, 'url' => $url, 'price_html' => $price_html);
    }
    return $items;
}

/**
 * Origin page, between the metadata header and the blocks: the product strip for an active origin, a status line
 * for a former one, nothing for an unsold one. Themes move or remove it through the hook:
 * remove_action('kaupang/attribute-suite/origin_single_before_content', 'kaupang_attribute_suite_render_origin_products').
 *
 * @param array $origin Origin struct (with `status`).
 */
function kaupang_attribute_suite_render_origin_products($origin) {
    $status = isset($origin['status']) && is_array($origin['status']) ? $origin['status'] : null;
    if (!$status || 'unsold' === $status['state']) {
        return;
    }
    echo kaupang_attribute_suite_load_template('parts/origin-products', array( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the part
        'origin' => $origin,
        'status' => $status,
        'items'  => 'active' === $status['state'] ? kaupang_attribute_suite_origin_strip_items($origin['slug']) : array(),
    ));
}
add_action('kaupang/attribute-suite/origin_single_before_content', 'kaupang_attribute_suite_render_origin_products');

/**
 * The index's public name is «Opprinnelser», not the CPT's admin label (heading and document title).
 *
 * @param string $title     Archive title.
 * @param string $post_type Post type.
 * @return string
 */
function kaupang_attribute_suite_origin_index_title($title, $post_type = '') {
    if ('attribute_page' !== $post_type) {
        return $title;
    }
    /**
     * Filter the origin index's public title.
     *
     * @param string $title Default «Opprinnelser».
     */
    return (string) apply_filters('kaupang/attribute-suite/origin_index_title', __('Opprinnelser', 'kaupang-attribute-suite'));
}
add_filter('post_type_archive_title', 'kaupang_attribute_suite_origin_index_title', 10, 2);
