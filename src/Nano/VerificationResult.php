<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

/**
 * The outcome of {@see NanoBlockVerifier::verify()}: either `succeeded` with the credited block, or `failed`
 * with one of the reasons and the UCP message (severity and content) of the handler specification.
 */
final class VerificationResult
{
    /** reason => [severity, content], exactly the MESSAGES table of verify.py. */
    public const MESSAGES = [
        'bad_hash' => ['recoverable', 'Nano block hash is not 64 hex characters.'],
        'unknown_handler' => ['recoverable', 'Nano instrument does not name an advertised handler.'],
        'not_confirmed' => ['recoverable', 'Nano block is not confirmed yet; retry.'],
        'wrong_destination' => ['requires_buyer_input', "Nano block does not pay this business's account."],
        'wrong_amount' => ['requires_buyer_input', 'Nano block amount does not match the quote exactly.'],
        'expired' => ['requires_buyer_input', 'Nano quote expired; request a new checkout total.'],
        'replay' => ['unrecoverable', 'Nano block was already used for another checkout.'],
        'node_unavailable' => ['recoverable', 'Payment could not be checked right now; retry.'],
    ];

    /**
     * @param array<string, mixed>|null $success
     */
    private function __construct(
        public readonly ?string $reason,
        public readonly ?array $success,
    ) {
    }

    /**
     * @param array{status: string, network: string, block_hash: string, amount_raw: string, payer: mixed} $result
     */
    public static function succeeded(array $result): self
    {
        return new self(null, $result);
    }

    public static function failed(string $reason): self
    {
        if (!isset(self::MESSAGES[$reason])) {
            throw new \InvalidArgumentException('unknown reason '.$reason);
        }

        return new self($reason, null);
    }

    public function isSuccess(): bool
    {
        return null !== $this->success;
    }

    public function severity(): ?string
    {
        return null === $this->reason ? null : self::MESSAGES[$this->reason][0];
    }

    public function content(): ?string
    {
        return null === $this->reason ? null : self::MESSAGES[$this->reason][1];
    }

    /**
     * The same shape verify.py returns: the success dict, or `status: failed` with a UCP error message.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if (null !== $this->success) {
            return $this->success;
        }

        return [
            'status' => 'failed',
            'reason' => $this->reason,
            'messages' => [[
                'type' => 'error',
                'code' => 'payment_failed',
                'severity' => $this->severity(),
                'content' => $this->content(),
            ]],
        ];
    }
}
