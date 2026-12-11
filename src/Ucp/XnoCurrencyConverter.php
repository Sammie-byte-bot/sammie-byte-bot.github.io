<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use DhyabiNanoUcp\Nano\RawAmount;

/**
 * The default converter: quotes only checkouts whose currency is XNO, with no exchange rate involved. The total
 * is taken to 6 decimal places (a cart total is already rounded to the currency's precision) and converted to
 * raw as a decimal string, never through float arithmetic on raw.
 */
final class XnoCurrencyConverter implements AmountToRawConverter
{
    public function toRaw(float $amount, string $currency): ?string
    {
        if ('XNO' !== strtoupper($currency) || !is_finite($amount) || $amount <= 0) {
            return null;
        }
        $raw = RawAmount::fromXnoDecimal(rtrim(rtrim(sprintf('%.6F', $amount), '0'), '.'));

        return RawAmount::isPositive($raw) ? $raw : null;
    }
}
