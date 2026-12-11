<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano\Rpc;

/**
 * Port of `http_rpc` in verify.py: POST the JSON payload, decode the JSON answer. A transport error, an HTTP
 * status outside 2xx (urllib raises for those) or a body that is not JSON is {@see NodeUnavailable}.
 */
final class HttpNanoRpcClient implements NanoRpcClient
{
    public function __construct(
        private readonly string $nodeUrl,
        private readonly float $timeoutSeconds = 10.0,
    ) {
        $scheme = strtolower((string) parse_url($nodeUrl, \PHP_URL_SCHEME));
        if (!\in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('node RPC URL must be http or https');
        }
    }

    public function call(array $payload): mixed
    {
        $body = json_encode($payload, \JSON_THROW_ON_ERROR);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\nUser-Agent: shopware-ucp-nano\r\n",
                'content' => $body,
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);

        $error = null;
        set_error_handler(static function (int $no, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });
        try {
            $answer = file_get_contents($this->nodeUrl, false, $context);
        } finally {
            restore_error_handler();
        }
        if (false === $answer) {
            throw new NodeUnavailable($error ?? 'node did not answer');
        }

        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (1 === preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($status < 200 || $status >= 300) {
            throw new NodeUnavailable('node answered HTTP '.$status);
        }

        try {
            return json_decode($answer, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new NodeUnavailable('node answer is not JSON', 0, $exception);
        }
    }
}
