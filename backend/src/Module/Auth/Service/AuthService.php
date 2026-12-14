<?php

declare(strict_types=1);

namespace App\Module\Auth\Service;

use App\Core\Http\RequestIdContext;
use App\Core\Security\SecretBox;
use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use App\Module\Session\Entity\UserSession;
use App\Module\Session\Service\SessionManager;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\LockedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AuthService
{
    private const int MAX_FAILED_ATTEMPTS = 5;
    private const int LOCK_MINUTES = 15;
    private const int RESET_TTL_MINUTES = 30;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private JWTTokenManagerInterface $jwtManager,
        private SessionManager $sessionManager,
        private MfaService $mfaService,
        private AuditLogger $auditLogger,
        private RequestIdContext $requestContext,
        private MailerInterface $mailer,
        private SecretBox $secretBox,
        #[Autowire(env: 'MAILER_FROM')]
        private string $mailerFrom,
    ) {
    }

    public function register(string $email, string $password): User
    {
        $normalizedEmail = strtolower(trim($email));
        $existing = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $normalizedEmail]);
        if (null !== $existing) {
            throw new ConflictHttpException('auth.email_exists');
        }

        $user = new User($normalizedEmail);
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));

        $verificationToken = bin2hex(random_bytes(32));
        $user->setEmailVerificationTokenHash(hash('sha256', $verificationToken));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->sendMail(
            $user->getEmail(),
            'Verify your GarudaBase account',
            sprintf("Your email verification token is:\n\n%s", $verificationToken),
        );

        $this->auditLogger->logAudit('auth.user.registered', 'user', $user->getId()->toRfc4122());

        return $user;
    }

    /**
     * @return array{access_token: string, refresh_token: string, token_type: string, session_id: string}
     */
    public function login(
        string $email,
        string $password,
        ?string $mfaCode,
        ?string $ipAddress,
        ?string $userAgent,
    ): array {
        $normalizedEmail = strtolower(trim($email));
        /** @var User|null $user */
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $normalizedEmail]);

        if (null === $user) {
            $this->auditLogger->logSecurity('auth.login.failure', 'invalid_credentials', ['email' => $normalizedEmail]);

            throw new UnauthorizedHttpException('Bearer', 'auth.invalid_credentials');
        }

        if ($user->isCurrentlyLocked()) {
            $this->auditLogger->logSecurity('auth.login.failure', 'account_locked', [
                'user_id' => $user->getId()->toRfc4122(),
            ]);

            throw new LockedHttpException('auth.account_locked');
        }

        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            $user->incrementFailedLoginAttempts();
            if ($user->getFailedLoginAttempts() >= self::MAX_FAILED_ATTEMPTS) {
                $user->lockUntil((new \DateTimeImmutable())->modify(sprintf('+%d minutes', self::LOCK_MINUTES)));
                $this->auditLogger->logSecurity('auth.account.locked', 'locked', [
                    'user_id' => $user->getId()->toRfc4122(),
                ]);
            }
            $this->entityManager->flush();

            $this->auditLogger->logSecurity('auth.login.failure', 'invalid_credentials', [
                'user_id' => $user->getId()->toRfc4122(),
            ]);

            throw new UnauthorizedHttpException('Bearer', 'auth.invalid_credentials');
        }

        if ($user->isMfaEnabled()) {
            $encryptedSecret = $user->getMfaSecret();
            $secret = null !== $encryptedSecret ? $this->secretBox->decrypt($encryptedSecret) : null;
            if (null === $mfaCode || null === $secret || !$this->mfaService->verifyCode($secret, $mfaCode)) {
                $this->auditLogger->logSecurity('auth.login.failure', 'mfa_required', [
                    'user_id' => $user->getId()->toRfc4122(),
                ]);

                throw new UnauthorizedHttpException('Bearer', 'auth.mfa_required');
            }
        }

        $user->resetFailedLoginAttempts();
        $this->entityManager->flush();

        $sessionResult = $this->sessionManager->createSession($user, $ipAddress, $userAgent);
        $session = $sessionResult['session'];
        $sid = $session->getId()->toRfc4122();

        $this->requestContext->setActorId($user->getId()->toRfc4122());
        $this->requestContext->setSessionId($sid);

        $accessToken = $this->issueAccessToken($user, $session);

        $this->auditLogger->logSecurity('auth.login.success', 'success', [
            'user_id' => $user->getId()->toRfc4122(),
            'session_id' => $sid,
        ], 'info');

        return [
            'access_token' => $accessToken,
            'refresh_token' => $sessionResult['refresh_token'],
            'token_type' => 'Bearer',
            'session_id' => $sid,
        ];
    }

    /**
     * @return array{access_token: string, refresh_token: string, token_type: string, session_id: string}
     */
    public function refresh(string $refreshToken): array
    {
        $rotated = $this->sessionManager->rotateRefreshToken($refreshToken);
        $session = $rotated['session'];
        $user = $session->getUser();
        $sid = $session->getId()->toRfc4122();

        return [
            'access_token' => $this->issueAccessToken($user, $session),
            'refresh_token' => $rotated['refresh_token'],
            'token_type' => 'Bearer',
            'session_id' => $sid,
        ];
    }

    public function logout(string $sessionId): void
    {
        $session = $this->entityManager->getRepository(UserSession::class)->find($sessionId);
        if ($session instanceof UserSession) {
            $this->sessionManager->revokeSession($session);
        }
    }

    public function verifyEmail(string $token): void
    {
        $hash = hash('sha256', $token);
        /** @var User|null $user */
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['emailVerificationTokenHash' => $hash]);
        if (null === $user) {
            throw new BadRequestHttpException('auth.verification_token_invalid');
        }

        $user->markEmailVerified();
        $this->entityManager->flush();

        $this->auditLogger->logAudit('auth.email.verified', 'user', $user->getId()->toRfc4122());
    }

    public function requestPasswordReset(string $email): void
    {
        $normalizedEmail = strtolower(trim($email));
        /** @var User|null $user */
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $normalizedEmail]);
        if (null === $user) {
            return;
        }

        $plainToken = bin2hex(random_bytes(32));
        $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d minutes', self::RESET_TTL_MINUTES));
        $user->setPasswordResetToken(hash('sha256', $plainToken), $expiresAt);
        $this->entityManager->flush();

        $this->sendMail(
            $user->getEmail(),
            'Reset your GarudaBase password',
            sprintf("Your password reset token (valid for %d minutes):\n\n%s", self::RESET_TTL_MINUTES, $plainToken),
        );

        $this->auditLogger->logSecurity('auth.password_reset.requested', 'sent', [
            'user_id' => $user->getId()->toRfc4122(),
        ], 'info');
    }

    public function confirmPasswordReset(string $token, string $newPassword): void
    {
        $hash = hash('sha256', $token);
        /** @var User|null $user */
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['passwordResetTokenHash' => $hash]);
        if (null === $user || $user->isPasswordResetTokenExpired()) {
            throw new BadRequestHttpException('auth.reset_token_invalid');
        }

        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $newPassword));
        $user->clearPasswordResetToken();
        $user->resetFailedLoginAttempts();
        $this->entityManager->flush();

        $this->sessionManager->revokeAllUserSessions($user);
        $this->auditLogger->logSecurity('auth.password_reset.completed', 'success', [
            'user_id' => $user->getId()->toRfc4122(),
        ], 'info');
    }

    public function anonymizeAccount(User $user): void
    {
        $randomHash = $this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32)));
        $user->anonymize($randomHash);
        $this->entityManager->flush();

        $this->sessionManager->revokeAllUserSessions($user);
        $this->auditLogger->logAudit('auth.account.anonymized', 'user', $user->getId()->toRfc4122());
    }

    public function updateProfile(User $user, ?string $fullName): void
    {
        $user->setFullName($fullName);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('auth.profile.updated', 'user', $user->getId()->toRfc4122());
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            $this->auditLogger->logSecurity('auth.password_change.failure', 'invalid_current_password', [
                'user_id' => $user->getId()->toRfc4122(),
            ]);

            throw new BadRequestHttpException('auth.current_password_invalid');
        }

        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $newPassword));
        $this->entityManager->flush();

        $this->auditLogger->logSecurity('auth.password.changed', 'success', [
            'user_id' => $user->getId()->toRfc4122(),
        ], 'info');
    }

    public function adminResetMfa(User $target): void
    {
        $target->disableMfa();
        $this->entityManager->flush();

        $this->sessionManager->revokeAllUserSessions($target);
        $this->auditLogger->logAudit('admin.user.mfa_reset', 'user', $target->getId()->toRfc4122());
    }

    public function adminForcePasswordReset(User $target): void
    {
        $randomHash = $this->passwordHasher->hashPassword($target, bin2hex(random_bytes(32)));
        $target->setPasswordHash($randomHash);

        $plainToken = bin2hex(random_bytes(32));
        $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d minutes', self::RESET_TTL_MINUTES));
        $target->setPasswordResetToken(hash('sha256', $plainToken), $expiresAt);
        $this->entityManager->flush();

        $this->sessionManager->revokeAllUserSessions($target);

        $this->sendMail(
            $target->getEmail(),
            'Admin initiated password reset — GarudaBase',
            sprintf(
                "An administrator has reset your password. Use this token within %d minutes to set a new password:\n\n%s",
                self::RESET_TTL_MINUTES,
                $plainToken,
            ),
        );

        $this->auditLogger->logAudit('admin.user.force_password_reset', 'user', $target->getId()->toRfc4122());
    }

    private function sendMail(string $to, string $subject, string $body): void
    {
        $message = (new Email())
            ->from($this->mailerFrom)
            ->to($to)
            ->subject($subject)
            ->text($body);

        $this->mailer->send($message);
    }

    private function issueAccessToken(User $user, UserSession $session): string
    {
        return $this->jwtManager->createFromPayload($user, [
            'sid' => $session->getId()->toRfc4122(),
        ]);
    }
}
