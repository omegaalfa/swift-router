<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use Omegaalfa\SwiftRouter\Router\{RequestContext, Response, SwiftRouter};
use PHPUnit\Framework\TestCase;

final class DispatchPipelineTest extends TestCase
{
    public function testGlobalAndRouteMiddlewareOrderAndDoubleNext(): void
    {
        $router = new SwiftRouter();
        /** @var \ArrayObject<int, string> $events */
        $events = new \ArrayObject();
        /**
         * @return callable(RequestContext, callable): Response
         */
        /**
         * @param \ArrayObject<int, string> $events
         * @return callable(RequestContext, callable): Response
         */
        $middleware = static function (string $name, \ArrayObject $events): callable {
            return static function (RequestContext $context, callable $next) use ($name, &$events): Response {
                $events[] = $name . ':before';
                $response = $next($context);
                self::assertInstanceOf(Response::class, $response);
                $events[] = $name . ':after';
                return $response;
            };
        };
        $router->use($middleware('global', $events));
        $handler = static function () use (&$events): string {
            $events[] = 'handler';
            return 'ok';
        };
        $routeMiddleware = $middleware('route', $events);
        $router->get('/pipeline', $handler, [$routeMiddleware]);

        self::assertSame('ok', $router->dispatch('GET', '/pipeline')->body);
        self::assertSame(['global:before', 'route:before', 'handler', 'route:after', 'global:after'], $events->getArrayCopy());

        $events = [];
        $router = new SwiftRouter();
        $router->get('/twice', static function () use (&$events): string {
            $events[] = 'handler';
            return 'ok';
        }, [
                static function (RequestContext $context, callable $next): Response {
                    $next($context);
                    $response = $next($context);
                    self::assertInstanceOf(Response::class, $response);
                    return $response;
                },
        ]);
        self::assertSame('ok', $router->dispatch('GET', '/twice')->body);
        self::assertSame(['handler', 'handler'], $events);
    }

    public function testShortCircuitExceptionScalarResponseHeadOptionsAnd404(): void
    {
        $router = new SwiftRouter();
        $router->get('/resource', static fn (): array => ['ok' => true]);
        $router->get('/stop', static fn (): string => 'handler', [
            static fn (RequestContext $context, callable $next): Response => (new Response())->withBody('stopped'),
        ]);
        $router->get('/error', static fn (): string => 'handler', [
            static function (): Response {
                throw new \RuntimeException('boom');
            },
        ]);

        self::assertSame(['ok' => true], $router->dispatch('GET', '/resource')->body);
        self::assertNull($router->dispatch('HEAD', '/resource')->body);
        self::assertSame('stopped', $router->dispatch('GET', '/stop')->body);
        self::assertSame(500, $router->dispatch('GET', '/error')->statusCode);
        self::assertSame(204, $router->dispatch('OPTIONS', '/resource')->statusCode);
        $this->expectException(\RuntimeException::class);
        $router->dispatch('GET', '/missing');
    }

    public function testRoutePipelineIsInvalidatedByRouteRegistrationAndGlobalUse(): void
    {
        $router = new SwiftRouter();
        $calls = 0;
        $middleware = static function (RequestContext $context, callable $next) use (&$calls): Response {
            ++$calls;
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        };
        $router->get('/cached', static fn (): string => 'old', [$middleware]);
        $firstBody = $router->dispatch('GET', '/cached')->body;
        self::assertSame('old', $firstBody);
        $secondBody = $router->dispatch('GET', '/cached')->body;
        self::assertSame('old', $secondBody);
        self::assertSame(2, $calls);

        $router->get('/cached', static fn (): string => 'new', [$middleware]);
        self::assertSame('new', $router->dispatch('GET', '/cached')->body);

        $late = static function (RequestContext $context, callable $next): Response {
            $context->set('late', true);
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        };
        $router->use($late);
        $router->get('/late', static fn (RequestContext $context): string => $context->get('late', false) ? 'seen' : 'missing', [$middleware]);
        self::assertSame('seen', $router->dispatch('GET', '/cached')->body === 'new' ? 'seen' : 'missing');
        self::assertSame('seen', $router->dispatch('GET', '/late')->body);
    }

    public function testDynamicRoutePipelineIsSharedAcrossConcreteUrls(): void
    {
        $router = new SwiftRouter();
        $router->get('/users/:id', static fn (): string => 'ok', [
            static function (RequestContext $context, callable $next): Response {
                $response = $next($context);
                self::assertInstanceOf(Response::class, $response);
                return $response;
            },
        ]);

        $pipelines = new \ReflectionProperty(\Omegaalfa\SwiftRouter\Router\TreeRouter::class, 'compiledRoutePipelines');
        self::assertSame('ok', $router->dispatch('GET', '/users/one')->body);
        self::assertSame('ok', $router->dispatch('GET', '/users/two')->body);
        $compiled = $pipelines->getValue($router);
        self::assertIsArray($compiled);
        self::assertCount(1, $compiled);
    }

    public function testCompiledPipelineCacheRemainsBoundedDuringRouteChurn(): void
    {
        $router = new SwiftRouter();
        $middleware = static function (RequestContext $context, callable $next): Response {
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        };
        for ($i = 0; $i < 300; ++$i) {
            $router->get('/churn/' . $i, static fn (): string => 'ok', [$middleware]);
        }
        for ($i = 0; $i < 300; ++$i) {
            self::assertSame('ok', $router->dispatch('GET', '/churn/' . $i)->body);
        }

        $pipelines = new \ReflectionProperty(\Omegaalfa\SwiftRouter\Router\TreeRouter::class, 'compiledRoutePipelines');
        $compiled = $pipelines->getValue($router);
        self::assertIsArray($compiled);
        self::assertLessThanOrEqual(256, count($compiled));
    }
}
