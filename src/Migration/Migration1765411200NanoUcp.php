<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * `dhyabi_nano_credit`: credited block hashes, the primary key (UNIQUE) refuses a second credit of one hash.
 * `dhyabi_nano_quote`: the business's quote per checkout.
 */
class Migration1765411200NanoUcp extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1765411200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `dhyabi_nano_credit` (
                `block_hash` CHAR(64) NOT NULL,
                `checkout_id` VARCHAR(255) NOT NULL,
                `result` JSON NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`block_hash`),
                KEY `idx.dhyabi_nano_credit.checkout_id` (`checkout_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `dhyabi_nano_quote` (
                `checkout_id` VARCHAR(255) NOT NULL,
                `amount_raw` VARCHAR(40) NOT NULL,
                `base_amount_raw` VARCHAR(40) NOT NULL,
                `amount_xno` VARCHAR(64) NOT NULL,
                `expires_at` VARCHAR(40) NOT NULL,
                `expires_ts` BIGINT NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`checkout_id`),
                KEY `idx.dhyabi_nano_quote.expires_ts` (`expires_ts`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
