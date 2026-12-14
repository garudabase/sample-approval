<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add parent_id to approval_attachment_comments for threaded conversations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE approval_attachment_comments ADD parent_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_approval_att_comment_parent_id ON approval_attachment_comments (parent_id)');
        $this->addSql('ALTER TABLE approval_attachment_comments ADD CONSTRAINT FK_APR_ATT_CMT_PARENT FOREIGN KEY (parent_id) REFERENCES approval_attachment_comments (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE approval_attachment_comments DROP CONSTRAINT FK_APR_ATT_CMT_PARENT');
        $this->addSql('DROP INDEX idx_approval_att_comment_parent_id');
        $this->addSql('ALTER TABLE approval_attachment_comments DROP parent_id');
    }
}
