<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use InvalidArgumentException;
use Laminas\Diactoros\Stream;
use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Omegaalfa\SwiftRouter\Middleware\RateLimitMiddleware;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;
use Omegaalfa\SwiftRouter\Router\TreeRouter;
use Omegaalfa\SwiftRouter\Router\TreeNode;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface as PsrMiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionProperty;

final class MutationRegressionTest extends TestCase
{
    public function testRateLimitDefaultsAndEveryInvalidBoundaryAreEnforced(): void
    {
        $middleware = new RateLimitMiddleware();
        $reflection = new \ReflectionClass($middleware);
        self::assertSame(3, $reflection->getProperty('maxRequests')->getValue($middleware));
        self::assertSame(10, $reflection->getProperty('window')->getValue($middleware));
        self::assertSame(1024, $reflection->getProperty('maxBuckets')->getValue($middleware));
        $next = static fn (): Response => new Response('ok');
        $context = static fn (string $ip): RequestContext => new RequestContext('GET', '/', [], ['ip' => $ip]);

        $statuses = [];
        for ($i = 0; $i < 4; ++$i) {
            $statuses[] = $middleware->process($context('default'), $next)->statusCode;
        }
        self::assertSame([200, 200, 200, 429], $statuses);
        self::assertSame(200, (new RateLimitMiddleware(1, 1, 1))->process($context('one'), $next)->statusCode);

        foreach ([
            [0, 10, 1],
            [1, 0, 1],
            [1, 1, 0],
        ] as [$maxRequests, $window, $maxBuckets]) {
            try {
                new RateLimitMiddleware($maxRequests, $window, $maxBuckets);
                self::fail('Invalid rate-limit boundary was accepted');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testSuffixRoutesRetainTheirOwnParameterNamesAndLongestSuffixWins(): void
    {
        $router = new SwiftRouter();
        $router->get('/files/:json.json', static fn (RequestContext $context): array => $context->params);
        $router->get('/files/:archive.tar.gz', static fn (RequestContext $context): array => $context->params);
        $router->get('/files/:gzip.gz', static fn (RequestContext $context): array => $context->params);
        $router->get('/files/:generic', static fn (RequestContext $context): array => $context->params);

        self::assertSame(['json' => 'report'], $router->dispatch('GET', '/files/report.json')->body);
        self::assertSame(['archive' => 'backup'], $router->dispatch('GET', '/files/backup.tar.gz')->body);
        self::assertSame(['gzip' => 'backup'], $router->dispatch('GET', '/files/backup.gz')->body);

        $root = (new ReflectionProperty(TreeRouter::class, 'root'))->getValue($router);
        self::assertInstanceOf(TreeNode::class, $root);
        self::assertArrayHasKey('GET::', $root->children);
        $methodNode = $root->children['GET::'];
        self::assertInstanceOf(TreeNode::class, $methodNode);
        self::assertArrayHasKey('files', $methodNode->children);
        $filesNode = $methodNode->children['files'];
        self::assertInstanceOf(TreeNode::class, $filesNode);
        self::assertSame(['.tar.gz', '.json', '.gz', ''], array_keys($filesNode->paramChildren));
    }

    public function testExactParameterLimitIsAcceptedAndTheNextCharacterIsRejected(): void
    {
        $router = new SwiftRouter();
        $router->setMaxParamLength(3);
        $router->get('/item/:id', static function (RequestContext $context): string {
            $id = $context->params['id'] ?? '';
            return is_string($id) ? $id : '';
        });

        self::assertSame('abc', $router->dispatch('GET', '/item/abc')->body);
        $this->expectException(\RuntimeException::class);
        $router->dispatch('GET', '/item/abcd');
    }

    public function testDangerousCallableNamesAreCaseInsensitive(): void
    {
        $router = new SwiftRouter();
        $this->expectException(InvalidArgumentException::class);
        $router->get('/exec', 'SYSTEM');
    }

    public function testMatchDeduplicatesMethodsBeforeAllocatingRouteIdentity(): void
    {
        $router = new SwiftRouter();
        $router->match(['GET', 'GET'], '/duplicate', static fn (): string => 'ok', [
            static function (RequestContext $context, callable $next): Response {
                $response = $next($context);
                self::assertInstanceOf(Response::class, $response);
                return $response;
            },
        ]);
        self::assertSame('ok', $router->dispatch('GET', '/duplicate')->body);
        $pipelines = (new ReflectionProperty(TreeRouter::class, 'compiledRoutePipelines'))->getValue($router);
        self::assertIsArray($pipelines);
        self::assertSame([1], array_keys($pipelines));
    }

    public function testGlobalInterfaceMiddlewareInvalidatesAnAlreadyCompiledPipeline(): void
    {
        $router = new SwiftRouter();
        $router->get('/cached', static function (RequestContext $context): string {
            $marker = $context->get('marker', 'missing');
            return is_string($marker) ? $marker : '';
        }, [static function (RequestContext $context, callable $next): Response {
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        }]);
        self::assertSame('missing', $router->dispatch('GET', '/cached')->body);

        $router->use(new class () implements MiddlewareInterface {
            public function process(RequestContext $context, callable $next): Response
            {
                $context->set('marker', 'present');
                return $next($context);
            }
        });

        self::assertSame('present', $router->dispatch('GET', '/cached')->body);
        $router->use(static function (RequestContext $context, callable $next): Response {
            $context->set('marker', 'callable');
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        });
        self::assertSame('callable', $router->dispatch('GET', '/cached')->body);
    }

    public function testGroupsTrimNestedSeparatorsBeforeRegisteringRoutes(): void
    {
        $router = new SwiftRouter();
        $router->group('//api//', static function (SwiftRouter $group): void {
            $group->get('//status//', static fn (): string => 'ok');
        });

        self::assertSame('ok', $router->dispatch('GET', '/api/status')->body);

        $router->group('/parent/', static function (SwiftRouter $group): void {
            $group->group('//child//', static function (SwiftRouter $nested): void {
                $nested->get('/route', static fn (): string => 'nested');
            });
        });
        self::assertSame('nested', $router->dispatch('GET', '/parent/child/route')->body);
    }

    public function testRouteIdsRemainUniqueAcrossPipelines(): void
    {
        $router = new SwiftRouter();
        $middleware = static function (RequestContext $context, callable $next): Response {
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        };
        $router->get('/one/:id', static fn (): string => 'one', [$middleware]);
        $router->get('/two/:id', static fn (): string => 'two', [$middleware]);

        $router->dispatch('GET', '/one/a');
        $router->dispatch('GET', '/two/b');
        $pipelines = (new ReflectionProperty(TreeRouter::class, 'compiledRoutePipelines'))->getValue($router);
        self::assertIsArray($pipelines);
        self::assertCount(2, $pipelines);
        self::assertSame([1, 2], array_keys($pipelines));
    }

    public function testFindRouteHidesInternalRouteIdentityAndStaticLookupReturnsHandler(): void
    {
        $router = new SwiftRouter();
        $handler = static fn (): string => 'static';
        $router->get('/static', $handler);

        $route = $router->findRoute('GET', '/static');
        self::assertNotNull($route);
        self::assertSame($handler, $route['handler']);
        self::assertArrayNotHasKey('routeId', $route);
    }

    public function testControllerValidationUsesValuesAndAllowedNamespaceBoundaries(): void
    {
        $router = new SwiftRouter([__NAMESPACE__ . '\\']);
        $router->get('/controller', [AllowedMutationController::class, 'handle']);
        self::assertSame('controller', $router->dispatch('GET', '/controller')->body);

        try {
            $router->get('/invalid', [123, 'handle']);
            self::fail('Invalid controller value was accepted');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Invalid array handler format', $exception->getMessage());
        }

        $restricted = new SwiftRouter(['App\\Controllers\\']);
        try {
            $restricted->get('/outside', [AllowedMutationController::class, 'handle']);
            self::fail('Controller outside the allowlist was accepted');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'Controller must be in allowed namespace: ' . AllowedMutationController::class . '. Allowed: App\\Controllers\\',
                $exception->getMessage(),
            );
        }
    }

    public function testCacheBoundariesAndStatisticsExposeExactState(): void
    {
        $router = new SwiftRouter();
        $router->setCacheLimit(1);
        $router->get('/cached/:id', static fn (): string => 'ok');
        self::assertSame('ok', $router->dispatch('GET', '/cached/a')->body);
        self::assertSame(1, $router->getStats()['cache_limit']);
        self::assertSame(1, $router->getStats()['cached_routes']);
        $ringAfterLimit = (new ReflectionProperty(TreeRouter::class, 'clockRing'))->getValue($router);
        self::assertIsArray($ringAfterLimit);
        self::assertSame([0], array_keys($ringAfterLimit));
        $pipelineRingAfterLimit = (new ReflectionProperty(TreeRouter::class, 'pipelineRing'))->getValue($router);
        self::assertIsArray($pipelineRingAfterLimit);
        self::assertSame(0, array_key_first($pipelineRingAfterLimit));
        self::assertSame(255, array_key_last($pipelineRingAfterLimit));
        $router->setMaxParamLength(1);
        self::assertSame(0, $router->getStats()['cached_routes']);

        $ring = (new ReflectionProperty(TreeRouter::class, 'clockRing'))->getValue($router);
        self::assertIsArray($ring);
        self::assertSame([0], array_keys($ring));
    }

    public function testCacheRingIndexesAndReferenceBitsAreInitializedDeterministically(): void
    {
        $router = new SwiftRouter();
        $rootRing = (new ReflectionProperty(TreeRouter::class, 'clockRing'))->getValue($router);
        self::assertIsArray($rootRing);
        self::assertSame(0, array_key_first($rootRing));
        self::assertSame(2047, array_key_last($rootRing));

        $router->get('/cached/:id', static fn (): string => 'ok', [
            static function (RequestContext $context, callable $next): Response {
                $response = $next($context);
                self::assertInstanceOf(Response::class, $response);
                return $response;
            },
        ]);
        $router->dispatch('GET', '/cached/a');
        $references = (new ReflectionProperty(TreeRouter::class, 'clockReferences'))->getValue($router);
        self::assertIsArray($references);
        self::assertSame([false], array_values($references));

        $pipelines = (new ReflectionProperty(TreeRouter::class, 'pipelineRing'))->getValue($router);
        self::assertIsArray($pipelines);
        self::assertSame(0, array_key_first($pipelines));
        self::assertSame(255, array_key_last($pipelines));
        $pipelineReferences = (new ReflectionProperty(TreeRouter::class, 'pipelineReferences'))->getValue($router);
        self::assertIsArray($pipelineReferences);
        self::assertSame([false], array_values($pipelineReferences));

        $router->clearCache();
        $cleared = (new ReflectionProperty(TreeRouter::class, 'pipelineRing'))->getValue($router);
        self::assertIsArray($cleared);
        self::assertSame(0, array_key_first($cleared));
        self::assertSame(255, array_key_last($cleared));
    }

    public function testRouteRegistrationReusesPreallocatedCacheRings(): void
    {
        $router = new SwiftRouter();
        $clockRingProperty = new ReflectionProperty(TreeRouter::class, 'clockRing');
        $pipelineRingProperty = new ReflectionProperty(TreeRouter::class, 'pipelineRing');
        $clockRing = $clockRingProperty->getValue($router);
        $pipelineRing = $pipelineRingProperty->getValue($router);

        $router->match(['GET', 'POST'], '/batch/:id', static fn (): string => 'ok');

        self::assertSame($clockRing, $clockRingProperty->getValue($router));
        self::assertSame($pipelineRing, $pipelineRingProperty->getValue($router));
    }

    public function testPipelineClockRetainsARecentlyUsedRouteAfterCapacityIsReached(): void
    {
        $router = new SwiftRouter();
        $middleware = static function (RequestContext $context, callable $next): Response {
            $response = $next($context);
            self::assertInstanceOf(Response::class, $response);
            return $response;
        };
        for ($i = 0; $i <= 257; ++$i) {
            $router->get('/pipeline/' . $i, static fn (): string => (string) $i, [$middleware]);
        }

        self::assertSame('0', $router->dispatch('GET', '/pipeline/0')->body);
        for ($i = 1; $i <= 256; ++$i) {
            self::assertSame((string) $i, $router->dispatch('GET', '/pipeline/' . $i)->body);
        }
        self::assertSame('0', $router->dispatch('GET', '/pipeline/0')->body);
        self::assertSame('257', $router->dispatch('GET', '/pipeline/257')->body);
        self::assertSame('0', $router->dispatch('GET', '/pipeline/0')->body);
        $compiled = (new ReflectionProperty(TreeRouter::class, 'compiledRoutePipelines'))->getValue($router);
        self::assertIsArray($compiled);
        self::assertArrayHasKey(1, $compiled);
        self::assertCount(256, $compiled);
        $pipelineReferences = (new ReflectionProperty(TreeRouter::class, 'pipelineReferences'))->getValue($router);
        self::assertIsArray($pipelineReferences);
        self::assertTrue($pipelineReferences[1]);
    }

    public function testCacheAndPipelineStateAreClearedByConfigurationChanges(): void
    {
        $router = new SwiftRouter();
        $router->get('/cached/:id', static fn (): string => 'ok', [
            static function (RequestContext $context, callable $next): Response {
                $response = $next($context);
                self::assertInstanceOf(Response::class, $response);
                return $response;
            },
        ]);
        self::assertSame('ok', $router->dispatch('GET', '/cached/abc')->body);
        $pipelines = new ReflectionProperty(TreeRouter::class, 'compiledRoutePipelines');
        $compiled = $pipelines->getValue($router);
        self::assertIsArray($compiled);
        self::assertCount(1, $compiled);

        $router->setCacheLimit(0);
        $compiled = $pipelines->getValue($router);
        self::assertIsArray($compiled);
        self::assertCount(0, $compiled);
        $router->setMaxParamLength(2);
        $this->expectException(\RuntimeException::class);
        $router->dispatch('GET', '/cached/abc');
    }

    public function testClockLimitOneAdmitsAndEvictsEntriesWithoutGrowing(): void
    {
        $router = new SwiftRouter();
        $router->setCacheLimit(1);
        $router->get('/cache/:id', static fn (): string => 'ok');
        self::assertSame('ok', $router->dispatch('GET', '/cache/a')->body);
        self::assertSame('ok', $router->dispatch('GET', '/cache/b')->body);
        self::assertSame(1, $router->getStats()['cached_routes']);

        $references = (new ReflectionProperty(TreeRouter::class, 'clockReferences'))->getValue($router);
        self::assertIsArray($references);
        self::assertContains(false, $references);
    }

    public function testPsrAdapterPreservesServerCookiesParsedBodyAndRewindsStream(): void
    {
        $router = new SwiftRouter();
        $router->post('/psr', static fn (): string => 'ok', [
            new class () implements PsrMiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    \PHPUnit\Framework\Assert::assertSame('example.test', $request->getServerParams()['HTTP_HOST']);
                    \PHPUnit\Framework\Assert::assertSame(['sid' => 'abc'], $request->getCookieParams());
                    \PHPUnit\Framework\Assert::assertSame(['name' => 'Ada'], $request->getParsedBody());
                    \PHPUnit\Framework\Assert::assertSame('payload', $request->getBody()->getContents());
                    return $handler->handle($request);
                }
            },
        ]);

        $stream = new Stream('php://temp', 'w+');
        $stream->write('payload');
        $stream->rewind();
        self::assertSame('ok', $router->dispatch('POST', '/psr', [
            'server' => ['HTTP_HOST' => 'example.test'],
            'cookies' => ['sid' => 'abc'],
            'parsed_body' => ['name' => 'Ada'],
            'body' => $stream,
        ])->body);
    }

