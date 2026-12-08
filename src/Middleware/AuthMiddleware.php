<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Middleware;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;

class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly string $expectedToken)
    {
        if ($expectedToken === '') {
            throw new \InvalidArgumentException('Authentication token must not be empty');
        }
    }

    public function process(RequestContext $context, callable $next): Response
    {
        $token = $context->get('token');

        // Validação estrita: deve ser string e não vazia
        if (!is_string($token) || $token === '' || !hash_equals($this->expectedToken, $token)) {
            return (new Response())
                ->withStatus(401)
                ->withBody(['error' => 'Unauthorized']);
        }

        /** @var Response $response */
        $response = $next($context);
        return $response;
    }
}
