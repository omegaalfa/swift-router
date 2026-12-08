<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Tests;

use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;
use Omegaalfa\SwiftRouter\Router\HttpMethod;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SwiftRouterHelpersTest extends TestCase
{
    public function testHttpHelperMethodsChainAndDispatch(): void
    {
        $router = new SwiftRouter();

        $post = $router->post('/post', fn (RequestContext $context, Response $response) => 'post');
        $put = $router->put('/put', fn (RequestContext $context, Response $response) => 'put');
        $delete = $router->delete('/delete', fn (RequestContext $context, Response $response) => 'delete');
        $patch = $router->patch('/patch', fn (RequestContext $context, Response $response) => 'patch');

        $this->assertSame($router, $post);
        $this->assertSame($router, $put);
        $this->assertSame($router, $delete);
        $this->assertSame($router, $patch);

        $this->assertSame('post', $router->dispatch('POST', '/post')->body);
        $this->assertSame('put', $router->dispatch('PUT', '/put')->body);
        $this->assertSame('delete', $router->dispatch('DELETE', '/delete')->body);
        $this->assertSame('patch', $router->dispatch('PATCH', '/patch')->body);
    }

    public function testRequestContextAccessors(): void
    {
        $context = new RequestContext('GET', '/resource', ['id' => '9'], ['role' => 'admin']);
        $this->assertSame('admin', $context->get('role'));
        $this->assertTrue($context->has('role'));
        $this->assertSame('admin', $context->get('role', 'fallback'));

        $context->set('debug', true);
        $this->assertTrue($context->get('debug'));

        $this->assertSame('fallback', $context->get('unknown', 'fallback'));
        $this->assertFalse($context->has('unknown'));
    }

    public function testHeadOptionsMatchAnyAndRouteAreFluent(): void
    {
        $router = new SwiftRouter();
        $handler = static fn (): string => 'ok';

        $this->assertSame($router, $router->head('/head', $handler));
        $this->assertSame($router, $router->options('/options', $handler));
        $this->assertSame($router, $router->match(['GET', 'POST'], '/matched', $handler));
        $this->assertSame($router, $router->route('PUT', '/routed', $handler));
        $this->assertSame($router, $router->any('/any', $handler));

        self::assertSame(200, $router->dispatch('HEAD', '/head')->statusCode);
        self::assertNull($router->dispatch('HEAD', '/head')->body);
        self::assertSame('ok', $router->dispatch('OPTIONS', '/options')->body);
        self::assertSame('ok', $router->dispatch('GET', '/matched')->body);
        self::assertSame('ok', $router->dispatch('POST', '/matched')->body);
        self::assertSame('ok', $router->dispatch('PUT', '/routed')->body);
        foreach (HttpMethod::values() as $method) {
            $response = $router->dispatch($method, '/any');
            self::assertSame(200, $response->statusCode);
            if ($method === 'HEAD') {
                self::assertNull($response->body);
                continue;
            }
            self::assertSame('ok', $response->body);
        }
    }

    public function testMatchValidatesAllMethodsBeforeRegisteringAnyRoute(): void
    {
        $router = new SwiftRouter();
        try {
            $router->match(['GET', 'TRACE'], '/partial', static fn (): string => 'never');
            self::fail('Expected invalid method to be rejected');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Invalid HTTP method', $exception->getMessage());
        }
        self::assertNull($router->findRoute('GET', '/partial'));
    }

    public function testMatchRejectsInvalidHandlerWithoutPartialRegistration(): void
    {
        $router = new SwiftRouter();
        try {
            $router->match(['GET', 'POST'], '/invalid', ['only-one']);
            self::fail('Expected invalid handler to be rejected');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Array handler', $exception->getMessage());
        }

        self::assertNull($router->findRoute('GET', '/invalid'));
        self::assertNull($router->findRoute('POST', '/invalid'));
    }

    public function testConnectAndTraceRemainUnsupportedByTheCore(): void
    {
        self::assertFalse(HttpMethod::isValid('CONNECT'));
        self::assertFalse(HttpMethod::isValid('TRACE'));
    }
}
