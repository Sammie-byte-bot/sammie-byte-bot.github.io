<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests;

use DhyabiNanoUcp\Nano\Rpc\NanoRpcClient;

/** Answers blocks_info from a recorded fixture and counts calls, as FakeNode in the Python tests. */
final class FakeNode implements NanoRpcClient
{
    public int $calls = 0;

    /** @var list<array<string, mixed>> */
    public array $payloads = [];

    public function __construct(
        private readonly mixed $answer = null,
        private readonly ?\Throwable $exception = null,
    ) {
    }

    public function call(array $payload): mixed
    {
        ++$this->calls;
        $this->payloads[] = $payload;
        if ('blocks_info' !== ($payload['action'] ?? null)) {
            throw new \LogicException('unexpected RPC action');
        }
        if (null !== $this->exception) {
            throw $this->exception;
        }

        return $this->answer;
    }
}
