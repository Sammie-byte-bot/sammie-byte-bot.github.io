<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use DhyabiNanoUcp\Nano\NanoAccount;

/**
 * The business's configuration of the handler. `nodeUrl` is private: it is used to read blocks and is never
 * advertised.
 */
final class NanoHandlerConfig
{
    public const MIN_CONFIRMATION = 'confirmed';
    public const DEFAULT_QUOTE_TTL = 900;

    public readonly int $quoteTtlSeconds;

    public function __construct(
        public readonly string $payTo,
        public readonly string $nodeUrl,
        ?int $quoteTtlSeconds = null,
        public readonly string $minConfirmation = self::MIN_CONFIRMATION,
    ) {
        // Schema: integer 60..86400, default 900. Out of range falls back to the default rather than advertising
        // a value the handler schema refuses.
        $ttl = $quoteTtlSeconds ?? self::DEFAULT_QUOTE_TTL;
        $this->quoteTtlSeconds = ($ttl >= 60 && $ttl <= 86400) ? $ttl : self::DEFAULT_QUOTE_TTL;
    }

    /** Usable only with a checksum-valid `nano_` pay_to, an http(s) node URL and `min_confirmation: confirmed`. */
    public function isUsable(): bool
    {
        $scheme = strtolower((string) parse_url($this->nodeUrl, \PHP_URL_SCHEME));

        return str_starts_with($this->payTo, 'nano_')
            && NanoAccount::isValid($this->payTo)
            && \in_array($scheme, ['http', 'https'], true)
            && self::MIN_CONFIRMATION === $this->minConfirmation;
    }

    /**
     * The handler's `business_config` (handler schema): never the node URL.
     *
     * @return array{network: string, pay_to: string, min_confirmation: string, quote_ttl_seconds: int}
     */
    public function businessConfig(): array
    {
        return [
            'network' => 'nano:mainnet',
            'pay_to' => $this->payTo,
            'min_confirmation' => $this->minConfirmation,
            'quote_ttl_seconds' => $this->quoteTtlSeconds,
        ];
    }
}
