<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Ucp;

use DhyabiNanoUcp\Nano\QuoteFactory;
use DhyabiNanoUcp\Nano\Rpc\NanoRpcClient;
use DhyabiNanoUcp\Nano\Rpc\NodeUnavailable;
use DhyabiNanoUcp\Nano\Store\InMemoryCreditStore;
use DhyabiNanoUcp\Nano\Store\InMemoryQuoteStore;
use DhyabiNanoUcp\Tests\FakeNode;
use DhyabiNanoUcp\Tests\Fixtures;
use DhyabiNanoUcp\Ucp\CheckoutIdResolver;
use DhyabiNanoUcp\Ucp\NanoConfigProvider;
use DhyabiNanoUcp\Ucp\NanoHandlerConfig;
use DhyabiNanoUcp\Ucp\NanoPaymentHandler;
use DhyabiNanoUcp\Ucp\RpcClientFactory;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Contract\PaymentHandlerInterface;
use Ucp\Sdk\Exception\ValidationException;
use Ucp\Sdk\Model\Checkout\PaymentInstrument;
use Ucp\Sdk\Model\RequestContext;

final class NanoPaymentHandlerTest extends TestCase
{
    public const PAYMENT_METHOD_ID = '0f6f2b0ac7a54c3c9d6c1e5b8a4d2e71';
    private const NODE_URL = 'http://127.0.0.1:7076';

    private InMemoryQuoteStore $quotes;
    private InMemoryCreditStore $credits;
    private ?string $checkoutId = 'chk_1';
    private NanoRpcClient $node;
    private NanoHandlerConfig $config;
    /** @var list<string> */
    private array $nodeUrlsUsed = [];

    protected function setUp(): void
    {
        $this->quotes = new InMemoryQuoteStore();
        $this->credits = new InMemoryCreditStore();
        $this->node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $this->config = new NanoHandlerConfig(Fixtures::cfg()['pay_to'], self::NODE_URL);
        $this->quotes->save(QuoteFactory::make('chk_1', Fixtures::cfg()['amount_raw'], Fixtures::EXPIRES));
    }

    private function handler(): NanoPaymentHandler
    {
        $test = $this;

        return new NanoPaymentHandler(
            self::PAYMENT_METHOD_ID,
            new class($test) implements NanoConfigProvider {
                public function __construct(private readonly NanoPaymentHandlerTest $test)
                {
                }

                public function get(): NanoHandlerConfig
                {
                    return $this->test->currentConfig();
                }
            },
            new class($test) implements CheckoutIdResolver {
                public function __construct(private readonly NanoPaymentHandlerTest $test)
                {
                }

                public function resolve(RequestContext $context): ?string
                {
                    return $this->test->currentCheckoutId();
                }
            },
            $this->quotes,
            $this->credits,
            new class($test) extends RpcClientFactory {
                public function __construct(private readonly NanoPaymentHandlerTest $test)
                {
                }

                public function create(string $nodeUrl): NanoRpcClient
                {
                    return $this->test->nodeFor($nodeUrl);
                }
            },
        );
    }

    public function currentConfig(): NanoHandlerConfig
    {
        return $this->config;
    }

    public function currentCheckoutId(): ?string
    {
        return $this->checkoutId;
    }

    public function nodeFor(string $nodeUrl): NanoRpcClient
    {
        $this->nodeUrlsUsed[] = $nodeUrl;

        return $this->node;
    }

    /**
     * @param array<string, mixed> $credential
     */
    private static function instrument(array $credential = [], string $handlerId = NanoPaymentHandler::ID, string $type = 'nano_block'): PaymentInstrument
    {
        return new PaymentInstrument($type, $handlerId, $credential + ['type' => 'nano_send_block', 'block_hash' => Fixtures::hash()]);
    }

    private static function context(): RequestContext
    {
        return new RequestContext('shop.example');
    }

