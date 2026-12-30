<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Variations;

use Kaupang\AttributeSuite\Front\Template;
use Kaupang\AttributeSuite\Origins\Origin;
use Kaupang\AttributeSuite\Origins\Pages;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** What the shop says about a variation: its own text, else what is known about its attribute terms. */
final class Data {

    /**
     * Woo's variation data gets a description when the variation has none of its own, and `wc_ras_origin` (slug and name)
     * when its origin has a page, so the scripts know which card to show.
     */
    public static function add(array $data, \WC_Product $product, \WC_Product $variation): array {
        $slug = (string) ($variation->get_attributes()[Plugin::ORIGIN] ?? '');
        $origin = $slug === '' ? null : Origin::of($slug);
        if (empty($data['variation_description'])
            && \apply_filters('kaupang/attribute-suite/enable_variation_improvements', true)
            && \apply_filters('kaupang/attribute-suite/enable_variation_description_fallback', true)) {
            $data['variation_description'] = self::describe($variation->get_attributes(), $origin);
        }
        if ($origin !== null) {
            $data['wc_ras_origin'] = ['slug' => $origin['slug'], 'name' => $origin['name']];
        }
        return $data;
    }

    /** A product with origins keeps all its variations in the page: the sheet's strip steps through them. */
    public static function threshold(mixed $threshold, mixed $product): mixed {
        return $product instanceof \WC_Product_Variable && !empty($product->get_variation_attributes()[Plugin::ORIGIN])
            ? max((int) $threshold, count($product->get_children()))
            : $threshold;
    }

    /** @param array<string, string> $attributes taxonomy => term slug */
    private static function describe(array $attributes, ?array $origin): string {
        $text = '';
        foreach ($attributes as $taxonomy => $slug) {
            $term = $slug !== '' && \taxonomy_exists($taxonomy) ? \get_term_by('slug', $slug, $taxonomy) : false;
            $text = $term ? self::text($term) : '';
            if ($text !== '') {
                break;
            }
        }
        if ($origin === null && $text === '') {
            return '';
        }
        return Template::load('parts/variation-description', [
            'origin'           => $origin,
            'description_text' => $text,
            'cta_url'          => \apply_filters('kaupang/attribute-suite/show_variation_description_links', true) ? (string) ($origin['permalink'] ?? '') : '',
            'cta_label'        => \__('Learn more', 'kaupang-attribute-suite'),
        ]);
    }

    /** The term's own description, else the start of its page. */
    private static function text(\WP_Term $term): string {
        // On a translated page both are the translation's (kaupang-languages).
        $text = trim((string) \apply_filters('kaupang/languages/text', $term->description, $term, 'content'));
        $page = $text === '' ? Pages::published($term->slug) : null;
        return $page === null ? $text : \wp_trim_words(
            (string) \apply_filters('kaupang/languages/text', $page->post_excerpt, $page, 'excerpt') ?: (string) \apply_filters('kaupang/languages/text', $page->post_content, $page, 'content'),
            30,
            '...'
        );
    }
}
