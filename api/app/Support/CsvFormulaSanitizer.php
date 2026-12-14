<?php

namespace App\Support;

/**
 * Stops spreadsheet formula injection in exported CSV cells.
 * Prefixes values whose first character is =, +, @, or -.
 */
final class CsvFormulaSanitizer
{
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        $string = is_scalar($value) ? (string) $value : (string) json_encode($value);
        if ($string === '') {
            return '';
        }

        $first = $string[0];
        if ($first === '=' || $first === '+' || $first === '@' || $first === '-') {
            return "'".$string;
        }

        return $string;
    }
}
