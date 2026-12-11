<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Ucp;

use DhyabiNanoUcp\Nano\Clock;
use DhyabiNanoUcp\Nano\Rpc\NanoRpcClient;
use DhyabiNanoUcp\Nano\Store\InMemoryCreditStore;
use DhyabiNanoUcp\Nano\Store\InMemoryQuoteStore;
use DhyabiNanoUcp\Tests\FakeNode;
use DhyabiNanoUcp\Tests\Fixtures;
use DhyabiNanoUcp\Ucp\CheckoutIdResolver;
use DhyabiNanoUcp\Ucp\NanoConfigProvider;
use DhyabiNanoUcp\Ucp\NanoHandlerConfig;
use DhyabiNanoUcp\Ucp\NanoPaymentHandler;
use DhyabiNanoUcp\Ucp\NanoProfileContributor;
use DhyabiNanoUcp\Ucp\NanoQuoteAugmenter;
use DhyabiNanoUcp\Ucp\RpcClientFactory;
use DhyabiNanoUcp\Ucp\XnoCurrencyConverter;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\CheckoutStatus;
use Ucp\Sdk\Exception\ValidationException;
use Ucp\Sdk\Model\Checkout\Checkout;
use Ucp\Sdk\Model\Checkout\PaymentInstrument;
use Ucp\Sdk\Model\Common\Money;
use Ucp\Sdk\Model\Profile\PaymentHandlerDescriptor;
use Ucp\Sdk\Model\Profile\PlatformProfile;
use Ucp\Sdk\Model\Profile\ProfileBuildInput;
use Ucp\Sdk\Model\RequestContext;

final class QuoteAndProfileTest extends TestCase
{
    private const NOW = 1795000000 - 300; // five minutes before the fixture block

    private InMemoryQuoteStore $quotes;
    private int $now = self::NOW;
    private NanoHandlerConfig $config;

    protected function setUp(): void
    {
        $this->quotes = new InMemoryQuoteStore();
        $this->config = new NanoHandlerConfig(Fixtures::cfg()['pay_to'], 'http://127.0.0.1:7076');
    }

    private function configProvider(): NanoConfigProvider
    {
        $config = $this->config;

        return new class($config) implements NanoConfigProvider {
            public function __construct(private readonly NanoHandlerConfig $config)
            {
            }

            public function get(): NanoHandlerConfig
            {
                return $this->config;
            }
        };
    }

    private function augmenter(): NanoQuoteAugmenter
    {
        $test = $this;

        return new NanoQuoteAugmenter($this->configProvider(), $this->quotes, new XnoCurrencyConverter(), new class($test) implements Clock {
            public function __construct(private readonly QuoteAndProfileTest $test)
            {
            }

            public function now(): int
            {
                return $this->test->now();
            }
        });
    }

    public function now(): int
    {
        return $this->now;
    }

    private static function checkout(string $id, float $total, string $currency = 'XNO', CheckoutStatus $status = CheckoutStatus::ReadyForComplete): Checkout
    {
        return new Checkout($id, $status, $currency, [], [new Money('subtotal', $total, null, $currency), new Money('total', $total, null, $currency)]);
    }

    public function testXnoCheckoutGetsTheBusinessQuote(): void
    {
        $checkout = $this->augmenter()->augment(self::checkout('chk_1', 0.003), new RequestContext('shop.example'));
        self::assertSame([
            'network' => 'nano:mainnet',
            'pay_to' => Fixtures::cfg()['pay_to'],
            'min_confirmation' => 'confirmed',
            'quote_ttl_seconds' => 900,
            'quote_id' => 'chk_1',
            'amount_raw' => '3000000000000000000000000000',
            'amount_xno' => '0.003',
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', self::NOW + 900),
        ], $checkout->toArray()['io.github.dhyabi2.nano']);
        self::assertNotNull($this->quotes->get('chk_1'));
    }

