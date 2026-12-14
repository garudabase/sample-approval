<?php

declare(strict_types=1);

namespace App\Module\Auth\Controller;

use App\Core\Http\RequestIdContext;
use App\Core\Security\SecretBox;
use App\Core\Storage\StorageService;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\DTO\ChangePasswordRequest;
use App\Module\Auth\DTO\LoginRequest;
use App\Module\Auth\DTO\PasswordResetConfirmRequest;
use App\Module\Auth\DTO\PasswordResetRequest;
use App\Module\Auth\DTO\RefreshTokenRequest;
use App\Module\Auth\DTO\RegisterRequest;
use App\Module\Auth\DTO\UpdateProfileRequest;
use App\Module\Auth\DTO\VerifyEmailRequest;
use App\Module\Auth\Entity\User;
use App\Module\Auth\Service\AuthService;
use App\Module\Auth\Service\MfaService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Predis\ClientInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[OA\Tag(name: 'Auth')]
#[Route('/api/v1/auth')]
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly MfaService $mfaService,
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestIdContext $requestContext,
        private readonly SecretBox $secretBox,
        private readonly ClientInterface $redis,
        private readonly AuditLogger $auditLogger,
        private readonly StorageService $storage,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[OA\Post(
        summary: 'Register a new user account',
        security: [],
        responses: [
            new OA\Response(
                response: 201,
                description: 'User created',
                content: new OA\JsonContent(example: [
                    'id' => '0193c5a0-1b2c-7d3e-8f4a-1234567890ab',
                    'email' => 'user@garudabase.dev',
                    'status' => 'active',
                ]),
            ),
            new OA\Response(
                response: 409,
                description: 'Email already exists (RFC 9457)',
                content: new OA\JsonContent(example: [
                    'type' => 'https://garudabase.dev/errors/409',
                    'title' => 'Conflict',
                    'status' => 409,
                    'detail' => 'An account with this email already exists.',
                    'instance' => '/api/v1/auth/register',
                    'trace_id' => '0193c5a0-1b2c-7d3e-8f4a-000000000001',
                    'errors' => [],
                ]),
            ),
            new OA\Response(response: 422, description: 'Validation failed (RFC 9457)'),
        ],
    )]
    #[Route('/register', name: 'auth_register', methods: ['POST'])]
    public function register(#[MapRequestPayload] RegisterRequest $dto): JsonResponse
    {
        $user = $this->authService->register($dto->email, $dto->password);

        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'status' => $user->getStatus(),
        ], Response::HTTP_CREATED);
    }

    #[OA\Post(
        summary: 'Authenticate and obtain JWT access + refresh tokens',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Authenticated',
                content: new OA\JsonContent(example: [
                    'access_token' => 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9...',
                    'refresh_token' => '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08',
                    'token_type' => 'Bearer',
                    'session_id' => '0193c5a0-9999-7d3e-8f4a-abcdef123456',
                ]),
            ),
            new OA\Response(response: 401, description: 'Invalid credentials or MFA required (RFC 9457)'),
            new OA\Response(response: 423, description: 'Account temporarily locked (RFC 9457)'),
            new OA\Response(response: 429, description: 'Rate limit exceeded (RFC 9457)'),
        ],
    )]
    #[Route('/login', name: 'auth_login', methods: ['POST'])]
    public function login(#[MapRequestPayload] LoginRequest $dto, Request $request): JsonResponse
    {
        $tokens = $this->authService->login(
            $dto->email,
            $dto->password,
            $dto->mfaCode,
            $request->getClientIp(),
            $request->headers->get('User-Agent'),
        );

        return $this->json($tokens);
    }

    #[OA\Post(
        summary: 'Rotate refresh token and issue a new JWT access token',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tokens rotated',
                content: new OA\JsonContent(example: [
                    'access_token' => 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9...',
                    'refresh_token' => 'c775e7b757ede630cd0aa1113bd102661ab38829ca52a6422ab782862f268646',
                    'token_type' => 'Bearer',
                    'session_id' => '0193c5a0-9999-7d3e-8f4a-abcdef123456',
                ]),
            ),
            new OA\Response(response: 401, description: 'Invalid, expired, or reused refresh token'),
        ],
    )]
    #[Route('/refresh', name: 'auth_refresh', methods: ['POST'])]
    public function refresh(#[MapRequestPayload] RefreshTokenRequest $dto): JsonResponse
    {
        return $this->json($this->authService->refresh($dto->refreshToken));
    }

    #[OA\Post(
        summary: 'Logout and revoke current session immediately',
        responses: [
            new OA\Response(response: 204, description: 'Logged out'),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/logout', name: 'auth_logout', methods: ['POST'])]
    public function logout(): JsonResponse
    {
        $sid = $this->requestContext->getSessionId();
        if (null !== $sid) {
            $this->authService->logout($sid);
        }

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Get(
        summary: 'Get authenticated user profile, roles, and permissions',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Current user profile',
                content: new OA\JsonContent(example: [
                    'id' => '0193c5a0-1b2c-7d3e-8f4a-1234567890ab',
                    'email' => 'user@garudabase.dev',
                    'status' => 'active',
                    'mfa_enabled' => false,
                    'roles' => ['ROLE_USER'],
                    'permissions' => ['users:read'],
                ]),
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/me', name: 'auth_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'full_name' => $user->getFullName(),
            'avatar_url' => null !== $user->getAvatarPath() ? '/api/v1/auth/me/avatar' : null,
            'status' => $user->getStatus(),
            'mfa_enabled' => $user->isMfaEnabled(),
            'roles' => $user->getRoles(),
            'permissions' => $user->getPermissionCodes(),
        ]);
    }

    #[OA\Post(
        summary: 'Upload profile avatar (JPEG/PNG/WebP, max 2MB; stored on local or S3)',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Avatar uploaded',
                content: new OA\JsonContent(example: [
                    'avatar_url' => '/api/v1/auth/me/avatar',
                    'driver' => 'local',
                ]),
            ),
            new OA\Response(response: 400, description: 'Invalid file type or size'),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/me/avatar', name: 'auth_upload_avatar', methods: ['POST'])]
    public function uploadAvatar(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new BadRequestHttpException('storage.invalid_file');
        }

        $violations = $this->validator->validate($file, [
            new Assert\File(
                maxSize: '2M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
            ),
        ]);
        if ($violations->count() > 0) {
            throw new BadRequestHttpException('storage.invalid_file');
        }

        $mime = $file->getMimeType() ?? '';
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new BadRequestHttpException('storage.invalid_file'),
        };

        $key = sprintf('avatars/%s/%s.%s', $user->getId()->toRfc4122(), Uuid::v7()->toRfc4122(), $ext);
        $stream = fopen($file->getPathname(), 'rb');
        if (false === $stream) {
            throw new BadRequestHttpException('storage.invalid_file');
        }

        try {
            $this->storage->writeStream($key, $stream);
        } finally {
            fclose($stream);
        }

        $oldPath = $user->getAvatarPath();
        $user->setAvatarPath($key);
        $this->entityManager->flush();

        if (null !== $oldPath && $oldPath !== $key) {
            $this->storage->delete($oldPath);
        }

        $this->auditLogger->logAudit('auth.avatar.updated', 'user', $user->getId()->toRfc4122(), 'success', [
            'driver' => $this->storage->getDriver(),
        ]);

        return $this->json([
            'avatar_url' => '/api/v1/auth/me/avatar',
            'driver' => $this->storage->getDriver(),
        ]);
    }

    #[OA\Get(
        summary: 'Stream authenticated user avatar',
        responses: [
            new OA\Response(response: 200, description: 'Avatar binary stream'),
            new OA\Response(response: 404, description: 'Avatar not found'),
        ],
    )]
    #[Route('/me/avatar', name: 'auth_get_avatar', methods: ['GET'])]
    public function getAvatar(#[CurrentUser] User $user): StreamedResponse
    {
        $path = $user->getAvatarPath();
        if (null === $path || !$this->storage->fileExists($path)) {
            throw new NotFoundHttpException('storage.not_found');
        }

        $mime = $this->storage->mimeType($path);
        $stream = $this->storage->readStream($path);

        return new StreamedResponse(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, Response::HTTP_OK, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[OA\Patch(
        summary: 'Update authenticated user profile',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Profile updated',
                content: new OA\JsonContent(example: [
                    'id' => '0193c5a0-1b2c-7d3e-8f4a-1234567890ab',
                    'email' => 'user@garudabase.dev',
                    'full_name' => 'Supardi',
                    'status' => 'active',
                ]),
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    #[Route('/me', name: 'auth_update_me', methods: ['PATCH'])]
    public function updateMe(
        #[CurrentUser] User $user,
        #[MapRequestPayload] UpdateProfileRequest $dto,
    ): JsonResponse {
        $this->authService->updateProfile($user, $dto->fullName);

        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'full_name' => $user->getFullName(),
            'status' => $user->getStatus(),
        ]);
    }

    #[OA\Post(
        summary: 'Change password for the authenticated user',
        responses: [
            new OA\Response(response: 204, description: 'Password changed'),
            new OA\Response(response: 400, description: 'Current password is incorrect'),
            new OA\Response(response: 401, description: 'Unauthorized'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    #[Route('/change-password', name: 'auth_change_password', methods: ['POST'])]
    public function changePassword(
        #[CurrentUser] User $user,
        #[MapRequestPayload] ChangePasswordRequest $dto,
    ): JsonResponse {
        $this->authService->changePassword($user, $dto->currentPassword, $dto->newPassword);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Delete(
        summary: 'Anonymize and deactivate the authenticated user account (ISO 27701 / UU PDP)',
        responses: [
            new OA\Response(response: 204, description: 'Account anonymized and sessions revoked'),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/me', name: 'auth_anonymize_me', methods: ['DELETE'])]
    public function anonymizeMe(#[CurrentUser] User $user): JsonResponse
    {
        $this->authService->anonymizeAccount($user);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[OA\Post(
        summary: 'Generate and enable TOTP MFA secret for current user',
        responses: [
            new OA\Response(
                response: 200,
                description: 'MFA secret and provisioning URI',
                content: new OA\JsonContent(example: [
                    'secret' => 'JBSWY3DPEHPK3PXP',
                    'provisioning_uri' => 'otpauth://totp/GarudaBase:user%40garudabase.dev?secret=JBSWY3DPEHPK3PXP&issuer=GarudaBase',
                ]),
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/mfa/setup', name: 'auth_mfa_setup', methods: ['POST'])]
    public function mfaSetup(#[CurrentUser] User $user): JsonResponse
    {
        $secret = $this->mfaService->generateSecret();
        $pendingKey = 'mfa:pending:'.$user->getId()->toRfc4122();
        $this->redis->setex($pendingKey, 600, $this->secretBox->encrypt($secret));
        $email = $user->getEmail();

        return $this->json([
            'secret' => $secret,
            'provisioning_uri' => '' !== $email
                ? $this->mfaService->getProvisioningUri($secret, $email)
                : '',
        ]);
    }

    #[OA\Post(
        summary: 'Verify a 6-digit TOTP MFA code',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(example: ['code' => '123456']),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'MFA code verified',
                content: new OA\JsonContent(example: ['verified' => true]),
            ),
            new OA\Response(response: 400, description: 'Invalid MFA verification code'),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ],
    )]
    #[Route('/mfa/verify', name: 'auth_mfa_verify', methods: ['POST'])]
    public function mfaVerify(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($request->getContent(), true) ?: [];
        $code = \is_string($data['code'] ?? null) ? $data['code'] : '';
        $pendingKey = 'mfa:pending:'.$user->getId()->toRfc4122();
        $pendingEncrypted = $this->redis->get($pendingKey);

        if (\is_string($pendingEncrypted) && '' !== $pendingEncrypted) {
            $pendingSecret = $this->secretBox->decrypt($pendingEncrypted);
            if (!$this->mfaService->verifyCode($pendingSecret, $code)) {
                throw new BadRequestHttpException('auth.mfa_invalid');
            }

            $user->enableMfa($pendingEncrypted);
            $this->entityManager->flush();
            $this->redis->del([$pendingKey]);
            $this->auditLogger->logAudit('auth.mfa.enabled', 'user', $user->getId()->toRfc4122());

            return $this->json(['verified' => true]);
        }

        $encryptedSecret = $user->getMfaSecret();
        $secret = null !== $encryptedSecret ? $this->secretBox->decrypt($encryptedSecret) : null;

        if (null === $secret || !$this->mfaService->verifyCode($secret, $code)) {
            throw new BadRequestHttpException('auth.mfa_invalid');
        }

        return $this->json(['verified' => true]);
    }

    #[OA\Post(
        summary: 'Verify user email address using verification token',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Email verified',
                content: new OA\JsonContent(example: ['verified' => true]),
            ),
            new OA\Response(response: 400, description: 'Invalid verification token'),
        ],
    )]
    #[Route('/verify-email', name: 'auth_verify_email', methods: ['POST'])]
    public function verifyEmail(#[MapRequestPayload] VerifyEmailRequest $dto): JsonResponse
    {
        $this->authService->verifyEmail($dto->token);

        return $this->json(['verified' => true]);
    }

    #[OA\Post(
        summary: 'Request a password reset email (always returns 202 to prevent user enumeration)',
        security: [],
        responses: [
            new OA\Response(
                response: 202,
                description: 'Accepted',
                content: new OA\JsonContent(example: ['accepted' => true]),
            ),
        ],
    )]
    #[Route('/password-reset/request', name: 'auth_password_reset_request', methods: ['POST'])]
    public function requestPasswordReset(#[MapRequestPayload] PasswordResetRequest $dto): JsonResponse
    {
        $this->authService->requestPasswordReset($dto->email);

        return $this->json(['accepted' => true], Response::HTTP_ACCEPTED);
    }

    #[OA\Post(
        summary: 'Confirm password reset and revoke all active sessions',
        security: [],
        responses: [
            new OA\Response(response: 204, description: 'Password reset completed'),
            new OA\Response(response: 400, description: 'Invalid or expired reset token'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ],
    )]
    #[Route('/password-reset/confirm', name: 'auth_password_reset_confirm', methods: ['POST'])]
    public function confirmPasswordReset(#[MapRequestPayload] PasswordResetConfirmRequest $dto): JsonResponse
    {
        $this->authService->confirmPasswordReset($dto->token, $dto->newPassword);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
