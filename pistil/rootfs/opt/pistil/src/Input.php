<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Reading numbers and text from forms. Everything a form sends is text, and
 * people type "10,5" as often as "10.5".
 */
final class Input
{
    /** A whole number between $min and $max, or null. */
    public static function int($value, int $min, int $max): ?int
    {
        $text = trim((string) $value);
        if (!preg_match('/^-?\d{1,9}$/', $text)) {
            return null;
        }
        $number = (int) $text;
        return $number < $min || $number > $max ? null : $number;
    }

    /** A number (a comma works as the decimal point) above $min and up to $max, or null. */
    public static function number($value, float $min, float $max): ?float
    {
        $text = str_replace(',', '.', trim((string) $value));
        if (!preg_match('/^-?(\d{1,9}(\.\d*)?|\.\d+)$/', $text)) {
            return null;
        }
        $number = (float) $text;
        return $number <= $min || $number > $max ? null : $number;
    }

    /** Text with the spaces at either end taken off and any run of spaces made one. */
    public static function text($value, int $maxLength): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        // Cut on a character boundary (no mbstring in the app image)
        if (strlen($text) > $maxLength) {
            $text = preg_replace('/^(.{0,' . $maxLength . '}).*$/us', '$1', $text) ?? substr($text, 0, $maxLength);
        }
        return $text;
    }

    /** Longer text such as notes: line breaks kept, ends trimmed. */
    public static function note($value, int $maxLength): string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $value));
        if (strlen($text) > $maxLength) {
            $text = preg_replace('/^(.{0,' . $maxLength . '}).*$/us', '$1', $text) ?? substr($text, 0, $maxLength);
        }
        return $text;
    }

    /** "10" for 10.0, "10.5" for 10.5: m² and plants per m² without trailing zeros. */
    public static function formatNumber(float $value, int $decimals = 2): string
    {
        $text = number_format($value, $decimals, '.', '');
        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
