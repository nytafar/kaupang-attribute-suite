<?php
declare(strict_types=1);

namespace Kaupang\AttributeSuite\Front;

defined('ABSPATH') || exit;

/**
 * The taste radar as an inline SVG, drawn as printed ink: hairline rings, spokes, a filled shape, a mark on each corner
 * and a label outside it. Every part has a class a theme can paint. The box is 5:4, so the side labels have room.
 *
 * Every axis gets its spoke. The shape and the labels take only the axes with a score: "not rated" is not a zero, so it
 * takes a corner away and doesn't pull the shape to the middle.
 */
final class Radar {

    private const int HEIGHT = 320;
    private const int WIDTH  = 400;
    private const int MARGIN = 48;
    private const int MAX    = 10;

    /**
     * @param array<string, ?int>   $scores axis => 0–10, null = not rated
     * @param array<string, string> $axes   axis => label, in the order they are drawn
     * @return string '' when nothing is rated
     */
    public static function svg(array $scores, array $axes): string {
        $scores = array_filter(array_intersect_key($scores, $axes), is_numeric(...));
        if ($scores === []) {
            return '';
        }
        $scores = array_map(static fn (mixed $score): int => max(0, min(self::MAX, (int) $score)), $scores);
        $peak   = max($scores);
        $radius = self::HEIGHT / 2 - self::MARGIN;
        $spokes = $marks = $labels = '';
        $points = [];
        foreach (array_keys($axes) as $i => $axis) {
            $angle = -M_PI / 2 + 2 * M_PI * $i / count($axes);
            [$x, $y] = self::at($angle, $radius);
            $spokes .= self::tag('line', 'spoke', ['x1' => self::WIDTH / 2, 'y1' => self::HEIGHT / 2, 'x2' => $x, 'y2' => $y, 'stroke' => 'currentColor', 'stroke-opacity' => 0.22, 'stroke-width' => 0.75]);
            if (!isset($scores[$axis])) {
                continue;
            }
            [$x, $y]  = self::at($angle, $radius * $scores[$axis] / self::MAX);
            $points[] = [$x, $y];
            $marks   .= self::dot('vertex', $x, $y);
            [$x, $y]  = self::at($angle, $radius * 1.16);
            $side     = $x <=> self::WIDTH / 2;
            $labels  .= self::tag('text', 'label' . ($scores[$axis] === $peak && $peak > 0 ? ' wc-ras-radar__label--peak' : ''), [
                'x' => $x, 'y' => $y, 'text-anchor' => abs($x - self::WIDTH / 2) <= 2 ? 'middle' : ($side > 0 ? 'start' : 'end'),
                'dominant-baseline' => 'middle', 'font-size' => 12, 'fill' => 'currentColor',
            ], \esc_html($axes[$axis]));
        }
        return '<svg class="wc-ras-radar" viewBox="0 0 ' . self::WIDTH . ' ' . self::HEIGHT . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
            . '<g class="wc-ras-radar__grid">' . self::rings($radius) . $spokes . '</g>'
            . self::shape($points) . $marks
            . '<g class="wc-ras-radar__labels">' . $labels . '</g></svg>';
    }

    private static function rings(float $radius): string {
        $ring = static fn (string $name, float $part, float $ink, float $width, ?string $dash): string => self::tag('circle', 'ring wc-ras-radar__ring--' . $name, [
            'cx' => self::WIDTH / 2, 'cy' => self::HEIGHT / 2, 'r' => round($radius * $part, 2),
            'fill' => 'none', 'stroke' => 'currentColor', 'stroke-opacity' => $ink, 'stroke-width' => $width, 'stroke-dasharray' => $dash,
        ]);
        return $ring('quarter', 0.25, 0.3, 0.75, '1 3') . $ring('quarter', 0.75, 0.3, 0.75, '1 3')
            . $ring('half', 0.5, 0.42, 0.75, '2 4') . $ring('full', 1, 0.45, 1, null);
    }

    /** @param non-empty-list<array{float, float}> $points one is a dot, two a line */
    private static function shape(array $points): string {
        return match (count($points)) {
            1       => self::dot('point', ...$points[0]),
            2       => self::tag('line', 'line', ['x1' => $points[0][0], 'y1' => $points[0][1], 'x2' => $points[1][0], 'y2' => $points[1][1], 'stroke' => 'currentColor', 'stroke-width' => 1.75, 'stroke-linecap' => 'round']),
            default => self::tag('polygon', 'polygon', [
                'points' => implode(' ', array_map(static fn (array $point): string => implode(',', $point), $points)),
                'fill' => 'currentColor', 'fill-opacity' => 0.42, 'stroke' => 'currentColor', 'stroke-width' => 1.75, 'stroke-linejoin' => 'round',
            ]),
        };
    }

    private static function dot(string $part, float $x, float $y): string {
        return self::tag('circle', $part, ['cx' => $x, 'cy' => $y, 'r' => 3.5, 'fill' => 'currentColor']);
    }

    /** @return array{float, float} */
    private static function at(float $angle, float $distance): array {
        return [round(self::WIDTH / 2 + $distance * cos($angle), 2), round(self::HEIGHT / 2 + $distance * sin($angle), 2)];
    }

    /** @param array<string, string|int|float|null> $attributes null leaves one out */
    private static function tag(string $name, string $part, array $attributes, ?string $text = null): string {
        $html = '<' . $name . ' class="wc-ras-radar__' . $part . '"';
        foreach ($attributes as $key => $value) {
            $html .= $value === null ? '' : ' ' . $key . '="' . $value . '"';
        }
        return $html . ($text === null ? '/>' : '>' . $text . '</' . $name . '>');
    }
}
