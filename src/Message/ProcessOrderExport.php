<?php
namespace App\Message;

/**
 * Command to export one order.
 *
 * Invariants are enforced here so a malformed message fails fast at
 * dispatch time instead of inside the worker: the message id is the
 * primary key of the processed-message ledger (64 chars), so an empty
 * id would collide across different messages and an overlong one
 * would error or truncate on MySQL, silently breaking idempotency.
 */
final class ProcessOrderExport {
    public const MAX_MESSAGE_ID_LENGTH = 64;

    public function __construct(public readonly int $jobId, public readonly string $messageId) {
        if ($jobId < 1) {
            throw new \InvalidArgumentException('jobId must be a positive integer, got '.$jobId.'.');
        }
        if (trim($messageId) === '') {
            throw new \InvalidArgumentException('messageId must not be empty.');
        }
        if (strlen($messageId) > self::MAX_MESSAGE_ID_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'messageId must be at most %d characters, got %d.',
                self::MAX_MESSAGE_ID_LENGTH,
                strlen($messageId),
            ));
        }
    }
}
