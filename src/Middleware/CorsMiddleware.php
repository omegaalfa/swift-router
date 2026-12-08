<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Middleware;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Omegaalfa\SwiftRouter\Router\HttpMethod;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;

class CorsMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private array $allowedMethods;

    /**
     * @param array<int, mixed> $allowedMethods
     * @param string|array<int, string> $allowedOrigins
     */
    public function __construct(
        array $allowedMethods = ['GET', 'POST', 'PUT', 'DELETE'],
        private readonly string|array $allowedOrigins = '*',
    ) {
        $this->allowedMethods = [];
        foreach ($allowedMethods as $method) {
            if (!is_string($method)) {
                throw new \InvalidArgumentException('CORS methods must be strings');
            }
            $normalized = HttpMethod::fromString($method)->value;
            if (!in_array($normalized, $this->allowedMethods, true)) {
                $this->allowedMethods[] = $normalized;
            }
        }
        if ($this->allowedMethods === []) {
            throw new \InvalidArgumentException('At least one CORS method is required');
        }
        if (is_array($allowedOrigins)) {
            if ($allowedOrigins === [] || array_filter($allowedOrigins, static fn (string $origin): bool => $origin === '') !== []) {
                throw new \InvalidArgumentException('CORS origins must not be empty');
            }
        }
    }

    public function process(RequestContext $context, callable $next): Response
    {
        /** @var Response $response */
        $response = $next($context);

        return $response
            ->withHeader(
                'Access-Control-Allow-Origin',
                is_array($this->allowedOrigins) ? implode(', ', $this->allowedOrigins) : $this->allowedOrigins,
            )
            ->withHeader('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods));
    }
}
