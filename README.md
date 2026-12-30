# Kaupang Attribute Suite

![Kaupang Attribute Suite](https://img.shields.io/badge/WooCommerce-Rich%20Attribute%20Suite-7f54b3.svg)
![WooCommerce 6.0+](https://img.shields.io/badge/WooCommerce-6.0+-a46497.svg)
![PHP 8.5+](https://img.shields.io/badge/PHP-8.5+-8892BF.svg)

## Description

Enhance WooCommerce product attribute taxonomy pages with rich, translatable, and fully editable content using native WordPress tools — without any external dependencies or plugins.

Kaupang Attribute Suite transforms standard attribute taxonomy pages into rich content experiences. It creates a seamless bridge between WooCommerce's attribute system and WordPress's powerful content editing capabilities.

## ✨ Features

- **Block Editor Support**: Full Gutenberg editing for each attribute term
- **Automatic Content Linkage**: CPT attribute_page automatically matches attribute terms by slug
- **Meta Fields per Term**: Add native fields like region, smak, etc., stored in the CPT
- **Rich Pages**: Each term's matching CPT renders at `/opprinnelser/<slug>/`
- **Admin UX Integration**: Link from term edit screen to its content page, list meta in CPT admin list
- **Translatable**: Fully compatible with WPML/Polylang, matches content by slug per language
- **Variation-level Access**: Fetch region/smak on a product variation using linked attribute page
- **Variation Description Fallback**: Automatically use attribute term descriptions when variation descriptions are empty
- **Inline Variation Description**: Render descriptions directly in the variations table, eliminating CLS and DOM manipulation issues
- **Attribute Term Archives follow WooCommerce**: an attribute's term archives (e.g. `/opprinnelse/<slug>/`) exist only when "Enable archives" is ticked on it (Products → Attributes); with it off there are no rewrite rules and no links to them. Rewrite rules are rebuilt on the next request after activation, deactivation or an attribute change; after a version bump, on the request after the next wp-admin page load. Check: `tools/check-attribute-archives.php`
- **Origin status, one URL, term-driven index** (`pa_opprinnelse`): every origin is `active` (≥ 1 active product), `former` (none, sold before) or `unsold`, derived (`Origins\Status`) from the products and one cached aggregate of order lines (renamed slugs fold in through term meta `previous_slugs`); the origin struct carries it as `status`. The term archive 301s to the origin's published page, or to `/opprinnelser/` for a former origin without one. `/opprinnelser/` lists active origins as cards («I sortimentet», with or without a page) and former ones with the period they sold («Tidligere»). An origin page shows a product strip (active) or a status line (former) between its header and its blocks. Cached pages purge when an origin's products change. Design: kaupang-docs `kaupang-attribute-suite/origins-architecture-2026-11-20.md`. Check: `tools/check.php`
- **Origin card and modal** (`pa_opprinnelse` with attribute pages): the product page's origin control opens the origin's card (metadata, certifications, an 8-axis taste radar), drawn on the server once per origin, as a dialog on desktop and a bottom sheet on mobile, stepping through the product's origins. It opens from a site's own bundle product too, through `kaupang/attribute-suite/origin_modal_slugs`. `kaupang_attribute_suite_render_origin_sheet()` renders the same card inline
- **Origin taxonomies**: `origin_country` (`/opprinnelser/land/<country>/`, with flags under `assets/flags/`) and `certification` (`/opprinnelser/sertifiseringer/<slug>/`, icon per term) on attribute pages
- **Archived variations**: a disabled (private) variation is archived: its options leave the storefront and the admin Variations list (with a "Vis arkiverte (N)" toggle), its order history stays. Check: `tools/check-archived-variations.php`
- **Variation image crossfade**: switching variation fades from the image on screen to the variation's image; it skips the fade when that image is already showing
- **GS1 Digital Link** for label QR codes: `/01/<GTIN>[/10/<lot>][/21/<serial>]` 307-redirects to the product with the variation preselected (GTIN = WooCommerce's "GTIN, UPC, EAN or ISBN" field); a bad GTIN gives 400, an unknown one 404. Check: `tools/check-gtin-links.php`
- **Term List Enhancements**: Description and Rich Content columns in attribute term list tables
- **Quick Edit Description**: Edit term descriptions directly from the term list using Quick Edit

## 🔧 Technical Design

| Area | Implementation |
|------|----------------|
| Term → Content Mapping | The published `attribute_page` with the term's slug (`Origins\Pages`). A draft or a private page is no page to a visitor |
| Content Storage | post_content + native post_meta |
| An origin's facts | One case each in the enum `Origins\Field`: registration, the edit screen, the save and the page all go through it. Every surface reads `Origins\Origin::struct()`, which also holds the facts in words |
| Editing UI | Block editor + meta box or custom fields |
| URL structure | Rich pages at `/opprinnelser/<slug>/`, the canonical URL of an origin with a published page (its term archive 301s there); WooCommerce term archives only where "Enable archives" is on, and for `pa_opprinnelse` only as the view of an active or unsold origin without a page |
| Extendability | Developers can register new meta fields or templates via hooks |

## Installation

1. Upload the `kaupang-attribute-suite` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Optional: in Products → Attributes, tick "Enable archives" on an attribute that should have term archive pages (e.g. `/opprinnelse/<slug>/`)
4. Edit an attribute term to access its rich content page

## 📋 Requirements

- WordPress 6.5 or newer (block editor enabled; `Requires Plugins` enforces WooCommerce)
- WooCommerce 9.2 or newer (the GS1 `/01/<GTIN>` links look products up with `wc_get_product_id_by_global_unique_id()`, new in 9.2)
- PHP 8.5 or newer
- Object cache (optional, but performance boost)

## 🔌 Usage

### For Store Administrators

1. **Edit Attribute Content**: Go to Products → Attributes → [Your Attribute] → [Term] → Edit, then click "Edit Rich Content"
2. **Add Meta Information**: Use the "Attribute Properties" meta box to add region, taste profiles, etc.
3. **Design Rich Content**: Use the full power of the WordPress block editor to create compelling attribute pages

### For Developers

#### Adding Custom Meta Fields

```php
// Register a new meta field for attribute pages
add_action('kaupang/attribute-suite/register_attribute_page_meta_fields', function($post_type) {
    register_post_meta($post_type, 'altitude', [
        'type' => 'string',
        'description' => 'Altitude information',
        'single' => true,
        'show_in_rest' => true,
        'sanitize_callback' => 'sanitize_text_field',
    ]);
});

// Add the field to the meta box
add_action('kaupang/attribute-suite/attribute_page_meta_box_fields', function($post) {
    $altitude = get_post_meta($post->ID, 'altitude', true);
    ?>
    <tr>
        <th><label for="kaupang_attribute_suite_altitude">Altitude</label></th>
        <td>
            <input type="text" id="kaupang_attribute_suite_altitude" name="kaupang_attribute_suite_altitude" 
                   value="<?php echo esc_attr($altitude); ?>" class="regular-text">
        </td>
    </tr>
    <?php
});

// Save the field
add_action('kaupang/attribute-suite/save_attribute_page_meta', function($post_id) {
    if (isset($_POST['kaupang_attribute_suite_altitude'])) {
        update_post_meta($post_id, 'altitude', sanitize_text_field($_POST['kaupang_attribute_suite_altitude']));
    }
});
```

#### Enabling Inline Variation Description

The inline variation description feature renders descriptions directly within the variations table, eliminating Cumulative Layout Shift (CLS) and DOM manipulation issues. This feature must be explicitly enabled by the theme.

```php
// Enable inline variation description (add to theme's functions.php)
add_filter('kaupang/attribute-suite/enable_inline_variation_description', '__return_true');

// Optional: Configure which attribute to show description after
add_filter('kaupang/attribute-suite/inline_variation_description_config', function($config) {
    return array(
        // The attribute's taxonomy; empty = after the first attribute
        'target_attribute' => 'pa_opprinnelse',
    );
});

// Optional: Customize animation duration (in milliseconds)
add_filter('kaupang/attribute-suite/inline_description_animation_duration', function() {
    return 150; // Faster animation
});
```

**How it works:**
1. The plugin injects a hidden row into the variations table after the target attribute
2. WooCommerce's default variation template is overridden to remove the description div
3. When a variation is selected, JavaScript updates the inline row content
4. No DOM manipulation or element moving required - eliminates CLS completely

**Important:** When enabling this feature, remove any existing theme JavaScript that moves or clones the variation description element. The plugin handles everything automatically.

#### For other code

`includes/functions.php` is the plugin's front: the functions a theme or another plugin may call. Everything under
`Kaupang\AttributeSuite` is inside, and may change.

| Function | Answers |
|---|---|
| `kaupang_attribute_suite_origin($slug)` | The origin as an array (`Origins\Origin::struct()` lists the keys), or null without a published page |
| `kaupang_attribute_suite_get_attribute_page($slug)` | A term's published page. `…_get_cached_attribute_page()` is its older name, `…_build_origin_struct($page)` makes the array from a page |
| `kaupang_attribute_suite_origin_status($slug)`, `…_format_sold_period($status)` | In the range, former or never sold; the period in words |
| `kaupang_attribute_suite_render_origin_sheet($origin)`, `…_enqueue_origin_sheet_assets()` | The product page's card, without the dialog, for any page; its stylesheet, to be called before `wp_head` |
| `kaupang_attribute_suite_render_origin_products($origin)` | The strip of products on an origin's page (a hook callback a theme can remove) |
| `kaupang_attribute_suite_load_template($part, $args)` | One of the plugin's parts, or the theme's version of it |
| `kaupang_attribute_suite_gtin14($raw)`, `…_gtin_target($gtin14)` | A GTIN as 14 digits; the product's address |

```php
kaupang_attribute_suite_enqueue_origin_sheet_assets(); // before wp_head; the next call loads it too, as a fallback
$origin = kaupang_attribute_suite_origin('belize-maya-mountain');
echo $origin ? kaupang_attribute_suite_render_origin_sheet($origin) : '';
// → <section class="wc-ras-origin-modal wc-ras-origin-modal--inline" …>
```

A theme overrides a part with `{theme}/kaupang-attribute-suite/parts/<part>.php`: `origin-sheet` (what the card says),
`origin-modal` (the dialog around it), `origin-card`, `origin-card-plain`, `origin-products`, `variation-description`.

WooCommerce's variation data gets `wc_ras_origin` (`slug`, `name`) when the variation's origin has a page. The cards lie in
the dialog, one `<template data-origin-card="<slug>">` per origin.

#### Origin country in structured data

Opt-in: adds `countryOfOrigin` to the product's JSON-LD Product node. Turn it on from the theme:

```php
add_filter('kaupang/attribute-suite/enable_origin_schema', '__return_true');
```

Enable it unconditionally (not behind `is_product()` or similar): `tools/load-budget.php` reads the flag in the WP-CLI
process to budget the module's one extra file on product pages.

The countries come from the product's `pa_opprinnelse` terms that are actually offered (options used only by archived
variations don't count): term → attribute page (same slug) → its `origin_country` term. All or nothing: if any offered
origin has no attribute page or no country, nothing is added. One country gives `{"@type":"Country","name":…}`,
several give an array of them. On a variation URL (every `attribute_*` query arg set, as product feeds link), where
Woo describes that one variation, only the selected variation's origin counts in Woo's node; Rank Math's entity always
describes the parent, so it keeps the parent's full set. A `countryOfOrigin` already on the node
is never overwritten.

WooCommerce's markup gets it through `woocommerce_structured_data_product`. When Rank Math replaces Woo's markup that
filter never fires, so the same logic also runs on Rank Math's `rank_math/snippet/rich_snippet_product_entity` (product
from the current post); a country set by hand in Rank Math wins. Check (staging, writes fixtures):
`tools/check-origin-schema.php`.

## 🧩 Hooks and Filters

### Attribute Page Hooks

| Hook | Description |
|------|-------------|
| `kaupang/attribute-suite/register_attribute_page_meta_fields` | Register additional meta fields for attribute pages |
| `kaupang/attribute-suite/attribute_page_meta_box_fields` | Add fields to the attribute page meta box |
| `kaupang/attribute-suite/save_attribute_page_meta` | Process additional meta fields when saving |

### Variation Improvement Hooks

| Hook | Description |
|------|-------------|
| `kaupang/attribute-suite/enable_variation_improvements` | Master toggle for all variation improvements (default: true) |
| `kaupang/attribute-suite/enable_variation_description_fallback` | Enable/disable description fallback feature (default: true) |
| `kaupang/attribute-suite/show_variation_description_links` | Show/hide "Learn more" links in descriptions (default: true) |
| `kaupang/attribute-suite/enable_inline_variation_description` | Enable inline description rendering in variations table (default: false, must be enabled by theme) |
| `kaupang/attribute-suite/inline_variation_description_config` | Which attribute's row the description follows (`target_attribute`) |
| `kaupang/attribute-suite/inline_description_animation_duration` | Animation duration in ms for showing/hiding inline description (default: 400) |
| `kaupang/attribute-suite/enable_variation_gallery_transition` | Crossfade the gallery image when the variation changes (default: true) |
| `kaupang/attribute-suite/enable_archived_variations` | Treat disabled (private) variations as archived: hide their options on the storefront and from the admin Variations list, with a "Vis arkiverte (N)" toggle (default: true). Check: `tools/check-archived-variations.php` |
| `kaupang/attribute-suite/enable_origin_schema` | Add `countryOfOrigin` to the Product JSON-LD node (Woo and Rank Math), only when every offered origin resolves to a country (default: false, must be enabled by theme). Check: `tools/check-origin-schema.php` |

### Origin hooks

| Hook | Description |
|------|-------------|
| `kaupang/attribute-suite/origin_single_before_content` (action, `$origin`) | Between the origin page's metadata header and its blocks. The suite renders the product strip / former status line here (`kaupang_attribute_suite_render_origin_products`, template `parts/origin-products.php`); remove or move it from the theme |
| `kaupang/attribute-suite/origin_single_after_content` (action, `$origin`) | After the blocks; kaupang-trace lists the origin's batches here |
| `kaupang/attribute-suite/origin_struct` (filter) | The origin's array before anything reads it, `status` included (`state`, `active_products`, `first_sold`, `last_sold`) |
| `kaupang/attribute-suite/origin_index` (filter) | The `/opprinnelser/` index entries (`active`, `former`) before they render |
| `kaupang/attribute-suite/origin_modal_slugs` (filter) | Origin slugs the modal opens on a product without a variations form, e.g. a site's own bundle; its links carry `data-open-origin-modal` and `data-origin-slug` |
| `kaupang/attribute-suite/origin_index_title` (filter) | The index's public title (default «Origins», «Opprinnelser» in `nb_NO`) |
| `kaupang/attribute-suite/origin_sale_statuses` (filter) | Order statuses that count as a sale for the sold period (default: Woo's paid statuses) |
| `kaupang/attribute-suite/purge_origin_urls` (action, `$urls`, `$slugs`) | Origin URLs to purge after a change, for a page cache other than Nginx Helper |
| `kaupang/attribute-suite/taste_axes` (filter) | The taste radar's axes (default 8: syre, sødme, bitter, kropp, frukt, blomst, jord, krydder); no migration needed to change them |
| `kaupang/attribute-suite/producer_types` (filter) | The producer-type choices on an origin |
| `kaupang/attribute-suite/fermentation_types` (filter) | The fermentation-method choices on an origin |
| `kaupang/attribute-suite/country_flag_map` (filter) | `origin_country` slug → flag image URL, ahead of the bundled `assets/flags/<slug>.svg` (default: empty) |

## Load map

`Plugin::boot()` says which hook belongs to which class, and a class loads when its hook fires. Every request loads six
files: the main file, `functions.php`, `Plugin`, `Registration` (post type, taxonomies, pattern, the `/01/` rule),
`Origins\Field` (the facts' registration) and the nb_NO catalogue, since the types' labels are translated on `init`.

| Context | Classes beyond those | Assets | Autoloaded options |
|---|---|---|---|
| Guest page that shows nothing of ours (front page, shop, category, cart, account, pages) | none | none | none |
| Checkout, order received | none; `templates/variation-no-description.php` when a third party enqueues `wc-add-to-cart-variation` (Woo prints its variation JS template) | none | none |
| Simple product | `Front\ProductPage`, `Variations\Archived` (the attributes table) | none | none |
| Variable product | + `Variations\Data` | `wc-ras-inline-description`, `wc-ras-variation-gallery-transition` (JS + CSS); JS deferred | none |
| Product with origins that have a page | + `Origins\*`, `Store\Sales`, `Front\{Template,OriginSheet,Radar}` and the parts | + `wc-ras-origin-modal`: the stylesheet and a 2 KB deferred opener. `origin-modal.js` (an ES module) is imported on the first click of an origin link (started on hover/focus) | none |
| Attribute term archive (`/opprinnelse/<slug>/`, where "Enable archives" is on) | `Variations\Archived` (its `posts_where` filters the main query); for `pa_opprinnelse` `Front\OriginPages`, which 301s to the origin's page or the index | none | none |
| `/opprinnelser/`, an origin's page, the `origin_country` and `certification` archives | `Front\OriginPages` and the origins | `wc-ras-origin` | none |
| `/01/<GTIN>…` (GS1 link) | `Front\Gtin`; kaupang-trace's batch page calls the front | `wc-ras-origin-modal`'s stylesheet when trace draws the card | none |
| Variation data elsewhere (`wc-ajax=get_variation`, quick views, REST, CLI) | `Variations\Data` when it is built, `Variations\Archived` for option lists | none | none |
| Product structured data (Woo's and Rank Math's), only with `enable_origin_schema` on | `Front\Schema` | none | none |
| wp-admin | `Admin\Menu` and `Rewrites` on every screen; the other `Admin\*` on their own: an attribute's terms, certifications, attribute pages, the product's Variations panel | on those screens only | none |

Options: `kaupang_attribute_suite_rewrite_version` is read only on `admin_init` (not autoloaded; the version check moves
a pre-2.4 autoloaded row off on the next wp-admin page load). `kaupang_attribute_suite_flush_rewrite_rules` exists only
between a queued flush and the next request's `wp_loaded`, written with autoload off.

Checks: `tools/pure.php` (the rules, in milliseconds, without WordPress), `tools/check.php` (loading, registration, origins, the edit screen, Quick Edit, translations, storefront budget via
`wp kaupang-assets audit --plugins=kaupang-attribute-suite --budget`; budget in `tools/load-budget.php`), run as the site
user: `sudo -u <sysuser> wp --path=/var/www/<site>/htdocs eval-file wp-content/plugins/kaupang-attribute-suite/tools/check.php`.

## 🔄 Compatibility

- **Cache Plugins**: Works with object cache implementations (Redis, Memcached)
- **Theme Compatibility**: Works with any WooCommerce-compatible theme

## Translations

The source strings are English; the Norwegian is in `languages/kaupang-attribute-suite-nb_NO.po`, compiled to `.mo`
and `.l10n.php` (`wp i18n make-pot`, `update-po`, `make-mo`, `make-php`). The JS gets its strings from PHP
(`wp_localize_script`); its fallbacks are the English sources. The origin modal's «Varietet» is `_x('Variety', 'origin
field label')`, apart from the admin's «Variety», which has no translation and shows in English. A new string also goes
in the table in `tools/check.php`, which fails when a string under `nb_NO` is not what the table says or when Norwegian
is left in the PHP or the JS.

## 📝 Changelog

See [CHANGELOG.md](CHANGELOG.md) for a detailed history of changes.

## Releasing

Suite kit: https://github.com/nytafar/kaupang-docs/tree/main/kit. The header `Version:` is the only version source; the
pre-commit hook syncs `KAUPANG_ATTRIBUTE_SUITE_VERSION` and regenerates readme.txt (never edit it). Add lines under `## [Unreleased]` in
CHANGELOG.md, then release with `sudo -u myrvann tools/release patch|minor|major [--push]`.

## 👨‍💻 Author

**Lasse Jellum** - [jellum.net](https://jellum.net)

## 📄 License

This project is licensed under the GPL v2 or later - see the [LICENSE](LICENSE) file for details.
