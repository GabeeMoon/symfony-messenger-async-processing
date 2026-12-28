<?php
namespace App\Tests\Integration;
use App\Entity\ExportJob;
use App\Message\ProcessOrderExport;
use App\MessageHandler\ProcessOrderExportHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
final class MessengerFlowTest extends KernelTestCase {
    private EntityManagerInterface $em; private ProcessOrderExportHandler $handler;
    protected function setUp(): void {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta); $tool->createSchema($meta);
        $this->handler = self::getContainer()->get(ProcessOrderExportHandler::class);
    }
    private function job(int $failures): ExportJob {
        $job = new ExportJob(bin2hex(random_bytes(8)), 'test export', $failures);
        $this->em->persist($job); $this->em->flush(); return $job;
    }
    public function testHappyPathAppliesEffectOnce(): void {
        $job = $this->job(0);
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-1'));
        $this->em->refresh($job);
        self::assertSame('done', $job->getStatus());
        self::assertSame(1, $job->getEffects());
        self::assertSame(1, $job->getAttempts());
    }
    public function testDuplicateDeliveryDoesNotDuplicateEffect(): void {
        $job = $this->job(0);
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-dup'));
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-dup'));
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-other'));
        $this->em->refresh($job);
        self::assertSame(1, $job->getEffects());
        self::assertSame(1, $job->getAttempts());
    }
    public function testFlakyJobFailsThenSucceedsOnRetry(): void {
        $job = $this->job(2);
        foreach ([1,2] as $i) {
            try { ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-flaky')); self::fail('should throw'); }
            catch (\RuntimeException) { self::assertTrue(true); }
        }
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-flaky'));
        $this->em->refresh($job);
        self::assertSame('done', $job->getStatus());
        self::assertSame(3, $job->getAttempts());
        self::assertSame(1, $job->getEffects());
    }
    public function testExhaustedRetriesMarkJobFailed(): void {
        $job = $this->job(99);
        for ($i=0;$i<4;$i++) {
            try { ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-fail')); } catch (\RuntimeException) {}
        }
        $this->em->refresh($job);
        self::assertSame('failed', $job->getStatus());
        self::assertSame(4, $job->getAttempts());
        self::assertSame(0, $job->getEffects());
    }
    public function testRequeueAfterFailureSucceeds(): void {
        $job = $this->job(99);
        for ($i=0;$i<4;$i++) { try { ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-r')); } catch (\RuntimeException) {} }
        $job->requeue(); $this->em->flush();
        ($this->handler)(new ProcessOrderExport($job->getId(), 'msg-r2'));
        $this->em->refresh($job);
        self::assertSame('done', $job->getStatus());
        self::assertSame(1, $job->getEffects());
    }
    public function testUnknownJobIsUnrecoverable(): void {
        $this->expectException(\Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException::class);
        ($this->handler)(new ProcessOrderExport(999999, 'msg-x'));
    }
    public function testMessengerConfigHasRetryAndFailureTransport(): void {
        $config = file_get_contents(self::getContainer()->getParameter('kernel.project_dir').'/config/packages/messenger.yaml');
        self::assertStringContainsString('failure_transport: failed', $config);
        self::assertStringContainsString('max_retries: 3', $config);
        self::assertStringContainsString('multiplier: 2', $config);
    }
    public function testDispatchPutsMessageOnDoctrineTransport(): void {
        $job = $this->job(0);
        $bus = self::getContainer()->get(\Symfony\Component\Messenger\MessageBusInterface::class);
        $bus->dispatch(new ProcessOrderExport($job->getId(), 'msg-queued'));
        $count = (int)$this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name='default'");
        self::assertSame(1, $count);
    }
}
