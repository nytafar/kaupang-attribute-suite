<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

use Kaupang\AttributeSuite\Origins\Field;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** The boxes with an origin's facts on its edit screen, and the save. One input name for them all: `FORM[<field>]`. */
final class PageBoxes {

    private const string FORM  = 'kaupang_attribute_suite_origin';
    private const string NONCE = 'kaupang_attribute_suite_origin_meta_nonce';

    public static function add(): void {
        // The ids are what a user's own arrangement of the boxes is stored by.
        $boxes = [
            'attribute_meta'     => [\__('Attribute Properties', 'kaupang-attribute-suite'), [Field::Region, Field::Taste]],
            'origin_cultivation' => [\__('Origin: Cultivation', 'kaupang-attribute-suite'), [Field::Variety]],
            'origin_people'      => [\__('Origin: People & Producers', 'kaupang-attribute-suite'), [Field::ProducerType, Field::ProducerCount]],
            'origin_postharvest' => [\__('Origin: Post-harvest', 'kaupang-attribute-suite'), [Field::FermentationType, Field::FermentationDays, Field::FermentationMethod, Field::DryingMethod]],
        ];
        foreach ($boxes as $id => [$title, $fields]) {
            \add_meta_box("kaupang_attribute_suite_{$id}", $title, [self::class, 'table'], Plugin::PAGE, 'normal', 'default', $fields);
        }
        \add_meta_box('kaupang_attribute_suite_origin_flavour', \__('Origin: Flavour', 'kaupang-attribute-suite'), [self::class, 'taste'], Plugin::PAGE, 'normal');
        \add_meta_box('kaupang_attribute_suite_origin_future', \__('Altitude', 'kaupang-attribute-suite'), [self::class, 'altitude'], Plugin::PAGE, 'side');
        \add_meta_box('kaupang_attribute_suite_origin_refs', \__('Origin: References', 'kaupang-attribute-suite'), [self::class, 'references'], Plugin::PAGE, 'side');
        \add_action('edit_form_after_title', self::nonce(...)); // the block editor's box form fires it too
    }

    private static function nonce(): void {
        \wp_nonce_field(self::NONCE, self::NONCE, false);
    }

    /** @param array{id: string, args: list<Field>} $box */
    public static function table(\WP_Post $post, array $box): void {
        echo '<table class="form-table">';
        foreach ($box['args'] as $field) {
            printf(
                '<tr><th scope="row"><label for="%s">%s</label></th><td>%s%s</td></tr>',
                \esc_attr(self::id($field->value)),
                \esc_html($field->label()),
                self::input($field, $post->ID), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in input()
                $field->hint() === '' ? '' : '<p class="description">' . \esc_html($field->hint()) . '</p>'
            );
        }
        echo '</table>';
        if ($box['id'] === 'kaupang_attribute_suite_attribute_meta') {
            /** Another plugin's or the theme's own fields. */
            \do_action('kaupang/attribute-suite/attribute_page_meta_box_fields', $post);
        }
    }

    public static function taste(\WP_Post $post): void {
        $scores = Field::TasteProfile->read($post->ID);
        echo '<table class="form-table"><tbody>';
        foreach (Field::axes() as $axis => $label) {
            printf(
                '<tr><th scope="row"><label for="%1$s">%2$s</label></th><td>%3$s <span class="description">%4$s</span></td></tr>',
                \esc_attr(self::id("taste_{$axis}")),
                \esc_html($label),
                self::number("taste_{$axis}", "taste_profile][{$axis}", $scores[$axis] ?? '', 0, 10), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number()
                \esc_html__('0–10, blank = not rated', 'kaupang-attribute-suite')
            );
        }
        echo '</tbody></table><p class="description">' . \esc_html__('Free-text notes are edited in the "Taste" field in the main box above.', 'kaupang-attribute-suite') . '</p>';
    }

    public static function altitude(\WP_Post $post): void {
        $altitude = Field::Altitude->read($post->ID) ?? [];
        $line     = static fn (string $part, string $label, string $input): string => sprintf('<p><label for="%s">%s</label><br />%s</p>', \esc_attr(self::id("altitude_{$part}")), \esc_html($label), $input);
        $unit     = '';
        foreach (['m', 'ft'] as $name) {
            $unit .= sprintf('<option value="%1$s"%2$s>%1$s</option>', $name, \selected($altitude['unit'] ?? 'm', $name, false));
        }
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $line and number()
        echo $line('min', \__('Altitude min', 'kaupang-attribute-suite'), self::number('altitude_min', 'altitude][min', $altitude['min'] ?? '', 0));
        echo $line('max', \__('Altitude max', 'kaupang-attribute-suite'), self::number('altitude_max', 'altitude][max', $altitude['max'] ?? '', 0));
        echo $line('unit', \__('Unit', 'kaupang-attribute-suite'), sprintf('<select id="%s" name="%s[altitude][unit]">%s</select>', \esc_attr(self::id('altitude_unit')), self::FORM, $unit));
        // phpcs:enable
    }

