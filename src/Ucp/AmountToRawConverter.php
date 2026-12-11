<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

/**
 * Turns a checkout total into the raw amount to quote. Null means "no Nano quote for this checkout"; the handler
 * then refuses a Nano instrument for it. Replace the service to quote fiat totals with a rate you trust.
 */
interface AmountToRawConverter
{
    public function toRaw(float $amount, string $currency): ?string;
}