    public function testPsrAdapterRejectsMalformedHeaderValuesWithoutChangingValidHeaders(): void
    {
        $router = new SwiftRouter();
        $router->get('/psr', static fn (): string => 'ok', [
            new class () implements PsrMiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    \PHPUnit\Framework\Assert::assertSame('yes', $request->getHeaderLine('X-Valid'));
                    \PHPUnit\Framework\Assert::assertSame('', $request->getHeaderLine('X-Invalid'));
                    return $handler->handle($request);
                }
            },
        ]);

        self::assertSame('ok', $router->dispatch('GET', '/psr', [
            'headers' => ['X-Valid' => 'yes', 'X-Invalid' => new \stdClass()],
        ])->body);

        self::assertSame('ok', $router->dispatch('GET', '/psr', [
            'headers' => [0 => 'ignored', 'X-Valid' => 'yes'],
        ])->body);
    }

    public function testPsrAdapterSupportsStringBodiesAndListHeaderValidation(): void
    {
        $router = new SwiftRouter();
        $router->post('/psr', static fn (): string => 'ok', [
            new class () implements PsrMiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    \PHPUnit\Framework\Assert::assertSame('payload', $request->getBody()->getContents());
                    \PHPUnit\Framework\Assert::assertSame('one,two', $request->getHeaderLine('X-List'));
                    \PHPUnit\Framework\Assert::assertSame('', $request->getHeaderLine('X-Bad-List'));
                    return $handler->handle($request);
                }
            },
        ]);

        self::assertSame('ok', $router->dispatch('POST', '/psr', [
            'body' => 'payload',
            'headers' => [
                'X-List' => ['one', 'two'],
                'X-Bad-List' => ['valid', 42],
            ],
        ])->body);
    }

    public function testPsrAdapterRejectsScalarParsedBodyAndAcceptsResources(): void
    {
        $router = new SwiftRouter();
        $router->post('/psr', static fn (): string => 'ok', [
            new class () implements PsrMiddlewareInterface {
                public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                {
                    \PHPUnit\Framework\Assert::assertSame('resource-body', $request->getBody()->getContents());
                    return $handler->handle($request);
                }
            },
        ]);

        $resource = fopen('php://temp', 'w+');
        self::assertIsResource($resource);
        fwrite($resource, 'resource-body');
        rewind($resource);
        self::assertSame('ok', $router->dispatch('POST', '/psr', ['body' => $resource])->body);
        fclose($resource);

        self::assertSame(['error' => 'Internal server error'], $router->dispatch('POST', '/psr', [
            'parsed_body' => 'invalid',
        ])->body);
    }

    public function testTraversalExceptionKeepsItsStablePublicMessage(): void
    {
        $router = new SwiftRouter();
        try {
            $router->get('/users/../admin', static fn (): string => 'no');
            self::fail('Traversal route was accepted');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Path traversal detected in route: /users/../admin', $exception->getMessage());
        }
    }

    public function testExplicitHeadRouteWinsOverGetFallbackAndAllowIsDeterministic(): void
    {
        $router = new SwiftRouter();
        $router->get('/resource', static fn (): string => 'get');
        $router->head('/resource', static fn (): string => 'head');
        $router->post('/resource', static fn (): string => 'post');

        self::assertNull($router->dispatch('HEAD', '/resource')->body);
        self::assertSame('GET, POST, HEAD, OPTIONS', $router->dispatch('DELETE', '/resource')->headers['Allow']);
    }
}

final class AllowedMutationController
{
    public function handle(): string
    {
        return 'controller';
    }
}
