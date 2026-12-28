<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'processed_message')]
class ProcessedMessage {
    #[ORM\Id, ORM\Column(type:'string', length:64)] private string $messageId;
    #[ORM\Column(type:'integer')] private int $jobId;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $processedAt;
    public function __construct(string $messageId,int $jobId){$this->messageId=$messageId;$this->jobId=$jobId;$this->processedAt=new \DateTimeImmutable();}
    public function getMessageId():string{return $this->messageId;} public function getJobId():int{return $this->jobId;}
}
