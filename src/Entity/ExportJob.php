<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'export_job')]
class ExportJob {
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type:'integer')] private ?int $id=null;
    #[ORM\Column(type:'string', length:64, unique:true)] private string $idempotencyKey;
    #[ORM\Column(type:'string', length:120)] private string $label;
    #[ORM\Column(type:'string', length:20)] private string $status='queued';
    #[ORM\Column(type:'integer')] private int $attempts=0;
    #[ORM\Column(type:'integer')] private int $failuresRemaining;
    #[ORM\Column(type:'integer')] private int $effects=0;
    #[ORM\Column(type:'string', length:255, nullable:true)] private ?string $lastError=null;
    #[ORM\Column(type:'datetime_immutable')] private \DateTimeImmutable $createdAt;
    public function __construct(string $key,string $label,int $failuresRemaining){$this->idempotencyKey=$key;$this->label=$label;$this->failuresRemaining=$failuresRemaining;$this->createdAt=new \DateTimeImmutable();}
    public function getId():?int{return $this->id;} public function getIdempotencyKey():string{return $this->idempotencyKey;}
    public function getLabel():string{return $this->label;} public function getStatus():string{return $this->status;}
    public function getAttempts():int{return $this->attempts;} public function getFailuresRemaining():int{return $this->failuresRemaining;}
    public function getEffects():int{return $this->effects;} public function getLastError():?string{return $this->lastError;}
    public function getCreatedAt():\DateTimeImmutable{return $this->createdAt;}
    public function registerAttempt():void{$this->attempts++;$this->status='processing';}
    public function consumeFailure(string $error):void{$this->failuresRemaining=max(0,$this->failuresRemaining-1);$this->lastError=$error;$this->status='retrying';}
    public function markFailed(string $error):void{$this->status='failed';$this->lastError=$error;}
    public function markDone():void{$this->status='done';$this->effects=1;$this->lastError=null;}
    public function requeue():void{$this->status='queued';$this->failuresRemaining=0;$this->lastError=null;}
    public function toArray():array{return ['id'=>$this->id,'label'=>$this->label,'status'=>$this->status,'attempts'=>$this->attempts,'failuresRemaining'=>$this->failuresRemaining,'effects'=>$this->effects,'lastError'=>$this->lastError,'idempotencyKey'=>$this->idempotencyKey];}
}
