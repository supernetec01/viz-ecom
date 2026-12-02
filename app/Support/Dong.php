<?php

namespace App\Support;

class Dong
{
    /** Nonnegative integer arithmetic, including totals larger than PHP_INT_MAX. */
    public static function add(string $a, string $b): string
    {
        $carry = 0;
        $out = '';
        for ($i = strlen($a) - 1, $j = strlen($b) - 1; $i >= 0 || $j >= 0 || $carry; $i--, $j--) {
            $sum = ($i >= 0 ? (int) $a[$i] : 0) + ($j >= 0 ? (int) $b[$j] : 0) + $carry;
            $out = ($sum % 10).$out;
            $carry = intdiv($sum, 10);
        }

        return ltrim($out, '0') ?: '0';
    }

    public static function format(string $value): string
    {
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $value).' ₫';
    }
}
