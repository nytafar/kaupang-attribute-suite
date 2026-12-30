<?php
/**
 * The rules that need neither WordPress nor a database, in milliseconds:
 *
 *   php8.5 tools/pure.php
 *
 * Ends with "all N passed" or exits 1.
 */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit;
define('ABSPATH', __DIR__);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Kaupang\\AttributeSuite\\')) {
        require dirname(__DIR__) . '/includes/' . strtr(substr($class, 23), '\\', '/') . '.php';
    }
});
// English, and no filters.
function __(string $text): string { return $text; }
function _n(string $one, string $many, int $n): string { return $n === 1 ? $one : $many; }
function apply_filters(string $hook, mixed $value): mixed { return $value; }
function absint(mixed $n): int { return abs((int) $n); }
function sanitize_text_field(string $text): string { return trim(strip_tags($text)); }
function esc_html(string $text): string { return htmlspecialchars($text); }

use Kaupang\AttributeSuite\Front\Gtin;
use Kaupang\AttributeSuite\Front\Radar;
use Kaupang\AttributeSuite\Origins\Field;
use Kaupang\AttributeSuite\Origins\Origin;

$n = $failed = 0;
$is = static function (string $name, mixed $got, mixed $want) use (&$n, &$failed): void {
    $n++;
    $ok = $got === $want;
    $failed += $ok ? 0 : 1;
    echo $ok ? "  ok   {$name}\n" : "  FAIL {$name} -- got " . json_encode($got) . ', want ' . json_encode($want) . "\n";
};

echo "Field: what may be stored of what someone sent\n";
foreach ([
    'a text loses its tags'                  => [Field::Region, ' <b>Cusco</b> ', 'Cusco'],
    'a text that is a list is nothing'       => [Field::Region, ['x'], ''],
    'a known choice'                         => [Field::ProducerType, 'cooperative', 'cooperative'],
    'an unknown choice'                      => [Field::ProducerType, 'x', ''],
    'a number'                               => [Field::ProducerCount, '45', 45],
    'no number'                              => [Field::FermentationDays, 'six', ''],
    'scores stay within 0–10, in axis order' => [Field::TasteProfile, ['spice' => 12, 'acidity' => '-3', 'body' => '', 'nope' => 4], ['acidity' => 0, 'body' => null, 'spice' => 10]],
    'an altitude with one end'               => [Field::Altitude, ['min' => '', 'max' => '1450'], ['max' => 1450, 'unit' => 'm']],
    'an altitude in feet'                    => [Field::Altitude, ['min' => 10, 'max' => 20, 'unit' => 'ft'], ['min' => 10, 'max' => 20, 'unit' => 'ft']],
    'a unit without a number is nothing'     => [Field::Altitude, ['unit' => 'ft'], []],
] as $name => [$field, $sent, $want]) {
    $is($name, $field->clean($sent), $want);
}

echo "Origin: the facts in words\n";
$is('altitudes', array_map(Origin::altitude(...), [null, ['min' => 1200, 'max' => 1450], ['max' => 900], ['min' => 5, 'max' => 5, 'unit' => 'ft']]), ['', '1200–1450 m a.s.l.', '900 m a.s.l.', '5 ft']);
$is('fermentation', [Origin::fermentation(null, null), Origin::fermentation('mixed', null), Origin::fermentation('mixed', 1), Origin::fermentation(null, 6)], ['', 'Mixed', 'Mixed · 1 day', '6 days']);

echo "Radar\n";
$axes  = ['a' => 'A & B', 'b' => 'B', 'c' => 'C', 'd' => 'D'];
$count = static fn (array $scores): array => array_map(static fn (string $part): int => preg_match_all("/class=\"wc-ras-radar__{$part}[\" ]/", Radar::svg($scores, $axes)), ['spoke', 'polygon', 'line', 'point', 'vertex', 'label']);
$is('nothing rated draws nothing', Radar::svg(['a' => null, 'x' => 5], $axes), '');
$is('one score is a dot, two a line, three a shape', [$count(['a' => 5]), $count(['a' => 5, 'b' => 0]), $count(['a' => 5, 'b' => 6, 'c' => 7, 'd' => null])], [[4, 0, 0, 1, 1, 1], [4, 0, 1, 0, 2, 2], [4, 1, 0, 0, 3, 3]]);
$svg = Radar::svg(['a' => 5, 'b' => 10, 'c' => 10], $axes);
$is('the highest are marked, and a label is text', [substr_count($svg, 'label--peak'), str_contains($svg, 'A &amp; B')], [2, true]);
$is('a label stands clear of its side', preg_match_all('/text-anchor="(\w+)"/', Radar::svg(['a' => 1, 'b' => 1, 'c' => 1, 'd' => 1], $axes), $m) ? $m[1] : [], ['middle', 'start', 'middle', 'end']);

echo "Gtin\n";
$is('8, 13 and 14 digits become 14', array_map(Gtin::fourteen(...), ['96385074', '4006381333931', '04006381333931']), ['00000096385074', '04006381333931', '04006381333931']);
$is('a wrong check digit, a wrong length, letters and a line break are none', array_map(Gtin::fourteen(...), ['4006381333932', '40063813339', 'PQI', "4006381333931\n"]), [null, null, null, null]);

echo $failed === 0 ? "\nall {$n} passed\n" : "\n{$failed} of {$n} FAILED\n";
exit($failed === 0 ? 0 : 1);
