<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

use Kaupang\AttributeSuite\Plugin;
use Kaupang\AttributeSuite\Store\Sales;

defined('ABSPATH') || exit;

/**
 * Whether an origin is in the range, was, or never sold. Worked out from the products and the orders, never kept by hand
 * (kaupang-docs kaupang-attribute-suite/origins-architecture-2026-11-20.md §3).
 */
final class Status {

    /**
     *   active  a product has it now
     *   former  no product has it, and it sold before
     *   unsold  neither
     *
     * @return array{state: string, active_products: int, first_sold: ?string, last_sold: ?string} the shop's dates, Y-m-d
     */
    public static function of(string $slug): array {
        $products = Assortment::count($slug);
        $sold     = Sales::all()[$slug] ?? null;
        return [
            'state'           => $products > 0 ? 'active' : ($sold ? 'former' : 'unsold'),
            'active_products' => $products,
            'first_sold'      => $sold['first'] ?? null,
            'last_sold'       => $sold['last'] ?? null,
        ];
    }

    /** "jul. 2025 – feb. 2026", one month "jul. 2025", '' when it never sold. */
    public static function period(array $status): string {
        if (empty($status['first_sold']) || empty($status['last_sold'])) {
            return '';
        }
        /* translators: month + year in a sold period, PHP date format */
        $format = \_x('M Y', 'sold period month', 'kaupang-attribute-suite');
        $months = array_map(
            static fn (string $day): string => (string) \wp_date($format, (int) \date_create_immutable($day, \wp_timezone())->getTimestamp()),
            [$status['first_sold'], $status['last_sold']]
        );
        return implode(' – ', array_unique($months));
    }

    /**
     * What /opprinnelser/ lists: the active origins in the attribute's order, the former ones with the latest sale first.
     *
     * @return array{active: list<array>, former: list<array>} each {term, status, page: ?\WP_Post, origin: ?array}
     */
    public static function index(): array {
        $index = ['active' => [], 'former' => []];
        $terms = \get_terms(['taxonomy' => Plugin::ORIGIN, 'hide_empty' => false]);
        foreach (is_array($terms) ? $terms : [] as $term) {
            $status = self::of($term->slug);
            if ($status['state'] !== 'unsold') {
                $page = Pages::published($term->slug);
                $index[$status['state']][] = ['term' => $term, 'status' => $status, 'page' => $page, 'origin' => $page ? Origin::struct($page) : null];
            }
        }
        usort($index['former'], static fn (array $a, array $b): int => $b['status']['last_sold'] <=> $a['status']['last_sold']);

        /**
         * The index before the page is drawn.
         *
         * @param array $index { active: entry[], former: entry[] }
         */
        return \apply_filters('kaupang/attribute-suite/origin_index', $index);
    }
}