    public static function references(\WP_Post $post): void {
        $field = Field::ArchiveId;
        printf(
            '<p><label for="%s">%s</label><br />%s</p><p class="description">%s</p>',
            \esc_attr(self::id($field->value)),
            \esc_html($field->label()),
            self::input($field, $post->ID), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in input()
            \esc_html($field->hint())
        );
    }

    public static function save(int $post): void {
        if (!\wp_verify_nonce((string) ($_POST[self::NONCE] ?? ''), self::NONCE)
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || !\current_user_can('edit_post', $post)) {
            return;
        }
        $sent = \wp_unslash((array) ($_POST[self::FORM] ?? []));
        foreach (Field::cases() as $field) {
            if (array_key_exists($field->value, $sent)) {
                $field->write($post, $sent[$field->value]);
            }
        }
        /** The other end of `attribute_page_meta_box_fields`. */
        \do_action('kaupang/attribute-suite/save_attribute_page_meta', $post);
    }

    /**
     * "Create" on a term opens a new page for it. WordPress stores a draft before it shows the screen, and that draft gets
     * the term's slug and name here.
     */
    public static function forTerm(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- fills in a draft of the user's own
        $term = ($_GET['post_type'] ?? '') === Plugin::PAGE
            ? \get_term_by('slug', \sanitize_title((string) \wp_unslash($_GET['attribute_term'] ?? '')), \sanitize_key((string) ($_GET['attribute_taxonomy'] ?? '')))
            : false;
        // phpcs:enable
        if (!$term instanceof \WP_Term || !\taxonomy_is_product_attribute($term->taxonomy)) {
            return;
        }
        // Pressed before and left: that empty draft would hold the slug, and this page would be published as `<slug>-2`.
        foreach (\get_posts(['post_type' => Plugin::PAGE, 'post_status' => 'auto-draft', 'name' => $term->slug, 'author' => \get_current_user_id(), 'fields' => 'ids', 'numberposts' => -1]) as $left) {
            \wp_delete_post($left, true);
        }
        \add_filter('wp_insert_post_data', static fn (array $data): array => $data['post_type'] === Plugin::PAGE && $data['post_status'] === 'auto-draft'
            ? ['post_name' => $term->slug] + $data
            : $data);
        \add_action('save_post_' . Plugin::PAGE, static function (int $post) use ($term): void {
            \update_post_meta($post, '_attribute_term_id', $term->term_id);
            \update_post_meta($post, '_attribute_taxonomy', $term->taxonomy);
        });
        \add_filter('default_title', static fn (): string => $term->name);
    }

    private static function input(Field $field, int $page): string {
        $id      = \esc_attr(self::id($field->value));
        $name    = \esc_attr(self::FORM . "[{$field->value}]");
        $value   = $field->read($page);
        $choices = $field->choices();
        if ($choices !== null) {
            $options = '<option value="">' . \esc_html__('— Select —', 'kaupang-attribute-suite') . '</option>';
            foreach ($choices as $choice => $label) {
                $options .= sprintf('<option value="%s"%s>%s</option>', \esc_attr($choice), \selected($value, $choice, false), \esc_html($label));
            }
            return "<select id=\"{$id}\" name=\"{$name}\">{$options}</select>";
        }
        if ($field->type() === 'integer') {
            return self::number($field->value, $field->value, $value ?? '', 1);
        }
        $size = in_array($field, [Field::FermentationMethod, Field::DryingMethod], true) ? 'class="large-text" maxlength="200"' : 'class="regular-text"';
        return sprintf('<input type="text" id="%s" name="%s" value="%s" %s />', $id, $name, \esc_attr((string) $value), $size);
    }

    private static function number(string $id, string $name, int|string $value, int $min, ?int $max = null): string {
        return sprintf(
            '<input type="number" id="%s" name="%s" value="%s" min="%d"%s step="1" class="small-text" />',
            \esc_attr(self::id($id)),
            \esc_attr(self::FORM . "[{$name}]"),
            \esc_attr((string) $value),
            $min,
            $max === null ? '' : " max=\"{$max}\""
        );
    }

    private static function id(string $name): string {
        return 'kaupang_attribute_suite_' . $name;
    }
}
