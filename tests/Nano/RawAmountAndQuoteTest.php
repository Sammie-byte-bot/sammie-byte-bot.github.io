<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Nano;

use DhyabiNanoUcp\Nano\QuoteFactory;
use DhyabiNanoUcp\Nano\RawAmount;
use DhyabiNanoUcp\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

/** Port of `Quotes` and `T07BigIntegers.test_display_is_derived` in test_nano_handler.py. */
final class RawAmountAndQuoteTest extends TestCase
{
    public function testDisplayIsDerived(): void
    {
        self::assertSame('0.003', RawAmount::toXnoDisplay(Fixtures::cfg()['amount_raw']));
        self::assertSame('1', RawAmount::toXnoDisplay('1'.str_repeat('0', 30)));
        self::assertSame('0', RawAmount::toXnoDisplay('1'));
    }

    public function testExactIntegerCompare(): void
    {
        self::assertTrue(RawAmount::equals('0003', '3'));
        self::assertFalse(RawAmount::equals('1000000000000000000000000000001', '1000000000000000000000000000000'));
        self::assertSame('1000000000000000000000000000000', RawAmount::addOne('999999999999999999999999999999'));
        self::assertSame('3000000000000000000000000000', RawAmount::fromXnoDecimal('0.003'));
        self::assertSame('1'.str_repeat('0', 30), RawAmount::fromXnoDecimal('1'));
    }

    public function testAmountUniqueAmongOpenQuotes(): void
    {
        $a = Fixtures::cfg()['amount_raw'];
        $quote = QuoteFactory::make('chk_3', $a, Fixtures::EXPIRES, [$a, RawAmount::addOne($a)]);
        self::assertSame(RawAmount::addOne(RawAmount::addOne($a)), $quote->amountRaw);
        self::assertSame('chk_3', $quote->quoteId);
        self::assertSame($a, $quote->baseAmountRaw);
    }

    public function testQuoteRefusesZeroAndNonDigitsAndZonelessTime(): void
    {
        foreach (['0', '', '1e30', '-5', '3.0'] as $amount) {
            try {
                QuoteFactory::make('chk_1', $amount, Fixtures::EXPIRES);
                self::fail('accepted amount '.$amount);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        QuoteFactory::make('chk_1', '5', '2026-11-18T11:06:40');
    }

    public function testExpiryTimestamp(): void
    {
        self::assertSame(1795000000.0, QuoteFactory::make('chk_1', '5', Fixtures::EXPIRES)->expiresAtTimestamp());
        self::assertSame(1795000000.0, QuoteFactory::make('chk_1', '5', '2026-11-18T12:06:40+01:00')->expiresAtTimestamp());
    }
}
