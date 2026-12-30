<?php
/** The few functions the rules want from WordPress: English, and no filters. */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit;

function __(string $text): string { return $text; }
function _n(string $one, string $many, int $n): string { return $n === 1 ? $one : $many; }
function apply_filters(string $hook, mixed $value): mixed { return $value; }
function absint(mixed $n): int { return abs((int) $n); }
function sanitize_text_field(string $text): string { return trim(strip_tags($text)); }
function esc_html(string $text): string { return htmlspecialchars($text); }
