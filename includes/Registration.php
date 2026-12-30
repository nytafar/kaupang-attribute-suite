<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite;

use Kaupang\AttributeSuite\Origins\Field;

defined('ABSPATH') || exit;

/**
 * What WordPress must know on every request: the post type, its taxonomies and fields, the block pattern and the /01/ rule.
 *
 * WordPress writes rewrite rules in the order things register, and the post type's catch-all
 * `opprinnelser/[^/]+/([^/]+)/?$` (an attachment) takes /opprinnelser/land/peru/ unless the taxonomies come first (#6).
 */
final class Registration {

    public static function register(): void {
        self::taxonomies();
        self::postType();
        Field::register();
        \register_term_meta(Plugin::ORIGIN, 'previous_slugs', [
            'type'              => 'string',
            'description'       => 'Slugs this origin had before (order lines keep the old one).',
            'single'            => false,
            'show_in_rest'      => false,
            'sanitize_callback' => 'sanitize_title',
        ]);
        self::pattern();
        // GS1 Digital Link /01/<GTIN>… (Front\Gtin).
        \add_rewrite_rule('^01/([^/]+)(/.*)?$', 'index.php?kaupang_gtin=$matches[1]', 'top');
    }

    private static function postType(): void {
        $labels = [
            'name'                  => \_x('Attribute Pages', 'Post type general name', 'kaupang-attribute-suite'),
            'singular_name'         => \_x('Attribute Page', 'Post type singular name', 'kaupang-attribute-suite'),
            'menu_name'             => \_x('Attribute Suite', 'Admin Menu text', 'kaupang-attribute-suite'),
            'name_admin_bar'        => \_x('Attribute Page', 'Add New on Toolbar', 'kaupang-attribute-suite'),
            'add_new'               => \__('Add New', 'kaupang-attribute-suite'),
            'add_new_item'          => \__('Add New Attribute Page', 'kaupang-attribute-suite'),
            'new_item'              => \__('New Attribute Page', 'kaupang-attribute-suite'),
            'edit_item'             => \__('Edit Attribute Page', 'kaupang-attribute-suite'),
            'view_item'             => \__('View Attribute Page', 'kaupang-attribute-suite'),
            'all_items'             => \__('All Pages', 'kaupang-attribute-suite'),
            'search_items'          => \__('Search Attribute Pages', 'kaupang-attribute-suite'),
            'parent_item_colon'     => \__('Parent Attribute Pages:', 'kaupang-attribute-suite'),
            'not_found'             => \__('No attribute pages found.', 'kaupang-attribute-suite'),
            'not_found_in_trash'    => \__('No attribute pages found in Trash.', 'kaupang-attribute-suite'),
            'featured_image'        => \_x('Attribute Image', 'Overrides the "Featured Image" phrase', 'kaupang-attribute-suite'),
            'set_featured_image'    => \_x('Set attribute image', 'Overrides the "Set featured image" phrase', 'kaupang-attribute-suite'),
            'remove_featured_image' => \_x('Remove attribute image', 'Overrides the "Remove featured image" phrase', 'kaupang-attribute-suite'),
            'use_featured_image'    => \_x('Use as attribute image', 'Overrides the "Use as featured image" phrase', 'kaupang-attribute-suite'),
        ];

        $args = [
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'query_var'          => true,
            'rewrite'            => [
                'slug'       => 'opprinnelser',
                'with_front' => false,
            ],
            'capability_type'    => 'post',
            'has_archive'        => 'opprinnelser',
            'hierarchical'       => false,
            'menu_position'      => null,
            'menu_icon'          => 'dashicons-tag',
            'supports'           => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions'],
            'show_in_rest'       => true,  // Enable block editor
        ];

        \register_post_type(Plugin::PAGE, $args);
    }

