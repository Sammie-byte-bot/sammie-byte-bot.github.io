<?php

declare(strict_types=1);

namespace DhyabiNanoUcp;

use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\DefaultPayment;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Util\PluginIdProvider;

/**
 * Companion plugin of shopware/agentic-commerce: registers the UCP payment handler `io.github.dhyabi2.nano`
 * and the Shopware payment method it resolves to.
 *
 * The payment method runs Shopware's DefaultPayment handler: the order transaction stays `open`, as for
 * prepayment. The UCP handler has already verified and credited the block before the order is placed (see
 * `dhyabi_nano_credit`); moving the transaction to `paid` is left to the merchant's own process.
 *
 * Uninstall only deactivates the payment method and keeps both tables, even without "keep user data": the
 * credit table is the replay protection, and dropping it would let a credited block pay again.
 */
class DhyabiNanoUcp extends Plugin
{
    /** Fixed id, so the UCP handler can return it without a lookup. */
    public const PAYMENT_METHOD_ID = '0f6f2b0ac7a54c3c9d6c1e5b8a4d2e71';
    public const PAYMENT_METHOD_TECHNICAL_NAME = 'payment_dhyabi_nano_xno';

    public function install(InstallContext $installContext): void
    {
        $this->upsertPaymentMethod($installContext->getContext(), false);
    }

    public function activate(ActivateContext $activateContext): void
    {
        $this->upsertPaymentMethod($activateContext->getContext(), true);
    }

    public function deactivate(DeactivateContext $deactivateContext): void
    {
        $this->setPaymentMethodActive(false, $deactivateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        $this->setPaymentMethodActive(false, $uninstallContext->getContext());
    }

    private function upsertPaymentMethod(Context $context, bool $active): void
    {
        /** @var PluginIdProvider $pluginIdProvider */
        $pluginIdProvider = $this->container->get(PluginIdProvider::class);

        $this->paymentMethodRepository()->upsert([[
            'id' => self::PAYMENT_METHOD_ID,
            'handlerIdentifier' => DefaultPayment::class,
            'technicalName' => self::PAYMENT_METHOD_TECHNICAL_NAME,
            'name' => 'Nano (XNO)',
            'description' => 'Pay by one confirmed Nano (XNO) send block for the exact quoted amount (UCP handler io.github.dhyabi2.nano).',
            'pluginId' => $pluginIdProvider->getPluginIdByBaseClass(static::class, $context),
            'afterOrderEnabled' => false,
            'active' => $active,
        ]], $context);
    }

    private function setPaymentMethodActive(bool $active, Context $context): void
    {
        $this->paymentMethodRepository()->upsert([[
            'id' => self::PAYMENT_METHOD_ID,
            'active' => $active,
        ]], $context);
    }

    private function paymentMethodRepository(): EntityRepository
    {
        /** @var EntityRepository $repository */
        $repository = $this->container->get('payment_method.repository');

        return $repository;
    }
}
