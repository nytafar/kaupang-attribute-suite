<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Origins;

use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/**
 * What can be said about an origin, one case per fact. Registration, the edit screen, the save and the page all go
 * through this list, so a new fact is a case here, its label, and its place in Origin::struct().
 */
enum Field: string {

    case Region             = 'region';
    case Taste              = 'smak';
    case Variety            = 'variety';
    case ProducerType       = 'producer_type';
    case ProducerCount      = 'producer_count';
    case FermentationType   = 'fermentation_type';
    case FermentationDays   = 'fermentation_days';
    case FermentationMethod = 'fermentation_method';
    case DryingMethod       = 'drying_method';
    case TasteProfile       = 'taste_profile';
    case Altitude           = 'altitude';
    case ArchiveId          = 'id_archivo';

    public static function register(): void {
        foreach (self::cases() as $field) {
            \register_post_meta(Plugin::PAGE, $field->value, [
                'type'              => $field->type(),
                'description'       => $field->about(),
                'single'            => true,
                'show_in_rest'      => $field->schema(),
                'sanitize_callback' => static fn (mixed $value): string|int|array => $field->clean($value),
            ]);
        }
        /**
         * Another plugin's or the theme's own fields on these pages.
         *
         * @param string $post_type The post type.
         */
        \do_action('kaupang/attribute-suite/register_attribute_page_meta_fields', Plugin::PAGE);
    }

    /**
     * The facts that are written in words, for kaupang-languages (`kaupang/languages/fields`). The rest are numbers, choices
     * and names.
     */
    public static function translated(mixed $fields, mixed $kind = ''): array {
        $texts = [self::Region, self::Variety, self::Taste, self::FermentationMethod, self::DryingMethod];
        return [...(is_array($fields) ? $fields : []), ...($kind === Plugin::PAGE ? array_map(static fn (self $f): string => 'meta:' . $f->value, $texts) : [])];
    }

    public function type(): string {
        return match ($this) {
            self::ProducerCount, self::FermentationDays => 'integer',
            self::TasteProfile, self::Altitude          => 'object',
            default                                     => 'string',
        };
    }

    /** The label on the edit screen. */
    public function label(): string {
        return match ($this) {
            self::Region             => \__('Region', 'kaupang-attribute-suite'),
            self::Taste              => \__('Taste', 'kaupang-attribute-suite'),
            self::Variety            => \__('Variety', 'kaupang-attribute-suite'),
            self::ProducerType       => \__('Producer type', 'kaupang-attribute-suite'),
            self::ProducerCount      => \__('Producer count', 'kaupang-attribute-suite'),
            self::FermentationType   => \__('Fermentation type', 'kaupang-attribute-suite'),
            self::FermentationDays   => \__('Fermentation days', 'kaupang-attribute-suite'),
            self::FermentationMethod => \__('Fermentation method', 'kaupang-attribute-suite'),
            self::DryingMethod       => \__('Drying method', 'kaupang-attribute-suite'),
            self::ArchiveId          => \__('Archive ID', 'kaupang-attribute-suite'),
            self::TasteProfile, self::Altitude => '', // one label per number (Admin\PageBoxes)
        };
    }

    /** What the edit screen says under the field. */
    public function hint(): string {
        return match ($this) {
            self::Region             => \__('The region for this attribute (e.g., geographical location)', 'kaupang-attribute-suite'),
            self::Taste              => \__('The taste profile for this attribute', 'kaupang-attribute-suite'),
            self::Variety            => \__('Cacao variety, e.g. Chuncho, Criollo, Trinitario.', 'kaupang-attribute-suite'),
            self::ProducerCount      => \__('Leave blank if not applicable — the line is hidden when missing.', 'kaupang-attribute-suite'),
            self::FermentationMethod => \__('Short free-text description (e.g., "3-tier cascade wooden boxes").', 'kaupang-attribute-suite'),
            self::DryingMethod       => \__('Short free-text description (e.g., "Sun-dried on raised beds").', 'kaupang-attribute-suite'),
            self::ArchiveId          => \__('External archive identifier (e.g., Silva GT-047).', 'kaupang-attribute-suite'),
            default                  => '',
        };
    }

    /** For the REST schema. */
    private function about(): string {
        return match ($this) {
            self::Region             => 'Region information for the attribute',
            self::Taste              => 'Taste profile for the attribute',
            self::Variety            => 'Cacao variety (e.g., Chuncho, Criollo).',
            self::ProducerType       => 'Producer organization type.',
            self::ProducerCount      => 'Number of producers (nullable).',
            self::FermentationType   => 'Fermentation organization type.',
            self::FermentationDays   => 'Fermentation duration in days (nullable).',
            self::FermentationMethod => 'Free-text fermentation method description.',
            self::DryingMethod       => 'Free-text drying method description.',
            self::TasteProfile       => '8-axis taste profile, values 0–10 per axis.',
            self::Altitude           => 'Altitude range {min, max, unit}.',
            self::ArchiveId          => 'External archive identifier (e.g., Silva GT-047).',
        };
    }

