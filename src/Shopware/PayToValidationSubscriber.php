<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Shopware;

use DhyabiNanoUcp\Nano\NanoAccount;
use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigChangedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Refuses to save a `pay_to` that is not a checksum-valid `nano_` account. An address with one wrong character
 * still matches the pattern and would send buyers' money to an account nobody holds.
 *
 * SystemConfigService writes with plain SQL (no DAL write validation), but dispatches
 * BeforeSystemConfigChangedEvent per key before anything is written (6.5.8 to 6.7), so throwing here aborts
 * the save. The handler also refuses at runtime whatever is stored (fail closed).
 */
final class PayToValidationSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [BeforeSystemConfigChangedEvent::class => 'validate'];
    }

    public function validate(BeforeSystemConfigChangedEvent $event): void
    {
        if (SystemConfigNanoConfigProvider::PREFIX.'payTo' !== $event->getKey()) {
            return;
        }
        $value = $event->getValue();
        if (null === $value || '' === $value) {
            return; // clearing the field takes the handler out of the profile
        }
        if (!\is_string($value) || !str_starts_with(trim($value), 'nano_') || !NanoAccount::isValid(trim($value))) {
            throw new InvalidPayToException();
        }
        $event->setValue(trim($value));
    }
}
