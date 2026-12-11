<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Store;

final class CreditRecord
{
    /**
     * @param array<string, mixed> $result
     */
    public function __construct(
        public readonly string $checkoutId,
        public readonly array $result,
    ) {
    }
}
