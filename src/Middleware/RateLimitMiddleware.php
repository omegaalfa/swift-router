<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Middleware;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;

class RateLimitMiddleware implements MiddlewareInterface
{
    /** @var array<string, list<int>> */
    private array $requests = [];

    public function __construct(
        private readonly int $maxRequests = 3,
        private readonly int $window = 10,
        private readonly int $maxBuckets = 1024,
    ) {
        if ($maxRequests < 1 || $window < 1 || $maxBuckets < 1) {
            throw new \InvalidArgumentException('Rate limit values must be greater than zero');
        }
    }

    /**
     * @param RequestContext $context
     * @param callable $next
     * @return Response
     */
    public function process(RequestContext $context, callable $next): Response
    {
        $value = $context->get('ip', '127.0.0.1');
        $ip = is_string($value) ? $value : '127.0.0.1';
        if (!isset($this->requests[$ip]) && count($this->requests) >= $this->maxBuckets) {
            array_shift($this->requests);
        }
        $now = time();
        $window = $this->window;

        // Limpa requisições antigas
        $this->requests[$ip] = array_values(array_filter(
            $this->requests[$ip] ?? [],
            static fn (int $time): bool => $time > $now - $window
        ));

        // Verifica limite
        if (count($this->requests[$ip]) >= $this->maxRequests) {
            return (new Response())
                ->withStatus(429)
                ->withBody(['error' => 'Too many requests'])
                ->withHeader('Retry-After', (string)$this->window);
        }

        // Registra requisição
        $this->requests[$ip][] = $now;
        /** @var Response $response */
        $response = $next($context);
        return $response;
    }
}
