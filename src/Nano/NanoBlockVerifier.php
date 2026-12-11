<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

use DhyabiNanoUcp\Nano\Rpc\NanoRpcClient;
use DhyabiNanoUcp\Nano\Rpc\NodeUnavailable;
use DhyabiNanoUcp\Nano\Store\CreditStore;

/**
 * Framework-free port of `NanoHandler.verify` in the-unowned-rail `ucp/nano-handler/verify.py` (the reference
 * processor of `io.github.dhyabi2.nano`). The rules run in the specification's order and the first failing
 * rule decides:
 *
 *  1. handler id, instrument type, credential type, block hash shape;
 *  2. idempotency: the same block already credited to THIS checkout returns the earlier result;
 *  3. `blocks_info` (json_block, source) from the business's own node: the block exists, is a `send`, and
 *     `confirmed` is "true";
 *  4. destination: `link_as_account` (or `link` decoded) is the business's `pay_to`;
 *  5. amount: equals the quote's `amount_raw` exactly, as integers;
 *  6. expiry: `local_timestamp` is not after `expires_at` plus 60 seconds;
 *  7. replay: the block is not credited to any other checkout;
 *  8. record the credit, then answer.
 *
 * `pay_to` and the quote come from the business. Nothing a platform or buyer sends is used except the block
 * hash, and the hash is only a key to read the block from the business's own node.
 */
final class NanoBlockVerifier
{
    public const NETWORK = 'nano:mainnet';
    public const INSTRUMENT_TYPE = 'nano_block';
    public const CREDENTIAL_TYPE = 'nano_send_block';
    public const EXPIRY_GRACE_SECONDS = 60;

    private const HASH_RE = '/^[0-9A-F]{64}$/D';

    private readonly string $payToKey;

    /**
     * @throws \InvalidArgumentException when `pay_to` is not a checksum-valid Nano account
     */
    public function __construct(
        private readonly string $handlerId,
        string $payTo,
        private readonly NanoRpcClient $rpc,
        private readonly CreditStore $store,
    ) {
        $this->payToKey = NanoAccount::publicKey($payTo);
    }