    private static function taxonomies(): void {
        \register_taxonomy('origin_country', [Plugin::PAGE], [
            'labels' => [
                'name'              => \_x('Countries', 'Taxonomy general name', 'kaupang-attribute-suite'),
                'singular_name'     => \_x('Country', 'Taxonomy singular name', 'kaupang-attribute-suite'),
                'menu_name'         => \__('Countries', 'kaupang-attribute-suite'),
                'all_items'         => \__('All countries', 'kaupang-attribute-suite'),
                'edit_item'         => \__('Edit country', 'kaupang-attribute-suite'),
                'view_item'         => \__('View country', 'kaupang-attribute-suite'),
                'update_item'       => \__('Update country', 'kaupang-attribute-suite'),
                'add_new_item'      => \__('Add new country', 'kaupang-attribute-suite'),
                'new_item_name'     => \__('New country name', 'kaupang-attribute-suite'),
                'search_items'      => \__('Search countries', 'kaupang-attribute-suite'),
                'not_found'         => \__('No countries found.', 'kaupang-attribute-suite'),
            ],
            'public'             => true,
            'publicly_queryable' => true,
            'hierarchical'       => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'show_in_rest'       => true,
            'query_var'          => true,
            'rewrite'            => [
                'slug'       => 'opprinnelser/land',
                'with_front' => false,
            ],
        ]);

        \register_taxonomy('certification', [Plugin::PAGE], [
            'labels' => [
                'name'              => \_x('Certifications', 'Taxonomy general name', 'kaupang-attribute-suite'),
                'singular_name'     => \_x('Certification', 'Taxonomy singular name', 'kaupang-attribute-suite'),
                'menu_name'         => \__('Certifications', 'kaupang-attribute-suite'),
                'all_items'         => \__('All certifications', 'kaupang-attribute-suite'),
                'edit_item'         => \__('Edit certification', 'kaupang-attribute-suite'),
                'view_item'         => \__('View certification', 'kaupang-attribute-suite'),
                'update_item'       => \__('Update certification', 'kaupang-attribute-suite'),
                'add_new_item'      => \__('Add new certification', 'kaupang-attribute-suite'),
                'new_item_name'     => \__('New certification name', 'kaupang-attribute-suite'),
                'search_items'      => \__('Search certifications', 'kaupang-attribute-suite'),
                'not_found'         => \__('No certifications found.', 'kaupang-attribute-suite'),
            ],
            'public'             => true,
            'publicly_queryable' => true,
            'hierarchical'       => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'show_in_rest'       => true,
            'query_var'          => true,
            'rewrite'            => [
                'slug'       => 'opprinnelser/sertifiseringer',
                'with_front' => false,
            ],
        ]);

        \register_term_meta('certification', 'icon_svg_id', [
            'type'              => 'integer',
            'description'       => 'Attachment ID of the certification icon SVG.',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'absint',
        ]);

        \register_term_meta('certification', 'full_name', [
            'type'              => 'string',
            'description'       => 'Full/official certification name.',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'sanitize_text_field',
        ]);

        \register_term_meta('certification', 'external_url', [
            'type'              => 'string',
            'description'       => 'External URL (certification body or programme page).',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'esc_url_raw',
        ]);
    }

    /** The markup file is read only when the editor asks for the pattern (filePath). */
    private static function pattern(): void {
        \register_block_pattern_category('kaupang-attribute-suite', [
            'label' => \__('Kaupang Attribute Suite', 'kaupang-attribute-suite'),
        ]);
        \register_block_pattern('kaupang-attribute-suite/origin-starter', [
            'title'       => \__('Origin — 3-column start', 'kaupang-attribute-suite'),
            'description' => \__('Starter template for an origin page: producers, place, craft. Edit freely.', 'kaupang-attribute-suite'),
            'categories'  => ['kaupang-attribute-suite'],
            'keywords'    => ['opprinnelse', 'origin', 'columns'],
            'filePath'    => KAUPANG_ATTRIBUTE_SUITE_DIR . 'includes/pattern-origin-starter.php',
        ]);
    }
}
