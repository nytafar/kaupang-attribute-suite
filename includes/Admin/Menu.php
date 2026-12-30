<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** The plugin's menu starts with the attributes' lists of terms, and has no "Add new": a page is made from its term. */
final class Menu {

    public static function arrange(): void {
        global $submenu;
        $parent     = 'edit.php?post_type=' . Plugin::PAGE;
        $attributes = array_map(static fn (object $attribute): array => [
            $attribute->attribute_label ?: $attribute->attribute_name,
            'manage_product_terms',
            'edit-tags.php?taxonomy=' . \wc_attribute_taxonomy_name($attribute->attribute_name) . '&post_type=product',
        ], array_values(\wc_get_attribute_taxonomies()));
        if ($attributes !== [] && isset($submenu[$parent])) {
            $own = array_filter($submenu[$parent], static fn (array $item): bool => $item[2] !== 'post-new.php?post_type=' . Plugin::PAGE);
            $submenu[$parent] = [...$attributes, ...$own]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress has no function that puts items first
        }
    }
}