    /**
     * Rule 1 alone, with no I/O. Null when the instrument is well formed.
     *
     * @param array<string, mixed> $instrument `handler_id`, `type`, `credential` {type, block_hash}
     */
    public function checkInstrument(array $instrument): ?VerificationResult
    {
        if (($instrument['handler_id'] ?? null) !== $this->handlerId || ($instrument['type'] ?? null) !== self::INSTRUMENT_TYPE) {
            return VerificationResult::failed('unknown_handler');
        }
        $credential = \is_array($instrument['credential'] ?? null) ? $instrument['credential'] : [];
        $blockHash = $credential['block_hash'] ?? null;
        if (($credential['type'] ?? null) !== self::CREDENTIAL_TYPE || !\is_string($blockHash) || 1 !== preg_match(self::HASH_RE, $blockHash)) {
            return VerificationResult::failed('bad_hash');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $instrument
     *
     * @throws \LogicException when the business passes a quote of another checkout or a malformed amount
     *                         (a caller bug, as the ValueError of verify.py)
     */
    public function verify(string $checkoutId, array $instrument, Quote $quote): VerificationResult
    {
        if ($quote->quoteId !== $checkoutId) {
            throw new \LogicException('quote does not belong to this checkout');
        }
        if (!RawAmount::isDigits($quote->amountRaw)) {
            throw new \LogicException('quote amount_raw must be a string of digits');
        }

        // 1. Handler, credential type, hash shape.
        $refusal = $this->checkInstrument($instrument);
        if (null !== $refusal) {
            return $refusal;
        }
        /** @var string $blockHash */
        $blockHash = $instrument['credential']['block_hash'];

        // 2. Idempotency: same block, same checkout -> the earlier result.
        $earlier = $this->store->get($blockHash);
        if (null !== $earlier && $earlier->checkoutId === $checkoutId) {
            return VerificationResult::succeeded($earlier->result);
        }

        // 3. Read the block from the business's own node.
        try {
            $answer = $this->rpc->call([
                'action' => 'blocks_info',
                'hashes' => [$blockHash],
                'json_block' => 'true',
                'source' => 'true',
            ]);
        } catch (NodeUnavailable) {
            return VerificationResult::failed('node_unavailable');
        }
        if (!\is_array($answer)) {
            return VerificationResult::failed('node_unavailable');
        }
        $blocks = $answer['blocks'] ?? null;
        $info = \is_array($blocks) ? ($blocks[$blockHash] ?? null) : null;
        if (null === $info) {
            if (\array_key_exists('error', $answer) || \array_key_exists('blocks', $answer)) {
                return VerificationResult::failed('not_confirmed'); // not seen yet by our node
            }

            return VerificationResult::failed('node_unavailable');
        }
        if (!\is_array($info)) {
            return VerificationResult::failed('node_unavailable');
        }
        $contents = \is_array($info['contents'] ?? null) ? $info['contents'] : [];
        if (($info['subtype'] ?? null) !== 'send') {
            return VerificationResult::failed('wrong_destination');
        }
        // verify.py compares str(confirmed) with "true": only the JSON string "true" passes.
        if (($info['confirmed'] ?? null) !== 'true') {
            return VerificationResult::failed('not_confirmed');
        }

        // 4. Destination.
        $destination = $contents['link_as_account'] ?? null;
        try {
            if (\is_string($destination) && '' !== $destination) {
                $destinationKey = NanoAccount::publicKey($destination);
            } else {
                $link = $contents['link'] ?? '';
                if (!\is_string($link) || 0 !== \strlen($link) % 2 || ('' !== $link && !ctype_xdigit($link))) {
                    throw new \InvalidArgumentException('link is not hex');
                }
                $destinationKey = (string) hex2bin($link);
            }
        } catch (\InvalidArgumentException) {
            return VerificationResult::failed('wrong_destination');
        }
        if (!hash_equals($this->payToKey, $destinationKey)) {
            return VerificationResult::failed('wrong_destination');
        }

        // 5. Exact amount, compared as integers of arbitrary size.
        $amount = $info['amount'] ?? null;
        if (!RawAmount::isDigits($amount) || !RawAmount::equals($amount, $quote->amountRaw)) {
            return VerificationResult::failed('wrong_amount');
        }

        // 6. Not after the quote's expiry plus the grace period.
        $blockTime = self::integer($info['local_timestamp'] ?? '');
        if (null === $blockTime) {
            return VerificationResult::failed('node_unavailable');
        }
        $deadline = $quote->expiresAtTimestamp() + self::EXPIRY_GRACE_SECONDS;
        if ($blockTime > $deadline) {
            return VerificationResult::failed('expired');
        }

        // 7 and 8. Credit once ever, recorded before success is answered.
        if (null !== $earlier) {
            return VerificationResult::failed('replay');
        }
        $result = [
            'status' => 'succeeded',
            'network' => self::NETWORK,
            'block_hash' => $blockHash,
            'amount_raw' => RawAmount::canonical($amount),
            'payer' => self::nonEmpty($info['block_account'] ?? null) ?? ($contents['account'] ?? null),
        ];
        if (!$this->store->credit($blockHash, $checkoutId, $result)) {
            $again = $this->store->get($blockHash);
            if (null !== $again && $again->checkoutId === $checkoutId) {
                return VerificationResult::succeeded($again->result);
            }

            return VerificationResult::failed('replay');
        }

        return VerificationResult::succeeded($result);
    }

    /** `int(x)` of verify.py for the values a node sends: an int, or a string of an optionally signed integer. */
    private static function integer(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value;
        }
        if (\is_string($value) && 1 === preg_match('/^\s*[+-]?[0-9]{1,18}\s*$/D', $value)) {
            return (int) trim($value);
        }

        return null;
    }

    /** Python's `a or b` treats an empty string as missing. */
    private static function nonEmpty(mixed $value): mixed
    {
        return (null === $value || '' === $value) ? null : $value;
    }
}
