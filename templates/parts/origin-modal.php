<?php
/**
 * The sheet about an origin: a dialog on the product page, or a section anywhere else.
 *
 * In the dialog the card is empty, and every origin's content (parts/origin-sheet.php) lies in a <template> of its own.
 * assets/js/origin-modal.js puts the chosen one in the card and builds the strip of origins. Inline there is one origin,
 * no close button, no handle and no strip.
 *
 * Theme override: {theme}/kaupang-attribute-suite/parts/origin-modal.php. A theme that only wants another content
 * overrides parts/origin-sheet.php.
 *
 * @var array[] $origins Origin::struct(), one or more.
 * @var bool    $inline
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

use Kaupang\AttributeSuite\Front\Template;

defined('ABSPATH') || exit;

$inline  = !empty($inline);
$title   = $inline ? 'wc-ras-origin-sheet-title' : 'wc-ras-origin-modal-title';
$content = static fn (array $origin): string => Template::load('parts/origin-sheet', ['origin' => $origin, 'title_id' => $title]);

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the part
if ($inline) : ?>
<section class="wc-ras-origin-modal wc-ras-origin-modal--inline" aria-labelledby="<?php echo esc_attr($title); ?>">
    <article class="wc-ras-origin-modal__card">
        <div class="wc-ras-origin-modal__body"><?php echo $content($origins[0]); ?></div>
    </article>
</section>
<?php else : ?>
<dialog class="wc-ras-origin-modal" data-wc-ras-origin-modal aria-labelledby="<?php echo esc_attr($title); ?>">
    <button type="button" class="wc-ras-origin-modal__handle" data-origin-modal-handle data-origin-modal-close
            aria-label="<?php esc_attr_e('Close', 'kaupang-attribute-suite'); ?>"><span aria-hidden="true"></span></button>
    <button type="button" class="wc-ras-origin-modal__close" data-origin-modal-close
            aria-label="<?php esc_attr_e('Close', 'kaupang-attribute-suite'); ?>"><span aria-hidden="true">×</span></button>
    <article class="wc-ras-origin-modal__card" data-origin-modal-card>
        <div class="wc-ras-origin-modal__body"></div>
    </article>
    <nav class="wc-ras-origin-modal__strip wc-ras-origin-modal__tabs" data-origin-modal-strip
         aria-label="<?php esc_attr_e('Origins', 'kaupang-attribute-suite'); ?>" hidden></nav>
    <?php foreach ($origins as $origin) : ?>
        <template data-origin-card="<?php echo esc_attr($origin['slug']); ?>" data-origin-name="<?php echo esc_attr($origin['name']); ?>"><?php echo $content($origin); ?></template>
    <?php endforeach; ?>
</dialog>
<?php endif;
