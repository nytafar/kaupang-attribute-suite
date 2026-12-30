<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** The card about an origin, in the product page's dialog or in the flow of any page. */
final class OriginSheet {

    /** Loads nothing unless it is called. The card itself needs no script. */
    public static function assets(): void {
        [$url, $version] = Plugin::asset('assets/css/origin-modal.css');
        \wp_enqueue_style('wc-ras-origin-modal', $url, [], $version);
    }

    /**
     * The card as a <section>, without what belongs to a dialog.
     *
     * @param array                $origin Origin::struct()
     * @param array<string, mixed> $args   more variables for a theme's own template
     */
    public static function inline(array $origin, array $args = []): string {
        if ($origin === []) {
            return '';
        }
        self::assets();
        return Template::load('parts/origin-modal', ['origins' => [$origin], 'inline' => true] + $args);
    }
}
