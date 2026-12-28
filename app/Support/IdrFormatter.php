<?php

namespace App\Support;

use InvalidArgumentException;

class IdrFormatter
{
    public static function format(string|int|float $amount): string
    {
        $normalized = self::normalizeDecimal((string) $amount);
        $isNegative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');

        [$whole, $fraction] = explode('.', $unsigned);
        $formattedWhole = number_format((float) $whole, 0, ',', '.');
        $prefix = $isNegative ? '-Rp ' : 'Rp ';

        if ($fraction === '00') {
            return $prefix.$formattedWhole;
        }

        return $prefix.$formattedWhole.','.$fraction;
    }

    public static function formatDigits(string|int|float $amount): string
    {
        $normalized = self::normalizeDecimal((string) $amount);
        $unsigned = ltrim($normalized, '-');

        [$whole, $fraction] = explode('.', $unsigned);
        $formattedWhole = number_format((float) $whole, 0, ',', '.');

        if ($fraction === '00') {
            return $formattedWhole;
        }

        return $formattedWhole.','.$fraction;
    }

    public static function normalizeDecimal(string $input): string
    {
        $cleaned = str_ireplace(['Rp.', 'Rp', 'IDR'], '', $input);
        $cleaned = preg_replace('/[\s\x{00A0}]+/u', '', $cleaned) ?? trim($cleaned);

        if ($cleaned === '') {
            throw new InvalidArgumentException('Amount cannot be empty.');
        }

        if (str_contains($cleaned, ',') && str_contains($cleaned, '.')) {
            if (strrpos($cleaned, ',') > strrpos($cleaned, '.')) {
                $cleaned = str_replace('.', '', $cleaned);
                $cleaned = str_replace(',', '.', $cleaned);
            } else {
                $cleaned = str_replace(',', '', $cleaned);
            }
        } elseif (str_contains($cleaned, ',')) {
            $parts = explode(',', $cleaned);
            if (count($parts) === 2 && strlen($parts[1]) <= 2) {
                $cleaned = $parts[0].'.'.$parts[1];
            } else {
                $cleaned = str_replace(',', '', $cleaned);
            }
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $cleaned) === 1) {
            $cleaned = str_replace('.', '', $cleaned);
        }

        if (preg_match('/^-?\d+(\.\d{1,2})?$/', $cleaned) !== 1) {
            throw new InvalidArgumentException("Invalid monetary amount: {$input}");
        }

        return bcadd($cleaned, '0', 2);
    }
}
