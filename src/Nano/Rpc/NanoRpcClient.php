<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Rpc;

/**
 * One call to the business's OWN Nano node. The node URL is operator configuration; it is never taken from a
 * platform or a buyer, and it is never advertised.
 */
interface NanoRpcClient
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return mixed the decoded JSON answer
     *
     * @throws NodeUnavailable when the node cannot be reached or does not answer with JSON
     */
    public function call(array $payload): mixed;
}
