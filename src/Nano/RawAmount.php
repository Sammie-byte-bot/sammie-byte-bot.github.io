<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * Raw amounts (1 XNO = 10^30 raw) are strings of digits and are compared as integers of any size, never as
 * floats. Plain string arithmetic keeps this free of bcmath/gmp.
 */
final class RawAmount
{
    public const RAW_DECIMALS = 30;

    public static function isDigits(mixed $value): bool
    {
        return \is_string($value) && 1 === preg_match('/^[0-9]+$/D', $value);
    }

    /** The integer value of a digit string, written without leading zeros ("007" -> "7", "000" -> "0"). */
    public static function canonical(string $digits): string
    {
        if (!self::isDigits($digits)) {
            throw new \InvalidArgumentException('amount must be a string of digits');
        }
        $trimmed = ltrim($digits, '0');

        return '' === $trimmed ? '0' : $trimmed;
    }

    public static function equals(string $a, string $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    public static function isPositive(string $digits): bool
    {
        return '0' !== self::canonical($digits);
    }

    public static function addOne(string $digits): string
    {
        $value = self::canonical($digits);
        $i = \strlen($value) - 1;
        while ($i >= 0 && '9' === $value[$i]) {
            $value[$i] = '0';
            --$i;
        }

        return $i < 0 ? '1'.$value : substr_replace($value, (string) ((int) $value[$i] + 1), $i, 1);
    }

    /** Display string derived from raw, as `raw_to_xno_display` in verify.py. Never used for checking. */
    public static function toXnoDisplay(string $amountRaw, int $places = 6): string
    {
        $value = str_pad(self::canonical($amountRaw), self::RAW_DECIMALS + 1, '0', \STR_PAD_LEFT);
        $whole = ltrim(substr($value, 0, -self::RAW_DECIMALS), '0');
        $fraction = rtrim(substr(substr($value, -self::RAW_DECIMALS), 0, $places), '0');

        return ('' === $whole ? '0' : $whole).('' === $fraction ? '' : '.'.$fraction);
    }

    /**
     * Converts a decimal XNO string ("0.003", "12") to raw exactly.
     *
     * @throws \InvalidArgumentException for anything but a plain non-negative decimal with at most 30 places
     */
    public static function fromXnoDecimal(string $xno): string
    {
        if (1 !== preg_match('/^([0-9]+)(?:\.([0-9]{1,30}))?$/D', $xno, $m)) {
            throw new \InvalidArgumentException('XNO amount must be a plain decimal with at most 30 places');
        }
        $fraction = str_pad($m[2] ?? '', self::RAW_DECIMALS, '0');

        return self::canonical($m[1].$fraction);
    }
}
