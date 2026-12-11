<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Ucp;

use DhyabiNanoUcp\Nano\Rpc\HttpNanoRpcClient;
use DhyabiNanoUcp\Nano\Rpc\NanoRpcClient;

/** Builds the client for the configured node URL; a test replaces it with a recorded node. */
class RpcClientFactory
{
    public function create(string $nodeUrl): NanoRpcClient
    {
        return new HttpNanoRpcClient($nodeUrl);
    }
}
