<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Az /api hibái egységes JSON-formában (mint a Java ApiExceptionHandler / ValidationErrorHandler):
 * 422 = {message, errors: {mező_snake_case: [üzenet]}}, a többi {message}.
 * A biztonsági réteg 401/403 válaszait a JsonEntryPoint adja (az a kernel.exception-ben előbb fut).
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 0]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!str_starts_with($path, '/api') && !str_starts_with($path, '/sanctum')) {
            return;
        }

        $e = $event->getThrowable();

        if ($e instanceof ApiException) {
            $body = ['message' => $e->getMessage()];
            if ($e->errors() !== []) {
                $body['errors'] = $e->errors();
            }
            $event->setResponse(new JsonResponse($body + $e->extra(), $e->status()));

            return;
        }

        $validation = $this->validationFailure($e);
        if ($validation !== null) {
            $event->setResponse($this->unprocessable($validation));

            return;
        }

        if ($e instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(
                ['message' => $e->getMessage() !== '' ? $e->getMessage() : 'Hiba.'],
                $e->getStatusCode(),
                $e->getHeaders(),
            ));
        }
    }

    private function validationFailure(\Throwable $e): ?ValidationFailedException
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ValidationFailedException) {
                return $cause;
            }
        }

        return null;
    }

    private function unprocessable(ValidationFailedException $e): JsonResponse
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        /** @var ConstraintViolationInterface $violation */
        foreach ($e->getViolations() as $violation) {
            $errors[self::path($violation->getPropertyPath())][] = (string) $violation->getMessage();
        }

        $all = array_merge(...array_values($errors ?: [[]]));
        $first = $all[0] ?? 'Az adatok érvénytelenek.';
        $more = count($all) - 1;

        return new JsonResponse([
            'message' => $more > 0 ? sprintf('%s (és még %d hiba)', $first, $more) : $first,
            'errors' => $errors,
        ], 422);
    }

    /** camelCase + [i] → snake_case + .i  (items[0].unitPrice → items.0.unit_price) */
    private static function path(string $propertyPath): string
    {
        $dotted = preg_replace('/\[(\d+)]/', '.$1', $propertyPath) ?? $propertyPath;
        $dotted = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $dotted) ?? $dotted;

        return strtolower(ltrim($dotted, '.'));
    }
}
