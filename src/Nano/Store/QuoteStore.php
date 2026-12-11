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
     * Amounts of quotes still open at `$now`, other than the quote of `$exceptCheckoutId`. A quote is open while it
     * is not past `expires_at` plus the grace period and no block has been credited to its checkout: a paid quote
     * is closed and must not push later quotes off their amount.
     *
     * @return list<string>
     */
    public function openAmounts(int $now, string $exceptCheckoutId): array;
}
