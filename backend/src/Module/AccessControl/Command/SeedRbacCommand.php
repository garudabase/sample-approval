<?php

declare(strict_types=1);

namespace App\Module\AccessControl\Command;

use App\Module\AccessControl\Entity\Permission;
use App\Module\AccessControl\Entity\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:seed-rbac',
    description: 'Seed default enterprise roles and permissions (idempotent).',
)]
final class SeedRbacCommand extends Command
{
    /** @var array<string, string> */
    private const array PERMISSIONS = [
        'users:read' => 'Read user profiles',
        'users:write' => 'Create or update users',
        'roles:read' => 'List roles and permissions',
        'roles:write' => 'Create or modify roles',
        'audit:read' => 'Read immutable audit logs',
        'sessions:revoke_any' => 'Revoke any user session',
        'approvals:read_all' => 'Read all approval requests across organization',
        'approvals:review' => 'Stage 2 Checker: review, request revision, or forward approval requests',
        'approvals:approve' => 'Stage 3 Approver: give final approve/reject decision',
    ];

    /** @var array<string, array{description: string, permissions: list<string>}> */
    private const array ROLES = [
        'ROLE_SUPER_ADMIN' => [
            'description' => 'Full system access (bypass all permission checks)',
            'permissions' => ['users:read', 'users:write', 'roles:read', 'roles:write', 'audit:read', 'sessions:revoke_any', 'approvals:read_all', 'approvals:review', 'approvals:approve'],
        ],
        'ROLE_ADMIN' => [
            'description' => 'Administrative user & approval management',
            'permissions' => ['users:read', 'users:write', 'roles:read', 'audit:read', 'sessions:revoke_any', 'approvals:read_all', 'approvals:review', 'approvals:approve'],
        ],
        'ROLE_REVIEWER' => [
            'description' => 'Stage 2 Checker / Reviewer',
            'permissions' => ['approvals:read_all', 'approvals:review'],
        ],
        'ROLE_APPROVER' => [
            'description' => 'Stage 3 Final Approver',
            'permissions' => ['approvals:read_all', 'approvals:approve'],
        ],
        'ROLE_USER' => [
            'description' => 'Standard authenticated user (Stage 1 Requester / Maker)',
            'permissions' => [],
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $permissionMap = [];
        foreach (self::PERMISSIONS as $code => $description) {
            $permission = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $code]);
            if (!$permission instanceof Permission) {
                $permission = new Permission($code, $description);
                $this->entityManager->persist($permission);
            }
            $permissionMap[$code] = $permission;
        }

        foreach (self::ROLES as $name => $config) {
            $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $name]);
            if (!$role instanceof Role) {
                $role = new Role($name, $config['description'], true);
                $this->entityManager->persist($role);
            }

            foreach ($config['permissions'] as $permCode) {
                $role->addPermission($permissionMap[$permCode]);
            }
        }

        $this->entityManager->flush();
        $io->success('Default RBAC roles and permissions seeded successfully.');

        return Command::SUCCESS;
    }
}
