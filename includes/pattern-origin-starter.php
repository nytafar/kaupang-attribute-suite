<?php
/**
 * Block pattern: origin starter (kaupang-attribute-suite/origin-starter), read via filePath when the editor asks.
 *
 * Gives editors a 3-column scaffold to flesh out the narrative sections below the strukturert header
 * (produsentene / stedet / håndverket). A starting point, not a rigid structure.
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$h_producers = esc_html__('The producers', 'kaupang-attribute-suite');
$h_place     = esc_html__('The place', 'kaupang-attribute-suite');
$h_craft     = esc_html__('The craft', 'kaupang-attribute-suite');

$p_producers = esc_html__('Who grows the cacao? The cooperative, the family, the social enterprise. Write about the people behind the beans.', 'kaupang-attribute-suite');
$p_place     = esc_html__('Where is the origin? Climate, soil, landscape, altitude. The place the flavour comes from.', 'kaupang-attribute-suite');
$p_craft     = esc_html__('How are the beans processed? Fermentation, drying, local tradition. What makes this very origin distinct.', 'kaupang-attribute-suite');

echo '<!-- wp:columns -->
<div class="wp-block-columns">
    <!-- wp:column -->
    <div class="wp-block-column">
        <!-- wp:heading {"level":2} --><h2>' . $h_producers . '</h2><!-- /wp:heading -->
        <!-- wp:paragraph --><p>' . $p_producers . '</p><!-- /wp:paragraph -->
    </div>
    <!-- /wp:column -->

    <!-- wp:column -->
    <div class="wp-block-column">
        <!-- wp:heading {"level":2} --><h2>' . $h_place . '</h2><!-- /wp:heading -->
        <!-- wp:paragraph --><p>' . $p_place . '</p><!-- /wp:paragraph -->
    </div>
    <!-- /wp:column -->

    <!-- wp:column -->
    <div class="wp-block-column">
        <!-- wp:heading {"level":2} --><h2>' . $h_craft . '</h2><!-- /wp:heading -->
        <!-- wp:paragraph --><p>' . $p_craft . '</p><!-- /wp:paragraph -->
    </div>
    <!-- /wp:column -->
</div>
<!-- /wp:columns -->';
