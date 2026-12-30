<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Admin;

defined('ABSPATH') || exit;

/** A certification's icon, chosen from the media library. The image's id is stored, so its address and text stay right. */
final class Certifications {

    private const string INPUT = 'kaupang_attribute_suite_icon_svg_id';

    /** load-edit-tags.php, load-term.php */
    public static function screen(): void {
        if ((\get_current_screen()->taxonomy ?? '') !== 'certification') {
            return;
        }
        \add_action('admin_enqueue_scripts', self::assets(...));
        \add_action('certification_add_form_fields', static function (): void {
            printf('<div class="form-field wc-ras-cert-icon-field" data-wc-ras-cert-icon><label>%s</label>%s</div>', \esc_html__('Icon', 'kaupang-attribute-suite'), self::picker(0)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in picker()
        });
        \add_action('certification_edit_form_fields', static function (\WP_Term $term): void {
            printf('<tr class="form-field wc-ras-cert-icon-field" data-wc-ras-cert-icon><th scope="row"><label>%s</label></th><td>%s</td></tr>', \esc_html__('Icon', 'kaupang-attribute-suite'), self::picker((int) \get_term_meta($term->term_id, 'icon_svg_id', true))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in picker()
        });
    }

    private static function assets(): void {
        \wp_enqueue_media();
        \wp_enqueue_script('kaupang-attribute-suite-admin-cert-picker', KAUPANG_ATTRIBUTE_SUITE_URL . 'assets/js/admin-certification-picker.js', [], KAUPANG_ATTRIBUTE_SUITE_VERSION, true);
        \wp_localize_script('kaupang-attribute-suite-admin-cert-picker', 'wcRasCertPicker', [
            'frameTitle'   => \__('Choose certification icon', 'kaupang-attribute-suite'),
            'frameButton'  => \__('Use this icon', 'kaupang-attribute-suite'),
            'chooseLabel'  => \__('Choose icon', 'kaupang-attribute-suite'),
            'replaceLabel' => \__('Change icon', 'kaupang-attribute-suite'),
            'removeLabel'  => \__('Remove icon', 'kaupang-attribute-suite'),
            'mimeTypes'    => ['image/svg+xml', 'image/png', 'image/webp'],
        ]);
    }

    private static function picker(int $icon): string {
        $url = $icon > 0 ? (string) \wp_get_attachment_url($icon) : '';
        return sprintf(
            '<div class="wc-ras-cert-icon-preview" data-wc-ras-cert-preview>%s</div>
            <input type="hidden" name="%s" value="%s" data-wc-ras-cert-input />
            <button type="button" class="button" data-wc-ras-cert-choose>%s</button>
            <button type="button" class="button-link" data-wc-ras-cert-remove%s>%s</button>
            <p class="description">%s</p>',
            $url === '' ? '' : '<img src="' . \esc_url($url) . '" alt="" style="max-width:64px;max-height:64px;" />',
            \esc_attr(self::INPUT),
            $icon > 0 ? $icon : '',
            $icon > 0 ? \esc_html__('Change icon', 'kaupang-attribute-suite') : \esc_html__('Choose icon', 'kaupang-attribute-suite'),
            $icon > 0 ? '' : ' hidden',
            \esc_html__('Remove icon', 'kaupang-attribute-suite'),
            \esc_html__('SVG recommended. The icon shows in the modal, on the CPT page and on archive cards — not on product cards.', 'kaupang-attribute-suite')
        );
    }

    /** created_certification, edited_certification: WordPress has checked the form's nonce. */
    public static function save(int $term): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if (!isset($_POST[self::INPUT]) || !\current_user_can('edit_term', $term)) {
            return;
        }
        $icon = \absint($_POST[self::INPUT]);
        // phpcs:enable
        if ($icon > 0) {
            \update_term_meta($term, 'icon_svg_id', $icon);
        } else {
            \delete_term_meta($term, 'icon_svg_id');
        }
    }
}
