<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use DhyabiNanoUcp\Ucp\NanoConfigProvider;
use DhyabiNanoUcp\Ucp\NanoHandlerConfig;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/** Shop-wide (no sales channel) on purpose; see {@see NanoConfigProvider}. */
final class SystemConfigNanoConfigProvider implements NanoConfigProvider
{
    public const PREFIX = 'DhyabiNanoUcp.config.';

    public function __construct(
        private readonly SystemConfigService $systemConfig,
    ) {
    }

    public function get(): NanoHandlerConfig
    {
        $ttl = $this->systemConfig->get(self::PREFIX.'quoteTtlSeconds');

        return new NanoHandlerConfig(
            trim($this->systemConfig->getString(self::PREFIX.'payTo')),
            trim($this->systemConfig->getString(self::PREFIX.'nodeRpcUrl')),
            is_numeric($ttl) ? (int) $ttl : null,
            trim($this->systemConfig->getString(self::PREFIX.'minConfirmation')) ?: NanoHandlerConfig::MIN_CONFIRMATION,
        );
    }
}
