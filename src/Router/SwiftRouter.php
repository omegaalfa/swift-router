<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Router;

use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;

class SwiftRouter extends TreeRouter
{
    /**
     * @param string $path
     * @param callable|array<int|string, mixed> $handler
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function get(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('GET', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * @param string $path
     * @param callable|array<int|string, mixed> $handler
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function post(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('POST', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * @param string $path
     * @param callable|array<int|string, mixed> $handler
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function put(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('PUT', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * @param string $path
     * @param callable|array<int|string, mixed> $handler
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function delete(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('DELETE', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * @param string $path
     * @param callable|array<int|string, mixed> $handler
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function patch(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('PATCH', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * Registra uma rota explícita para HEAD.
     *
     * @param string $path Caminho da rota
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function head(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('HEAD', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * Registra uma rota explícita para OPTIONS.
     *
     * @param string $path Caminho da rota
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function options(string $path, callable|array $handler, array $middlewares = []): self
    {
        $this->addRoute('OPTIONS', $path, $handler, $middlewares);
        return $this;
    }

    /**
     * Registra uma rota para um ou vários métodos HTTP.
     *
     * A lista inteira é validada antes do primeiro registro, evitando estado
     * parcial quando um dos métodos é inválido.
     *
     * @param string|array<int, mixed> $methods Método ou métodos HTTP
     * @param string $path Caminho da rota
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function match(string|array $methods, string $path, callable|array $handler, array $middlewares = []): self
    {
        $methodList = is_array($methods) ? array_values($methods) : [$methods];
        if ($methodList === []) {
            throw new \InvalidArgumentException('At least one HTTP method is required');
        }

        $normalizedMethods = [];
        foreach ($methodList as $method) {
            if (!is_string($method)) {
                throw new \InvalidArgumentException('HTTP methods must be strings');
            }
            $normalizedMethods[] = HttpMethod::fromString($method)->value;
        }

        $methodsToRegister = array_unique($normalizedMethods);
        $this->deferRouteInvalidation(function () use ($methodsToRegister, $path, $handler, $middlewares): void {
            foreach ($methodsToRegister as $method) {
                $this->addRoute($method, $path, $handler, $middlewares);
            }
        });

        return $this;
    }

    /**
     * Registra a mesma rota para todos os métodos suportados pelo Core.
     *
     * @param string $path Caminho da rota
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function any(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->match(HttpMethod::values(), $path, $handler, $middlewares);
    }

    /**
     * Alias fluente de match() para registro explícito de métodos.
     *
     * @param string|array<int, mixed> $methods Método ou métodos HTTP
     * @param string $path Caminho da rota
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|callable> $middlewares
     * @return $this
     */
    public function route(string|array $methods, string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->match($methods, $path, $handler, $middlewares);
    }
}
