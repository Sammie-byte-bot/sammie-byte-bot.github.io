<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * Nano account encoding, ported from `account_from_public_key` / `public_key_from_account` in
 * the-unowned-rail `ucp/nano-handler/verify.py`. An account is valid only when its 5-byte BLAKE2b checksum
 * matches; the regular expression alone accepts accounts with a wrong checksum.
 */
final class NanoAccount
{
    private const ALPHABET = '13456789abcdefghijkmnopqrstuwxyz';
    private const ADDRESS_RE = '/^(nano|xrb)_[13][13-9a-km-uw-z]{59}$/D';

    /**
     * @return string the 32-byte public key
     *
     * @throws \InvalidArgumentException when the text is not an account or its checksum does not match
     */
    public static function publicKey(string $account): string
    {
        if (1 !== preg_match(self::ADDRESS_RE, $account)) {
            throw new \InvalidArgumentException('not a Nano account');
        }
        $text = substr($account, strpos($account, '_') + 1);

        // 52 characters = 260 bits: 4 zero bits, then the 256-bit key.
        $keyBits = self::bits(substr($text, 0, 52));
        if ('0000' !== substr($keyBits, 0, 4)) {
            throw new \InvalidArgumentException('not a Nano account');
        }
        $publicKey = self::bytes(substr($keyBits, 4));
        $checksum = self::bytes(self::bits(substr($text, 52)));
        if (!hash_equals(strrev(Blake2b::hash($publicKey, 5)), $checksum)) {
            throw new \InvalidArgumentException('Nano account checksum does not match');
        }

        return $publicKey;
    }

    public static function isValid(string $account): bool
    {
        try {
            self::publicKey($account);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public static function fromPublicKey(string $publicKey): string
    {
        if (32 !== \strlen($publicKey)) {
            throw new \InvalidArgumentException('public key must be 32 bytes');
        }
        $body = self::encode('0000'.self::toBits($publicKey));
        $checksum = self::encode(self::toBits(strrev(Blake2b::hash($publicKey, 5))));

        return 'nano_'.$body.$checksum;
    }

    private static function bits(string $text): string
    {
        $bits = '';
        $length = \strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $index = strpos(self::ALPHABET, $text[$i]);
            if (false === $index) {
                throw new \InvalidArgumentException('not a Nano account');
            }
            $bits .= str_pad(decbin($index), 5, '0', \STR_PAD_LEFT);
        }

        return $bits;
    }

    private static function bytes(string $bits): string
    {
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            $out .= \chr((int) bindec($byte));
        }

        return $out;
    }

    private static function toBits(string $bytes): string
    {
        $bits = '';
        $length = \strlen($bytes);
        for ($i = 0; $i < $length; ++$i) {
            $bits .= str_pad(decbin(\ord($bytes[$i])), 8, '0', \STR_PAD_LEFT);
        }

        return $bits;
    }

    private static function encode(string $bits): string
    {
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[(int) bindec($chunk)];
        }

        return $out;
    }
}
