<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Variations;

use Kaupang\AttributeSuite\Plugin;
use Kaupang\AttributeSuite\Store\Variations;

defined('ABSPATH') || exit;

/**
 * A variation somebody has disabled (post status `private`) is archived: kept for the orders it is in, and gone from the
 * shop. Here: options only archived variations have are not offered, neither in Woo's own list nor in a chooser built from
 * the same arguments, and don't stand in the "Additional information" table. In wp-admin: Admin\VariationsPanel.
 *
 * Nothing is taken off the product: its terms and their pages stay.
 */
final class Archived {

    /** A theme may turn it off. Read when it is needed, so the theme's filters are there. */
    public static function on(): bool {
        return \apply_filters('kaupang/attribute-suite/enable_variation_improvements', true)
            && \apply_filters('kaupang/attribute-suite/enable_archived_variations', true);
    }

    /** woocommerce_dropdown_variation_attribute_options_args */
    public static function options(array $args): array {
        $product = $args['product'] ?? null;
        $name    = (string) ($args['attribute'] ?? '');
        if (!$product instanceof \WC_Product || $name === '' || !self::on()) {
            return $args;
        }
        $allowed = self::allowed($product)[\sanitize_title($name)] ?? null;
        if ($allowed !== null) {
            // Woo fills an empty list after this filter, with every option.
            $options = ($args['options'] ?? []) ?: ($product->get_variation_attributes()[$name] ?? []);
            $offered = array_values(array_filter((array) $options, static fn (mixed $option): bool => in_array((string) $option, $allowed, true)));
            if ($offered !== []) { // none: the variations have values the product no longer lists, and Woo would show them all
                $args['options'] = $offered;
            }
        }
        return $args;
    }

    /** woocommerce_display_product_attributes: a row is built again, as Woo builds it, only when a value goes. */
    public static function table(array $rows, \WC_Product $product): array {
        $allowed = self::on() ? self::allowed($product) : [];
        foreach ($allowed === [] ? [] : $product->get_attributes() as $attribute) {
            $row    = 'attribute_' . \sanitize_title_with_dashes($attribute->get_name());
            $values = $allowed[\sanitize_title($attribute->get_name())] ?? null;
            if ($values === null || !$attribute->get_variation() || !isset($rows[$row])) {
                continue;
            }
            [$keep, $gone] = self::shown($attribute, $product, $values);
            if ($gone && $keep === []) {
                unset($rows[$row]);
            } elseif ($gone) {
                $rows[$row]['value'] = \apply_filters('woocommerce_attribute', \wpautop(\wptexturize(implode(', ', $keep))), $attribute, $keep);
            }
        }
        return $rows;
    }

    /** posts_where: a term's archive, and any query with Plugin::ACTIVE_TERM, lists only products active for the term. */
    public static function where(string $where, \WP_Query $query): string {
        $term = $query->get(Plugin::ACTIVE_TERM);
        if (!$term && !\is_admin() && $query->is_main_query() && $query->is_tax()) {
            $object = $query->get_queried_object();
            $term   = $object instanceof \WP_Term && \taxonomy_is_product_attribute($object->taxonomy) ? [$object->taxonomy, $object->slug] : null;
        }
        return is_array($term) && count($term) === 2 && self::on() ? $where . Variations::activeFor(...$term) : $where;
    }

    /**
     * The values that published variations have, for each attribute where that rules something out. An attribute that isn't
     * here offers everything: the product has no archived variations, or a published one takes "any" value.
     *
     * @return array<string, list<string>> sanitize_title(attribute) => term slugs, or the texts of an attribute without terms
     */
    public static function allowed(\WC_Product $product): array {
        $variations = $product instanceof \WC_Product_Variable ? $product->get_children() : [];
        \_prime_post_caches($variations, false, true); // one query for them all and their meta
        $status    = array_combine($variations, array_map(\get_post_status(...), $variations));
        $published = array_keys($status, 'publish', true);
        if (!in_array('private', $status, true)) {
            return [];
        }
        $allowed = [];
        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute->get_variation()) {
                continue;
            }
            $key = \wc_variation_attribute_name($attribute->get_name());
            // ponytail: products from before Woo 2.4 stored slugs for attributes without terms; those don't match the texts here.
            $values = array_map(static fn (int $id): string => (string) \get_post_meta($id, $key, true), $published);
            if (!in_array('', $values, true)) {
                $allowed[\sanitize_title($attribute->get_name())] = array_values(array_unique($values));
            }
        }
        return $allowed;
    }

    /**
     * @param list<string> $allowed
     * @return array{list<string>, bool} the values as Woo writes them, and whether one was left out
     */
    private static function shown(\WC_Product_Attribute $attribute, \WC_Product $product, array $allowed): array {
        $name   = $attribute->get_name();
        $public = $attribute->is_taxonomy() && ($attribute->get_taxonomy_object()->attribute_public ?? false);
        $values = $attribute->is_taxonomy()
            ? array_column(\wc_get_product_terms($product->get_id(), $name, ['fields' => 'all']), null, 'slug')
            : array_combine($attribute->get_options(), $attribute->get_options());
        $keep = array_filter($values, static fn (mixed $value): bool => in_array($value->slug ?? (string) $value, $allowed, true));
        return [array_values(array_map(static fn (mixed $value): string => match (true) {
            !$value instanceof \WP_Term => \make_clickable(\esc_html((string) $value)),
            $public                     => '<a href="' . \esc_url(\get_term_link($value)) . '" rel="tag">' . \esc_html($value->name) . '</a>',
            default                     => \esc_html($value->name),
        }, $keep)), count($keep) < count($values)];
    }
}
