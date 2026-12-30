<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite;

use Kaupang\AttributeSuite\Admin\Certifications;
use Kaupang\AttributeSuite\Admin\Menu;
use Kaupang\AttributeSuite\Admin\PageList;
use Kaupang\AttributeSuite\Admin\PageBoxes;
use Kaupang\AttributeSuite\Admin\TermScreens;
use Kaupang\AttributeSuite\Admin\VariationsPanel;
use Kaupang\AttributeSuite\Front\Gtin;
use Kaupang\AttributeSuite\Front\OriginPages;
use Kaupang\AttributeSuite\Front\ProductPage;
use Kaupang\AttributeSuite\Front\Schema;
use Kaupang\AttributeSuite\Origins\Assortment;
use Kaupang\AttributeSuite\Origins\Slugs;
use Kaupang\AttributeSuite\Variations\Archived;
use Kaupang\AttributeSuite\Variations\Data;

defined('ABSPATH') || exit;

/**
 * Boot: which hook belongs to which class. A class loads when its hook fires, so a page that shows nothing of ours loads
 * this file, functions.php and what registers the types (README "Load map").
 */
final class Plugin {

    /** The post type of an origin page, and of any other attribute term's page. */
    public const string PAGE = 'attribute_page';

    /** The product attribute whose terms are origins. */
    public const string ORIGIN = 'pa_opprinnelse';

    /** Query var of a product query that wants only products active for a term: [taxonomy, slug]. */
    public const string ACTIVE_TERM = 'kaupang_attribute_suite_active_term';

    public static function boot(): void {
        // Priority 9: the origin taxonomies' rewrite rules must come before the post type's (Registration).
        \add_action('init', [Registration::class, 'register'], 9);
        \add_filter('query_vars', static fn (array $vars): array => [...$vars, 'kaupang_gtin']);
        \add_action('wp_loaded', [self::class, 'flushRewrites'], 99);
        foreach (['added', 'updated', 'deleted'] as $event) {
            \add_action("woocommerce_attribute_{$event}", [Rewrites::class, 'queue'], 10, 0);
        }

        // Whatever changes which products an origin has, from any context.
        \add_action('transition_post_status', [Assortment::class, 'onStatus'], 10, 3);
        \add_action('before_delete_post', [Assortment::class, 'onDelete'], 10, 2);
        \add_action('woocommerce_update_product_variation', [Assortment::class, 'flush'], 10, 1);
        \add_action('woocommerce_update_product', [Assortment::class, 'flush'], 10, 1);
        \add_action('set_object_terms', [Assortment::class, 'onTerms'], 10, 6);
        \add_action('edit_terms', [Slugs::class, 'remember'], 10, 2);
        \add_action('edited_term', [Slugs::class, 'record'], 10, 3);

        // Variation data is built anywhere: product pages, wc-ajax, quick views, REST.
        \add_filter('woocommerce_available_variation', [Data::class, 'add'], 10, 3);
        \add_filter('woocommerce_ajax_variation_threshold', [Data::class, 'threshold'], 99, 2);
        \add_filter('woocommerce_dropdown_variation_attribute_options_args', [Archived::class, 'options'], 20);
        \add_filter('woocommerce_display_product_attributes', [Archived::class, 'table'], 20, 2);
        \add_action('pre_get_posts', [self::class, 'query']);
        \add_filter('wc_get_template', [self::class, 'variationTemplate'], 10, 2);

        \add_action('wp', [self::class, 'route']);
        \add_action('template_redirect', [self::class, 'redirect'], 1);
        \add_filter('woocommerce_structured_data_product', [self::class, 'schema'], 10, 2);
        \add_filter('rank_math/snippet/rich_snippet_product_entity', [self::class, 'schema'], 10, 1);
        \add_filter('post_type_archive_title', [self::class, 'indexTitle'], 10, 2);
        \add_action('kaupang/attribute-suite/origin_single_before_content', 'kaupang_attribute_suite_render_origin_products');

        if (\is_admin()) {
            self::admin();
        }
    }

    /** is_admin() is also true on admin-ajax.php: the list table and the Variations panel redraw their rows there. Public for the checks. */
    public static function admin(): void {
        \add_action('admin_init', [Rewrites::class, 'onVersion']);
        \add_action('admin_menu', [Menu::class, 'arrange'], 999);

        \add_action('add_meta_boxes_' . self::PAGE, [PageBoxes::class, 'add']);
        \add_action('save_post_' . self::PAGE, [PageBoxes::class, 'save']);
        \add_action('load-post-new.php', [PageBoxes::class, 'forTerm']);
        \add_filter('manage_' . self::PAGE . '_posts_columns', [PageList::class, 'columns']);
        \add_action('manage_' . self::PAGE . '_posts_custom_column', [PageList::class, 'cell'], 10, 2);

        foreach (['load-edit-tags.php', 'load-term.php'] as $hook) {
            \add_action($hook, [TermScreens::class, 'screen']);
            \add_action($hook, [Certifications::class, 'screen']);
        }
        \add_action('wp_ajax_inline-save-tax', [TermScreens::class, 'quickEdit'], 0);
        \add_action('wp_ajax_add-tag', [TermScreens::class, 'columns'], 0);
        \add_action('created_certification', [Certifications::class, 'save']);
        \add_action('edited_certification', [Certifications::class, 'save']);

        \add_filter('woocommerce_admin_meta_boxes_variations_count', [VariationsPanel::class, 'count'], 20, 2);
        \add_action('woocommerce_variable_product_before_variations', [VariationsPanel::class, 'toggle']);
        \add_action('woocommerce_variation_header', [VariationsPanel::class, 'header'], 10, 2);
        // Priority 1: before Woo's own handlers (10).
        \add_action('wp_ajax_woocommerce_load_variations', [VariationsPanel::class, 'onLoad'], 1);
        \add_action('wp_ajax_woocommerce_bulk_edit_variations', [VariationsPanel::class, 'onBulkEdit'], 1);
        foreach (['load-post.php', 'load-post-new.php'] as $hook) {
            \add_action($hook, [self::class, 'productScreen']);
        }
    }

