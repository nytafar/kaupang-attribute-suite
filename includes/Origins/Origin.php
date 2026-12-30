<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

defined('ABSPATH') || exit;

/**
 * An origin as its page tells it: the facts, and the same facts in words. Every surface (product page, card, index, the
 * origin's own page, a theme, kaupang-trace) reads this one array, so none of them words anything itself.
 */
final class Origin {

    /** The origin with this slug, or null when it has no published page. */
    public static function of(string $slug): ?array {
        $page = Pages::published($slug);
        return $page === null ? null : self::struct($page);
    }

    /**
     * The facts are null when unknown, their words ''. Example:
     *
     *   name                 'Qori Inti'               slug                 'peru-qori-inti'
     *   excerpt              'Solens Bønn(e)'          permalink            'https://…/opprinnelser/peru-qori-inti/'
     *   country              'Peru'                    country_slug         'peru'
     *   country_flag_url     'https://…/peru.svg'      region               'Cusco, Quillabamba'
     *   region_label         'Peru, Cusco, …'          variety              'Chuncho'
     *   altitude             [min, max, unit]          altitude_label       '1200–1450 moh'
     *   taste_notes          'Mango, krem'             taste_profile        [acidity => 6, …]
     *   producer_type        'cooperative'             producer_type_label  'Cooperative'
     *   producer_count       45                        producer_count_label '45 produsenter'
     *   fermentation_type    'centralized'             fermentation_days    6
     *   fermentation_value   'Sentralisert · 6 dager'  fermentation_method  '3-tier cascade…'
     *   drying_method        'Sun-dried on…'           certifications       [[slug, name, icon_url], …]
     *   featured_image_url   'https://…'               has_rich_page        true
     *   status               [state, active_products, first_sold, last_sold] (Status::of())
     */
    public static function struct(\WP_Post $page): array {
        $id      = $page->ID;
        $country = self::terms($id, 'origin_country')[0] ?? null;
        $region  = Field::Region->read($id);
        $type    = Field::ProducerType->read($id);
        $count   = Field::ProducerCount->read($id);
        $ferment = Field::FermentationType->read($id);
        $days    = Field::FermentationDays->read($id);
        $height  = Field::Altitude->read($id);

        $struct = [
            'name'                 => (string) \apply_filters('kaupang/languages/text', $page->post_title, $page, 'title'),
            'slug'                 => $page->post_name,
            // Only a tagline somebody wrote: the automatic one is 55 words of the text and the theme's read-more link.
            'excerpt'              => \has_excerpt($page) ? \wp_strip_all_tags(\get_the_excerpt($page)) : '',
            'permalink'            => \get_permalink($page),
            'country'              => $country?->name,
            'country_slug'         => $country?->slug,
            'country_flag_url'     => $country === null ? null : self::flag($country->slug),
            'region'               => $region,
            'region_label'         => implode(', ', array_filter([$country?->name, $region])),
            'variety'              => Field::Variety->read($id),
            'altitude'             => $height,
            'altitude_label'       => self::altitude($height),
            'taste_notes'          => Field::Taste->read($id),
            'producer_type'        => $type,
            'producer_type_label'  => $type === null ? '' : (string) (Field::ProducerType->choices()[$type] ?? ''),
            'producer_count'       => $count,
            'producer_count_label' => $count === null ? '' : sprintf(
                /* translators: %d: number of producers */
                \_n('%d producer', '%d producers', $count, 'kaupang-attribute-suite'),
                $count
            ),
            'fermentation_type'    => $ferment,
            'fermentation_days'    => $days,
            'fermentation_value'   => self::fermentation($ferment, $days),
            'fermentation_method'  => Field::FermentationMethod->read($id),
            'drying_method'        => Field::DryingMethod->read($id),
            'taste_profile'        => Field::TasteProfile->read($id),
            'certifications'       => array_map(static fn (\WP_Term $term): array => [
                'slug'     => $term->slug,
                'name'     => $term->name,
                'icon_url' => \wp_get_attachment_url((int) \get_term_meta($term->term_id, 'icon_svg_id', true)) ?: null,
            ], self::terms($id, 'certification')),
            'featured_image_url'   => \wp_get_attachment_image_url((int) \get_post_thumbnail_id($id), 'large') ?: null,
            'has_rich_page'        => true,
            'status'               => Status::of($page->post_name),
        ];

        /**
         * The origin before anything reads it: a site's own facts.
         *
         * @param array    $struct The origin.
         * @param \WP_Post $page   Its page.
         */
        return \apply_filters('kaupang/attribute-suite/origin_struct', $struct, $page);
    }

    /** "1200 m a.s.l.", "1200–1450 m a.s.l." (Norwegian: «moh»), or ''. */
    public static function altitude(?array $altitude): string {
        $heights = array_unique(array_map(intval(...), array_filter(
            [$altitude['min'] ?? '', $altitude['max'] ?? ''],
            static fn (mixed $height): bool => $height !== ''
        )));
        if ($heights === []) {
            return '';
        }
        /* translators: after an altitude in metres: metres above sea level */
        $unit = ($altitude['unit'] ?? '') === 'ft' ? 'ft' : \__('m a.s.l.', 'kaupang-attribute-suite');
        return implode('–', $heights) . ' ' . $unit;
    }

    /** "Sentralisert · 6 dager". */
    public static function fermentation(?string $type, ?int $days): string {
        return implode(' · ', array_filter([
            $type === null ? '' : (string) (Field::FermentationType->choices()[$type] ?? $type),
            /* translators: %d: fermentation days */
            $days === null || $days === 0 ? '' : sprintf(\_n('%d day', '%d days', $days, 'kaupang-attribute-suite'), $days),
        ]));
    }

    /** A site's own flag, else the plugin's. */
    private static function flag(string $country): ?string {
        /**
         * Flags from somewhere else: origin_country slug => image address.
         */
        $own  = \apply_filters('kaupang/attribute-suite/country_flag_map', [])[$country] ?? '';
        $file = 'assets/flags/' . $country . '.svg';
        return match (true) {
            $own !== ''                                              => $own,
            file_exists(KAUPANG_ATTRIBUTE_SUITE_DIR . $file) => KAUPANG_ATTRIBUTE_SUITE_URL . $file,
            default                                                  => null,
        };
    }

    /** @return list<\WP_Term> */
    private static function terms(int $page, string $taxonomy): array {
        $terms = \get_the_terms($page, $taxonomy);
        return is_array($terms) ? array_values($terms) : [];
    }
}