    private function assertRefused(PaymentInstrument $instrument, string $reason, string $severity, ?string $content = null): void
    {
        try {
            $this->handler()->prepareInstrument($instrument, self::context());
            self::fail('expected a refusal: '.$reason);
        } catch (ValidationException $exception) {
            self::assertSame(['reason:'.$reason, 'severity:'.$severity], $exception->getViolations());
            if (null !== $content) {
                self::assertSame($content, $exception->getMessage());
            }
        }
    }

    public function testImplementsTheSdkContract(): void
    {
        self::assertInstanceOf(PaymentHandlerInterface::class, $this->handler());
        self::assertSame('io.github.dhyabi2.nano', $this->handler()->id());
        self::assertFalse($this->handler()->supportsTokenization());
        self::assertNull($this->handler()->tokenize(self::instrument(), self::context()));
    }

    public function testDescribeAdvertisesSpecSchemaAndBusinessConfigButNeverTheNode(): void
    {
        $descriptor = $this->handler()->describe(self::context())->toArray();
        self::assertSame([
            'id' => 'io.github.dhyabi2.nano',
            'name' => 'io.github.dhyabi2.nano',
            'version' => '2026-11-20',
            'spec' => 'https://dhyabi2.github.io/ucp/nano-handler/README.md',
            'config_schema' => 'https://dhyabi2.github.io/ucp/nano-handler/schema.json',
            'instrument_schemas' => ['https://dhyabi2.github.io/ucp/nano-handler/instrument.json'],
            'config' => [
                'network' => 'nano:mainnet',
                'pay_to' => Fixtures::cfg()['pay_to'],
                'min_confirmation' => 'confirmed',
                'quote_ttl_seconds' => 900,
            ],
        ], $descriptor);
        self::assertStringNotContainsString('7076', json_encode($descriptor, \JSON_THROW_ON_ERROR));
    }

    public function testConfirmedSendReturnsPaymentMethodAndBlockHash(): void
    {
        $prepared = $this->handler()->prepareInstrument(self::instrument(), self::context());
        self::assertSame(['paymentMethodId' => self::PAYMENT_METHOD_ID, 'token' => Fixtures::hash()], $prepared);
        self::assertSame(1, $this->credits->count());
        self::assertSame([self::NODE_URL], $this->nodeUrlsUsed, 'only the configured node is used');
    }

    public function testSecondCallForSameCheckoutIsIdempotent(): void
    {
        $first = $this->handler()->prepareInstrument(self::instrument(), self::context());
        $second = $this->handler()->prepareInstrument(self::instrument(), self::context());
        self::assertSame($first, $second);
        self::assertSame(1, $this->node->calls);
    }

    public function testPayToAndAmountInTheRequestAreIgnored(): void
    {
        // A credential that names another account and another amount changes nothing: the quote and pay_to are
        // the business's own. The block still has to pay the business's quote exactly.
        $prepared = $this->handler()->prepareInstrument(self::instrument([
            'pay_to' => Fixtures::cfg()['other'],
            'amount_raw' => '1',
            'node_url' => 'http://attacker.example/',
        ]), self::context());
        self::assertSame(Fixtures::hash(), $prepared['token']);
        self::assertSame([self::NODE_URL], $this->nodeUrlsUsed);

        $this->node = new FakeNode(Fixtures::withBlock(['amount' => '1']));
        $this->checkoutId = 'chk_2';
        $this->quotes->save(QuoteFactory::make('chk_2', '5000000000000000000000000000', Fixtures::EXPIRES));
        $this->credits = new InMemoryCreditStore();
        $this->assertRefused(self::instrument(['amount_raw' => '1']), 'wrong_amount', 'requires_buyer_input');
    }

    public function testUnconfirmedRefused(): void
    {
        $this->node = new FakeNode(Fixtures::load('blocks_info_send_unconfirmed.json'));
        $this->assertRefused(self::instrument(), 'not_confirmed', 'recoverable', 'Nano block is not confirmed yet; retry.');
        self::assertSame(0, $this->credits->count());
    }

    public function testReceiveBlockRefused(): void
    {
        $this->node = new FakeNode(Fixtures::load('blocks_info_receive.json'));
        $this->assertRefused(self::instrument(['block_hash' => Fixtures::cfg()['hash_receive']]), 'wrong_destination', 'requires_buyer_input');
    }

