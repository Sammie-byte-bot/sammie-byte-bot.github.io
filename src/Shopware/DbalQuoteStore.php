<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\Quote;
use DhyabiNanoUcp\Nano\Store\QuoteStore;
use Doctrine\DBAL\Connection;

final class DbalQuoteStore implements QuoteStore
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function get(string $checkoutId): ?Quote
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `checkout_id`, `amount_raw`, `base_amount_raw`, `amount_xno`, `expires_at` FROM `dhyabi_nano_quote` WHERE `checkout_id` = :id',
            ['id' => $checkoutId],
        );
        if (false === $row) {
            return null;
        }

        return new Quote((string) $row['checkout_id'], (string) $row['amount_raw'], (string) $row['amount_xno'], (string) $row['expires_at'], (string) $row['base_amount_raw']);
    }

    public function save(Quote $quote): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `dhyabi_nano_quote` (`checkout_id`, `amount_raw`, `base_amount_raw`, `amount_xno`, `expires_at`, `expires_ts`, `created_at`)
             VALUES (:id, :amount, :base, :xno, :expires, :ts, :created)
             ON DUPLICATE KEY UPDATE `amount_raw` = VALUES(`amount_raw`), `base_amount_raw` = VALUES(`base_amount_raw`),
                 `amount_xno` = VALUES(`amount_xno`), `expires_at` = VALUES(`expires_at`), `expires_ts` = VALUES(`expires_ts`)',
            [
                'id' => $quote->quoteId,
                'amount' => $quote->amountRaw,
                'base' => $quote->baseAmountRaw,
                'xno' => $quote->amountXno,
                'expires' => $quote->expiresAt,
                'ts' => (int) floor($quote->expiresAtTimestamp()),
                'created' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
            ],
        );
    }

    public function openAmounts(int $now, string $exceptCheckoutId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT q.`amount_raw` FROM `dhyabi_nano_quote` q
             WHERE q.`expires_ts` + :grace >= :now AND q.`checkout_id` <> :id
               AND NOT EXISTS (SELECT 1 FROM `dhyabi_nano_credit` c WHERE c.`checkout_id` = q.`checkout_id`)',
            ['grace' => NanoBlockVerifier::EXPIRY_GRACE_SECONDS, 'now' => $now, 'id' => $exceptCheckoutId],
        ));
    }
}