    /** What a field with a fixed list of answers can hold: value => label. Null for any other field. */
    public function choices(): ?array {
        return match ($this) {
            self::ProducerType => (array) \apply_filters('kaupang/attribute-suite/producer_types', [
                'single_estate'     => \__('Single estate', 'kaupang-attribute-suite'),
                'family_farm'       => \__('Family farm', 'kaupang-attribute-suite'),
                'cooperative'       => \__('Cooperative', 'kaupang-attribute-suite'),
                'social_enterprise' => \__('Social enterprise', 'kaupang-attribute-suite'),
                'smallholders'      => \__('Smallholders', 'kaupang-attribute-suite'),
            ]),
            self::FermentationType => (array) \apply_filters('kaupang/attribute-suite/fermentation_types', [
                'centralized'   => \__('Centralised', 'kaupang-attribute-suite'),
                'decentralized' => \__('Decentralised', 'kaupang-attribute-suite'),
                'mixed'         => \__('Mixed', 'kaupang-attribute-suite'),
            ]),
            default => null,
        };
    }

    /**
     * The axes of the taste radar, in order. Pages keep what they hold for an axis that is taken away.
     *
     * @return array<string,string> axis => label
     */
    public static function axes(): array {
        return (array) \apply_filters('kaupang/attribute-suite/taste_axes', [
            'acidity'    => \__('Acidity', 'kaupang-attribute-suite'),
            'sweetness'  => \__('Sweetness', 'kaupang-attribute-suite'),
            'bitterness' => \__('Bitterness', 'kaupang-attribute-suite'),
            'body'       => \__('Body', 'kaupang-attribute-suite'),
            'fruit'      => \__('Fruit', 'kaupang-attribute-suite'),
            'floral'     => \__('Floral', 'kaupang-attribute-suite'),
            'earth'      => \__('Earth', 'kaupang-attribute-suite'),
            'spice'      => \__('Spice', 'kaupang-attribute-suite'),
        ]);
    }

    /** What may be stored of what someone sent. '' and [] mean nothing is known. */
    public function clean(mixed $value): string|int|array {
        return match ($this) {
            self::ProducerType, self::FermentationType  => is_string($value) && isset($this->choices()[$value]) ? $value : '',
            self::ProducerCount, self::FermentationDays => is_numeric($value) ? \absint($value) : '',
            self::TasteProfile                          => self::cleanTaste($value),
            self::Altitude                              => self::cleanAltitude($value),
            default                                     => is_scalar($value) ? \sanitize_text_field((string) $value) : '',
        };
    }

    /** What the page holds; null when nothing is known. */
    public function read(int $page): string|int|array|null {
        $value = \get_post_meta($page, $this->value, true);
        return match ($this) {
            self::ProducerCount, self::FermentationDays => is_numeric($value) ? (int) $value : null,
            self::TasteProfile                          => is_array($value) ? $value : [],
            self::Altitude                              => is_array($value) && (!empty($value['min']) || !empty($value['max'])) ? $value : null,
            default                                     => is_scalar($value) && (string) $value !== '' ? (string) $value : null,
        };
    }

    /** What the edit screen sent. An empty answer takes the field away. */
    public function write(int $page, mixed $value): void {
        $value = $this->clean($value);
        if (is_array($value)) {
            $value = array_filter($value, static fn (mixed $v): bool => $v !== null); // an axis left blank is not rated
        }
        if (in_array($value, ['', 0, []], true)) {
            \delete_post_meta($page, $this->value);
        } else {
            \update_post_meta($page, $this->value, \wp_slash($value));
        }
    }

    private function schema(): bool|array {
        return match ($this) {
            self::TasteProfile => ['schema' => [
                'type'                 => 'object',
                'additionalProperties' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 10],
            ]],
            self::Altitude => ['schema' => [
                'type'       => 'object',
                'properties' => [
                    'min'  => ['type' => ['integer', 'null']],
                    'max'  => ['type' => ['integer', 'null']],
                    'unit' => ['type' => 'string'],
                ],
            ]],
            default => true,
        };
    }

    /** @return array<string,?int> only axes there are; null = not rated */
    private static function cleanTaste(mixed $value): array {
        $out = [];
        foreach (is_array($value) ? array_intersect_key($value, self::axes()) : [] as $axis => $score) {
            if ($score === '' || $score === null) {
                $out[$axis] = null;
            } elseif (is_numeric($score)) {
                $out[$axis] = max(0, min(10, (int) $score));
            }
        }
        return array_merge(array_intersect_key(self::axes(), $out), $out); // in the axes' order
    }

    /** @return array{min?: int, max?: int, unit?: string} [] without a number */
    private static function cleanAltitude(mixed $value): array {
        $value = is_array($value) ? $value : [];
        $out   = array_map(\absint(...), array_filter(array_intersect_key($value, ['min' => 1, 'max' => 1]), is_numeric(...)));
        return $out === [] ? [] : $out + ['unit' => ($value['unit'] ?? '') === 'ft' ? 'ft' : 'm'];
    }
}
