<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Nano;

use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\Quote;
use DhyabiNanoUcp\Nano\QuoteFactory;
use DhyabiNanoUcp\Nano\RawAmount;
use DhyabiNanoUcp\Nano\Rpc\NodeUnavailable;
use DhyabiNanoUcp\Nano\Store\InMemoryCreditStore;
use DhyabiNanoUcp\Nano\VerificationResult;
use DhyabiNanoUcp\Tests\FakeNode;
use DhyabiNanoUcp\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * Port of T03..T10 and `Quotes` of the-unowned-rail `ucp/nano-handler/tests/test_nano_handler.py`, against the
 * same recorded node answers. No network: the node is a {@see FakeNode}.
 */
final class NanoBlockVerifierTest extends TestCase
{
    private InMemoryCreditStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryCreditStore();
    }

    private function verifier(FakeNode $node, ?InMemoryCreditStore $store = null): NanoBlockVerifier
    {
        return new NanoBlockVerifier('io.github.dhyabi2.nano', Fixtures::cfg()['pay_to'], $node, $store ?? $this->store);
    }

    private function quote(string $checkoutId = 'chk_1', ?string $amountRaw = null, string $expiresAt = Fixtures::EXPIRES): Quote
    {
        return QuoteFactory::make($checkoutId, $amountRaw ?? Fixtures::cfg()['amount_raw'], $expiresAt);
    }

    private static function assertFailed(VerificationResult $result, string $reason, string $severity): void
    {
        $array = $result->toArray();
        self::assertSame('failed', $array['status']);
        self::assertSame($reason, $array['reason']);
        self::assertSame('error', $array['messages'][0]['type']);
        self::assertSame('payment_failed', $array['messages'][0]['code']);
        self::assertSame($severity, $array['messages'][0]['severity']);
    }

    // T03
    public function testConfirmedExactSendSucceeds(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $result = $this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote());
        self::assertSame([
            'status' => 'succeeded',
            'network' => 'nano:mainnet',
            'block_hash' => Fixtures::hash(),
            'amount_raw' => Fixtures::cfg()['amount_raw'],
            'payer' => Fixtures::cfg()['payer'],
        ], $result->toArray());
        self::assertSame(1, $this->store->count());
        self::assertSame(['action' => 'blocks_info', 'hashes' => [Fixtures::hash()], 'json_block' => 'true', 'source' => 'true'], $node->payloads[0]);
    }

    // T04
    public function testSameBlockSameCheckoutReturnsSameResult(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $verifier = $this->verifier($node);
        $first = $verifier->verify('chk_1', Fixtures::instrument(), $this->quote());
        $second = $verifier->verify('chk_1', Fixtures::instrument(), $this->quote());
        self::assertSame($first->toArray(), $second->toArray());
        self::assertSame(1, $this->store->count());
        self::assertSame(1, $node->calls);
    }

    // T05
    public function testReusedHashOnOtherCheckoutIsUnrecoverable(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $verifier = $this->verifier($node);
        self::assertTrue($verifier->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1'))->isSuccess());
        self::assertFailed($verifier->verify('chk_2', Fixtures::instrument(), $this->quote('chk_2')), 'replay', 'unrecoverable');
        self::assertSame(1, $this->store->count());
    }

    public function testReplayRefusedByAFreshVerifierOnTheSameStore(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1'));
        // A new process opens the same durable store.
        self::assertFailed($this->verifier($node)->verify('chk_2', Fixtures::instrument(), $this->quote('chk_2')), 'replay', 'unrecoverable');
        self::assertTrue($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1'))->isSuccess());
    }

    // T06
    public function testOneRawMoreOrLessRefused(): void
    {
        $amount = Fixtures::cfg()['amount_raw'];
        $less = '2999999999999999999999999999';
        foreach ([RawAmount::addOne($amount), $less] as $sent) {
            $node = new FakeNode(Fixtures::withBlock(['amount' => $sent]));
            self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_amount', 'requires_buyer_input');
        }
        self::assertSame(0, $this->store->count());
    }

    // T07
    public function testOneXnoPlusOneRaw(): void
    {
        $oneXno = '1'.str_repeat('0', 30);
        $big = RawAmount::addOne($oneXno);
        self::assertSame('1000000000000000000000000000001', $big);
        $ok = $this->verifier(new FakeNode(Fixtures::withBlock(['amount' => $big])))->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1', $big));
        self::assertTrue($ok->isSuccess());
        self::assertSame($big, $ok->toArray()['amount_raw']);

        $refused = $this->verifier(new FakeNode(Fixtures::withBlock(['amount' => $oneXno])), new InMemoryCreditStore())
            ->verify('chk_9', Fixtures::instrument(), $this->quote('chk_9', $big));
        self::assertFailed($refused, 'wrong_amount', 'requires_buyer_input');
    }

    public function testNumericJsonAmountRefused(): void
    {
        // A node answering amount as a JSON number would lose precision; verify.py requires a digit string.
        $node = new FakeNode(Fixtures::withBlock(['amount' => 3.0e27]));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_amount', 'requires_buyer_input');
    }

    // T08
    public function testUnconfirmedIsRecoverable(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_unconfirmed.json'));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'not_confirmed', 'recoverable');
        self::assertSame(0, $this->store->count());
    }

    public function testConfirmedMustBeTheStringTrue(): void
    {
        // str(True) is "True" in verify.py, so a JSON boolean is not "true".
        $node = new FakeNode(Fixtures::withBlock(['confirmed' => true]));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'not_confirmed', 'recoverable');
    }

    public function testNodeNotFoundIsRecoverable(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_not_found.json'));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(Fixtures::cfg()['hash_missing']), $this->quote()), 'not_confirmed', 'recoverable');
    }

    public function testReceiveBlockRequiresBuyerInput(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_receive.json'));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(Fixtures::cfg()['hash_receive']), $this->quote()), 'wrong_destination', 'requires_buyer_input');
    }

    public function testNonSendSubtypeRefusedEvenWhenLinkIsOurAccount(): void
    {
        // The receive fixture's link differs from pay_to; this one does not, so only the subtype rule refuses it.
        foreach (['receive', 'change', 'epoch', 'open'] as $subtype) {
            $node = new FakeNode(Fixtures::withBlock(['subtype' => $subtype]));
            self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_destination', 'requires_buyer_input');
        }
        $node = new FakeNode(Fixtures::withBlock(['subtype' => null]));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_destination', 'requires_buyer_input');
        self::assertSame(0, $this->store->count());
    }

    public function testSendToOtherAccountRefused(): void
    {
        $contents = Fixtures::load('blocks_info_send_confirmed.json')['blocks'][Fixtures::hash()]['contents'];
        $node = new FakeNode(Fixtures::withBlock(['contents' => array_merge($contents, ['link_as_account' => Fixtures::cfg()['other']])]));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_destination', 'requires_buyer_input');
    }

    public function testDestinationFromLinkWhenNoLinkAsAccount(): void
    {
        $contents = Fixtures::load('blocks_info_send_confirmed.json')['blocks'][Fixtures::hash()]['contents'];
        unset($contents['link_as_account']);
        $node = new FakeNode(Fixtures::withBlock(['contents' => $contents]));
        self::assertTrue($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote())->isSuccess());

        $contents['link'] = str_repeat('44', 32);
        $node = new FakeNode(Fixtures::withBlock(['contents' => $contents]));
        self::assertFailed($this->verifier($node, new InMemoryCreditStore())->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_destination', 'requires_buyer_input');
    }

    public function testLinkAsAccountWithBadChecksumRefused(): void
    {
        $contents = Fixtures::load('blocks_info_send_confirmed.json')['blocks'][Fixtures::hash()]['contents'];
        $good = $contents['link_as_account'];
        $contents['link_as_account'] = substr($good, 0, -1).('3' !== substr($good, -1) ? '3' : '4');
        $node = new FakeNode(Fixtures::withBlock(['contents' => $contents]));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'wrong_destination', 'requires_buyer_input');
    }

    public function testBadHashAndUnknownHandlerNeverReachTheNode(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json'));
        $verifier = $this->verifier($node);
        self::assertFailed($verifier->verify('chk_1', Fixtures::instrument(strtolower(Fixtures::hash())), $this->quote()), 'bad_hash', 'recoverable');
        self::assertFailed($verifier->verify('chk_1', Fixtures::instrument(null, 'other'), $this->quote()), 'unknown_handler', 'recoverable');
        $wrongType = Fixtures::instrument();
        $wrongType['type'] = 'card';
        self::assertFailed($verifier->verify('chk_1', $wrongType, $this->quote()), 'unknown_handler', 'recoverable');
        $wrongCredential = Fixtures::instrument();
        $wrongCredential['credential']['type'] = 'token';
        self::assertFailed($verifier->verify('chk_1', $wrongCredential, $this->quote()), 'bad_hash', 'recoverable');
        self::assertSame(0, $node->calls);
    }

    // T09
    public function testSixtyOneSecondsLateExpiredFiftyNineAccepted(): void
    {
        $node = new FakeNode(Fixtures::load('blocks_info_send_confirmed.json')); // block at 1795000000
        $verifier = $this->verifier($node);
        self::assertFailed($verifier->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1', null, '2026-11-18T11:05:39Z')), 'expired', 'requires_buyer_input');
        self::assertSame(0, $this->store->count());
        self::assertTrue($verifier->verify('chk_1', Fixtures::instrument(), $this->quote('chk_1', null, '2026-11-18T11:05:41Z'))->isSuccess());
    }

    // T10
    public function testNodeErrorIsRecoverableAndNothingRecorded(): void
    {
        $node = new FakeNode(null, new NodeUnavailable('HTTP Error 500'));
        self::assertFailed($this->verifier($node)->verify('chk_1', Fixtures::instrument(), $this->quote()), 'node_unavailable', 'recoverable');
        self::assertSame(0, $this->store->count());
    }

    public function testNonObjectAnswersAreNodeUnavailable(): void
    {
        foreach (['not json', 42, null, [], ['something' => 'else']] as $answer) {
            $result = $this->verifier(new FakeNode($answer))->verify('chk_1', Fixtures::instrument(), $this->quote());
            self::assertFailed($result, 'node_unavailable', 'recoverable');
        }
        $missingTime = Fixtures::withBlock(['local_timestamp' => 'soon']);
        self::assertFailed($this->verifier(new FakeNode($missingTime))->verify('chk_1', Fixtures::instrument(), $this->quote()), 'node_unavailable', 'recoverable');
        self::assertSame(0, $this->store->count());
    }

    // Quotes
    public function testQuoteOfAnotherCheckoutIsACallerError(): void
    {
        $this->expectException(\LogicException::class);
        $this->verifier(new FakeNode())->verify('chk_1', Fixtures::instrument(), $this->quote('chk_2'));
    }

    public function testInvalidPayToRefusedAtConstruction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new NanoBlockVerifier('io.github.dhyabi2.nano', 'nano_16aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46ajbtsyew73', new FakeNode(), $this->store);
    }

    public function testRaceLostToSameCheckoutReturnsStoredResult(): void
    {
        $store = new class implements \DhyabiNanoUcp\Nano\Store\CreditStore {
            public int $gets = 0;
            public ?\DhyabiNanoUcp\Nano\Store\CreditRecord $row = null;

            public function get(string $blockHash): ?\DhyabiNanoUcp\Nano\Store\CreditRecord
            {
                ++$this->gets;

                return 1 === $this->gets ? null : $this->row; // empty at the first read, credited before the insert
            }

            public function credit(string $blockHash, string $checkoutId, array $result): bool
            {
                $this->row = new \DhyabiNanoUcp\Nano\Store\CreditRecord('chk_other', $result);

                return false;
            }
        };
        $verifier = new NanoBlockVerifier('io.github.dhyabi2.nano', Fixtures::cfg()['pay_to'], new FakeNode(Fixtures::load('blocks_info_send_confirmed.json')), $store);
        self::assertFailed($verifier->verify('chk_1', Fixtures::instrument(), $this->quote()), 'replay', 'unrecoverable');
    }
}
