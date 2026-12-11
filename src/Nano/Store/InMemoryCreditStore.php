<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Store;

/** For tests only: it does not survive a restart, so it must never back a live shop. */
final class InMemoryCreditStore implements CreditStore
{
    /** @var array<string, CreditRecord> */
    private array $rows = [];

    public function get(string $blockHash): ?CreditRecord
    {
        return $this->rows[$blockHash] ?? null;
    }

    public function credit(string $blockHash, string $checkoutId, array $result): bool
    {
        if (isset($this->rows[$blockHash])) {
            return false;
        }
        // Round-trip through JSON so a test sees what a durable store would hand back.
        $this->rows[$blockHash] = new CreditRecord($checkoutId, json_decode(json_encode($result, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));

        return true;
    }

    public function isCheckoutCredited(string $checkoutId): bool
    {
        foreach ($this->rows as $row) {
            if ($row->checkoutId === $checkoutId) {
                return true;
            }
        }

        return false;
    }

    public function count(): int
    {
        return \count($this->rows);
    }
}