    public function testWrongDestinationRefused(): void
    {
        $contents = Fixtures::load('blocks_info_send_confirmed.json')['blocks'][Fixtures::hash()]['contents'];
        $this->node = new FakeNode(Fixtures::withBlock(['contents' => array_merge($contents, ['link_as_account' => Fixtures::cfg()['other']])]));
        $this->assertRefused(self::instrument(), 'wrong_destination', 'requires_buyer_input', "Nano block does not pay this business's account.");
    }

    public function testWrongAmountRefused(): void
    {
        $this->node = new FakeNode(Fixtures::withBlock(['amount' => '3000000000000000000000000001']));
        $this->assertRefused(self::instrument(), 'wrong_amount', 'requires_buyer_input', 'Nano block amount does not match the quote exactly.');
    }

    public function testExpiredRefused(): void
    {
        $this->quotes->save(QuoteFactory::make('chk_1', Fixtures::cfg()['amount_raw'], '2026-11-18T11:05:39Z'));
        $this->assertRefused(self::instrument(), 'expired', 'requires_buyer_input', 'Nano quote expired; request a new checkout total.');
    }

    public function testReusedHashRefused(): void
    {
        $this->handler()->prepareInstrument(self::instrument(), self::context());
        $this->checkoutId = 'chk_2';
        $this->quotes->save(QuoteFactory::make('chk_2', Fixtures::cfg()['amount_raw'], Fixtures::EXPIRES));
        $this->assertRefused(self::instrument(), 'replay', 'unrecoverable', 'Nano block was already used for another checkout.');
    }

    public function testNodeNotFoundRefused(): void
    {
        $this->node = new FakeNode(Fixtures::load('blocks_info_not_found.json'));
        $this->assertRefused(self::instrument(['block_hash' => Fixtures::cfg()['hash_missing']]), 'not_confirmed', 'recoverable');
    }

    public function testNodeDownRefused(): void
    {
        $this->node = new FakeNode(null, new NodeUnavailable('connection refused'));
        $this->assertRefused(self::instrument(), 'node_unavailable', 'recoverable', 'Payment could not be checked right now; retry.');
    }

    public function testBadHashAndForeignInstrumentRefusedWithoutIo(): void
    {
        $this->assertRefused(self::instrument(['block_hash' => strtolower(Fixtures::hash())]), 'bad_hash', 'recoverable');
        $this->assertRefused(new PaymentInstrument('nano_block', NanoPaymentHandler::ID, []), 'bad_hash', 'recoverable');
        $this->assertRefused(self::instrument([], 'com.shopware.invoice'), 'unknown_handler', 'recoverable');
        $this->assertRefused(self::instrument([], NanoPaymentHandler::ID, 'card'), 'unknown_handler', 'recoverable');
        self::assertSame(0, $this->node->calls);
    }

    public function testUnknownCheckoutRefused(): void
    {
        $this->checkoutId = null;
        $this->assertRefused(self::instrument(), 'no_checkout', 'recoverable');
        self::assertSame(0, $this->node->calls);
    }

    public function testCheckoutWithoutQuoteRefused(): void
    {
        $this->checkoutId = 'chk_without_quote';
        $this->assertRefused(self::instrument(), 'no_quote', 'requires_buyer_input');
        self::assertSame(0, $this->node->calls);
    }

    public function testUnconfiguredShopRefusesEverything(): void
    {
        foreach ([
            new NanoHandlerConfig('', self::NODE_URL),
            new NanoHandlerConfig('nano_16aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46ajbtsyew73', self::NODE_URL),
            new NanoHandlerConfig(Fixtures::cfg()['pay_to'], ''),
            new NanoHandlerConfig(Fixtures::cfg()['pay_to'], 'file:///tmp/x'),
        ] as $config) {
            $this->config = $config;
            $this->assertRefused(self::instrument(), 'not_configured', 'unrecoverable');
        }
        self::assertSame(0, $this->node->calls);
    }
}
