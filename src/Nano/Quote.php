<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * The business's own quote for one checkout: the exact amount in raw it will accept and until when. It is
 * issued and stored by the business; nothing in it is ever read from a platform or buyer request.
 */
final class Quote
{
    public function __construct(
        public readonly string $quoteId,
        public readonly string $amountRaw,
        public readonly string $amountXno,
        public readonly string $expiresAt,
        /** The amount asked for before it was made unique among open quotes; used to tell a changed cart. */
        public readonly string $baseAmountRaw,
    ) {
    }

    /** Unix time of `expires_at` (fractional seconds kept). */
    public function expiresAtTimestamp(): float
    {
        return (float) QuoteFactory::parseTime($this->expiresAt)->format('U.u');
    }

    /**
     * @return array{quote_id: string, amount_raw: string, amount_xno: string, expires_at: string}
     */
    public function toResponseConfig(): array
    {
        return [
            'quote_id' => $this->quoteId,
            'amount_raw' => $this->amountRaw,
            'amount_xno' => $this->amountXno,
            'expires_at' => $this->expiresAt,
        ];
    }
}
