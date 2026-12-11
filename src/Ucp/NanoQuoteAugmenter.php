<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use DhyabiNanoUcp\Nano\Clock;
use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\Quote;
use DhyabiNanoUcp\Nano\QuoteFactory;
use DhyabiNanoUcp\Nano\Store\QuoteStore;
use Ucp\Sdk\Contract\CheckoutResponseAugmenterInterface;
use Ucp\Sdk\Enum\CheckoutStatus;
use Ucp\Sdk\Model\Checkout\Checkout;
use Ucp\Sdk\Model\Common\Money;
use Ucp\Sdk\Model\RequestContext;

/**
 * Issues the business's quote for a checkout and shows it to the agent.
 *
 * The handler specification puts the quote in the handler's `response_config`. The UCP PHP SDK 0.0.10 builds
 * the response `ucp.payment_handlers` from the negotiated profile entries, with no per-checkout hook, so the same
 * object (business config + `amount_raw`, `quote_id`, `expires_at`) is published on the checkout under the
 * handler's name, `io.github.dhyabi2.nano`. Checkout allows additional properties.
 *
 * A quote is kept while it is open and the checkout total is unchanged; it is replaced when the total changes or
 * once it has expired.
 */
final class NanoQuoteAugmenter implements CheckoutResponseAugmenterInterface
{
    public function __construct(
        private readonly NanoConfigProvider $configProvider,
        private readonly QuoteStore $quoteStore,
        private readonly AmountToRawConverter $converter,
        private readonly Clock $clock,
    ) {
    }

    public function augment(Checkout $checkout, RequestContext $context): Checkout
    {
        if (\in_array($checkout->status, [CheckoutStatus::Completed, CheckoutStatus::Canceled], true) || '' === $checkout->id) {
            return $checkout;
        }
        $config = $this->configProvider->get();
        if (!$config->isUsable()) {
            return $checkout;
        }
        $total = self::total($checkout);
        $baseAmountRaw = null === $total ? null : $this->converter->toRaw($total->amount, $checkout->currency);
        if (null === $baseAmountRaw) {
            return $checkout;
        }

        $quote = $this->currentQuote($checkout->id, $baseAmountRaw, $config->quoteTtlSeconds);

        return new Checkout(
            id: $checkout->id,
            status: $checkout->status,
            currency: $checkout->currency,
            lineItems: $checkout->lineItems,
            totals: $checkout->totals,
            messages: $checkout->messages,
            links: $checkout->links,
            buyer: $checkout->buyer,
            continueUrl: $checkout->continueUrl,
            expiresAt: $checkout->expiresAt,
            order: $checkout->order,
            extra: array_merge($checkout->extra, [
                NanoPaymentHandler::ID => array_merge($config->businessConfig(), $quote->toResponseConfig()),
            ]),
        );
    }

    private function currentQuote(string $checkoutId, string $baseAmountRaw, int $ttl): Quote
    {
        $now = $this->clock->now();
        $existing = $this->quoteStore->get($checkoutId);
        if (null !== $existing && $existing->baseAmountRaw === $baseAmountRaw && $existing->expiresAtTimestamp() > $now) {
            return $existing;
        }

        $quote = QuoteFactory::make(
            $checkoutId,
            $baseAmountRaw,
            QuoteFactory::formatTime($now + $ttl),
            $this->quoteStore->openAmounts($now, $checkoutId),
        );
        $this->quoteStore->save($quote);

        return $quote;
    }

    private static function total(Checkout $checkout): ?Money
    {
        foreach ($checkout->totals as $money) {
            if ('total' === $money->type) {
                return $money;
            }
        }

        return null;
    }
}
