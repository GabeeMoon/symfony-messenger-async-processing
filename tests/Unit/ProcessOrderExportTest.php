<?php
namespace App\Tests\Unit;

use App\Message\ProcessOrderExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProcessOrderExportTest extends TestCase {
    public function testAcceptsBoundaryValues(): void {
        $message = new ProcessOrderExport(1, str_repeat('a', ProcessOrderExport::MAX_MESSAGE_ID_LENGTH));
        self::assertSame(1, $message->jobId);
        self::assertSame(ProcessOrderExport::MAX_MESSAGE_ID_LENGTH, strlen($message->messageId));
    }

    /** @return iterable<string, array{int, string}> */
    public static function invalidMessages(): iterable {
        yield 'zero job id' => [0, 'msg-1'];
        yield 'negative job id' => [-1, 'msg-1'];
        yield 'empty message id' => [1, ''];
        yield 'whitespace-only message id' => [1, "  \t "];
        yield 'message id one char over the ledger key limit' => [
            1,
            str_repeat('a', ProcessOrderExport::MAX_MESSAGE_ID_LENGTH + 1),
        ];
    }

    #[DataProvider('invalidMessages')]
    public function testRejectsMalformedMessage(int $jobId, string $messageId): void {
        $this->expectException(\InvalidArgumentException::class);
        new ProcessOrderExport($jobId, $messageId);
    }
}
