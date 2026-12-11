<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

/**
 * Reads the handler configuration. It is shop-wide on purpose: the UCP profile is built without a sales
 * channel, so a per-channel `pay_to` would advertise one account and verify against another.
 */
interface NanoConfigProvider
{
    public function get(): NanoHandlerConfig;
}
