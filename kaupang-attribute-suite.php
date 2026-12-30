<?php
/**
 * Plugin Name: Kaupang Attribute Suite
 * Plugin URI:  https://github.com/nytafar/kaupang-attribute-suite
 * Description: Enhance WooCommerce product attribute taxonomy pages with rich, translatable, and fully editable content using native WordPress tools.
 * Version:     2.6.0
 * Author:      Lasse Jellum
 * Author URI:  https://jellum.net
 * Text Domain: kaupang-attribute-suite
 * Domain Path: /languages
 * Requires PHP: 8.5
 * Requires at least: 6.5
 * Requires Plugins: woocommerce
 * WC requires at least: 9.2
 * WC tested up to: 11.3
 * License: GPL-2.0-or-later
 *
 * @package Kaupang\AttributeSuite
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Define plugin constants
define('KAUPANG_ATTRIBUTE_SUITE_VERSION', '2.6.0');
define('KAUPANG_ATTRIBUTE_SUITE_FILE', __FILE__);
define('KAUPANG_ATTRIBUTE_SUITE_DIR', plugin_dir_path(__FILE__));
define('KAUPANG_ATTRIBUTE_SUITE_URL', plugin_dir_url(__FILE__));

// Declare HPOS (custom order tables) and cart/checkout blocks compatibility.
// The only order data it touches is one read: when each origin sold (includes/Store/Sales.php),
// against whichever order table is authoritative.
// It never writes orders and doesn't hook the cart or checkout.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// PSR-4 autoloader (Composer-less), suite convention.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Kaupang\\AttributeSuite\\')) {
        $path = KAUPANG_ATTRIBUTE_SUITE_DIR . 'includes/' . str_replace('\\', '/', substr($class, strlen('Kaupang\\AttributeSuite\\'))) . '.php';
        if (is_readable($path)) {
            require $path;
        }
    }
});

// `Requires Plugins` only guards the plugins UI and activation; the loader and `wp plugin deactivate woocommerce` don't
// honour it, so without WooCommerce nothing here runs.
add_action('plugins_loaded', static function (): void {
    if (class_exists('WooCommerce')) {
        require_once KAUPANG_ATTRIBUTE_SUITE_DIR . 'includes/functions.php';
        \Kaupang\AttributeSuite\Plugin::boot();
    }
});

// Explicit catalogue load (languages/). Belt and braces: core already registers Text Domain +
// Domain Path from the header, so this only matters if that registration is ever bypassed.
add_action('init', static function (): void {
    load_plugin_textdomain('kaupang-attribute-suite', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);

register_activation_hook(__FILE__, static function (): void {
    // Flush on the next request: this one loaded before the plugin, so none of its rules are registered yet.
    \Kaupang\AttributeSuite\Rewrites::queue();
    // Orphaned rows from the pre-rename plugin (woocommerce-rich-attribute-suite).
    delete_option('wc_ras_rewrite_version');
    delete_option('wc_ras_flush_rewrite_rules');
});

register_deactivation_hook(__FILE__, static function (): void {
    // Not flush_rewrite_rules(): this request still has our CPT, taxonomies and /01/ rule registered, so a flush here
    // rewrote the same rules. Emptied, WP rebuilds them on the next request, without this plugin.
    delete_option('rewrite_rules');
});
