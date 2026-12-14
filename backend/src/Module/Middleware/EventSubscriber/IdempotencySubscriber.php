<?php

declare(strict_types=1);

namespace App\Module\Middleware\EventSubscriber;

use App\Module\Auth\Entity\User;
use Predis\ClientInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class IdempotencySubscriber implements EventSubscriberInterface
{
    public const string HEADER_NAME = 'Idempotency-Key';
    private const int TTL_SECONDS = 86400; // 24 hours
    private const int LOCK_TTL_SECONDS = 30;
    private const string ATTR_KEY = '_gb_idempotency';

    public function __construct(
        private ClientInterface $redis,
        private Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 5],
            KernelEvents::RESPONSE => ['onKernelResponse', -5],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!\in_array($request->getMethod(), [Request::METHOD_POST, Request::METHOD_PUT, Request::METHOD_PATCH], true)) {
            return;
        }

        $key = $request->headers->get(self::HEADER_NAME);
        if (null === $key || '' === $key) {
            return;
        }

        if (1 !== preg_match('/^[a-zA-Z0-9_-]{8,128}$/', $key)) {
            throw new BadRequestHttpException('Idempotency-Key must be 8-128 alphanumeric, underscore, or hyphen characters.');
        }

        $redisKey = $this->buildRedisKey($request, $key);
        $lockKey = $redisKey.':lock';
        $requestHash = hash('sha256', $request->getContent());

        $cached = $this->redis->get($redisKey);
        if (\is_string($cached) && '' !== $cached) {
            $decoded = json_decode($cached, true);
            if (\is_array($decoded)) {
                if (($decoded['request_hash'] ?? '') !== $requestHash) {
                    throw new ConflictHttpException('Idempotency-Key was already used with a different request payload.');
                }

                $status = \is_int($decoded['status'] ?? null) ? $decoded['status'] : Response::HTTP_OK;
                $body = \is_string($decoded['body'] ?? null) ? $decoded['body'] : '';
                $contentType = \is_string($decoded['content_type'] ?? null) ? $decoded['content_type'] : 'application/json';

                $response = new Response($body, $status, [
                    'Content-Type' => $contentType,
                    self::HEADER_NAME => $key,
                    'Idempotency-Replayed' => 'true',
                ]);
                $event->setResponse($response);

                return;
            }
        }

        $locked = $this->redis->set($lockKey, '1', 'EX', self::LOCK_TTL_SECONDS, 'NX');
        if (!$locked) {
            throw new ConflictHttpException('A request with this Idempotency-Key is currently in progress.');
        }

        $request->attributes->set(self::ATTR_KEY, [
            'key' => $key,
            'redis_key' => $redisKey,
            'lock_key' => $lockKey,
            'request_hash' => $requestHash,
        ]);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $meta = $request->attributes->get(self::ATTR_KEY);
        if (!\is_array($meta)) {
            return;
        }

        $lockKey = \is_string($meta['lock_key'] ?? null) ? $meta['lock_key'] : '';
        $redisKey = \is_string($meta['redis_key'] ?? null) ? $meta['redis_key'] : '';
        $key = \is_string($meta['key'] ?? null) ? $meta['key'] : '';
        $requestHash = \is_string($meta['request_hash'] ?? null) ? $meta['request_hash'] : '';

        if ('' !== $lockKey) {
            $this->redis->del([$lockKey]);
        }

        $response = $event->getResponse();
        if ($response->getStatusCode() >= 500 || '' === $redisKey) {
            return;
        }

        $payload = json_encode([
            'status' => $response->getStatusCode(),
            'content_type' => $response->headers->get('Content-Type') ?? 'application/json',
            'body' => (string) $response->getContent(),
            'request_hash' => $requestHash,
        ], \JSON_THROW_ON_ERROR);

        $this->redis->setex($redisKey, self::TTL_SECONDS, $payload);
        $response->headers->set(self::HEADER_NAME, $key);
    }

    private function buildRedisKey(Request $request, string $idempotencyKey): string
    {
        $user = $this->security->getUser();
        $actor = $user instanceof User
            ? $user->getId()->toRfc4122()
            : hash('sha256', (string) ($request->getClientIp() ?? 'anon'));

        return sprintf(
            'idempotency:%s:%s:%s:%s',
            $request->getMethod(),
            hash('sha256', $request->getPathInfo()),
            $actor,
            hash('sha256', $idempotencyKey),
        );
    }
}