    /** After Woo registers its variation script (10). */
    public static function productScreen(): void {
        if ((\get_current_screen()->id ?? '') === 'product') {
            \add_action('admin_enqueue_scripts', [VariationsPanel::class, 'assets'], 20);
        }
    }

    /**
     * On wp_loaded, not init: flush_rewrite_rules() before wp_loaded only queues itself for wp_loaded, so clearing the
     * flag at init lost the flush whenever the request exited in between, as Jetpack's sync request does.
     */
    public static function flushRewrites(): void {
        if (\get_option('kaupang_attribute_suite_flush_rewrite_rules')) {
            Rewrites::flush();
        }
    }

    /** Storefront: once the main query is known, before wp_enqueue_scripts and template_redirect. */
    public static function route(): void {
        if (\is_product()) {
            \add_action('wp_enqueue_scripts', [ProductPage::class, 'assets']);
            \add_action('wp_enqueue_scripts', [ProductPage::class, 'modalAssets'], 20);
            \add_filter('woocommerce_single_product_image_thumbnail_html', [ProductPage::class, 'modal']);
        } elseif (\is_singular(self::PAGE) || \is_post_type_archive(self::PAGE) || \is_tax(['origin_country', 'certification'])) {
            \add_action('wp_enqueue_scripts', [OriginPages::class, 'assets']);
            \add_filter('template_include', [OriginPages::class, 'template'], 20);
        }
        if ((string) \get_query_var('kaupang_gtin') !== '') {
            \add_action('template_redirect', [Gtin::class, 'answer'], 1); // before redirect_canonical (10), which would add a slash first
        }
    }

    public static function query(\WP_Query $query): void {
        $main = !\is_admin() && $query->is_main_query();
        if ($main && $query->is_post_type_archive(self::PAGE) && !$query->is_feed()) {
            // The index is built from the terms, not from this query: keep it to one row.
            $query->set('posts_per_page', 1);
            $query->set('no_found_rows', true);
        }
        if (!$query->get(self::ACTIVE_TERM)) {
            // Parsed terms, not get_queried_object(): that would cache the object before later pre_get_posts callbacks.
            $taxonomies = $main && $query->is_tax() && $query->tax_query ? array_keys($query->tax_query->queried_terms) : [];
            if (!array_filter($taxonomies, \taxonomy_is_product_attribute(...))) {
                return;
            }
        }
        \add_filter('posts_where', [Archived::class, 'where'], 10, 2);
    }

    /** One address per origin, and none for the index's further pages. */
    public static function redirect(): void {
        // By the query var: a page past the last one is a 404, which clears is_tax().
        $origin = (string) \get_query_var(self::ORIGIN);
        if (!\is_feed() && (($origin !== '' && (\is_tax(self::ORIGIN) || \is_404())) || (\is_post_type_archive(self::PAGE) && \is_paged()))) {
            OriginPages::redirect($origin);
        }
    }

    /**
     * Woo prints its variation JS template wherever `wc-add-to-cart-variation` is enqueued, also at checkout when a third
     * party does. With the inline description on, the one without a description is printed.
     */
    public static function variationTemplate(string $template, string $name): string {
        return $name === 'single-product/add-to-cart/variation.php' && self::inlineDescription()
            ? KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/variation-no-description.php'
            : $template;
    }

    public static function inlineDescription(): bool {
        return (bool) \apply_filters('kaupang/attribute-suite/enable_inline_variation_description', false);
    }

    /**
     * `countryOfOrigin` on the Product node, from Woo's markup or Rank Math's. Rank Math passes no product.
     */
    public static function schema(mixed $node, mixed $product = null): mixed {
        return \apply_filters('kaupang/attribute-suite/enable_origin_schema', false) ? Schema::add($node, $product) : $node;
    }

    /** The index's public name is «Opprinnelser», not the post type's admin label (heading and document title). */
    public static function indexTitle(string $title, string $type = ''): string {
        return $type === self::PAGE
            ? (string) \apply_filters('kaupang/attribute-suite/origin_index_title', \__('Origins', 'kaupang-attribute-suite'))
            : $title;
    }

    /** One of the plugin's files as [address, version]: a changed file is a new address. */
    public static function asset(string $file): array {
        return [KAUPANG_ATTRIBUTE_SUITE_URL . $file, KAUPANG_ATTRIBUTE_SUITE_VERSION . '.' . filemtime(KAUPANG_ATTRIBUTE_SUITE_DIR . $file)];
    }
}
