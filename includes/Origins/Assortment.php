<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/**
 * Which products an origin is in. The count, the origin's status and the strip on its page all read ids(), so they can't
 * disagree. When it changes, the pages that show it leave the page cache.
 */
final class Assortment {

    private const string GROUP = 'kaupang_attribute_suite_origin';

    /** @var array<string, true> origins to clear from the page cache when the request ends */
    private static array $purge = [];

    /**
     * The published products with the origin, in the shop's order. A variable product needs a published variation with it
     * (Variations\Archived); one hidden from the catalogue doesn't count, as in Woo's own archives.
     *
     * @return list<int>
     */
    public static function ids(string $slug): array {
        if ($slug === '') {
            return [];
        }
        $cached = \wp_cache_get(self::key($slug), self::GROUP);
        if (is_array($cached)) {
            return $cached;
        }
        $ids = \get_term_by('slug', $slug, Plugin::ORIGIN) ? array_map(intval(...), (new \WP_Query([
            'post_type'         => 'product',
            'post_status'       => 'publish',
            'posts_per_page'    => -1, // all, not found_posts: Scalability Pro strips SQL_CALC_FOUND_ROWS, which left it at 0
            'fields'            => 'ids',
            'no_found_rows'     => true,
            'orderby'           => ['menu_order' => 'ASC', 'title' => 'ASC'],
            Plugin::ACTIVE_TERM => [Plugin::ORIGIN, $slug],
            'tax_query'         => [
                ['taxonomy' => Plugin::ORIGIN, 'field' => 'slug', 'terms' => $slug],
                [
                    'taxonomy' => 'product_visibility',
                    'field'    => 'term_taxonomy_id',
                    'terms'    => [(int) \wc_get_product_visibility_term_ids()['exclude-from-catalog']],
                    'operator' => 'NOT IN',
                ],
            ],
        ]))->posts) : [];
        \wp_cache_set(self::key($slug), $ids, self::GROUP, HOUR_IN_SECONDS);
        return $ids;
    }

    public static function count(string $slug): int {
        return count(self::ids($slug));
    }

    /**
     * The products as the strip on the origin's page shows them: a price for this origin only ("from" when its variations
     * differ), and a link that chooses the origin on the product page.
     *
     * @return list<array{product: \WC_Product, url: string, price_html: string}>
     */
    public static function strip(string $slug): array {
        $items = [];
        \_prime_post_caches(self::ids($slug));
        foreach (self::ids($slug) as $id) {
            $product = \wc_get_product($id);
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $url    = (string) \get_permalink($id);
            $prices = $product instanceof \WC_Product_Variable ? self::prices($product, $slug) : [];
            $items[] = [
                'product'    => $product,
                'url'        => $product instanceof \WC_Product_Variable ? \add_query_arg('attribute_' . Plugin::ORIGIN, $slug, $url) : $url,
                'price_html' => match (count($prices)) {
                    0       => $product->get_price_html(),
                    1       => \wc_price($prices[0]),
                    /* translators: %s: lowest price */
                    default => sprintf(\__('from %s', 'kaupang-attribute-suite'), \wc_price($prices[0])),
                },
            ];
        }
        return $items;
    }

    /** @return list<float> what the variations with the origin cost, each price once, lowest first */
    private static function prices(\WC_Product_Variable $product, string $slug): array {
        $prices = [];
        foreach ($product->get_children() as $id) {
            $variation = \wc_get_product($id);
            if ($variation instanceof \WC_Product_Variation && $variation->get_status() === 'publish' && (string) $variation->get_price() !== ''
                && in_array((string) ($variation->get_variation_attributes()['attribute_' . Plugin::ORIGIN] ?? ''), ['', $slug], true)) { // '' = any
                $prices[] = (float) \wc_get_price_to_display($variation);
            }
        }
        $prices = array_unique($prices);
        sort($prices);
        return $prices;
    }

    // --- what changes it ------------------------------------------------------------------------------------------------

    /**
     * A product changed. $slugs when it is known which origins it touches; else the ones the product has.
     *
     * @param ?list<string> $slugs
     */
    public static function flush(int $product, ?array $slugs = null): void {
        $slugs ??= \wc_get_product_terms(\wp_get_post_parent_id($product) ?: $product, Plugin::ORIGIN, ['fields' => 'slugs']);
        foreach (is_array($slugs) ? $slugs : [] as $slug) {
            \wp_cache_delete(self::key((string) $slug), self::GROUP);
            self::purgeLater((string) $slug);
        }
    }

    public static function onStatus(string $new, string $old, mixed $post): void {
        if ($new === $old || !$post instanceof \WP_Post) { // null: somebody deleted it meanwhile
            return;
        }
        if (self::isProduct($post)) {
            self::flush($post->ID);
        } elseif ($post->post_type === Plugin::PAGE && in_array('publish', [$new, $old], true)) {
            self::purgeLater($post->post_name); // the term archive points here, and the index links to it
        }
    }

    public static function onDelete(int $id, \WP_Post $post): void {
        if (self::isProduct($post)) {
            self::flush($id);
        }
    }

    /** The origins a product got and those it lost. */
    public static function onTerms(int $id, mixed $terms, array $now, string $taxonomy, bool $append, array $before): void {
        if ($taxonomy === Plugin::ORIGIN) {
            $slugs = array_map(static fn (mixed $row): string => \get_term_by('term_taxonomy_id', (int) $row, Plugin::ORIGIN)->slug ?? '', array_unique([...$now, ...$before]));
            self::flush($id, array_filter($slugs));
        }
    }

    private static function isProduct(\WP_Post $post): bool {
        return in_array($post->post_type, ['product', 'product_variation'], true);
    }

    private static function key(string $slug): string {
        return 'origin_active_product_ids_' . md5($slug);
    }

    // --- the page cache -------------------------------------------------------------------------------------------------

    /** Once, when the request ends: a save that touches several variations clears each address one time. */
    private static function purgeLater(string $slug): void {
        if (self::$purge === []) {
            \add_action('shutdown', [self::class, 'purge']);
        }
        if ($slug !== '') {
            self::$purge[$slug] = true;
        }
    }

    /** Through Nginx Helper. Another page cache listens to `kaupang/attribute-suite/purge_origin_urls`. */
    public static function purge(): void {
        $slugs       = array_map(strval(...), array_keys(self::$purge));
        self::$purge = [];
        if ($slugs === []) {
            return;
        }
        $urls   = self::urls($slugs);
        $purger = $GLOBALS['nginx_purger'] ?? null;
        if (is_object($purger) && method_exists($purger, 'purge_url')) {
            array_walk($urls, static fn (string $url) => $purger->purge_url($url));
        }
        /**
         * Origins changed: their addresses, for a page cache.
         *
         * @param string[] $urls  The pages, the term archives and the index.
         * @param string[] $slugs The origins.
         */
        \do_action('kaupang/attribute-suite/purge_origin_urls', $urls, $slugs);
    }

    /**
     * The addresses that show an origin: its page, its term archive where the attribute has them, and the index.
     *
     * @param list<string> $slugs
     * @return list<string>
     */
    public static function urls(array $slugs): array {
        $urls = [(string) \get_post_type_archive_link(Plugin::PAGE)];
        foreach ($slugs as $slug) {
            $page = Pages::published($slug);
            $term = \is_taxonomy_viewable(Plugin::ORIGIN) ? \get_term_by('slug', $slug, Plugin::ORIGIN) : false;
            array_push($urls, $page ? (string) \get_permalink($page) : '', $term ? (string) \get_term_link($term) : '');
        }
        return array_values(array_unique(array_filter($urls)));
    }
}