    public function testOtherCurrenciesAndClosedCheckoutsGetNoQuote(): void
    {
        $augmenter = $this->augmenter();
        $eur = $augmenter->augment(self::checkout('chk_eur', 10.0, 'EUR'), new RequestContext('shop.example'));
        self::assertArrayNotHasKey('io.github.dhyabi2.nano', $eur->toArray());
        $done = $augmenter->augment(self::checkout('chk_done', 1.0, 'XNO', CheckoutStatus::Completed), new RequestContext('shop.example'));
        self::assertArrayNotHasKey('io.github.dhyabi2.nano', $done->toArray());
        self::assertNull($this->quotes->get('chk_eur'));
        self::assertNull($this->quotes->get('chk_done'));
    }

    public function testQuoteKeptWhileOpenReplacedWhenTotalChangesOrExpired(): void
    {
        $augmenter = $this->augmenter();
        $context = new RequestContext('shop.example');
        $first = $augmenter->augment(self::checkout('chk_1', 0.003), $context)->toArray()['io.github.dhyabi2.nano'];
        $this->now += 60;
        $same = $augmenter->augment(self::checkout('chk_1', 0.003), $context)->toArray()['io.github.dhyabi2.nano'];
        self::assertSame($first, $same, 'an open quote for an unchanged total is not reissued');

        $changed = $augmenter->augment(self::checkout('chk_1', 0.004), $context)->toArray()['io.github.dhyabi2.nano'];
        self::assertSame('4000000000000000000000000000', $changed['amount_raw']);

        $this->now += 1000;
        $renewed = $augmenter->augment(self::checkout('chk_1', 0.004), $context)->toArray()['io.github.dhyabi2.nano'];
        self::assertSame(gmdate('Y-m-d\TH:i:s\Z', $this->now + 900), $renewed['expires_at']);
    }

    public function testEqualTotalsGetDistinctAmounts(): void
    {
        $augmenter = $this->augmenter();
        $context = new RequestContext('shop.example');
        $a = $augmenter->augment(self::checkout('chk_a', 0.003), $context)->toArray()['io.github.dhyabi2.nano']['amount_raw'];
        $b = $augmenter->augment(self::checkout('chk_b', 0.003), $context)->toArray()['io.github.dhyabi2.nano']['amount_raw'];
        self::assertSame('3000000000000000000000000000', $a);
        self::assertSame('3000000000000000000000000001', $b);
    }

    /**
     * Found in the Shopware run: a paid quote stayed "open" for its TTL, so the next checkout with the same total
     * was quoted 1 raw higher and a reused block was refused as `wrong_amount` instead of `replay`.
     */
    public function testPaidQuoteNoLongerBlocksItsAmountSoReuseIsAReplay(): void
    {
        $credits = new InMemoryCreditStore();
        $this->quotes = new InMemoryQuoteStore($credits);
        $context = new RequestContext('shop.example');
        $this->augmenter()->augment(self::checkout('chk_a', 0.003), $context);
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $handler = $this->handlerFor('chk_a', $credits, $node);
        $handler->prepareInstrument(self::nanoInstrument(), $context);

        $b = $this->augmenter()->augment(self::checkout('chk_b', 0.003), $context)->toArray()['io.github.dhyabi2.nano'];
        self::assertSame('3000000000000000000000000000', $b['amount_raw'], 'a paid quote is closed');

        try {
            $this->handlerFor('chk_b', $credits, $node)->prepareInstrument(self::nanoInstrument(), $context);
            self::fail('a block credited to chk_a paid chk_b');
        } catch (ValidationException $exception) {
            self::assertSame(['reason:replay', 'severity:unrecoverable'], $exception->getViolations());
        }
    }

    private static function nanoInstrument(): PaymentInstrument
    {
        return new PaymentInstrument('nano_block', NanoPaymentHandler::ID, ['type' => 'nano_send_block', 'block_hash' => Fixtures::hash()]);
    }

    private function handlerFor(string $checkoutId, InMemoryCreditStore $credits, NanoRpcClient $node): NanoPaymentHandler
    {
        return new NanoPaymentHandler(
            '0f6f2b0ac7a54c3c9d6c1e5b8a4d2e71',
            $this->configProvider(),
            new class($checkoutId) implements CheckoutIdResolver {
                public function __construct(private readonly string $checkoutId)
                {
                }

                public function resolve(RequestContext $context): ?string
                {
                    return $this->checkoutId;
                }
            },
            $this->quotes,
            $credits,
            new class($node) extends RpcClientFactory {
                public function __construct(private readonly NanoRpcClient $node)
                {
                }

                public function create(string $nodeUrl): NanoRpcClient
                {
                    return $this->node;
                }
            },
        );
    }

