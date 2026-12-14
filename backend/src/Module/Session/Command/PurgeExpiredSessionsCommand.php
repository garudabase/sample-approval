<?php

declare(strict_types=1);

namespace App\Module\Session\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:purge-sessions',
    description: 'Purge expired or revoked user sessions older than retention days (ISO 27701).',
)]
final class PurgeExpiredSessionsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention period in days', '30');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawDays = $input->getOption('days');
        $days = max(1, \is_string($rawDays) ? (int) $rawDays : 30);
        $cutoff = (new \DateTimeImmutable())->modify(sprintf('-%d days', $days));

        $deleted = $this->entityManager->createQuery(
            'DELETE FROM App\Module\Session\Entity\UserSession s WHERE s.expiresAt < :cutoff OR (s.revokedAt IS NOT NULL AND s.revokedAt < :cutoff)',
        )
            ->setParameter('cutoff', $cutoff)
            ->execute();

        $count = \is_int($deleted) ? $deleted : 0;
        $io->success(sprintf('Purged %d expired/revoked session(s) older than %d day(s).', $count, $days));

        return Command::SUCCESS;
    }
}
