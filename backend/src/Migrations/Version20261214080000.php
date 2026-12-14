<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create approval_requests and approval_histories tables for 3-stage Maker-Checker workflow';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE approval_requests (id UUID NOT NULL, request_number VARCHAR(24) NOT NULL, title VARCHAR(180) NOT NULL, category VARCHAR(40) NOT NULL, amount NUMERIC(16, 2) DEFAULT NULL, currency VARCHAR(8) NOT NULL, payload_summary TEXT NOT NULL, status VARCHAR(32) NOT NULL, submitted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, requester_id UUID NOT NULL, reviewer_id UUID DEFAULT NULL, approver_id UUID DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_APPROVAL_REQ_NUM ON approval_requests (request_number)');
        $this->addSql('CREATE INDEX idx_approval_requester_id ON approval_requests (requester_id)');
        $this->addSql('CREATE INDEX idx_approval_status ON approval_requests (status)');
        $this->addSql('ALTER TABLE approval_requests ADD CONSTRAINT FK_APR_REQUESTER FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE approval_requests ADD CONSTRAINT FK_APR_REVIEWER FOREIGN KEY (reviewer_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE approval_requests ADD CONSTRAINT FK_APR_APPROVER FOREIGN KEY (approver_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');

        $this->addSql('CREATE TABLE approval_histories (id UUID NOT NULL, stage VARCHAR(24) NOT NULL, action VARCHAR(32) NOT NULL, comment TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, request_id UUID NOT NULL, actor_id UUID NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_approval_histories_request_id ON approval_histories (request_id)');
        $this->addSql('ALTER TABLE approval_histories ADD CONSTRAINT FK_APR_HIST_REQ FOREIGN KEY (request_id) REFERENCES approval_requests (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE approval_histories ADD CONSTRAINT FK_APR_HIST_ACTOR FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE approval_histories DROP CONSTRAINT FK_APR_HIST_REQ');
        $this->addSql('ALTER TABLE approval_histories DROP CONSTRAINT FK_APR_HIST_ACTOR');
        $this->addSql('DROP TABLE approval_histories');
        $this->addSql('ALTER TABLE approval_requests DROP CONSTRAINT FK_APR_REQUESTER');
        $this->addSql('ALTER TABLE approval_requests DROP CONSTRAINT FK_APR_REVIEWER');
        $this->addSql('ALTER TABLE approval_requests DROP CONSTRAINT FK_APR_APPROVER');
        $this->addSql('DROP TABLE approval_requests');
    }
}
