<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use InvalidArgumentException;
use Omegaalfa\SwiftRouter\Middleware\JsonMiddleware;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;
use PHPUnit\Framework\TestCase;

final class ReleaseQualityTest extends TestCase
{
    public function testJsonMiddlewareSerializesArraysAndLeavesScalarBodiesUntouched(): void
    {
        $middleware = new JsonMiddleware();
        $context = new RequestContext('GET', '/');
        $json = $middleware->process($context, static fn (): Response => new Response(['ok' => true]));
        self::assertSame('{"ok":true}', $json->body);
        self::assertSame('application/json; charset=utf-8', $json->headers['Content-Type']);

        $scalar = new Response('plain');
        self::assertSame($scalar, $middleware->process($context, static fn () => $scalar));
    }

    public function testJsonMiddlewareReturnsSafeErrorForInvalidUtf8(): void
    {
        $middleware = new JsonMiddleware();
        $response = $middleware->process(
            new RequestContext('GET', '/'),
            static fn (): Response => new Response(["bad" => "\xB1\x31"]),
        );
        self::assertSame(500, $response->statusCode);
        self::assertSame('Internal server error: Unable to encode JSON', $response->body);
    }

    public function testGroupEmptyPathControllerAndConfigurationContracts(): void
    {
        $router = new SwiftRouter();
        $router->group('/api', static function (SwiftRouter $group): void {
            $group->get('/', [AllowedReleaseController::class, 'handle']);
        });
        self::assertSame('controller', $router->dispatch('GET', '/api')->body);

        $router->setAllowedNamespaces([__NAMESPACE__ . '\\']);
        $router->setMaxParamLength(3);
        self::expectException(InvalidArgumentException::class);
        $router->setMaxParamLength(0);
    }

    public function testResponseHeadersRemainAccessibleAsAnIndependentArray(): void
    {
        $response = (new Response())->withHeader('X-Test', 'yes');
        self::assertSame(['X-Test' => 'yes'], $response->getHeaders());
    }

    public function testInvalidControllerHandlerShapesAreRejected(): void
    {
        $router = new SwiftRouter();
        try {
            $router->get('/invalid-shape', ['only-one']);
            self::fail('Expected invalid handler shape to be rejected');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Array handler', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $router->get('/missing-controller', ['MissingReleaseController', 'handle']);
    }
}

final class AllowedReleaseController
{
    public function handle(RequestContext $context, Response $response): Response
    {
        return $response->withBody('controller');
    }
}
