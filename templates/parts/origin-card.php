<?php
/**
 * Origin card (used on archive grid and anywhere else we list origins).
 *
 * Expected variable:
 *   $card_origin (array) — Origin::struct().
 *
 * Theme override: {theme}/kaupang-attribute-suite/parts/origin-card.php
 *
 * Entire card is link-covered: the overlay <a> makes the whole card
 * clickable while keeping semantic elements (heading, etc.) in the source
 * for screen readers.
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

use Kaupang\AttributeSuite\Front\Template;
use Kaupang\AttributeSuite\Origins\Assortment;

defined('ABSPATH') || exit;

/** @var array $card_origin */
$region_label  = $card_origin['region_label'];
$variety       = $card_origin['variety'];
$flag_url      = $card_origin['country_flag_url'];
$alt_str       = $card_origin['altitude_label'];
$tagline       = $card_origin['excerpt'];
$producer      = $card_origin['producer_type_label'];
$name          = $card_origin['name'];
$img           = $card_origin['featured_image_url'];
$product_count = Assortment::count($card_origin['slug']);
?>
<article class="wc-ras-origin-card">
    <?php if ($img) : ?>
        <div class="media">
            <img src="<?php echo esc_url($img); ?>" alt="" loading="lazy" />
        </div>
    <?php endif; ?>

    <div class="body">
        <h2><?php echo esc_html($name); ?></h2>

        <?php if ($region_label || $variety || $alt_str !== '') : ?>
            <div class="meta">
                <?php if ($region_label) : ?>
                    <span class="pill flag">
                        <?php if ($flag_url) : ?>
                            <img src="<?php echo esc_url($flag_url); ?>" alt="" />
                        <?php endif; ?>
                        <span><?php echo esc_html($region_label); ?></span>
                    </span>
                <?php endif; ?>

                <?php if ($variety) : ?>
                    <span class="pill variety"><?php echo esc_html($variety); ?></span>
                <?php endif; ?>

                <?php if ($alt_str !== '') : ?>
                    <span class="pill altitude">
                        <?php echo Template::icon('altitude'); ?>
                        <span><?php echo esc_html($alt_str); ?></span>
                    </span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($tagline) : ?>
            <p class="tagline"><?php echo esc_html($tagline); ?></p>
        <?php endif; ?>

        <?php if ($producer !== '') : ?>
            <div class="producer">
                <?php echo Template::icon('producer'); ?>
                <span><?php echo esc_html($producer); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($product_count > 0) : ?>
            <p class="count">
                <?php
                printf(
                    /* translators: %d: number of chocolates/products using this origin */
                    esc_html(_n('Used in %d chocolate', 'Used in %d chocolates', $product_count, 'kaupang-attribute-suite')),
                    (int) $product_count
                );
                ?>
            </p>
        <?php endif; ?>
    </div>

    <a class="link" href="<?php echo esc_url($card_origin['permalink']); ?>" aria-label="<?php echo esc_attr($name); ?>">
        <?php echo esc_html($name); ?>
    </a>
</article>
