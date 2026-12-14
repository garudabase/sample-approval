<?php

declare(strict_types=1);

namespace App\Core\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ProblemDetailsExceptionListener implements EventSubscriberInterface
{
    public function __construct(
        private RequestIdContext $requestContext,
        private TranslatorInterface $translator,
        #[Autowire(param: 'kernel.debug')]
        private bool $debug,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 0],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $request = $event->getRequest();

        $status = Response::HTTP_INTERNAL_SERVER_ERROR;
        $headers = [];
        $errors = [];

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
        }

        $previous = $exception->getPrevious();
        if ($previous instanceof ValidationFailedException) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            foreach ($previous->getViolations() as $violation) {
                $errors[] = [
                    'field' => $violation->getPropertyPath(),
                    'code' => (string) ($violation->getCode() ?? 'validation_error'),
                    'message' => (string) $violation->getMessage(),
                ];
            }
        }

        $title = Response::$statusTexts[$status] ?? 'Error';
        $rawMessage = ($status >= 500 && !$this->debug)
            ? 'common.internal_error'
            : $exception->getMessage();

        $isErrorCode = 1 === preg_match('/^[a-z0-9_]+\.[a-z0-9_.]+$/', $rawMessage);
        $errorCode = $isErrorCode ? $rawMessage : sprintf('http.%d', $status);
        $detail = $this->translator->trans($rawMessage, [], 'messages', $request->getLocale());

        $payload = [
            'type' => sprintf('https://garudabase.dev/errors/%d', $status),
            'title' => $title,
            'status' => $status,
            'error_code' => $errorCode,
            'detail' => $detail,
            'instance' => $request->getPathInfo(),
            'trace_id' => $this->requestContext->getTraceId(),
            'errors' => $errors,
        ];

        $response = new JsonResponse($payload, $status, $headers);
        $response->headers->set('Content-Type', 'application/problem+json');

        $event->setResponse($response);
    }
}
