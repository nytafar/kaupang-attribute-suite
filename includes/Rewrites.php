<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite;

defined('ABSPATH') || exit;

/**
 * When the rewrite rules are rebuilt: once after activation, after a new version, and after a change to an attribute's
 * "Enable archives" (Woo registers a pa_* taxonomy with a rewrite only when that is on).
 */
final class Rewrites {

    private const string FLUSH   = 'kaupang_attribute_suite_flush_rewrite_rules';
    private const string VERSION = 'kaupang_attribute_suite_rewrite_version';

    /** On the next request, which registers the taxonomies as they are now. Woo's own flush waits for WP-Cron. */
    public static function queue(): void {
        \update_option(self::FLUSH, true, false);
    }

    /** The flag goes once the rules are written. */
    public static function flush(): void {
        \flush_rewrite_rules();
        \delete_option(self::FLUSH);
    }

    /** On admin_init, since the storefront never reads the version: a deploy takes effect on the next wp-admin page. */
    public static function onVersion(): void {
        if (version_compare((string) \get_option(self::VERSION, '0'), KAUPANG_ATTRIBUTE_SUITE_VERSION, '<')) {
            self::queue();
            \update_option(self::VERSION, KAUPANG_ATTRIBUTE_SUITE_VERSION, false);
        } elseif (array_key_exists(self::VERSION, \wp_load_alloptions())) {
            \wp_set_option_autoload_values([self::VERSION => false]); // a row from before 2.4
        }
    }
}
