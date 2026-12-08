<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use Omegaalfa\SwiftRouter\Router\SwiftRouter;
use Omegaalfa\SwiftRouter\Router\TreeRouter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class RouteCacheRegressionTest extends TestCase
{
    public function testSustainedChurnPreservesParametersAndBoundedClockCache(): void
    {
        $router = new SwiftRouter();
        $router->get('/users/:id', static fn () => null);
        $cache = new ReflectionProperty(TreeRouter::class, 'routeCache');
        for ($i = 0; $i < 12000; ++$i) {
            $id = $i % 4 === 0 ? 'hot-' . ($i % 128) : 'unique-' . $i;
            $route = $router->findRoute('GET', '/users/' . $id);
            self::assertNotNull($route);
            self::assertSame(['id' => $id], $route['params']);
            if ($i % 127 === 0) {
                $value = $cache->getValue($router);
                self::assertIsArray($value);
                self::assertLessThanOrEqual(2048, count($value));
            }
        }

        $value = $cache->getValue($router);
        self::assertIsArray($value);
        self::assertLessThanOrEqual(2048, count($value));
        self::assertSame(count($value), $router->getStats()['cached_routes']);
        $router->clearCache();
        self::assertSame([], $cache->getValue($router));
        $route = $router->findRoute('GET', '/users/fresh');
        self::assertNotNull($route);
        self::assertSame(['id' => 'fresh'], $route['params']);
    }

    public function testClockVariantRespectsLimitSecondChanceResizeAndClear(): void
    {
        $router = new SwiftRouter();
        $router->get('/users/:id', static fn () => null);
        foreach (['a', 'b'] as $id) {
            $route = $router->findRoute('GET', '/users/' . $id);
            self::assertNotNull($route);
            self::assertSame(['id' => $id], $route['params']);
        }
        // Hit a receives a second chance; b is evicted first.
        $router->findRoute('GET', '/users/a');
        $router->setCacheLimit(2);
        $router->findRoute('GET', '/users/c');
        $route = $router->findRoute('GET', '/users/a');
        self::assertNotNull($route);
        self::assertSame(['id' => 'a'], $route['params']);
        self::assertLessThanOrEqual(2, $router->getStats()['cached_routes']);
        $router->setCacheLimit(1);
        self::assertLessThanOrEqual(1, $router->getStats()['cached_routes']);
        $router->clearCache();
        self::assertSame(0, $router->getStats()['cached_routes']);
        $route = $router->findRoute('GET', '/users/fresh');
        self::assertNotNull($route);
        self::assertSame(['id' => 'fresh'], $route['params']);
    }
}
