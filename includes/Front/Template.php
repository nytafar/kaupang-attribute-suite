<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

defined('ABSPATH') || exit;

/** The plugin's template parts, each of which a theme may replace with `{theme}/kaupang-attribute-suite/{part}.php`. */
final class Template {

    /**
     * @param array<string, mixed> $args the variables the part gets
     * @return string '' when there is no such part
     */
    public static function load(string $part, array $args = []): string {
        $file = ltrim($part, '/') . '.php';
        $path = \locate_template('kaupang-attribute-suite/' . $file) ?: KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/' . $file;
        if (!is_file($path)) {
            return '';
        }
        extract($args, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
        ob_start();
        include $path;
        return (string) ob_get_clean();
    }

    /** A small drawing in the text's colour: fermentation, drying, producer or altitude. */
    public static function icon(string $name): string {
        $lines = match ($name) {
            'fermentation' => '<path d="M17.5 5c2 3 2.5 7 0 10.5s-6.5 4-10 2.5c-2.5-1-3-3.5-2-6 1-3 3-4.5 5.5-5.5S15.5 2 17.5 5z"/><path d="M9 12c1.5-1 3-1 4.5 0"/>',
            'drying'       => '<circle cx="12" cy="12" r="4"/><line x1="12" y1="3" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="21"/><line x1="3" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="21" y2="12"/><line x1="5.6" y1="5.6" x2="7" y2="7"/><line x1="17" y1="17" x2="18.4" y2="18.4"/><line x1="5.6" y1="18.4" x2="7" y2="17"/><line x1="17" y1="7" x2="18.4" y2="5.6"/>',
            'producer'     => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1.5-3.5 4.5-5 7-5s5.5 1.5 7 5"/>',
            'altitude'     => '<path d="M3 19l6-10 4 6 2-3 6 7z"/>',
        };
        return '<svg class="wc-ras-icon wc-ras-icon--' . $name . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' . $lines . '</svg>';
    }
}
