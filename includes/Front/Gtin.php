<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

defined('ABSPATH') || exit;

/**
 * GS1 Digital Link, the address in a label's QR code: /01/<GTIN>[/10/<lot>][/21/<serial>] goes to the product with the
 * variation chosen. The GTIN is Woo's own "GTIN, UPC, EAN or ISBN" field.
 *
 * The cheap parts of the GS1-Conformant Resolver standard: a malformed GTIN is 400, an unknown one 404, the query string
 * goes along, and a lot or a serial is accepted and answered with the product. 307, since browsers keep a 301 for good
 * and a label outlives the shop's structure.
 */
final class Gtin {

    public static function answer(): void {
        // GridPane's page cache keeps redirects and 404s for 30 days; Do-Not-Cache tells it not to.
        \nocache_headers();
        header('Do-Not-Cache: 1');

        $gtin = self::fourteen((string) \get_query_var('kaupang_gtin'));
        $url  = $gtin === null ? null : self::target($gtin);
        if ($url === null) {
            $GLOBALS['wp_query']->set_404();
            \status_header($gtin === null ? 400 : 404);
            return;
        }
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
        \wp_safe_redirect($url . ($query === '' ? '' : (str_contains($url, '?') ? '&' : '?') . $query), 307, 'kaupang-gtin-link');
        exit;
    }

    /** GTIN-8, -12, -13 or -14 as 14 digits; null when the length or the check digit is wrong. */
    public static function fourteen(string $raw): ?string {
        if (!preg_match('/^(\d{8}|\d{12,14})$/D', $raw)) {
            return null;
        }
        $gtin = str_pad($raw, 14, '0', STR_PAD_LEFT);
        $sum  = 0;
        foreach (str_split(substr($gtin, 0, 13)) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 ? 1 : 3);
        }
        return (10 - $sum % 10) % 10 === (int) $gtin[13] ? $gtin : null;
    }

    /** The product's address, or null when no published product has the GTIN. */
    public static function target(string $gtin): ?string {
        $short = ltrim($gtin, '0');
        foreach ([13, 14, 12, 8] as $length) { // the field holds it as somebody typed it, mostly 13 digits
            $product = strlen($short) > $length ? false : \wc_get_product(\wc_get_product_id_by_global_unique_id(str_pad($short, $length, '0', STR_PAD_LEFT)));
            if ($product && \get_post_status($product->get_parent_id() ?: $product->get_id()) === 'publish') {
                return $product->get_permalink(); // a variation's address chooses it
            }
        }
        return null;
    }
}
