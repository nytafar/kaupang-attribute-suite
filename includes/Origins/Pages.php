<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/**
 * The page of an attribute term: the post with the term's slug. What visitors see asks published(); a draft, a private
 * page, or an image that happens to have the slug is no page to them. WordPress keeps the answers and drops them when
 * any post changes.
 */
final class Pages {

    public static function published(string $slug): ?\WP_Post {
        return self::find($slug, ['publish']);
    }

    /** For the edit screens: also one that isn't out yet. */
    public static function any(string $slug): ?\WP_Post {
        return self::published($slug) ?? self::find($slug, ['draft', 'pending', 'future', 'private']);
    }

    /** @param list<string> $statuses */
    private static function find(string $slug, array $statuses): ?\WP_Post {
        return $slug === '' ? null : (\get_posts([
            'post_type'   => Plugin::PAGE,
            'post_status' => $statuses,
            'name'        => $slug,
            'numberposts' => 1,
            'orderby'     => 'ID',
            'order'       => 'ASC',
        ])[0] ?? null);
    }
}
