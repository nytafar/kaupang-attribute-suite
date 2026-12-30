<?php
// Read by `wp kaupang-assets audit --budget`. Unlisted page types fall back to '*', then to the default (2 files, nothing else).
declare(strict_types=1);

PHP_SAPI === 'cli' || exit; // read by `wp kaupang-assets audit`, never a web page (conventions.md: tests and tools)

// Every page: the main file, functions.php, Plugin, Registration, Origins\Field and the nb_NO catalogue (the types' labels
// are translated on init). README "Load map" has the rest.
$every = 6;
// + templates/variation-no-description.php, where Woo prints its variation JS template: wherever `wc-add-to-cart-variation`
// is enqueued, on these pages by a third party.
$template = 1;
// Read here, inside WordPress, after the theme has loaded.
$schema = apply_filters('kaupang/attribute-suite/enable_origin_schema', false) ? 1 : 0;

return [
    'autoload' => [],
    'pages'    => [
        '*'                => ['files' => $every, 'handles' => [], 'modules' => []],
        'checkout'         => ['files' => $every + $template],
        'order_received'   => ['files' => $every + $template],
        // ProductPage, and Archived for the table of attributes.
        'product_simple'   => ['files' => $every + $template + $schema + 2],
        // The same and Variations\Data.
        'product_variable' => ['files' => $every + $template + $schema + 3, 'handles' => ['wc-ras-variation-gallery-transition', 'wc-ras-inline-description']],
        // myrvann-cacao, a variable product with origins: + the origins (Origin, Pages, Status, Assortment, Sales, Slugs),
        // the card (Template, OriginSheet, Radar) and its three parts, less what a cache has.
        'faq'              => ['files' => $every + $template + $schema + 16, 'handles' => ['wc-ras-variation-gallery-transition', 'wc-ras-inline-description', 'wc-ras-origin-modal']],
        // kaupang-trace's batch page (/01/…): the origins, the card, and what counts an origin's products.
        'trace'            => ['files' => $every + 14, 'handles' => ['wc-ras-origin-modal']],
        // An origin's page: OriginPages, the origins, the radar and the strip of products.
        'origin'           => ['files' => $every + 11, 'handles' => ['wc-ras-origin']],
    ],
];
