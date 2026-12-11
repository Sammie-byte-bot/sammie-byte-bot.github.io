<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use DhyabiNanoUcp\Nano\Store\CreditRecord;
use DhyabiNanoUcp\Nano\Store\CreditStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** The durable credit store: `dhyabi_nano_credit`, primary key on the block hash. */
final class DbalCreditStore implements CreditStore
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function get(string $blockHash): ?CreditRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `checkout_id`, `result` FROM `dhyabi_nano_credit` WHERE `block_hash` = :hash',
            ['hash' => $blockHash],
        );
        if (false === $row) {
            return null;
        }

        return new CreditRecord((string) $row['checkout_id'], json_decode((string) $row['result'], true, 512, \JSON_THROW_ON_ERROR));
    }

    public function credit(string $blockHash, string $checkoutId, array $result): bool
    {
        try {
            $this->connection->insert('dhyabi_nano_credit', [
                'block_hash' => $blockHash,
                'checkout_id' => $checkoutId,
                'result' => json_encode($result, \JSON_THROW_ON_ERROR),
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
