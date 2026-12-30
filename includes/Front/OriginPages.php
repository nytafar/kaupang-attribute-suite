<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

use Kaupang\AttributeSuite\Origins\Assortment;
use Kaupang\AttributeSuite\Origins\Pages;
use Kaupang\AttributeSuite\Origins\Status;
use Kaupang\AttributeSuite\Plugin;

defined('ABSPATH') || exit;

/** /opprinnelser/ and what is under it. An origin has one address: its page, or the term archive while it has none. */
final class OriginPages {

    public static function assets(): void {
        [$url, $version] = Plugin::asset('assets/css/origin.css');
        \wp_enqueue_style('wc-ras-origin', $url, [], $version);
    }

    /** The plugin's own template for the index and a page, unless the theme has one. */
    public static function template(string $template): string {
        $file = match (true) {
            \is_singular(Plugin::PAGE)          => 'single-attribute_page.php',
            \is_post_type_archive(Plugin::PAGE) => 'archive-attribute_page.php',
            default                             => '', // the taxonomies' archives are the theme's
        };
        return $file === '' ? $template : (\locate_template($file) ?: KAUPANG_ATTRIBUTE_SUITE_DIR . 'templates/' . $file);
    }

    /** @param string $origin the origin whose term archive this is, '' on a further page of the index */
    public static function redirect(string $origin): void {
        $url = $origin === '' ? (string) \get_post_type_archive_link(Plugin::PAGE) : self::home($origin);
        if ($url !== '' && \wp_safe_redirect($url, 301, 'Kaupang Attribute Suite')) {
            exit;
        }
    }

    /**
     * Where an origin's term archive sends a visitor: to its page; without one, a former origin to the index. '' stays:
     * the archive is the only view of an origin in the range without a page.
     */
    public static function home(string $slug): string {
        $page = Pages::published($slug);
        return match (true) {
            $page !== null                             => (string) \get_permalink($page),
            \get_term_by('slug', $slug, Plugin::ORIGIN) === false => '',
            Status::of($slug)['state'] === 'former'    => (string) \get_post_type_archive_link(Plugin::PAGE),
            default                                    => '',
        };
    }

    /** On an origin's page, above the text: the products in the range, or when a former origin was sold. */
    public static function products(array $origin): string {
        $status = (array) ($origin['status'] ?? []);
        if (($status['state'] ?? 'unsold') === 'unsold') {
            return '';
        }
        return Template::load('parts/origin-products', [
            'origin' => $origin,
            'status' => $status,
            'items'  => $status['state'] === 'active' ? Assortment::strip($origin['slug']) : [],
        ]);
    }
}
