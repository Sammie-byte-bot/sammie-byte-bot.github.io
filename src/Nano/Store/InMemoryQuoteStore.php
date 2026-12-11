<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Store;

use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\Quote;

/** For tests only. */
final class InMemoryQuoteStore implements QuoteStore
{
    /** @var array<string, Quote> */
    private array $quotes = [];

    public function __construct(
        private readonly ?InMemoryCreditStore $credits = null,
    ) {
    }

    public function get(string $checkoutId): ?Quote
    {
        return $this->quotes[$checkoutId] ?? null;
    }

    public function save(Quote $quote): void
    {
        $this->quotes[$quote->quoteId] = $quote;
    }

    public function openAmounts(int $now, string $exceptCheckoutId): array
    {
        $amounts = [];
        foreach ($this->quotes as $checkoutId => $quote) {
            if ((string) $checkoutId !== $exceptCheckoutId
                && $quote->expiresAtTimestamp() + NanoBlockVerifier::EXPIRY_GRACE_SECONDS >= $now
                && !($this->credits?->isCheckoutCredited((string) $checkoutId) ?? false)) {
                $amounts[] = $quote->amountRaw;
            }
        }

        return $amounts;
    }
}
