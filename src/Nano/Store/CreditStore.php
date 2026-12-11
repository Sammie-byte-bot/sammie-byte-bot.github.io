<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Store;

/**
 * Durable record of credited block hashes. A block hash is credited to one checkout, once ever; the store's
 * unique key must refuse a second credit of the same hash even under two concurrent requests.
 */
interface CreditStore
{
    public function get(string $blockHash): ?CreditRecord;

    /**
     * @param array<string, mixed> $result
     *
     * @return bool false when the hash is already credited (to this or any other checkout)
     */
    public function credit(string $blockHash, string $checkoutId, array $result): bool;
}
