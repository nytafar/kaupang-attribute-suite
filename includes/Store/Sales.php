<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Store;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Kaupang\AttributeSuite\Origins\Slugs;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/**
 * When each origin first and last sold, from the order lines. One question to the database a day: a former origin's
 * period doesn't move, and an active one's isn't shown.
 */
final class Sales {

    private const string CACHE = 'kaupang_attribute_suite_origin_sales';

    private static ?array $sales = null;

    /** @return array<string, array{first: string, last: string}> slug => the shop's dates, Y-m-d */
    public static function all(): array {
        if (self::$sales !== null) {
            return self::$sales;
        }
        $rows = \get_transient(self::CACHE);
        if (!is_array($rows)) {
            $rows = self::rows();
            \set_transient(self::CACHE, $rows, DAY_IN_SECONDS);
        }
        $now   = Slugs::now();
        $sales = [];
        foreach ($rows as $row) {
            $slug  = $now[$row['slug']] ?? $row['slug'];
            $first = \get_date_from_gmt($row['first_gmt'], 'Y-m-d');
            $last  = \get_date_from_gmt($row['last_gmt'], 'Y-m-d');
            $sales[$slug] = [
                'first' => min($first, $sales[$slug]['first'] ?? $first),
                'last'  => max($last, $sales[$slug]['last'] ?? $last),
            ];
        }
        return self::$sales = $sales;
    }

    public static function forget(): void {
        self::$sales = null;
        \delete_transient(self::CACHE);
    }

    /** @return list<array{slug: string, first_gmt: string, last_gmt: string}> */
    private static function rows(): array {
        global $wpdb;
        /**
         * The order statuses that count as a sale, without `wc-`.
         *
         * @param string[] $statuses Woo's paid statuses.
         */
        $statuses = (array) \apply_filters('kaupang/attribute-suite/origin_sale_statuses', \wc_get_is_paid_statuses());
        $statuses = array_map(static fn (string $status): string => 'wc-' . preg_replace('/^wc-/', '', $status), $statuses);
        if ($statuses === []) {
            return [];
        }
        [$orders, $id, $type, $status, $created] = OrderUtil::custom_orders_table_usage_is_enabled()
            ? [$wpdb->prefix . 'wc_orders', 'id', 'type', 'status', 'date_created_gmt']
            : [$wpdb->posts, 'ID', 'post_type', 'post_status', 'post_date_gmt'];
        $in = implode(', ', array_fill(0, count($statuses), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names from above
        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT im.meta_value AS slug, MIN(o.{$created}) AS first_gmt, MAX(o.{$created}) AS last_gmt
               FROM {$wpdb->prefix}woocommerce_order_itemmeta im
               JOIN {$wpdb->prefix}woocommerce_order_items oi ON oi.order_item_id = im.order_item_id
               JOIN {$orders} o ON o.{$id} = oi.order_id
              WHERE im.meta_key = %s AND o.{$type} = 'shop_order' AND o.{$status} IN ({$in})
              GROUP BY im.meta_value",
            Plugin::ORIGIN,
            ...$statuses
        ), ARRAY_A);
    }
}
