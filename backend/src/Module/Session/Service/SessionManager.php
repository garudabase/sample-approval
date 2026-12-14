<?php

declare(strict_types=1);

namespace App\Module\Session\Service;

use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use App\Module\Session\Entity\UserSession;
use Doctrine\ORM\EntityManagerInterface;
use Predis\ClientInterface;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final readonly class SessionManager
{
    private const int REFRESH_TTL_SECONDS = 60 * 60 * 24 * 14; // 14 days
    private const int USED_RT_WINDOW_SECONDS = 60 * 60 * 24;   // 24h reuse detection window

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClientInterface $redis,
        private AuditLogger $auditLogger,
    ) {
    }

    /**
     * @return array{session: UserSession, refresh_token: string}
     */
    public function createSession(User $user, ?string $ipAddress, ?string $userAgent): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $hash = $this->hashToken($plainToken);
        $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d seconds', self::REFRESH_TTL_SECONDS));

        $session = new UserSession($user, $hash, $ipAddress, $userAgent, $expiresAt);
        $this->entityManager->persist($session);
        $this->entityManager->flush();

        $this->markSessionActiveInRedis($session->getId()->toRfc4122());

        return [
            'session' => $session,
            'refresh_token' => $plainToken,
        ];
    }

    /**
     * @return array{session: UserSession, refresh_token: string}
     */
    public function rotateRefreshToken(string $plainToken): array
    {
        $hash = $this->hashToken($plainToken);

        $reusedSessionId = $this->redis->get('session:used_rt:'.$hash);
        if (\is_string($reusedSessionId) && '' !== $reusedSessionId) {
            $this->revokeById($reusedSessionId);
            $this->auditLogger->logSecurity(
                'session.refresh_token.reuse_detected',
                'revoked',
                ['session_id' => $reusedSessionId],
                'critical',
            );

            throw new UnauthorizedHttpException('Bearer', 'session.refresh_reused');
        }

        /** @var UserSession|null $session */
        $session = $this->entityManager->getRepository(UserSession::class)->findOneBy([
            'refreshTokenHash' => $hash,
        ]);

        if (null === $session || $session->isRevoked() || $session->isExpired()) {
            $this->auditLogger->logSecurity('session.refresh.invalid', 'denied');

            throw new UnauthorizedHttpException('Bearer', 'session.refresh_invalid');
        }

        $sid = $session->getId()->toRfc4122();
        $this->redis->setex('session:used_rt:'.$hash, self::USED_RT_WINDOW_SECONDS, $sid);

        $newPlainToken = bin2hex(random_bytes(32));
        $newHash = $this->hashToken($newPlainToken);
        $newExpiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d seconds', self::REFRESH_TTL_SECONDS));

        $session->rotateRefreshTokenHash($newHash, $newExpiresAt);
        $this->entityManager->flush();

        $this->markSessionActiveInRedis($sid);

        return [
            'session' => $session,
            'refresh_token' => $newPlainToken,
        ];
    }

    public function isSessionActive(string $sessionId): bool
    {
        if ('1' === $this->redis->get('session:active:'.$sessionId)) {
            return true;
        }

        $session = $this->entityManager->getRepository(UserSession::class)->find($sessionId);
        if (!$session instanceof UserSession || $session->isRevoked() || $session->isExpired()) {
            return false;
        }

        $this->markSessionActiveInRedis($sessionId);

        return true;
    }

    public function revokeSession(UserSession $session): void
    {
        $session->revoke();
        $this->entityManager->flush();

        $sid = $session->getId()->toRfc4122();
        $this->redis->del(['session:active:'.$sid]);

        $this->auditLogger->logAudit('session.revoked', 'session', $sid);
    }

    public function revokeAllUserSessions(User $user): int
    {
        /** @var list<UserSession> $sessions */
        $sessions = $this->entityManager->getRepository(UserSession::class)->findBy([
            'user' => $user,
            'revokedAt' => null,
        ]);

        $count = 0;
        $redisKeys = [];
        foreach ($sessions as $session) {
            $session->revoke();
            $redisKeys[] = 'session:active:'.$session->getId()->toRfc4122();
            ++$count;
        }

        $this->entityManager->flush();
        if ([] !== $redisKeys) {
            $this->redis->del($redisKeys);
        }

        $this->auditLogger->logAudit('session.revoked_all', 'user', $user->getId()->toRfc4122(), 'success', [
            'revoked_count' => $count,
        ]);

        return $count;
    }

    private function revokeById(string $sessionId): void
    {
        $session = $this->entityManager->getRepository(UserSession::class)->find($sessionId);
        if ($session instanceof UserSession) {
            $session->revoke();
            $this->entityManager->flush();
        }
        $this->redis->del(['session:active:'.$sessionId]);
    }

    private function markSessionActiveInRedis(string $sessionId): void
    {
        $this->redis->setex('session:active:'.$sessionId, self::REFRESH_TTL_SECONDS, '1');
    }

    private function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
