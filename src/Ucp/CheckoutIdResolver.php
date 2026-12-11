<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use Ucp\Sdk\Model\RequestContext;

/**
 * `PaymentHandlerInterface::prepareInstrument()` receives no checkout id, but the quote and the credit are bound
 * to one. This finds the id of the checkout the current UCP operation acts on, or null when it cannot be told
 * (the handler then refuses: it never guesses).
 */
interface CheckoutIdResolver
{
    public function resolve(RequestContext $context): ?string;
}
