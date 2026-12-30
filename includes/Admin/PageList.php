<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

use Kaupang\AttributeSuite\Origins\Field;

defined('ABSPATH') || exit;

/** The list of attribute pages: which term each belongs to, and some of its facts. */
final class PageList {

    public static function columns(array $columns): array {
        $own = [
            'attribute_taxonomy' => \__('Attribute Type', 'kaupang-attribute-suite'),
            'attribute_term'     => \__('Attribute Term', 'kaupang-attribute-suite'),
            'region'             => \__('Region', 'kaupang-attribute-suite'),
            'smak'               => \__('Taste', 'kaupang-attribute-suite'),
            'producer_type'      => \__('Producer', 'kaupang-attribute-suite'),
        ];
        $after = (int) array_search('title', array_keys($columns), true) + 1;
        return array_slice($columns, 0, $after) + $own + $columns;
    }

    public static function cell(string $column, int $page): void {
        $taxonomy = (string) \get_post_meta($page, '_attribute_taxonomy', true);
        $field    = Field::tryFrom($column);
        echo match (true) { // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in each arm
            $column === 'attribute_taxonomy' => $taxonomy === '' ? '—' : \esc_html(ucfirst(str_replace('pa_', '', $taxonomy))),
            $column === 'attribute_term'     => self::term($page, $taxonomy),
            $field !== null                  => \esc_html(self::fact($field, $page)),
            default                          => '',
        };
    }

    private static function fact(Field $field, int $page): string {
        $value = (string) $field->read($page);
        return $value === '' ? '—' : (string) ($field->choices()[$value] ?? $value);
    }

    /** A page made without its term's "Create" button knows no term: its slug says which it answers for. */
    private static function term(int $page, string $taxonomy): string {
        $id   = (int) \get_post_meta($page, '_attribute_term_id', true);
        $term = $id > 0 && $taxonomy !== '' ? \get_term($id, $taxonomy) : null;
        return match (true) {
            $term instanceof \WP_Term => '<a href="' . \esc_url((string) \get_edit_term_link($term)) . '">' . \esc_html($term->name) . '</a>',
            $term === null            => \esc_html((string) \get_post_field('post_name', $page)),
            default                   => \esc_html(\get_the_title($page)),
        };
    }
}