    public function testQuotedCheckoutIsPaidEndToEnd(): void
    {
        $this->augmenter()->augment(self::checkout('chk_1', 0.003), new RequestContext('shop.example'));
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $handler = new NanoPaymentHandler(
            '0f6f2b0ac7a54c3c9d6c1e5b8a4d2e71',
            $this->configProvider(),
            new class implements CheckoutIdResolver {
                public function resolve(RequestContext $context): ?string
                {
                    return 'chk_1';
                }
            },
            $this->quotes,
            new InMemoryCreditStore(),
            new class($node) extends RpcClientFactory {
                public function __construct(private readonly NanoRpcClient $node)
                {
                }

                public function create(string $nodeUrl): NanoRpcClient
                {
                    return $this->node;
                }
            },
        );
        $prepared = $handler->prepareInstrument(
            new PaymentInstrument('nano_block', NanoPaymentHandler::ID, ['type' => 'nano_send_block', 'block_hash' => Fixtures::hash()]),
            new RequestContext('shop.example'),
        );
        self::assertSame(Fixtures::hash(), $prepared['token']);
    }

    public function testProfileDropsTheHandlerUntilConfigured(): void
    {
        $descriptor = new PaymentHandlerDescriptor(NanoPaymentHandler::ID, NanoPaymentHandler::ID, '2026-11-20', 'https://x', 'https://y', ['https://z']);
        $invoice = new PaymentHandlerDescriptor('com.shopware.invoice', 'com.shopware.invoice', '1', 'https://x', 'https://y', ['https://z']);
        $profile = new PlatformProfile('2026-08-25', [], [], [NanoPaymentHandler::ID => [$descriptor], 'com.shopware.invoice' => [$invoice]]);
        $input = new ProfileBuildInput('2026-08-25', 'https://shop.example');

        self::assertSame($profile, (new NanoProfileContributor($this->configProvider()))->contribute($profile, $input));

        $this->config = new NanoHandlerConfig('', 'http://127.0.0.1:7076');
        $dropped = (new NanoProfileContributor($this->configProvider()))->contribute($profile, $input);
        self::assertSame(['com.shopware.invoice'], array_keys($dropped->paymentHandlers));
    }

    /**
     * Port of `AuthorityBinding` in test_nano_handler.py: the declared schema URL's host, labels reversed, must
     * be the handler name or a label-aligned prefix of it.
     */
    public function testEveryAdvertisedSchemaUrlIsAuthorityBound(): void
    {
        $bound = static function (string $name, string $url): bool {
            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || !isset($parts['host']) || !str_contains($parts['host'], '.')) {
                return false;
            }
            $prefix = implode('.', array_reverse(explode('.', rtrim(strtolower($parts['host']), '.'))));

            return $name === $prefix || str_starts_with($name, $prefix.'.');
        };
        self::assertFalse($bound(NanoPaymentHandler::ID, 'https://raw.githubusercontent.com/dhyabi2/x/s.json'));
        foreach ([NanoPaymentHandler::SCHEMA_URL, NanoPaymentHandler::INSTRUMENT_SCHEMA_URL, NanoPaymentHandler::CREDENTIAL_SCHEMA_URL, NanoPaymentHandler::SPEC_URL] as $url) {
            self::assertTrue($bound(NanoPaymentHandler::ID, $url), $url);
        }
    }

    public function testConverterIsExactAndXnoOnly(): void
    {
        $converter = new XnoCurrencyConverter();
        self::assertSame('3000000000000000000000000000', $converter->toRaw(0.003, 'XNO'));
        self::assertSame('12'.str_repeat('0', 30), $converter->toRaw(12.0, 'xno'));
        self::assertSame('1234567000000000000000000000000', $converter->toRaw(1.234567, 'XNO'));
        self::assertNull($converter->toRaw(0.003, 'EUR'));
        self::assertNull($converter->toRaw(0.0, 'XNO'));
        self::assertNull($converter->toRaw(-1.0, 'XNO'));
    }
}
