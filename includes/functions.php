<?php
/**
 * The plugin's front: the functions a theme or another plugin may call (README "For other code"). Everything else is
 * inside, under Kaupang\AttributeSuite, and may change.
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

use Kaupang\AttributeSuite\Front\Gtin;
use Kaupang\AttributeSuite\Front\OriginPages;
use Kaupang\AttributeSuite\Front\OriginSheet;
use Kaupang\AttributeSuite\Front\Template;
use Kaupang\AttributeSuite\Origins\Origin;
use Kaupang\AttributeSuite\Origins\Pages;
use Kaupang\AttributeSuite\Origins\Status;

defined('ABSPATH') || exit;

/** An origin by its slug (what Origin::struct() lists), or null when it has no published page. */
function kaupang_attribute_suite_origin(string $slug): ?array {
    return Origin::of($slug);
}

/** The published page of an attribute term. */
function kaupang_attribute_suite_get_attribute_page(string $slug): ?WP_Post {
    return Pages::published($slug);
}

/** The older name of kaupang_attribute_suite_get_attribute_page(). */
function kaupang_attribute_suite_get_cached_attribute_page(string $slug): ?WP_Post {
    return Pages::published($slug);
}

/** The origin a page tells about. */
function kaupang_attribute_suite_build_origin_struct(?WP_Post $page): ?array {
    return $page === null ? null : Origin::struct($page);
}

/** active, former or unsold, and when it sold (Status::of()). */
function kaupang_attribute_suite_origin_status(string $slug): array {
    return Status::of($slug);
}

/** When an origin was sold, for people: "jul. 2025 – feb. 2026". */
function kaupang_attribute_suite_format_sold_period(array $status): string {
    return Status::period($status);
}

/** The card about an origin, for any page. It loads its own stylesheet; the next function does it before wp_head. */
function kaupang_attribute_suite_render_origin_sheet(array $origin, array $args = []): string {
    return OriginSheet::inline($origin, $args);
}

function kaupang_attribute_suite_enqueue_origin_sheet_assets(): void {
    OriginSheet::assets();
}

/**
 * The products, or when it was sold, on an origin's page. Hooked to `kaupang/attribute-suite/origin_single_before_content`
 * by this name, so a theme can take it off and put it elsewhere.
 */
function kaupang_attribute_suite_render_origin_products(array $origin): void {
    echo OriginPages::products($origin); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the part
}

/** One of the plugin's parts, or the theme's version of it. */
function kaupang_attribute_suite_load_template(string $part, array $args = []): string {
    return Template::load($part, $args);
}

/** A GTIN as 14 digits, or null when its length or check digit is wrong. */
function kaupang_attribute_suite_gtin14(string $raw): ?string {
    return Gtin::fourteen($raw);
}

/** The address of the product with this 14-digit GTIN, or null. */
function kaupang_attribute_suite_gtin_target(string $gtin14): ?string {
    return Gtin::target($gtin14);
}
