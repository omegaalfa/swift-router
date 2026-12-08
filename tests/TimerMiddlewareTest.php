<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Middleware;

final class MicrotimeOverride
{
    /**
     * @var array<int, float>
     */
    private static array $values = [];

    public static function push(float $value): void
    {
        self::$values[] = $value;
    }

    public static function next(bool $getAsFloat = false): float
    {
        if (empty(self::$values)) {
            return (float) \microtime($getAsFloat);
        }

        return (float) array_shift(self::$values);
    }

    public static function reset(): void
    {
        self::$values = [];
    }
}

final class HrtimeOverride
{
    /** @var list<int> */
    private static array $values = [];
    public static function push(int $value): void
    {
        self::$values[] = $value;
    }
    /** @return int|list<int> */
    public static function next(bool $asNumber = false): int|array
    {
        if (self::$values === []) {
            $value = \hrtime($asNumber);
            if (is_array($value)) {
                return [(int) $value[0], (int) $value[1]];
            }
            return (int) $value;
        }
        $value = array_shift(self::$values);
        return $value;
    }
    public static function reset(): void
    {
        self::$values = [];
    }
}

if (!function_exists(__NAMESPACE__ . '\\microtime')) {
    function microtime(bool $getAsFloat = false): float
    {
        return MicrotimeOverride::next($getAsFloat);
    }
}
if (!function_exists(__NAMESPACE__ . '\\hrtime')) {
    /** @return int|list<int> */
    function hrtime(bool $asNumber = false): int|array
    {
        return HrtimeOverride::next($asNumber);
    }
}

namespace Omegaalfa\SwiftRouter\Tests;

use Omegaalfa\SwiftRouter\Middleware\MicrotimeOverride;
use Omegaalfa\SwiftRouter\Middleware\HrtimeOverride;
use Omegaalfa\SwiftRouter\Middleware\TimerMiddleware;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use PHPUnit\Framework\TestCase;

final class TimerMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        MicrotimeOverride::reset();
        HrtimeOverride::reset();
    }

    public function testTimerRecordsAccurateDuration(): void
    {
        HrtimeOverride::push(1_000_000_000);
        HrtimeOverride::push(1_100_000_000);

        $middleware = new TimerMiddleware();
        $response = $middleware->process(
            new RequestContext('GET', '/'),
            static fn () => new Response('ok')
        );

        $this->assertSame('ok', $response->body);
        $this->assertSame('100.000ms', $response->headers['X-Response-Time']);
    }

    public function testTimerUsesNanosecondsWithoutRoundingAwaySubMillisecondPrecision(): void
    {
        HrtimeOverride::push(0);
        HrtimeOverride::push(1_000_000_000_000);

        $response = (new TimerMiddleware())->process(
            new RequestContext('GET', '/'),
            static fn () => new Response('ok')
        );

        $this->assertSame('1000000.000ms', $response->headers['X-Response-Time']);
    }
}
