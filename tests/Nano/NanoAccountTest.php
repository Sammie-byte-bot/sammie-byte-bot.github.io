<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Nano;

use DhyabiNanoUcp\Nano\NanoAccount;
use DhyabiNanoUcp\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

/** Port of `Accounts` and the checksum half of `T02Declaration` in test_nano_handler.py. */
final class NanoAccountTest extends TestCase
{
    public function testGenesisAccountRoundTrip(): void
    {
        $key = (string) hex2bin('E89208DD038FBB269987689621D52292AE9C35941A7484756ECCED92A65093BA');
        $account = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';
        self::assertSame($account, NanoAccount::fromPublicKey($key));
        self::assertSame($key, NanoAccount::publicKey($account));
    }

    public function testFixtureAccountsValid(): void
    {
        foreach (['pay_to', 'payer', 'other'] as $name) {
            self::assertTrue(NanoAccount::isValid(Fixtures::cfg()[$name]), $name);
        }
    }

    public function testOneChecksumCharacterOffFails(): void
    {
        $good = Fixtures::cfg()['pay_to'];
        $bad = substr($good, 0, -1).('3' !== substr($good, -1) ? '3' : '4');
        self::assertMatchesRegularExpression('/^nano_[13][13-9a-km-uw-z]{59}$/', $bad, 'the pattern still matches');
        self::assertFalse(NanoAccount::isValid($bad), 'the checksum refuses it');
    }

    public function testMalformedRefused(): void
    {
        foreach (['', 'nano_', 'nano_1234', 'NANO_16aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46ajbtsyew7c', 'ban_16aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46aj46ajbtsyew7c'] as $text) {
            self::assertFalse(NanoAccount::isValid($text), $text);
        }
    }

    public function testLegacyPrefixDecodesToSameKey(): void
    {
        $good = Fixtures::cfg()['pay_to'];
        self::assertSame(NanoAccount::publicKey($good), NanoAccount::publicKey('xrb_'.substr($good, 5)));
    }
}
