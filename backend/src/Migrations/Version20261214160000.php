<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create approval_attachment_comments table for pinned document annotations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE approval_attachment_comments (id UUID NOT NULL, comment TEXT NOT NULL, anchor_type VARCHAR(16) NOT NULL, page_number INT DEFAULT NULL, x DOUBLE PRECISION DEFAULT NULL, y DOUBLE PRECISION DEFAULT NULL, width DOUBLE PRECISION DEFAULT NULL, height DOUBLE PRECISION DEFAULT NULL, quoted_text TEXT DEFAULT NULL, resolved BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, attachment_id UUID NOT NULL, author_id UUID NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_approval_att_comment_attachment_id ON approval_attachment_comments (attachment_id)');
        $this->addSql('CREATE INDEX IDX_APPROVAL_ATT_COMMENT_AUTHOR ON approval_attachment_comments (author_id)');
        $this->addSql('ALTER TABLE approval_attachment_comments ADD CONSTRAINT FK_APR_ATT_CMT_ATT FOREIGN KEY (attachment_id) REFERENCES approval_attachments (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE approval_attachment_comments ADD CONSTRAINT FK_APR_ATT_CMT_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE approval_attachment_comments DROP CONSTRAINT FK_APR_ATT_CMT_ATT');
        $this->addSql('ALTER TABLE approval_attachment_comments DROP CONSTRAINT FK_APR_ATT_CMT_AUTHOR');
        $this->addSql('DROP TABLE approval_attachment_comments');
    }
}
