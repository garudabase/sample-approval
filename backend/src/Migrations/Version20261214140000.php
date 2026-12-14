<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create approval_attachments table for supporting documents';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE approval_attachments (id UUID NOT NULL, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(120) NOT NULL, size_bytes INT NOT NULL, storage_key VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, request_id UUID NOT NULL, uploaded_by_id UUID NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_approval_attachment_request_id ON approval_attachments (request_id)');
        $this->addSql('CREATE INDEX IDX_APPROVAL_ATTACHMENT_UPLOADED_BY ON approval_attachments (uploaded_by_id)');
        $this->addSql('ALTER TABLE approval_attachments ADD CONSTRAINT FK_APPROVAL_ATT_REQUEST FOREIGN KEY (request_id) REFERENCES approval_requests (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE approval_attachments ADD CONSTRAINT FK_APPROVAL_ATT_USER FOREIGN KEY (uploaded_by_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE approval_attachments DROP CONSTRAINT FK_APPROVAL_ATT_REQUEST');
        $this->addSql('ALTER TABLE approval_attachments DROP CONSTRAINT FK_APPROVAL_ATT_USER');
        $this->addSql('DROP TABLE approval_attachments');
    }
}
