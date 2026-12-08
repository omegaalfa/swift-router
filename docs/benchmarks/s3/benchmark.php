<?php

declare(strict_types=1);

use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$routeCount = max(10, (int) ($argv[1] ?? 100));
$iterations = max(100, (int) ($argv[2] ?? 2000));
$samples = max(20, (int) ($argv[3] ?? 100));

/** @return array{median:float,p95:float,p99:float,mean:float,memory_bytes:int} */
function measure(callable $operation, int $iterations, int $samples): array
{
    $values = [];
    $memoryBefore = memory_get_usage(true);
    for ($sample = 0; $sample < $samples; ++$sample) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $operation($sample, $i);
        }
        $values[] = (hrtime(true) - $start) / $iterations;
    }
    sort($values);
    $count = count($values);
    return [
        'median' => $values[(int) floor(($count - 1) * 0.50)],
        'p95' => $values[(int) floor(($count - 1) * 0.95)],
        'p99' => $values[(int) floor(($count - 1) * 0.99)],
        'mean' => array_sum($values) / $count,
        'memory_bytes' => memory_get_usage(true) - $memoryBefore,
    ];
}

/** @return SwiftRouter */
function router(int $routeCount, bool $middleware = false): SwiftRouter
{
    $router = new SwiftRouter();
    for ($i = 0; $i < $routeCount; ++$i) {
        $router->get('/static/' . $i, static fn (): string => 'ok');
    }
    $routeMiddleware = static function (RequestContext $context, callable $next): Response {
        $response = $next($context);
        if (!$response instanceof Response) {
            throw new RuntimeException('Unexpected response type');
        }
        return $response;
    };
    $router->get('/users/:id', static fn (): string => 'ok', $middleware ? [$routeMiddleware] : []);
    return $router;
}

/** @return array<string, mixed> */
function runScenario(int $routeCount, int $iterations, int $samples): array
{
    $static = router($routeCount);
    $dynamic = router($routeCount);
    $dynamic->findRoute('GET', '/users/warm');
    $withMiddleware = router($routeCount, true);
    $churn = router($routeCount);
    $churn->setCacheLimit(0);

    $results = [
        'matching_static' => measure(static function (int $sample, int $i) use ($static, $routeCount): void {
            $static->findRoute('GET', '/static/' . (($sample + $i) % $routeCount));
        }, $iterations, $samples),
        'matching_dynamic_cache_hit' => measure(static function (int $sample, int $i) use ($dynamic): void {
            $dynamic->findRoute('GET', '/users/warm');
        }, $iterations, $samples),
        'matching_dynamic_cache_miss' => measure(static function (int $sample, int $i) use ($churn): void {
            $churn->findRoute('GET', '/users/cold-' . ($sample * 100000 + $i));
        }, $iterations, $samples),
        'dispatch_native' => measure(static function () use ($static): void {
            $static->dispatch('GET', '/static/0');
        }, $iterations, $samples),
        'dispatch_route_middleware' => measure(static function () use ($withMiddleware): void {
            $withMiddleware->dispatch('GET', '/users/warm');
        }, $iterations, $samples),
    ];

    foreach ([0, 25, 50, 75, 100] as $hitRate) {
        $cache = router($routeCount);
        $cache->setCacheLimit(256);
        $hot = '/static/0';
        $cold = 0;
        $results['cache_hit_rate_' . $hitRate] = measure(static function (int $sample, int $i) use ($cache, $hitRate, $hot, &$cold, $routeCount): void {
            if ((($sample * 100 + $i) % 100) < $hitRate) {
                $cache->findRoute('GET', $hot);
                return;
            }
            $cache->findRoute('GET', '/static/' . (($routeCount + $cold++) % $routeCount));
        }, $iterations, $samples);
    }

    return $results;
}

echo json_encode([
    'php' => PHP_VERSION,
    'routes' => $routeCount,
    'iterations' => $iterations,
    'samples' => $samples,
    'opcache_cli' => function_exists('opcache_get_status') ? (bool) ini_get('opcache.enable_cli') : false,
    'results' => runScenario($routeCount, $iterations, $samples),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
