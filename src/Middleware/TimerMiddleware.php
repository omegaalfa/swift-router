<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Middleware;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;

class TimerMiddleware implements MiddlewareInterface
{
    public function process(RequestContext $context, callable $next): Response
    {
        $start = hrtime(true);
        if (!is_int($start)) {
            throw new \RuntimeException('Monotonic clock returned an invalid value');
        }
        $response = $next($context);
        $end = hrtime(true);
        if (!is_int($end)) {
            throw new \RuntimeException('Monotonic clock returned an invalid value');
        }
        $startNs = $start;
        $endNs = $end;
        $duration = ($endNs - $startNs) / 1_000_000_000;

        return $response->withHeader('X-Response-Time', sprintf('%.3fms', $duration * 1000));
    }
}
