<?php
namespace App\Message;
final class ProcessOrderExport {
    public function __construct(public readonly int $jobId, public readonly string $messageId) {}
}
