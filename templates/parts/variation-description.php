<?php
/**
 * What the product page says under the chosen variation, when the variation has no text of its own: the taste, the text,
 * where the origin is, and the way to more. Only the inside: assets/js/inline-variation-description.js owns the box.
 *
 * Theme override: {theme}/kaupang-attribute-suite/parts/variation-description.php
 *
 * @var array|null $origin           Origin::struct()
 * @var string     $description_text from the term, or the start of its page
 * @var string     $cta_url          '' = no link
 * @var string     $cta_label
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$flag = (string) ($origin['country_flag_url'] ?? '');
$meta = array_filter(array_map(esc_html(...), [
    (string) ($origin['country'] ?? ''),
    (string) ($origin['variety'] ?? ''),
    (string) ($origin['altitude_label'] ?? ''),
]), static fn (string $text): bool => $text !== '');
if (isset($meta[0]) && $flag !== '') {
    $meta[0] = '<img class="flag-img" src="' . esc_url($flag) . '" alt="" /> ' . $meta[0];
}

if (($origin['taste_notes'] ?? null) !== null) : ?>
<p class="smak"><?php echo esc_html($origin['taste_notes']); ?></p>
<?php endif; ?>

<?php if ($description_text !== '') : ?>
<p><?php echo wp_kses_post($description_text); ?></p>
<?php endif; ?>

<?php if ($meta) : ?>
<p class="origin-meta"><?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
    echo implode(' <span class="sep" aria-hidden="true">|</span> ', $meta);
?></p>
<?php endif; ?>

<?php if ($cta_url !== '') : ?>
<p class="term-page-link-wrapper">
    <a href="<?php echo esc_url($cta_url); ?>" class="term-page-link" data-open-origin-modal>
        <?php echo esc_html($cta_label); ?>
    </a>
</p>
<?php endif;
