<?php

declare(strict_types=1);

namespace App\Module\Auth\Controller;

use App\Module\AccessControl\Entity\Role;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use App\Module\Auth\Service\AuthService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Admin Users')]
#[Route('/api/v1/admin/users')]
final class AdminUserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthService $authService,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[OA\Get(
        summary: 'List users (requires users:read)',
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer', default: 25, maximum: 100, minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated users list'),
            new OA\Response(response: 403, description: 'Forbidden (missing users:read)'),
        ],
    )]
    #[Route('', name: 'admin_users_list', methods: ['GET'])]
    #[IsGranted('users:read')]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = min(100, max(1, $request->query->getInt('per_page', 25)));
        $offset = ($page - 1) * $perPage;

        $repo = $this->entityManager->getRepository(User::class);
        $total = $repo->count([]);

        /** @var list<User> $users */
        $users = $repo->findBy([], ['createdAt' => 'DESC'], $perPage, $offset);

        $data = array_map(static fn (User $u): array => [
            'id' => $u->getId()->toRfc4122(),
            'email' => $u->getEmail(),
            'full_name' => $u->getFullName(),
            'status' => $u->getStatus(),
            'mfa_enabled' => $u->isMfaEnabled(),
            'email_verified' => $u->isEmailVerified(),
            'roles' => $u->getRoles(),
            'created_at' => $u->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ], $users);

        /** @var list<Role> $allRoles */
        $allRoles = $this->entityManager->getRepository(Role::class)->findBy([], ['name' => 'ASC']);

        return $this->json([
            'users' => $data,
            'available_roles' => array_map(static fn (Role $r): string => $r->getName(), $allRoles),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    #[Route('', name: 'admin_users_create', methods: ['POST'])]
    #[IsGranted('users:write')]
    public function create(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode($request->getContent(), true) ?: [];
        $email = \is_string($payload['email'] ?? null) ? strtolower(trim($payload['email'])) : '';
        $fullName = \is_string($payload['full_name'] ?? null) ? trim($payload['full_name']) : null;
        $password = \is_string($payload['password'] ?? null) ? $payload['password'] : '';

        if ('' === $email || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BadRequestHttpException('Valid email address is required.');
        }

        if (\strlen($password) < 12) {
            throw new BadRequestHttpException('Password must be at least 12 characters.');
        }

        if (null !== $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email])) {
            throw new ConflictHttpException('User with this email already exists.');
        }

        $user = new User($email);
        $user->setFullName('' !== ($fullName ?? '') ? $fullName : null);
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->markEmailVerified();

        if (\is_array($payload['roles'] ?? null)) {
            foreach ($payload['roles'] as $roleName) {
                if (!\is_string($roleName)) {
                    continue;
                }
                $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $roleName]);
                if ($role instanceof Role) {
                    $user->addRole($role);
                }
            }
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('admin.user_created', 'user', $user->getId()->toRfc4122(), 'success', [
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ]);

        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'full_name' => $user->getFullName(),
            'status' => $user->getStatus(),
            'roles' => $user->getRoles(),
        ], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_users_update', methods: ['PATCH'])]
    #[IsGranted('users:write')]
    public function update(string $id, Request $request, #[CurrentUser] User $actor): JsonResponse
    {
        $user = $this->findUserOrFail($id);
        /** @var array<string, mixed> $payload */
        $payload = json_decode($request->getContent(), true) ?: [];

        if (\array_key_exists('full_name', $payload)) {
            $fn = \is_string($payload['full_name']) ? trim($payload['full_name']) : '';
            $user->setFullName('' !== $fn ? $fn : null);
        }

        if (\is_string($payload['status'] ?? null)) {
            $status = $payload['status'];
            if (!\in_array($status, [User::STATUS_ACTIVE, User::STATUS_SUSPENDED], true)) {
                throw new BadRequestHttpException('Status must be active or suspended.');
            }
            if ($user->getId()->equals($actor->getId()) && User::STATUS_SUSPENDED === $status) {
                throw new BadRequestHttpException('You cannot suspend your own account.');
            }
            $user->setStatus($status);
        }

        if (\is_array($payload['roles'] ?? null)) {
            foreach ($user->getUserRoles()->toArray() as $existingRole) {
                $user->removeRole($existingRole);
            }
            foreach ($payload['roles'] as $roleName) {
                if (!\is_string($roleName)) {
                    continue;
                }
                $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $roleName]);
                if ($role instanceof Role) {
                    $user->addRole($role);
                }
            }
        }

        $this->entityManager->flush();

        $this->auditLogger->logAudit('admin.user_updated', 'user', $user->getId()->toRfc4122(), 'success', [
            'status' => $user->getStatus(),
            'roles' => $user->getRoles(),
        ]);

        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'full_name' => $user->getFullName(),
            'status' => $user->getStatus(),
            'roles' => $user->getRoles(),
        ]);
    }

    #[Route('/{id}', name: 'admin_users_delete', methods: ['DELETE'])]
    #[IsGranted('users:write')]
    public function delete(string $id, #[CurrentUser] User $actor): JsonResponse
    {
        $user = $this->findUserOrFail($id);
        if ($user->getId()->equals($actor->getId())) {
            throw new BadRequestHttpException('You cannot delete your own account.');
        }

        $targetId = $user->getId()->toRfc4122();
        $targetEmail = $user->getEmail();

        $this->entityManager->remove($user);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('admin.user_deleted', 'user', $targetId, 'success', [
            'email' => $targetEmail,
        ]);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Post(
        summary: 'Disable MFA and revoke all sessions for a user (requires users:write)',
        responses: [
            new OA\Response(response: 204, description: 'MFA disabled and sessions revoked'),
            new OA\Response(response: 403, description: 'Forbidden (missing users:write)'),
            new OA\Response(response: 404, description: 'User not found'),
        ],
    )]
    #[Route('/{id}/reset-mfa', name: 'admin_users_reset_mfa', methods: ['POST'])]
    #[IsGranted('users:write')]
    public function resetMfa(string $id): JsonResponse
    {
        $user = $this->findUserOrFail($id);
        $this->authService->adminResetMfa($user);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Post(
        summary: 'Randomize password, revoke all sessions, and email reset token (requires users:write)',
        responses: [
            new OA\Response(response: 204, description: 'Password randomized and reset email sent'),
            new OA\Response(response: 403, description: 'Forbidden (missing users:write)'),
            new OA\Response(response: 404, description: 'User not found'),
        ],
    )]
    #[Route('/{id}/force-password-reset', name: 'admin_users_force_password_reset', methods: ['POST'])]
    #[IsGranted('users:write')]
    public function forcePasswordReset(string $id): JsonResponse
    {
        $user = $this->findUserOrFail($id);
        $this->authService->adminForcePasswordReset($user);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    private function findUserOrFail(string $id): User
    {
        $user = $this->entityManager->getRepository(User::class)->find($id);
        if (!$user instanceof User) {
            throw new NotFoundHttpException('auth.user_not_found');
        }

        return $user;
    }
}
