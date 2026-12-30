<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Store;

defined('ABSPATH') || exit;

/** Questions about variations that WooCommerce has no function for. */
final class Variations {

    /**
     * The condition "this product is active for the term", for a product query. A variable product needs a published
     * variation with the term, or with "any" for the attribute; every other product passes. '' without product types.
     */
    public static function activeFor(string $taxonomy, string $slug): string {
        global $wpdb;
        // ponytail: only the core `variable` type is filtered; variable subscriptions are listed as before.
        $variable = \get_term_by('slug', 'variable', 'product_type');
        return !$variable ? '' : (string) $wpdb->prepare(
            " AND ({$wpdb->posts}.ID NOT IN (SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d)
            OR EXISTS (SELECT 1 FROM {$wpdb->posts} kasv
                LEFT JOIN {$wpdb->postmeta} kasm ON kasm.post_id = kasv.ID AND kasm.meta_key = %s
                WHERE kasv.post_parent = {$wpdb->posts}.ID AND kasv.post_type = 'product_variation' AND kasv.post_status = 'publish'
                AND (kasm.meta_value IS NULL OR kasm.meta_value IN (%s, ''))))",
            $variable->term_taxonomy_id,
            \wc_variation_attribute_name($taxonomy),
            $slug
        );
    }

    /**
     * How many variations a product has of each kind. Not cached, like Woo's own count.
     *
     * @return array{publish: int, private: int}
     */
    public static function counts(int $product): array {
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT post_status, COUNT(ID) AS n FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'product_variation' AND post_status IN ('publish', 'private') GROUP BY post_status",
            $product
        ), ARRAY_A);
        return array_map(intval(...), array_column($rows, 'n', 'post_status')) + ['publish' => 0, 'private' => 0];
    }
}
