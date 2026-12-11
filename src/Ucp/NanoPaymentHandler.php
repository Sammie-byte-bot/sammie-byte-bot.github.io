<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\Store\CreditStore;
use DhyabiNanoUcp\Nano\Store\QuoteStore;
use Ucp\Sdk\Contract\PaymentHandlerInterface;
use Ucp\Sdk\Exception\ValidationException;
use Ucp\Sdk\Model\Checkout\PaymentInstrument;
use Ucp\Sdk\Model\Profile\PaymentHandlerDescriptor;
use Ucp\Sdk\Model\RequestContext;

/**
 * The `io.github.dhyabi2.nano` UCP payment handler: pay by one confirmed Nano (XNO) send block.
 *
 * Tagged `ucp_sdk.payment_handler`, it is listed in `/.well-known/ucp` `payment_handlers`, and Shopware's
 * Agentic Commerce plugin calls {@see prepareInstrument()} when an agent selects it or completes a checkout
 * with it. That call verifies the block with {@see NanoBlockVerifier} against the quote THIS business issued
 * for the checkout, with its own node, and returns the plugin's "Nano (XNO)" payment method only when the
 * block is credited. Every refusal is a {@see ValidationException}, which the plugin answers as
 * `payment_failed` without placing an order.
 */
final class NanoPaymentHandler implements PaymentHandlerInterface
{
    public const ID = 'io.github.dhyabi2.nano';
    public const VERSION = '2026-11-20';
    public const SPEC_URL = 'https://dhyabi2.github.io/ucp/nano-handler/README.md';
    public const SCHEMA_URL = 'https://dhyabi2.github.io/ucp/nano-handler/schema.json';
    public const INSTRUMENT_SCHEMA_URL = 'https://dhyabi2.github.io/ucp/nano-handler/instrument.json';
    public const CREDENTIAL_SCHEMA_URL = 'https://dhyabi2.github.io/ucp/nano-handler/credential.json';

    public function __construct(
        private readonly string $paymentMethodId,
        private readonly NanoConfigProvider $configProvider,
        private readonly CheckoutIdResolver $checkoutIdResolver,
        private readonly QuoteStore $quoteStore,
        private readonly CreditStore $creditStore,
        private readonly RpcClientFactory $rpcClientFactory,
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function describe(RequestContext $context): PaymentHandlerDescriptor
    {
        return new PaymentHandlerDescriptor(
            id: self::ID,
            name: self::ID,
            version: self::VERSION,
            specUrl: self::SPEC_URL,
            configSchema: self::SCHEMA_URL,
            instrumentSchemas: [self::INSTRUMENT_SCHEMA_URL],
            config: $this->configProvider->get()->businessConfig(),
        );
    }

    /**
     * @return array{paymentMethodId: string, token: string}
     *
     * @throws ValidationException when the block does not pay this checkout's quote, or cannot be checked
     */
    public function prepareInstrument(PaymentInstrument $instrument, RequestContext $context): array
    {
        $config = $this->configProvider->get();
        if (!$config->isUsable()) {
            throw self::refusal('Nano payments are not configured for this shop.', 'not_configured', 'unrecoverable');
        }

        $verifier = new NanoBlockVerifier(self::ID, $config->payTo, $this->rpcClientFactory->create($config->nodeUrl), $this->creditStore);
        $instrumentData = [
            'handler_id' => $instrument->handlerId,
            'type' => $instrument->type,
            'credential' => $instrument->credential,
        ];

        // Rule 1 first, with no I/O, as the reference processor does.
        $shapeRefusal = $verifier->checkInstrument($instrumentData);
        if (null !== $shapeRefusal) {
            throw self::refusal((string) $shapeRefusal->content(), (string) $shapeRefusal->reason, (string) $shapeRefusal->severity());
        }

        $checkoutId = $this->checkoutIdResolver->resolve($context);
        if (null === $checkoutId || '' === $checkoutId) {
            throw self::refusal('Nano payment could not be bound to a checkout; retry through the checkout endpoint.', 'no_checkout', 'recoverable');
        }

        // The quote is the business's own record. pay_to and amount are never read from the request.
        $quote = $this->quoteStore->get($checkoutId);
        if (null === $quote) {
            throw self::refusal('No Nano quote was issued for this checkout; read the checkout for its Nano total first.', 'no_quote', 'requires_buyer_input');
        }

        $result = $verifier->verify($checkoutId, $instrumentData, $quote);
        if (!$result->isSuccess()) {
            throw self::refusal((string) $result->content(), (string) $result->reason, (string) $result->severity());
        }

        return [
            'paymentMethodId' => $this->paymentMethodId,
            'token' => (string) $result->toArray()['block_hash'],
        ];
    }

    public function supportsTokenization(): bool
    {
        return false;
    }

    public function tokenize(PaymentInstrument $instrument, RequestContext $context): ?array
    {
        return null;
    }

    /**
     * The message is the specification's `content`; reason and severity travel as violations, because the SDK's
     * ValidationException carries no severity of its own.
     */
    private static function refusal(string $content, string $reason, string $severity): ValidationException
    {
        return new ValidationException($content, ['reason:'.$reason, 'severity:'.$severity]);
    }
}
