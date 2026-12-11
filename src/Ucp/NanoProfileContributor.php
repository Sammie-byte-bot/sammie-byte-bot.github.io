<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use Ucp\Sdk\Contract\ProfileContributorInterface;
use Ucp\Sdk\Model\Profile\PlatformProfile;
use Ucp\Sdk\Model\Profile\ProfileBuildInput;

/**
 * Leaves `io.github.dhyabi2.nano` out of `/.well-known/ucp` while the shop has no usable configuration (no
 * checksum-valid pay_to or no node URL), so the profile never advertises a handler that would refuse every
 * payment.
 */
final class NanoProfileContributor implements ProfileContributorInterface
{
    public function __construct(
        private readonly NanoConfigProvider $configProvider,
    ) {
    }

    public function contribute(PlatformProfile $profile, ProfileBuildInput $input): PlatformProfile
    {
        if ($this->configProvider->get()->isUsable() || !isset($profile->paymentHandlers[NanoPaymentHandler::ID])) {
            return $profile;
        }

        $paymentHandlers = $profile->paymentHandlers;
        unset($paymentHandlers[NanoPaymentHandler::ID]);

        return new PlatformProfile(
            version: $profile->version,
            services: $profile->services,
            capabilities: $profile->capabilities,
            paymentHandlers: $paymentHandlers,
            signingKeys: $profile->signingKeys,
            supportedVersions: $profile->supportedVersions,
        );
    }
}
