<?php

declare(strict_types=1);

namespace App\Module\AccessControl\Command;

use App\Module\AccessControl\Entity\Role;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Create a Super Admin user or promote an existing user to ROLE_SUPER_ADMIN.',
)]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AuditLogger $auditLogger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Admin email address')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Password (min 12 chars; prompted securely if omitted)')
            ->addOption('promote', null, InputOption::VALUE_NONE, 'Promote an existing user to ROLE_SUPER_ADMIN without changing password');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawEmail = $input->getArgument('email');
        if (!\is_string($rawEmail) || false === filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
            $io->error('A valid email address is required.');

            return Command::FAILURE;
        }

        $email = strtolower(trim($rawEmail));
        $promote = (bool) $input->getOption('promote');
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);

        if ($user instanceof User) {
            if (!$promote) {
                $io->error(sprintf('User "%s" already exists. Pass --promote to grant ROLE_SUPER_ADMIN.', $email));

                return Command::FAILURE;
            }
        } else {
            $rawPassword = $input->getOption('password');
            $password = \is_string($rawPassword) ? $rawPassword : $io->askHidden('Password (min 12 chars)');
            if (!\is_string($password) || \strlen($password) < 12) {
                $io->error('Password must be at least 12 characters.');

                return Command::FAILURE;
            }

            $user = new User($email);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
            $user->markEmailVerified();
            $this->entityManager->persist($user);
        }

        $superAdminRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_SUPER_ADMIN']);
        if (!$superAdminRole instanceof Role) {
            $superAdminRole = new Role('ROLE_SUPER_ADMIN', 'Full system access', true);
            $this->entityManager->persist($superAdminRole);
        }

        $user->addRole($superAdminRole);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('admin.super_admin.assigned', 'user', $user->getId()->toRfc4122(), 'success', [
            'email' => $email,
        ]);

        $io->success(sprintf('User "%s" now has ROLE_SUPER_ADMIN.', $email));

        return Command::SUCCESS;
    }
}
