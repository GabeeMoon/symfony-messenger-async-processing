<?php
namespace App\Controller;
use App\Entity\ExportJob;
use App\Message\ProcessOrderExport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
final class JobController extends AbstractController {
    public function __construct(private EntityManagerInterface $em, private MessageBusInterface $bus) {}
    #[Route('/api/jobs', methods:['GET'])]
    public function list(): JsonResponse {
        $jobs = $this->em->getRepository(ExportJob::class)->findBy([], ['id'=>'DESC'], 20);
        $conn = $this->em->getConnection();
        $queue = ['async'=>0,'failed'=>0];
        try { foreach ($conn->fetchAllAssociative("SELECT queue_name, COUNT(*) c FROM messenger_messages GROUP BY queue_name") as $r) { $k=$r['queue_name']==='failed'?'failed':'async'; $queue[$k]+= (int)$r['c']; } } catch (\Throwable) {}
        $effects = (int)$conn->fetchOne("SELECT COALESCE(SUM(effects),0) FROM export_job");
        return $this->json(['jobs'=>array_map(fn($j)=>$j->toArray(),$jobs),'queue'=>$queue,'totalEffects'=>$effects]);
    }
    #[Route('/api/jobs', methods:['POST'])]
    public function create(Request $request): JsonResponse {
        $data = json_decode($request->getContent(), true) ?: [];
        $scenario = $data['scenario'] ?? 'success';
        [$label,$failures] = match($scenario){
            'flaky' => ['Order export #1042 (fails twice, then works)', 2],
            'always-fail' => ['Order export #1043 (downstream down)', 99],
            'duplicate' => ['Order export #1044 (delivered twice)', 0],
            default => ['Order export #1041 (happy path)', 0],
        };
        $key = bin2hex(random_bytes(16));
        $job = new ExportJob($key, $label, $failures);
        $this->em->persist($job); $this->em->flush();
        $messageId = bin2hex(random_bytes(16));
        $this->bus->dispatch(new ProcessOrderExport($job->getId(), $messageId));
        if ($scenario === 'duplicate') {
            // Same message id dispatched again: at-least-once delivery in action.
            $this->bus->dispatch(new ProcessOrderExport($job->getId(), $messageId));
        }
        return $this->json($job->toArray(), 201);
    }
    #[Route('/api/jobs/{id}/requeue', methods:['POST'])]
    public function requeue(int $id): JsonResponse {
        $job = $this->em->find(ExportJob::class, $id);
        if (!$job) { return $this->json(['error'=>'not found'],404); }
        $job->requeue(); $this->em->flush();
        $this->bus->dispatch(new ProcessOrderExport($job->getId(), bin2hex(random_bytes(16))));
        return $this->json($job->toArray());
    }
    #[Route('/api/worker/run', methods:['POST'])]
    public function runWorker(): JsonResponse {
        // Runs the real Messenger worker for a bounded batch, like a supervisor would.
        $php = PHP_BINARY; $console = $this->getParameter('kernel.project_dir').'/bin/console';
        $cmd = [$php, $console, 'messenger:consume', 'async', '--limit=30', '--time-limit=30', '--no-interaction'];
        $proc = proc_open($cmd, [1=>['pipe','w'],2=>['pipe','w']], $pipes);
        $output = '';
        if (is_resource($proc)) {
            stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
            $deadline = time() + 30;
            while (time() < $deadline) {
                $output .= stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
                $pending = 0;
                try { $pending = (int)$this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name != 'failed'"); } catch (\Throwable) {}
                if ($pending === 0) { break; }
                usleep(200000);
            }
            proc_terminate($proc); proc_close($proc);
        }
        return $this->json(['output'=>trim(substr($output,-2000))]);
    }
    #[Route('/api/reset', methods:['POST'])]
    public function reset(): JsonResponse {
        $conn=$this->em->getConnection();
        foreach(['processed_message','export_job','messenger_messages'] as $t){ try{$conn->executeStatement("DELETE FROM $t");}catch(\Throwable){} }
        return $this->json(['ok'=>true]);
    }
}
