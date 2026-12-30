<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

use Kaupang\AttributeSuite\Origins\Origin;
use Kaupang\AttributeSuite\Plugin;
use Kaupang\AttributeSuite\Variations\Archived;

defined('ABSPATH') || exit;

/**
 * `countryOfOrigin` on the product's JSON-LD node, from the origins the product is offered in.
 *
 * All or nothing: when one of them has no page or no country, the node stays as it is. What is on the node already, set in
 * Rank Math say, is never overwritten. Woo's node on a variation's address describes that one variation, so there only its
 * origin counts; Rank Math's always describes the whole product.
 */
final class Schema {

    /** @param mixed $product Woo passes it; null (Rank Math) = the post on the page */
    public static function add(mixed $node, mixed $product): mixed {
        if (!is_array($node) || isset($node['countryOfOrigin'])) {
            return $node;
        }
        $countries = self::countries($product ?? \wc_get_product(\get_the_ID()), $product !== null);
        if ($countries !== null) {
            $node['countryOfOrigin'] = $countries;
        }
        return $node;
    }

    /** @return ?array one Country, a list of them, or null when it can't be said */
    public static function countries(mixed $product, bool $selected = false): ?array {
        if (!$product instanceof \WC_Product) {
            return null;
        }
        $slugs = \wc_get_product_terms($product->get_id(), Plugin::ORIGIN, ['fields' => 'slugs']);
        if ($product instanceof \WC_Product_Variable) {
            $slugs  = array_intersect($slugs, Archived::allowed($product)[Plugin::ORIGIN] ?? $slugs);
            $chosen = $selected ? self::chosen($product) : null;
            $slugs  = $chosen === null ? $slugs : array_intersect($slugs, [$chosen]);
        }
        $countries = [];
        foreach ($slugs as $slug) {
            $country = Origin::of($slug)['country'] ?? null;
            if ($country === null) {
                return null;
            }
            $countries[$country] = ['@type' => 'Country', 'name' => $country];
        }
        return match (count($countries)) {
            0       => null,
            1       => reset($countries),
            default => array_values($countries),
        };
    }

    /**
     * The origin of the one variation the address chooses, as WooCommerce picks it for its node: every variation attribute
     * in the query, one published variation that matches, and it has a price. Null otherwise.
     *
     * ponytail: mirrors WC_Structured_Data::get_selected_variation() and count_matching_variations() (both private, Woo
     * 11.2, unchanged in 11.3.1); read them again when Woo changes how it picks.
     */
    private static function chosen(\WC_Product_Variable $product): ?string {
        $attributes = $product->get_variation_attributes();
        if (empty($attributes[Plugin::ORIGIN]) || $product->get_price() === '') {
            return null;
        }
        $match = [];
        foreach (array_keys($attributes) as $name) {
            $key   = \wc_variation_attribute_name((string) $name);
            $value = \wc_clean(\wp_unslash($_GET[$key] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!is_string($value) || $value === '') {
                return null;
            }
            $match[$key] = $value;
        }
        $variation = \wc_get_product(\WC_Data_Store::load('product')->find_matching_product_variation($product, $match));
        $matching  = array_filter($product->get_children(), static function (int $id) use ($match): bool {
            $child = \wc_get_product($id);
            return $child instanceof \WC_Product_Variation && $child->get_status() === 'publish'
                && array_diff_assoc(array_filter($child->get_variation_attributes(), strlen(...)), $match) === [];
        });
        return count($matching) === 1 && $variation instanceof \WC_Product_Variation && $variation->get_price() !== ''
            ? $match['attribute_' . Plugin::ORIGIN]
            : null;
    }
}
