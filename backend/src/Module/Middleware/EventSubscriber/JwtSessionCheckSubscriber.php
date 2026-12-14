<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use App\Core\Http\RequestIdContext;
use App\Module\Auth\Entity\User;
use App\Module\Session\Service\SessionManager;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final readonly class JwtSessionCheckSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private SessionManager $sessionManager,
        private RequestIdContext $requestContext,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::JWT_AUTHENTICATED => 'onJwtAuthenticated',
        ];
    }

    public function onJwtAuthenticated(JWTAuthenticatedEvent $event): void
    {
        $payload = $event->getPayload();
        $sid = $payload['sid'] ?? null;

        if (!\is_string($sid) || '' === $sid || !$this->sessionManager->isSessionActive($sid)) {
            throw new CustomUserMessageAuthenticationException('Session has been revoked or expired.');
        }

        $this->requestContext->setSessionId($sid);
        $user = $event->getToken()->getUser();
        if ($user instanceof User) {
            $this->requestContext->setActorId($user->getId()->toRfc4122());
        }
    }
}
