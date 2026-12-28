<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261228000000 extends AbstractMigration {
    public function getDescription(): string { return 'Export jobs and processed messages (idempotency ledger)'; }
    public function up(Schema $schema): void {
        $job = $schema->createTable('export_job');
        $job->addColumn('id','integer',['autoincrement'=>true]);
        $job->addColumn('idempotency_key','string',['length'=>64]);
        $job->addColumn('label','string',['length'=>120]);
        $job->addColumn('status','string',['length'=>20]);
        $job->addColumn('attempts','integer'); $job->addColumn('failures_remaining','integer');
        $job->addColumn('effects','integer');
        $job->addColumn('last_error','string',['length'=>255,'notnull'=>false]);
        $job->addColumn('created_at','datetime_immutable');
        $job->setPrimaryKey(['id']); $job->addUniqueIndex(['idempotency_key']);
        $pm = $schema->createTable('processed_message');
        $pm->addColumn('message_id','string',['length'=>64]);
        $pm->addColumn('job_id','integer'); $pm->addColumn('processed_at','datetime_immutable');
        $pm->setPrimaryKey(['message_id']);
    }
    public function down(Schema $schema): void { $schema->dropTable('processed_message'); $schema->dropTable('export_job'); }
}
