<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use InvalidArgumentException;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;
use Omegaalfa\SwiftRouter\Router\TreeRouter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class MatchingRegressionTest extends TestCase
{
    public function testFallbackDiscardsParametersFromFailedStaticBranch(): void
    {
        foreach (['GET', 'POST', 'PUT', 'DELETE'] as $method) {
            $router = new SwiftRouter();
            $router->addRoute($method, '/:tenant/files/new/:discard/details', static fn () => 'failed');
            $handler = static fn () => 'fallback';
            $router->addRoute($method, '/:tenant/files/:id/:action/edit', $handler);

            for ($i = 0; $i < 3; ++$i) {
                $route = $router->findRoute(strtolower($method), '/acme/files/new/value/edit');
                self::assertNotNull($route);
                self::assertSame($handler, $route['handler']);
                self::assertSame(['tenant' => 'acme', 'id' => 'new', 'action' => 'value'], $route['params']);
                $router->clearCache();
            }
            self::assertNull($router->findRoute($method, '/acme/files/new/value/missing'));
        }
    }

    public function testDeepUncachedRouteAndRepeatedParameterNames(): void
    {
        $router = new SwiftRouter();
        $prefix = '/' . implode('/', array_fill(0, 128, 'segment'));
        $router->get($prefix . '/:id/:id', static fn () => null);
        for ($i = 0; $i < 10; ++$i) {
            $route = $router->findRoute('GET', $prefix . '/first/' . $i);
            self::assertNotNull($route);
            self::assertSame(['id' => (string) $i], $route['params']);
        }
    }

    public function testSuffixedParameterBranchesDoNotCollideWithEachOtherOrGenericRoutes(): void
    {
        foreach ([
            static function (): SwiftRouter {
                $router = new SwiftRouter();
                $router->get('/files/:name', static function (\Omegaalfa\SwiftRouter\Router\RequestContext $context): string {
                    $name = $context->params['name'];
                    if (!is_string($name)) {
                        throw new \LogicException('Unexpected parameter type');
                    }
                    return 'generic:' . $name;
                });
                $router->get('/files/:name.json', static fn (): string => 'json');
                $router->get('/files/:name.xml', static fn (): string => 'xml');
                return $router;
            },
            static function (): SwiftRouter {
                $router = new SwiftRouter();
                $router->get('/files/:name.xml', static fn (): string => 'xml');
                $router->get('/files/:name.json', static fn (): string => 'json');
                $router->get('/files/:name', static function (\Omegaalfa\SwiftRouter\Router\RequestContext $context): string {
                    $name = $context->params['name'];
                    if (!is_string($name)) {
                        throw new \LogicException('Unexpected parameter type');
                    }
                    return 'generic:' . $name;
                });
                return $router;
            },
        ] as $factory) {
            $router = $factory();
            foreach ([
                ['/files/report.json', 'json'],
                ['/files/report.xml', 'xml'],
                ['/files/report.txt', 'generic:report.txt'],
            ] as [$path, $expected]) {
                self::assertSame($expected, $router->dispatch('GET', $path)->body);
                $router->clearCache();
                self::assertSame($expected, $router->dispatch('GET', $path)->body);
            }
        }
    }

    public function testSuffixedParametersCannotBeEmpty(): void
    {
        $router = new SwiftRouter();
        $router->get('/files/:name.json', static fn (): string => 'matched');

        self::expectException(\RuntimeException::class);
        $router->dispatch('GET', '/files/.json');
    }

    public function testDuplicateMethodAndPathUsesLastRegistration(): void
    {
        $router = new SwiftRouter();
        $router->get('/same', static fn (): string => 'first');
        $router->get('/same', static fn (): string => 'last');

        self::assertSame('last', $router->dispatch('GET', '/same')->body);
    }

    public function testCachePromotionEvictionAndRegistrationPrecedence(): void
    {
        $router = new SwiftRouter();
        $router->setCacheLimit(2);
        $router->get('/users/:id', static fn () => 'dynamic');
        foreach (['a', 'b', 'a', 'c'] as $id) {
            $router->findRoute('GET', '/users/' . $id);
        }
        $cache = (new ReflectionProperty(TreeRouter::class, 'routeCache'))->getValue($router);
        self::assertIsArray($cache);
        self::assertSame(['/GET::/users/a', '/GET::/users/c'], array_keys($cache));

        $handler = static fn () => 'static';
        $router->get('/users/a', $handler);
        self::assertSame(0, $router->getStats()['cached_routes']);
        $route = $router->findRoute('GET', '/users/a');
        self::assertNotNull($route);
        self::assertSame($handler, $route['handler']);
    }

    public function testNormalizedStaticLookupAndReturnedArraysRemainIndependent(): void
    {
        $router = new SwiftRouter();
        $handler = static fn () => null;
        $router->get('/users/a%20b', $handler);
        $router->get('/users/:id', $handler);
        $static = $router->findRoute('get', '//users//a%20b///');
        self::assertNotNull($static);
        self::assertSame($handler, $static['handler']);
        self::assertSame([], $static['params']);
        self::assertSame(0, $router->getStats()['cached_routes']);
        $result = $router->findRoute('GET', '/users/42');
        self::assertNotNull($result);
        $result['params']['id'] = 'changed';
        $fresh = $router->findRoute('GET', '/users/42');
        self::assertNotNull($fresh);
        self::assertSame(['id' => '42'], $fresh['params']);

        $this->expectException(InvalidArgumentException::class);
        $router->findRoute('GET', '/users/%5c');
    }

    public function testCacheMatchesLruAcrossCompactionAndLimitChanges(): void
    {
        $router = new SwiftRouter();
        $router->get('/users/:id', static fn () => null);
        $property = new ReflectionProperty(TreeRouter::class, 'routeCache');
        foreach ([0, 1, 2, 16, 2, 0, 1] as $limit) {
            $router->setCacheLimit($limit);
            for ($i = 0; $i < 300; ++$i) {
                $id = (string) (($i * 17) % 31);
                $route = $router->findRoute('GET', '/users/' . $id);
                self::assertNotNull($route);
                self::assertSame(['id' => $id], $route['params']);
                $cache = $property->getValue($router);
                self::assertIsArray($cache);
                self::assertLessThanOrEqual($limit, count($cache));
            }
        }
        $router->clearCache();
        self::assertSame([], $property->getValue($router));
    }
}
