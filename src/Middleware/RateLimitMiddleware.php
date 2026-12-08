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

    /**
     * @var int
     */
    private int $maxRequests = 3;

    /**
     * @var int
     */
    private int $window = 10; // segundos

    /**
     * @param RequestContext $context
     * @param callable $next
     * @return Response
     */
    public function process(RequestContext $context, callable $next): Response
    {
        $value = $context->get('ip', '127.0.0.1');
        $ip = is_string($value) ? $value : '127.0.0.1';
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
