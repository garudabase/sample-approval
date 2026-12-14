<?php

declare(strict_types=1);

namespace App\Module\AccessControl\Controller;

use App\Module\AccessControl\Entity\Permission;
use App\Module\AccessControl\Entity\Role;
use App\Module\AuditLog\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'AccessControl (RBAC)')]
#[Route('/api/v1/roles')]
final class RoleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[OA\Get(
        summary: 'List all roles and their permissions (requires roles:read)',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Roles list',
                content: new OA\JsonContent(example: [
                    'roles' => [[
                        'id' => '0193c5a0-1111-7d3e-8f4a-1234567890ab',
                        'name' => 'ROLE_AUDITOR',
                        'description' => 'Read-only audit access',
                        'is_system' => false,
                        'permissions' => ['audit:read', 'roles:read'],
                    ]],
                ]),
            ),
            new OA\Response(response: 403, description: 'Forbidden (missing roles:read)'),
        ],
    )]
    #[Route('', name: 'roles_list', methods: ['GET'])]
    #[IsGranted('roles:read')]
    public function list(): JsonResponse
    {
        /** @var list<Role> $roles */
        $roles = $this->entityManager->getRepository(Role::class)->findAll();

        $data = array_map(static fn (Role $role): array => [
            'id' => $role->getId()->toRfc4122(),
            'name' => $role->getName(),
            'description' => $role->getDescription(),
            'is_system' => $role->isSystem(),
            'permissions' => array_map(
                static fn (Permission $p): string => $p->getCode(),
                $role->getPermissions()->toArray(),
            ),
        ], $roles);

        /** @var list<Permission> $allPermissions */
        $allPermissions = $this->entityManager->getRepository(Permission::class)->findBy([], ['code' => 'ASC']);

        return $this->json([
            'roles' => $data,
            'available_permissions' => array_map(static fn (Permission $p): array => [
                'code' => $p->getCode(),
                'description' => $p->getDescription(),
            ], $allPermissions),
        ]);
    }

    #[OA\Post(
        summary: 'Create a new role (requires roles:write)',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(example: [
                'name' => 'ROLE_AUDITOR',
                'description' => 'Read-only audit access',
            ]),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Role created',
                content: new OA\JsonContent(example: [
                    'id' => '0193c5a0-1111-7d3e-8f4a-1234567890ab',
                    'name' => 'ROLE_AUDITOR',
                    'description' => 'Read-only audit access',
                ]),
            ),
            new OA\Response(response: 400, description: 'Invalid role name'),
            new OA\Response(response: 403, description: 'Forbidden (missing roles:write)'),
            new OA\Response(response: 409, description: 'Role already exists'),
        ],
    )]
    #[Route('', name: 'roles_create', methods: ['POST'])]
    #[IsGranted('roles:write')]
    public function create(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode($request->getContent(), true) ?: [];
        $rawName = \is_string($payload['name'] ?? null) ? strtoupper(trim($payload['name'])) : '';
        $normalized = (string) preg_replace('/[\s-]+/', '_', $rawName);
        $name = ('' !== $normalized && !str_starts_with($normalized, 'ROLE_')) ? 'ROLE_'.$normalized : $normalized;
        $description = \is_string($payload['description'] ?? null) ? trim($payload['description']) : '';

        if ('' === $name || 1 !== preg_match('/^ROLE_[A-Z0-9_]+$/', $name)) {
            throw new BadRequestHttpException('Role name must contain only letters, numbers, or underscores (e.g. ROLE_AUDITOR).');
        }

        if (null !== $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $name])) {
            throw new ConflictHttpException('Role already exists.');
        }

        $role = new Role($name, $description);

        if (\is_array($payload['permissions'] ?? null)) {
            foreach ($payload['permissions'] as $permCode) {
                if (!\is_string($permCode)) {
                    continue;
                }
                $perm = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $permCode]);
                if ($perm instanceof Permission) {
                    $role->addPermission($perm);
                }
            }
        }

        $this->entityManager->persist($role);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('role.created', 'role', $role->getId()->toRfc4122(), 'success', [
            'name' => $role->getName(),
        ]);

        return $this->json([
            'id' => $role->getId()->toRfc4122(),
            'name' => $role->getName(),
            'description' => $role->getDescription(),
            'permissions' => array_map(
                static fn (Permission $p): string => $p->getCode(),
                $role->getPermissions()->toArray(),
            ),
        ], Response::HTTP_CREATED);
    }

    #[Route('/{id}/permissions', name: 'roles_update_permissions', methods: ['PUT'])]
    #[IsGranted('roles:write')]
    public function updatePermissions(string $id, Request $request): JsonResponse
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Role not found.');
        }

        /** @var Role|null $role */
        $role = $this->entityManager->getRepository(Role::class)->find($uuid);
        if (!$role instanceof Role) {
            throw new NotFoundHttpException('Role not found.');
        }

        if ('ROLE_SUPER_ADMIN' === $role->getName()) {
            throw new BadRequestHttpException('ROLE_SUPER_ADMIN permissions cannot be modified.');
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($request->getContent(), true) ?: [];
        /** @var list<string> $requestedCodes */
        $requestedCodes = \is_array($payload['permissions'] ?? null)
            ? array_values(array_filter($payload['permissions'], static fn (mixed $v): bool => \is_string($v)))
            : [];

        foreach ($role->getPermissions()->toArray() as $existing) {
            $role->removePermission($existing);
        }

        foreach ($requestedCodes as $code) {
            $perm = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $code]);
            if ($perm instanceof Permission) {
                $role->addPermission($perm);
            }
        }

        $this->entityManager->flush();

        $this->auditLogger->logAudit('role.permissions_updated', 'role', $role->getId()->toRfc4122(), 'success', [
            'name' => $role->getName(),
            'permissions' => $requestedCodes,
        ]);

        return $this->json([
            'id' => $role->getId()->toRfc4122(),
            'name' => $role->getName(),
            'permissions' => array_map(
                static fn (Permission $p): string => $p->getCode(),
                $role->getPermissions()->toArray(),
            ),
        ]);
    }

    #[Route('/{id}', name: 'roles_update', methods: ['PATCH'])]
    #[IsGranted('roles:write')]
    public function update(string $id, Request $request): JsonResponse
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Role not found.');
        }

        /** @var Role|null $role */
        $role = $this->entityManager->getRepository(Role::class)->find($uuid);
        if (!$role instanceof Role) {
            throw new NotFoundHttpException('Role not found.');
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($request->getContent(), true) ?: [];

        if (\is_string($payload['description'] ?? null)) {
            $role->setDescription(trim($payload['description']));
        }

        if (\is_array($payload['permissions'] ?? null) && 'ROLE_SUPER_ADMIN' !== $role->getName()) {
            foreach ($role->getPermissions()->toArray() as $existing) {
                $role->removePermission($existing);
            }
            foreach ($payload['permissions'] as $code) {
                if (!\is_string($code)) {
                    continue;
                }
                $perm = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $code]);
                if ($perm instanceof Permission) {
                    $role->addPermission($perm);
                }
            }
        }

        $this->entityManager->flush();

        $this->auditLogger->logAudit('role.updated', 'role', $role->getId()->toRfc4122(), 'success', [
            'name' => $role->getName(),
        ]);

        return $this->json([
            'id' => $role->getId()->toRfc4122(),
            'name' => $role->getName(),
            'description' => $role->getDescription(),
            'is_system' => $role->isSystem(),
            'permissions' => array_map(
                static fn (Permission $p): string => $p->getCode(),
                $role->getPermissions()->toArray(),
            ),
        ]);
    }

    #[Route('/{id}', name: 'roles_delete', methods: ['DELETE'])]
    #[IsGranted('roles:write')]
    public function delete(string $id): JsonResponse
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Role not found.');
        }

        /** @var Role|null $role */
        $role = $this->entityManager->getRepository(Role::class)->find($uuid);
        if (!$role instanceof Role) {
            throw new NotFoundHttpException('Role not found.');
        }

        if ($role->isSystem()) {
            throw new BadRequestHttpException('System roles cannot be deleted.');
        }

        $roleId = $role->getId()->toRfc4122();
        $roleName = $role->getName();

        $this->entityManager->remove($role);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('role.deleted', 'role', $roleId, 'success', [
            'name' => $roleName,
        ]);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
