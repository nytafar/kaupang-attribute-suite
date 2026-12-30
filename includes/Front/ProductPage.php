<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

use Kaupang\AttributeSuite\Origins\Origin;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/**
 * What a product's page gets: the image that fades between variations, the description inside the variations table, and
 * the sheet about the chosen origin.
 *
 * The server draws every origin's card once, each in a <template> in the sheet, and the script moves the chosen one in.
 */
final class ProductPage {

    /** @var ?list<array> the origins of the page's product */
    private static ?array $origins = null;

    private static bool $printed = false;

    public static function assets(): void {
        if (!self::product() instanceof \WC_Product_Variable) {
            return;
        }
        $defer = ['in_footer' => true, 'strategy' => 'defer'];
        $needs = ['jquery', 'wc-add-to-cart-variation'];
        if (\apply_filters('kaupang/attribute-suite/enable_variation_gallery_transition', true)) {
            \wp_enqueue_style('wc-ras-variation-gallery-transition', ...self::file('assets/css/variation-gallery-transition.css', []));
            \wp_enqueue_script('wc-ras-variation-gallery-transition', ...self::file('assets/js/variation-gallery-transition.js', $needs), args: $defer);
        }
        if (Plugin::inlineDescription()) {
            $config = (array) \apply_filters('kaupang/attribute-suite/inline_variation_description_config', ['target_attribute' => '']);
            \wp_enqueue_script('wc-ras-inline-description', ...self::file('assets/js/inline-variation-description.js', $needs), args: $defer);
            \wp_localize_script('wc-ras-inline-description', 'wcRasInlineDesc', [
                'animationDuration' => \apply_filters('kaupang/attribute-suite/inline_description_animation_duration', 400),
                'targetAttribute'   => (string) ($config['target_attribute'] ?? ''),
            ]);
        }
    }

    /** The sheet's stylesheet and a small script, which fetches the sheet's own the first time somebody opens it. */
    public static function modalAssets(): void {
        if (self::origins() === []) {
            return;
        }
        OriginSheet::assets();
        [$url, $version] = Plugin::asset('assets/js/origin-modal.js');
        $needs = self::product() instanceof \WC_Product_Variable ? ['jquery', 'wc-add-to-cart-variation'] : ['jquery'];
        \wp_enqueue_script('wc-ras-origin-modal', ...self::file('assets/js/origin-modal-opener.js', $needs), args: ['in_footer' => true, 'strategy' => 'defer']);
        \wp_add_inline_script('wc-ras-origin-modal', 'window.wcRasOriginModal=' . \wp_json_encode(['modal' => \add_query_arg('ver', $version, $url)]) . ';', 'before');
    }

    /**
     * Before the gallery's first image: the only filter that runs inside the gallery. The script moves the sheet to the
     * gallery's root, since Woo's slider would draw the image over it here.
     */
    public static function modal(string $html): string {
        if (self::$printed || self::origins() === []) {
            return $html;
        }
        self::$printed = true;
        return Template::load('parts/origin-modal', ['origins' => self::origins()]) . $html;
    }

    /** @return list<array> the ones with a page, each once */
    private static function origins(): array {
        if (self::$origins !== null) {
            return self::$origins;
        }
        $product = self::product();
        $slugs   = match (true) {
            $product === null                        => [],
            $product instanceof \WC_Product_Variable => self::offered($product),
            /**
             * A product without a variations form, such as a site's own package: the origins its links open the sheet on.
             * The links carry data-open-origin-modal and data-origin-slug.
             *
             * @param string[]    $slugs   Origins.
             * @param \WC_Product $product The product.
             */
            default                                  => (array) \apply_filters('kaupang/attribute-suite/origin_modal_slugs', [], $product),
        };
        return self::$origins = array_values(array_filter(array_map(static fn (string $slug): ?array => Origin::of($slug), array_unique(array_filter($slugs))))); // not Origin::of(...): that loads the class for an empty list too
    }

    /** @return list<string> the origins the product's published variations have */
    private static function offered(\WC_Product_Variable $product): array {
        $variations = $product->get_children();
        \_prime_post_caches($variations, false, true);
        return array_map(
            static fn (int $id): string => (string) \get_post_meta($id, 'attribute_' . Plugin::ORIGIN, true),
            array_filter($variations, static fn (int $id): bool => \get_post_status($id) === 'publish')
        );
    }

    private static function product(): ?\WC_Product {
        return \wc_get_product(\get_queried_object_id()) ?: null;
    }

    /** @return array{string, list<string>, string} what wp_enqueue_* take after the handle */
    private static function file(string $file, array $needs): array {
        [$url, $version] = Plugin::asset($file);
        return [$url, $needs, $version];
    }
}
