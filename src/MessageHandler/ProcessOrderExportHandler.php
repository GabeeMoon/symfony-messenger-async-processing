<?php
namespace App\MessageHandler;
use App\Entity\ExportJob;
use App\Entity\ProcessedMessage;
use App\Message\ProcessOrderExport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
#[AsMessageHandler]
final class ProcessOrderExportHandler {
    public function __construct(private EntityManagerInterface $em) {}
    public function __invoke(ProcessOrderExport $message): void {
        // Idempotency guard: the same message delivered twice has one effect.
        if ($this->em->find(ProcessedMessage::class, $message->messageId)) { return; }
        $job = $this->em->find(ExportJob::class, $message->jobId);
        if (!$job) { throw new UnrecoverableMessageHandlingException('Job not found: '.$message->jobId); }
        if ($job->getStatus() === 'done') {
            $this->em->persist(new ProcessedMessage($message->messageId, $job->getId()));
            $this->em->flush(); return;
        }
        $job->registerAttempt();
        if ($job->getFailuresRemaining() > 0) {
            $job->consumeFailure('Simulated downstream failure (export service unavailable)');
            if ($job->getAttempts() > 3) { $job->markFailed('Retries exhausted: export service unavailable'); }
            $this->em->flush();
            throw new \RuntimeException('Simulated downstream failure (export service unavailable)');
        }
        // The business effect and the processed marker commit together.
        $job->markDone();
        $this->em->persist(new ProcessedMessage($message->messageId, $job->getId()));
        $this->em->flush();
    }
}
