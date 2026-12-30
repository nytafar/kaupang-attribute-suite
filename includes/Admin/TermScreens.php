<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

use Kaupang\AttributeSuite\Origins\Pages;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** An attribute's list of terms and a term's own screen: the way to its page, and the description in Quick Edit. */
final class TermScreens {

    private const string DESCRIPTION = 'kaupang_attribute_suite_description';

    /** load-edit-tags.php, load-term.php */
    public static function screen(): void {
        $taxonomy = (string) (\get_current_screen()->taxonomy ?? '');
        if (!\taxonomy_is_product_attribute($taxonomy)) {
            return;
        }
        self::columns($taxonomy);
        \add_action("{$taxonomy}_edit_form_fields", self::link(...));
        \add_action('quick_edit_custom_box', self::box(...), 10, 2);
        \add_action('admin_enqueue_scripts', static function (): void {
            \wp_add_inline_script('inline-edit-tax', <<<'JS'
            jQuery(($) => {
                const edit = inlineEditTax.edit;
                inlineEditTax.edit = function (id) {
                    const opened = edit.apply(this, arguments);
                    id = typeof id === 'object' ? this.getId(id) : id;
                    $('#edit-' + id).find('[name="kaupang_attribute_suite_description"]').val($('#tag-' + id).find('[data-term-description]').attr('data-term-description'));
                    return opened;
                };
            });
            JS);
        }, 20);
    }

    /** @param string $taxonomy '' in the requests that draw one row again, which name it themselves */
    public static function columns(string $taxonomy = ''): void {
        $taxonomy = $taxonomy ?: \sanitize_key((string) ($_POST['taxonomy'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- adds a column to a row WordPress draws
        if (\taxonomy_is_product_attribute($taxonomy)) {
            \add_filter("manage_edit-{$taxonomy}_columns", self::withPage(...));
            \add_filter("manage_{$taxonomy}_custom_column", self::cell(...), 10, 3);
        }
    }

    /**
     * wp_ajax_inline-save-tax, before WordPress' own handler: it checks the nonce and the user, and saves the term once,
     * with the description it had. This puts the one from the form in its place, before WordPress cleans it.
     */
    public static function quickEdit(): void {
        self::columns();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- wp_ajax_inline_save_tax() checks it before it saves
        if (isset($_POST[self::DESCRIPTION]) && \taxonomy_is_product_attribute(\sanitize_key((string) ($_POST['taxonomy'] ?? '')))) {
            $description = (string) $_POST[self::DESCRIPTION]; // slashed, as the filter's value is
            \add_filter('pre_term_description', static fn (): string => $description, 1);
        }
        // phpcs:enable
    }

    private static function withPage(array $columns): array {
        $after = array_search('description', array_keys($columns), true);
        return $after === false ? $columns : array_slice($columns, 0, $after + 1) + ['rich_content' => \__('Rich Content', 'kaupang-attribute-suite')] + $columns;
    }

    /** The button, and the description as it is stored: the list shows it shortened, without its tags, or "no description". */
    private static function cell(string $html, string $column, int $id): string {
        $term = $column === 'rich_content' ? \get_term($id) : null;
        if (!$term instanceof \WP_Term) {
            return $html;
        }
        [$url, $exists] = self::page($term);
        return sprintf(
            '<a href="%s" class="button button-small%s"%s data-term-description="%s">%s</a>',
            \esc_url($url),
            $exists ? '' : ' button-secondary',
            $exists ? '' : ' title="' . \esc_attr__('No rich content page exists. Click to create one.', 'kaupang-attribute-suite') . '"',
            \esc_attr($term->description),
            $exists ? \esc_html__('Edit', 'kaupang-attribute-suite') : \esc_html__('Create', 'kaupang-attribute-suite')
        );
    }

    private static function box(string $column, string $screen): void {
        if ($column === 'rich_content' && $screen === 'edit-tags') {
            printf(
                '<fieldset><div class="inline-edit-col"><label><span class="title">%s</span><span class="input-text-wrap"><textarea name="%s" rows="3" class="ptitle" style="width:100%%"></textarea></span></label></div></fieldset>',
                \esc_html__('Description', 'kaupang-attribute-suite'),
                \esc_attr(self::DESCRIPTION)
            );
        }
    }

    private static function link(\WP_Term $term): void {
        [$url, $exists] = self::page($term);
        printf(
            '<tr class="form-field"><th scope="row">%s</th><td><a href="%s" class="button">%s</a><p class="description">%s</p></td></tr>',
            \esc_html__('Rich Content', 'kaupang-attribute-suite'),
            \esc_url($url),
            $exists ? \esc_html__('Edit Rich Content', 'kaupang-attribute-suite') : \esc_html__('Create Rich Content Page', 'kaupang-attribute-suite'),
            $exists
                ? \esc_html__('Edit the rich content page for this attribute term using the block editor.', 'kaupang-attribute-suite')
                : \esc_html__('No rich content page exists for this attribute term. Click to create one.', 'kaupang-attribute-suite')
        );
    }

    /** @return array{string, bool} where to edit the term's page, or to make it, and whether it is there */
    private static function page(\WP_Term $term): array {
        $page = Pages::any($term->slug);
        return $page !== null
            ? [(string) \get_edit_post_link($page, 'raw'), true]
            : [\add_query_arg(['post_type' => Plugin::PAGE, 'attribute_term' => $term->slug, 'attribute_taxonomy' => $term->taxonomy], \admin_url('post-new.php')), false];
    }
}
