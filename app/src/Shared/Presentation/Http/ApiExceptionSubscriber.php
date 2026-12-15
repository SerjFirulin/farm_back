<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Application\Exception\NotFound;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Exception\DomainRuleViolation;
use App\Shared\Presentation\Http\Serializer\ExistingDateDenormalizer;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Converts every exception raised under /api into the ApiErrorResponse contract.
 * Runs after the security exception listener (priority 1), so authentication
 * and access-denied handling stay in the security layer.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 0)]
final readonly class ApiExceptionSubscriber
{
    private const array CODES_BY_STATUS = [
        Response::HTTP_BAD_REQUEST => 'bad_request',
        Response::HTTP_UNAUTHORIZED => 'unauthorized',
        Response::HTTP_FORBIDDEN => 'forbidden',
        Response::HTTP_NOT_FOUND => 'not_found',
        Response::HTTP_METHOD_NOT_ALLOWED => 'method_not_allowed',
        Response::HTTP_CONFLICT => 'conflict',
        Response::HTTP_UNSUPPORTED_MEDIA_TYPE => 'unsupported_media_type',
        Response::HTTP_UNPROCESSABLE_ENTITY => 'unprocessable_entity',
        Response::HTTP_TOO_MANY_REQUESTS => 'too_many_requests',
    ];

    /**
     * Violation codes that are part of the API contract (violations[].code). Other codes, such as the UUIDs
     * of Symfony constraints, stay internal and are not returned.
     */
    private const array PUBLIC_VIOLATION_CODES = [
        'password_too_simple',
    ];

    /** Template Symfony gives a value the serializer could not read into the expected type. */
    private const string UNEXPECTED_TYPE_TEMPLATE = 'This value should be of type {{ type }}.';

    public function __construct(
        private LoggerInterface $logger,
        #[Autowire(service: 'serializer.name_converter.camel_case_to_snake_case')]
        private NameConverterInterface $nameConverter,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $event->setResponse($this->createResponse($event->getThrowable()));
    }

    private function createResponse(\Throwable $exception): Response
    {
        if ($exception instanceof ApiProblemException) {
            return ApiErrorResponse::create($exception->getStatusCode(), $exception->errorCode, $exception->getMessage());
        }

        if ($exception instanceof NotFound) {
            return ApiErrorResponse::create(Response::HTTP_NOT_FOUND, 'not_found', $exception->getMessage());
        }

        if ($exception instanceof DomainConflict) {
            return ApiErrorResponse::create(Response::HTTP_CONFLICT, $exception->errorCode, $exception->getMessage());
        }

        if ($exception instanceof DomainRuleViolation) {
            return ApiErrorResponse::create(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->violations,
            );
        }

        if (!$exception instanceof HttpExceptionInterface) {
            $this->logger->error('Unhandled API exception.', ['exception' => $exception]);

            return ApiErrorResponse::create(
                Response::HTTP_INTERNAL_SERVER_ERROR,
                'internal_error',
                'Internal server error.',
            );
        }

        $previous = $exception->getPrevious();

        if ($previous instanceof ValidationFailedException) {
            return ApiErrorResponse::create(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'validation_failed',
                'Request validation failed.',
                $this->violations($previous->getViolations()),
            );
        }

        $status = $exception->getStatusCode();

        return ApiErrorResponse::create(
            $status,
            self::CODES_BY_STATUS[$status] ?? 'http_error',
            Response::$statusTexts[$status] ?? 'HTTP error.',
            headers: $this->stringHeaders($exception->getHeaders()),
        );
    }

    /**
     * @return list<array{field: string, message: string, code?: string}>
     */
    private function violations(ConstraintViolationListInterface $violations): array
    {
        $result = [];

        foreach ($violations as $violation) {
            $item = [
                'field' => $this->apiFieldPath($violation->getPropertyPath()),
                'message' => $this->violationMessage($violation),
            ];
            $code = $violation->getCode();

            if (null !== $code && \in_array($code, self::PUBLIC_VIOLATION_CODES, true)) {
                $item['code'] = $code;
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * A date rejected by ExistingDateDenormalizer comes as a type mismatch; the API names the date problem instead.
     * Other type mismatches, including an empty required date (null), keep the Symfony text.
     */
    private function violationMessage(ConstraintViolationInterface $violation): string
    {
        $isRejectedDate = self::UNEXPECTED_TYPE_TEMPLATE === $violation->getMessageTemplate()
            && ExistingDateDenormalizer::EXPECTED_TYPE === ($violation->getParameters()['{{ type }}'] ?? null);

        if ($isRejectedDate) {
            return $this->translator->trans('date.not_existing', domain: 'validators');
        }

        return (string) $violation->getMessage();
    }

    /**
     * Property paths use PHP property names (openingDate, fields[0].type); the API uses snake_case.
     */
    private function apiFieldPath(string $propertyPath): string
    {
        return (string) preg_replace_callback(
            '/[A-Za-z_][A-Za-z0-9_]*/',
            fn (array $match): string => $this->nameConverter->normalize($match[0]),
            $propertyPath,
        );
    }

    /**
     * @param array<mixed> $headers
     *
     * @return array<string, string>
     */
    private function stringHeaders(array $headers): array
    {
        $result = [];

        foreach ($headers as $name => $value) {
            if (\is_string($name) && (\is_string($value) || \is_int($value))) {
                $result[$name] = (string) $value;
            }
        }

        return $result;
    }
}
