<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

use Kaupang\AttributeSuite\Store\Variations;
use Kaupang\AttributeSuite\Variations\Archived;

defined('ABSPATH') || exit;

/**
 * The product's Variations panel lists the published variations, and a button brings the archived ones back so they can
 * be enabled again. The bulk actions follow what the panel shows. Only the panel's own two requests are narrowed:
 * wc_get_products() elsewhere, REST and the product's list of children are as they were.
 */
final class VariationsPanel {

    /** What the button adds to the panel's requests. */
    public const string SHOW = 'kaupang_attribute_suite_show_archived';

    /** A response header with "published,archived", so the panel's total follows a save that archives one. */
    private const string COUNTS = 'X-Kaupang-Variation-Counts';

    /** Archived variations of the product on the screen: Woo asks for the count before it draws the panel. */
    private static int $archived = 0;

    public static function count(int $count, int $product): int {
        if (!Archived::on()) {
            return $count;
        }
        $counts         = Variations::counts($product);
        self::$archived = $counts['private'];
        return $counts['publish'];
    }

    /** The script moves it to the top toolbar, the only one Woo shows when the list is empty. */
    public static function toggle(): void {
        if (!Archived::on()) {
            return;
        }
        printf(
            // display:none and not `hidden`, which `.wp-core-ui .button { display: inline-block }` beats.
            '<button type="button" class="button kaupang-attribute-suite-archived-toggle" data-archived="%1$d" aria-pressed="false"%2$s>%3$s</button>',
            self::$archived,
            self::$archived > 0 ? '' : ' style="display:none"',
            /* translators: %d: number of archived (disabled) variations */
            \esc_html(sprintf(\__('Show archived (%d)', 'kaupang-attribute-suite'), self::$archived))
        );
    }

    /**
     * "Enabled" on the closed row. It has no name, so it is never sent: the script keeps it in step with Woo's own
     * checkbox, which is the one that is saved and that the styles below look at.
     */
    public static function header(\WP_Post $variation): void {
        if (!Archived::on()) {
            return;
        }
        printf(
            '<label class="kaupang-attribute-suite-variation-enabled"><input type="checkbox"%1$s> %2$s</label><span class="kaupang-attribute-suite-archived-badge">%3$s</span>',
            \checked($variation->post_status !== 'private', true, false),
            \esc_html__('Enabled', 'kaupang-attribute-suite'),
            \esc_html__('Archived', 'kaupang-attribute-suite')
        );
    }

    /** Before Woo's handler, which checks the nonce: its one product query leaves the archived out unless they were asked for. */
    public static function onLoad(): void {
        $product = self::product();
        if ($product === 0) {
            return;
        }
        if (empty($_POST[self::SHOW])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $narrow = static function (array $args) use (&$narrow, $product): array {
                if (($args['type'] ?? '') === 'variation' && (int) ($args['parent'] ?? 0) === $product && in_array('private', (array) ($args['status'] ?? []), true)) {
                    $args['status'] = array_values(array_diff((array) $args['status'], ['private']));
                    \remove_filter('woocommerce_product_object_query_args', $narrow);
                }
                return $args;
            };
            \add_filter('woocommerce_product_object_query_args', $narrow);
        }
        if (!headers_sent()) {
            header(self::COUNTS . ': ' . implode(',', array_replace(['publish' => 0, 'private' => 0], Variations::counts($product))));
        }
    }

    /** With the archived hidden, "Toggle Enabled" must not publish them and "Delete all" not delete what orders point to. */
    public static function onBulkEdit(): void {
        $product = self::product();
        if ($product === 0 || !empty($_POST[self::SHOW])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }
        $narrow = static function (\WP_Query $query) use (&$narrow, $product): void {
            $status = (array) $query->get('post_status');
            if ($query->get('post_type') === 'product_variation' && (int) $query->get('post_parent') === $product
                && $query->get('fields') === 'ids' && in_array('private', $status, true)) {
                $query->set('post_status', array_values(array_diff($status, ['private'])));
                \remove_action('pre_get_posts', $narrow);
            }
        };
        \add_action('pre_get_posts', $narrow);
    }

    public static function assets(): void {
        if (!Archived::on() || !\wp_script_is('wc-admin-variation-meta-boxes', 'registered')) {
            return;
        }
        \wp_enqueue_script('kaupang-attribute-suite-archived-variations', KAUPANG_ATTRIBUTE_SUITE_URL . 'assets/js/admin-archived-variations.js', ['jquery', 'wc-admin-variation-meta-boxes'], KAUPANG_ATTRIBUTE_SUITE_VERSION, true);
        \wp_localize_script('kaupang-attribute-suite-archived-variations', 'kaupangAttributeSuiteArchived', [
            'param'  => self::SHOW,
            'header' => self::COUNTS,
            /* translators: %d: number of archived (disabled) variations */
            'show'   => \__('Show archived (%d)', 'kaupang-attribute-suite'),
            /* translators: %d: number of archived (disabled) variations */
            'hide'   => \__('Hide archived (%d)', 'kaupang-attribute-suite'),
        ]);
        \wp_add_inline_style('woocommerce_admin_styles', '
            .kaupang-attribute-suite-variation-enabled { margin: 0 8px; font-weight: 400; vertical-align: middle; }
            .kaupang-attribute-suite-archived-badge { display: none; padding: 1px 6px; border-radius: 3px; background: #dcdcde; color: #50575e; font-size: 12px; font-weight: 400; vertical-align: middle; }
            .woocommerce_variation:has(input[name^="variable_enabled["]:not(:checked)) > h3 > :is(strong, select) { opacity: .5; }
            .woocommerce_variation:has(input[name^="variable_enabled["]:not(:checked)) .kaupang-attribute-suite-archived-badge { display: inline-block; }
        ');
    }

    /** The product in the panel's request, 0 when there is nothing to do. */
    private static function product(): int {
        return Archived::on() && \current_user_can('edit_products') ? \absint($_POST['product_id'] ?? 0) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }
}
