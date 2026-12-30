<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

use Kaupang\AttributeSuite\Plugin;
use Kaupang\AttributeSuite\Store\Sales;

defined('ABSPATH') || exit;

/**
 * An order line keeps the slug its origin had when it sold. A renamed origin therefore remembers its old slugs, one
 * `previous_slugs` row each, and its sales are found under all of them.
 */
final class Slugs {

    /** @var array<int, string> term => its slug before the change under way */
    private static array $before = [];

    /** @return array<string, string> old slug => the slug now */
    public static function now(): array {
        $now   = [];
        $terms = \get_terms(['taxonomy' => Plugin::ORIGIN, 'hide_empty' => false]); // fetches the terms' meta too
        foreach (is_array($terms) ? $terms : [] as $term) {
            foreach ((array) \get_term_meta($term->term_id, 'previous_slugs') as $old) {
                if ($old !== '' && $old !== $term->slug) {
                    $now[$old] ??= $term->slug;
                }
            }
        }
        return $now;
    }

    /** edit_terms: before the write. */
    public static function remember(int $id, string $taxonomy): void {
        if ($taxonomy === Plugin::ORIGIN) {
            self::$before[$id] = self::of($id);
        }
    }

    /** edited_term: after it. A slug the origin takes back is no longer an old one. */
    public static function record(int $id, int $row, string $taxonomy): void {
        $old = self::$before[$id] ?? '';
        unset(self::$before[$id]);
        $new = $old === '' || $taxonomy !== Plugin::ORIGIN ? '' : self::of($id);
        if ($new === '' || $new === $old) {
            return;
        }
        if (!in_array($old, (array) \get_term_meta($id, 'previous_slugs'), true)) {
            \add_term_meta($id, 'previous_slugs', $old);
        }
        \delete_term_meta($id, 'previous_slugs', $new);
        Sales::forget();
    }

    private static function of(int $id): string {
        $term = \get_term($id, Plugin::ORIGIN);
        return $term instanceof \WP_Term ? $term->slug : '';
    }
}
