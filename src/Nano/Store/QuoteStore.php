<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Store;

use DhyabiNanoUcp\Nano\Quote;

/** The business's record `checkout id -> quote`. Only the business writes it. */
interface QuoteStore
{
    public function get(string $checkoutId): ?Quote;

    public function save(Quote $quote): void;

    /**
     * Amounts of quotes still open at `$now` (not past `expires_at` plus the grace period), other than the
     * quote of `$exceptCheckoutId`.
     *
     * @return list<string>
     */
    public function openAmounts(int $now, string $exceptCheckoutId): array;
}
