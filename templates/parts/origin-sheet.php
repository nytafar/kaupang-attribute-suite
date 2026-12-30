<?php
/**
 * What the sheet says about one origin: name and stamps, the facts, the taste radar, the tasting notes and the way to its
 * page. A fact nobody knows has no element. The theme lays the parts out (grid areas on a wide sheet) and hides what is in
 * a `__more` element on a phone.
 *
 * `data-field` names the fact in an element, for a theme's styling.
 *
 * Theme override: {theme}/kaupang-attribute-suite/parts/origin-sheet.php
 *
 * @var array  $origin   Origin::struct()
 * @var string $title_id the heading's id, which the sheet is named by
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

use Kaupang\AttributeSuite\Front\Radar;
use Kaupang\AttributeSuite\Origins\Field;

defined('ABSPATH') || exit;

$certifications = array_filter($origin['certifications'], static fn (array $certification): bool => (string) $certification['icon_url'] !== '');
$radar          = Radar::svg($origin['taste_profile'], Field::axes());

// label, class of the cell, then each text: [name, text, class]
$facts = [
    [__('Region', 'kaupang-attribute-suite'), 'wide', [['region', $origin['region'], '']]],
    /* translators: origin modal, field label */
    [_x('Variety', 'origin field label', 'kaupang-attribute-suite'), '', [['variety', $origin['variety'], '']]],
    [__('Altitude', 'kaupang-attribute-suite'), '', [['altitude', $origin['altitude_label'], '']]],
    [__('Producers', 'kaupang-attribute-suite'), '', [
        ['producer-type', $origin['producer_type_label'], ''],
        ['producer-count', $origin['producer_count_label'], 'wc-ras-origin-modal__more'],
    ]],
    [__('Fermentation', 'kaupang-attribute-suite'), '', [
        ['fermentation-value', $origin['fermentation_value'], ''],
        ['fermentation-method', $origin['fermentation_method'], 'wc-ras-origin-modal__more freetext'],
    ]],
    [__('Drying', 'kaupang-attribute-suite'), 'more', [['drying-method', $origin['drying_method'], '']]],
];
foreach ($facts as $i => [$label, $kind, $texts]) {
    $facts[$i][2] = $texts = array_filter($texts, static fn (array $text): bool => (string) $text[1] !== '');
    if ($texts === []) {
        unset($facts[$i]);
    }
}
?>
<header class="wc-ras-origin-modal__hero">
    <h2 id="<?php echo esc_attr($title_id); ?>" class="wc-ras-origin-modal__title" data-field="name"><?php echo esc_html($origin['name']); ?></h2>
    <div class="wc-ras-origin-modal__stamps">
        <?php if ($origin['country'] !== null) : ?>
            <span class="wc-ras-origin-modal__stamp wc-ras-origin-modal__stamp--country">
                <?php if ($origin['country_flag_url'] !== null) : ?>
                    <img class="flag-img" src="<?php echo esc_url($origin['country_flag_url']); ?>" alt="" />
                <?php endif; ?>
                <span data-field="country"><?php echo esc_html($origin['country']); ?></span>
            </span>
        <?php endif; ?>
        <?php if ($certifications) : ?>
            <span class="wc-ras-origin-modal__certs" data-field="certifications">
                <?php foreach ($certifications as $certification) : ?>
                    <span class="wc-ras-origin-modal__stamp wc-ras-origin-modal__stamp--cert"
                          data-cert-slug="<?php echo esc_attr($certification['slug']); ?>" title="<?php echo esc_attr($certification['name']); ?>">
                        <img src="<?php echo esc_url($certification['icon_url']); ?>" alt="<?php echo esc_attr($certification['name']); ?>" />
                    </span>
                <?php endforeach; ?>
            </span>
        <?php endif; ?>
    </div>
</header>

<?php if ($facts) : ?>
    <dl class="wc-ras-origin-modal__facts">
        <?php foreach ($facts as [$label, $kind, $texts]) : ?>
            <div class="wc-ras-origin-modal__fact<?php echo $kind === '' ? '' : ' wc-ras-origin-modal__fact--' . esc_attr($kind); ?>">
                <dt><?php echo esc_html($label); ?></dt>
                <dd>
                    <?php foreach ($texts as [$name, $text, $class]) : ?>
                        <span data-field="<?php echo esc_attr($name); ?>"<?php echo $class === '' ? '' : ' class="' . esc_attr($class) . '"'; ?>><?php echo esc_html($text); ?></span>
                    <?php endforeach; ?>
                </dd>
            </div>
        <?php endforeach; ?>
    </dl>
<?php endif; ?>

<?php if ($radar !== '') : ?>
    <p class="wc-ras-origin-modal__flavour-label"><?php esc_html_e('Taste profile', 'kaupang-attribute-suite'); ?></p>
    <div class="wc-ras-origin-modal__radar" data-field="radar"><?php echo $radar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Radar ?></div>
<?php endif; ?>

<?php if ($origin['taste_notes'] !== null) : ?>
    <p class="wc-ras-origin-modal__notes" data-field="taste-notes"><?php echo esc_html($origin['taste_notes']); ?></p>
<?php endif; ?>

<p class="wc-ras-origin-modal__permalink">
    <a class="term-page-link" href="<?php echo esc_url($origin['permalink']); ?>"><?php esc_html_e('See the full page →', 'kaupang-attribute-suite'); ?></a>
</p>
