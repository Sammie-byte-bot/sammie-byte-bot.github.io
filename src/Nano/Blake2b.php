<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * BLAKE2b (RFC 7693) in pure PHP, unkeyed, with any digest length from 1 to 64 bytes.
 *
 * Nano account checksums are a 5-byte BLAKE2b digest. libsodium's generichash refuses digests shorter than
 * 16 bytes, and a truncated 16-byte digest is NOT the same value (the digest length is part of the parameter
 * block), so the digest is computed here. 64-bit words are added in two 32-bit halves because PHP turns an
 * overflowing integer addition into a float.
 */
final class Blake2b
{
    private const SIGMA = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15],
        [14, 10, 4, 8, 9, 15, 13, 6, 1, 12, 0, 2, 11, 7, 5, 3],
        [11, 8, 12, 0, 5, 2, 15, 13, 10, 14, 3, 6, 7, 1, 9, 4],
        [7, 9, 3, 1, 13, 12, 11, 14, 2, 6, 5, 10, 4, 0, 15, 8],
        [9, 0, 5, 7, 2, 4, 10, 15, 14, 1, 11, 12, 6, 8, 3, 13],
        [2, 12, 6, 10, 0, 11, 8, 3, 4, 13, 7, 5, 15, 14, 1, 9],
        [12, 5, 1, 15, 14, 13, 4, 10, 0, 7, 6, 3, 9, 2, 8, 11],
        [13, 11, 7, 14, 12, 1, 3, 9, 5, 0, 15, 4, 8, 6, 2, 10],
        [6, 15, 14, 9, 11, 3, 0, 8, 12, 2, 13, 7, 1, 4, 10, 5],
        [10, 2, 8, 4, 7, 6, 1, 5, 15, 11, 9, 14, 3, 12, 13, 0],
    ];

    /** IV as [high 32 bits, low 32 bits]: a literal above 2^63 would become a float. */
    private const IV = [
        [0x6a09e667, 0xf3bcc908], [0xbb67ae85, 0x84caa73b], [0x3c6ef372, 0xfe94f82b], [0xa54ff53a, 0x5f1d36f1],
        [0x510e527f, 0xade682d1], [0x9b05688c, 0x2b3e6c1f], [0x1f83d9ab, 0xfb41bd6b], [0x5be0cd19, 0x137e2179],
    ];

    public static function hash(string $data, int $outLength): string
    {
        if ($outLength < 1 || $outLength > 64) {
            throw new \InvalidArgumentException('BLAKE2b digest length must be 1 to 64 bytes.');
        }

        $iv = array_map(static fn (array $w): int => self::word($w[0], $w[1]), self::IV);
        $h = $iv;
        $h[0] ^= 0x01010000 ^ $outLength;

        $length = \strlen($data);
        $blocks = max(1, intdiv($length + 127, 128));
        for ($b = 0; $b < $blocks; ++$b) {
            $last = $b === $blocks - 1;
            $chunk = substr($data, $b * 128, 128);
            $counter = $last ? $length : ($b + 1) * 128;
            $chunk = str_pad($chunk, 128, "\0");
            $m = array_values(unpack('P16', $chunk));
            $h = self::compress($h, $m, $counter, $last, $iv);
        }

        $out = '';
        foreach ($h as $word) {
            $out .= pack('P', $word);
        }

        return substr($out, 0, $outLength);
    }

    /**
     * @param list<int> $h
     * @param list<int> $m
     * @param list<int> $iv
     *
     * @return list<int>
     */
    private static function compress(array $h, array $m, int $counter, bool $last, array $iv): array
    {
        $v = array_merge($h, $iv);
        $v[12] ^= $counter;
        if ($last) {
            $v[14] = ~$v[14];
        }

        for ($round = 0; $round < 12; ++$round) {
            $s = self::SIGMA[$round % 10];
            self::g($v, 0, 4, 8, 12, $m[$s[0]], $m[$s[1]]);
            self::g($v, 1, 5, 9, 13, $m[$s[2]], $m[$s[3]]);
            self::g($v, 2, 6, 10, 14, $m[$s[4]], $m[$s[5]]);
            self::g($v, 3, 7, 11, 15, $m[$s[6]], $m[$s[7]]);
            self::g($v, 0, 5, 10, 15, $m[$s[8]], $m[$s[9]]);
            self::g($v, 1, 6, 11, 12, $m[$s[10]], $m[$s[11]]);
            self::g($v, 2, 7, 8, 13, $m[$s[12]], $m[$s[13]]);
            self::g($v, 3, 4, 9, 14, $m[$s[14]], $m[$s[15]]);
        }

        for ($i = 0; $i < 8; ++$i) {
            $h[$i] ^= $v[$i] ^ $v[$i + 8];
        }

        return $h;
    }

    /**
     * @param list<int> $v
     */
    private static function g(array &$v, int $a, int $b, int $c, int $d, int $x, int $y): void
    {
        $v[$a] = self::add(self::add($v[$a], $v[$b]), $x);
        $v[$d] = self::rotr($v[$d] ^ $v[$a], 32);
        $v[$c] = self::add($v[$c], $v[$d]);
        $v[$b] = self::rotr($v[$b] ^ $v[$c], 24);
        $v[$a] = self::add(self::add($v[$a], $v[$b]), $y);
        $v[$d] = self::rotr($v[$d] ^ $v[$a], 16);
        $v[$c] = self::add($v[$c], $v[$d]);
        $v[$b] = self::rotr($v[$b] ^ $v[$c], 63);
    }

    private static function add(int $a, int $b): int
    {
        $lo = ($a & 0xFFFFFFFF) + ($b & 0xFFFFFFFF);
        $hi = (($a >> 32) & 0xFFFFFFFF) + (($b >> 32) & 0xFFFFFFFF) + ($lo >> 32);

        return self::word($hi & 0xFFFFFFFF, $lo & 0xFFFFFFFF);
    }

    /** Rotate right by 1..63 bits, with a logical (not arithmetic) right shift. */
    private static function rotr(int $x, int $n): int
    {
        return (($x >> $n) & ((1 << (64 - $n)) - 1)) | ($x << (64 - $n));
    }

    private static function word(int $hi, int $lo): int
    {
        return ($hi << 32) | $lo;
    }
}
