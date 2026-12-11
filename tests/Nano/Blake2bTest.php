<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Nano;

use DhyabiNanoUcp\Nano\Blake2b;
use PHPUnit\Framework\TestCase;

final class Blake2bTest extends TestCase
{
    public function testRfc7693AbcVector(): void
    {
        self::assertSame(
            'ba80a53f981c4d0d6a2797b69f12f6e94c212f14685ac4b74b12bb6fdbffa2d17d87c5392aab792dc252d5de4533cc9518d38aa8dbf1925ab92386edd4009923',
            bin2hex(Blake2b::hash('abc', 64)),
        );
    }

    public function testMatchesLibsodiumForEveryLengthItAllows(): void
    {
        foreach ([0, 1, 3, 32, 64, 127, 128, 129, 255, 256, 257, 1000] as $size) {
            $data = 0 === $size ? '' : random_bytes($size);
            foreach ([16, 20, 32, 48, 64] as $out) {
                self::assertSame(bin2hex(sodium_crypto_generichash($data, '', $out)), bin2hex(Blake2b::hash($data, $out)), "size $size out $out");
            }
        }
    }

    public function testShortDigestIsNotATruncation(): void
    {
        // The digest length is in the parameter block: a 5-byte digest differs from the first 5 bytes of a long one.
        self::assertNotSame(substr(Blake2b::hash('abc', 16), 0, 5), Blake2b::hash('abc', 5));
        self::assertSame(5, \strlen(Blake2b::hash('abc', 5)));
    }
}
