<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Tests\Nano;

use DhyabiNanoUcp\Nano\NanoBlockVerifier;
use DhyabiNanoUcp\Nano\QuoteFactory;
use DhyabiNanoUcp\Nano\Rpc\HttpNanoRpcClient;
use DhyabiNanoUcp\Nano\Rpc\NodeUnavailable;
use DhyabiNanoUcp\Nano\Store\InMemoryCreditStore;
use DhyabiNanoUcp\Tests\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * Port of `T10NodeFailure.test_invalid_json_recoverable`: a real HTTP round trip to a fake node that PHP's
 * built-in server runs on 127.0.0.1 (loopback only, no outside network).
 */
final class HttpNanoRpcClientTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$server = proc_open(
            [\PHP_BINARY, '-S', '127.0.0.1:'.self::$port, __DIR__.'/../support/rpc_router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        ) ?: null;
        for ($i = 0; $i < 50; ++$i) {
            $probe = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.1);
            if (false !== $probe) {
                fclose($probe);

                return;
            }
            usleep(100000);
        }
        self::markTestSkipped('could not start the loopback PHP server');
    }

    public static function tearDownAfterClass(): void
    {
        if (\is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    private function url(string $path): string
    {
        return 'http://127.0.0.1:'.self::$port.$path;
    }

    public function testPostsJsonAndDecodesTheAnswer(): void
    {
        $answer = (new HttpNanoRpcClient($this->url('/ok'), 5))->call(['action' => 'blocks_info', 'hashes' => ['AB']]);
        self::assertSame(['action' => 'blocks_info', 'hashes' => ['AB']], $answer['echo']);
        self::assertSame('application/json', $answer['content_type']);
    }

    public function testInvalidJsonIsNodeUnavailableAndTheVerifierRecordsNothing(): void
    {
        $store = new InMemoryCreditStore();
        $verifier = new NanoBlockVerifier('io.github.dhyabi2.nano', Fixtures::cfg()['pay_to'], new HttpNanoRpcClient($this->url('/bad'), 5), $store);
        $result = $verifier->verify('chk_1', Fixtures::instrument(), QuoteFactory::make('chk_1', Fixtures::cfg()['amount_raw'], Fixtures::EXPIRES));
        self::assertSame('node_unavailable', $result->reason);
        self::assertSame(0, $store->count());
    }

    public function testHttp500IsNodeUnavailable(): void
    {
        $this->expectException(NodeUnavailable::class);
        (new HttpNanoRpcClient($this->url('/err'), 5))->call(['action' => 'blocks_info']);
    }

    public function testClosedPortIsNodeUnavailable(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $this->expectException(NodeUnavailable::class);
        (new HttpNanoRpcClient('http://127.0.0.1:'.$port.'/', 2))->call(['action' => 'blocks_info']);
    }

    public function testOnlyHttpSchemes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HttpNanoRpcClient('file:///etc/passwd');
    }
}
