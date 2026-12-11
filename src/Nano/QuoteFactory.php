<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * Port of `make_quote` in verify.py: if another open quote already asks for the same amount, the amount is
 * raised by 1 raw until it is unique, so a block can match one open quote only (Nano blocks carry no memo).
 */
final class QuoteFactory
{
    /**
     * @param iterable<string> $openAmountsRaw amounts of this business's other open quotes
     */
    public static function make(string $checkoutId, string $amountRaw, string $expiresAt, iterable $openAmountsRaw = []): Quote
    {
        if ('' === $checkoutId) {
            throw new \InvalidArgumentException('checkout id must not be empty');
        }
        if (!RawAmount::isDigits($amountRaw) || !RawAmount::isPositive($amountRaw)) {
            throw new \InvalidArgumentException('amount_raw must be a positive string of digits');
        }
        $taken = [];
        foreach ($openAmountsRaw as $open) {
            $taken[RawAmount::canonical($open)] = true;
        }
        $amount = RawAmount::canonical($amountRaw);
        while (isset($taken[$amount])) {
            $amount = RawAmount::addOne($amount);
        }
        self::parseTime($expiresAt);

        return new Quote($checkoutId, $amount, RawAmount::toXnoDisplay($amount), $expiresAt, RawAmount::canonical($amountRaw));
    }

    /**
     * RFC 3339 with an explicit offset or `Z`, as `_parse_time` in verify.py (a time without a zone is refused).
     */
    public static function parseTime(string $value): \DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}[Tt ]\d{2}:\d{2}:\d{2}(\.\d{1,6})?([Zz]|[+-]\d{2}:\d{2})$/D', $value)) {
            throw new \InvalidArgumentException('timestamp must be RFC 3339 and carry a time zone');
        }
        $parsed = \DateTimeImmutable::createFromFormat(
            str_contains($value, '.') ? 'Y-m-d\TH:i:s.uP' : 'Y-m-d\TH:i:sP',
            str_replace([' ', 't', 'z'], ['T', 'T', 'Z'], $value),
        );
        if (false === $parsed) {
            throw new \InvalidArgumentException('timestamp must be RFC 3339 and carry a time zone');
        }

        return $parsed;
    }

    public static function formatTime(int $unixSeconds): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $unixSeconds);
    }
}
