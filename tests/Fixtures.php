<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests;

/**
 * The recorded node answers of the-unowned-rail `ucp/nano-handler/tests/fixtures/`, copied unchanged.
 */
final class Fixtures
{
    /** == local_timestamp 1795000000 of the fixtures */
    public const EXPIRES = '2026-11-18T11:06:40Z';

    /**
     * @return array<string, mixed>
     */
    public static function load(string $name): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/fixtures/'.$name), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string>
     */
    public static function cfg(): array
    {
        return self::load('config.json');
    }

    public static function hash(): string
    {
        return self::cfg()['hash_send'];
    }

    /**
     * The confirmed send fixture with fields of the block replaced.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function withBlock(array $changes): array
    {
        $answer = self::load('blocks_info_send_confirmed.json');
        $answer['blocks'][self::hash()] = array_merge($answer['blocks'][self::hash()], $changes);

        return $answer;
    }

    /**
     * @return array<string, mixed>
     */
    public static function instrument(?string $blockHash = null, string $handlerId = 'io.github.dhyabi2.nano'): array
    {
        return [
            'id' => 'instr_1',
            'handler_id' => $handlerId,
            'type' => 'nano_block',
            'credential' => ['type' => 'nano_send_block', 'block_hash' => $blockHash ?? self::hash()],
            'display' => ['network' => 'nano:mainnet', 'amount_xno' => '0.003'],
        ];
    }
}
