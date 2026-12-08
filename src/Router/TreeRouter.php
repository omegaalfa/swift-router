<?php

declare(strict_types=1);

namespace Omegaalfa\SwiftRouter\Router;

use InvalidArgumentException;
use Omegaalfa\SwiftRouter\Interfaces\MiddlewareInterface;
use Psr\Http\Server\MiddlewareInterface as PsrMiddlewareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Laminas\Diactoros\Response as DiactorosResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Stream;
use RuntimeException;
use Throwable;
use Closure;

class TreeRouter
{
    /**
     * @var TreeNode
     */
    protected TreeNode $root;

    /** @var array<string, array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>,routeId:int}> */
    private array $staticMap = [];

    /** @var array<string, array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>,routeId:int}> */
    private array $routeCache = [];

    /** @var string Prefixo atual do grupo */
    private string $groupPrefix = '';

    /** @var array<int,MiddlewareInterface|PsrMiddlewareInterface|callable> Middlewares do grupo atual */
    private array $groupMiddlewares = [];

    /**
     * @var int
     */
    private int $cacheLimit = 2048;

    /** @var array<string, bool> */
    private array $clockReferences = [];
    /** @var array<int, string|null> */
    private array $clockRing = [];
    private int $clockFill = 0;
    private int $clockHand = 0;

    /** @var array<MiddlewareInterface> Middlewares globais */
    private array $globalMiddlewares = [];
    /** @var array<int, callable> Pipelines compilados por identidade da rota. */
    private array $compiledRoutePipelines = [];
    /** @var array<int,bool> */
    private array $pipelineReferences = [];
    /** @var array<int,int|null> */
    private array $pipelineRing = [];
    private int $pipelineFill = 0;
    private int $pipelineHand = 0;
    private int $pipelineCapacity = 256;

    /** @var int Tamanho máximo de parâmetro de rota */
    private int $maxParamLength = 255;

    /** @var array<string> Namespaces permitidos para controllers */
    private array $allowedNamespaces = [];
    private int $nextRouteId = 1;

    /** @param array<int, string> $allowedNamespaces */
    public function __construct(array $allowedNamespaces = [])
    {
        $this->root = new TreeNode();
        $this->allowedNamespaces = $allowedNamespaces;
        $this->clockRing = array_fill(0, $this->cacheLimit, null);
    }


    /**
     * @param callable|MiddlewareInterface $middleware
     * @return $this
     */
    public function use(callable|MiddlewareInterface $middleware): self
    {
        if ($middleware instanceof MiddlewareInterface) {
            $this->globalMiddlewares[] = $middleware;
            $this->clearPipelineCaches();
            return $this;
        }

        $this->globalMiddlewares[] = new class ($middleware) implements MiddlewareInterface {
            /**
             * @var callable(RequestContext, callable): Response
             */
            private $callable;

            public function __construct(callable $callable)
            {
                $this->callable = $callable;
            }

            public function process(RequestContext $context, callable $next): Response
            {
                return ($this->callable)($context, $next);
            }
        };
        $this->clearPipelineCaches();

        return $this;
    }

    /**
     * Cria um grupo de rotas com prefixo e middlewares compartilhados
     *
     * @param string $prefix Prefixo do grupo (/api, /admin, etc)
     * @param callable $callback Callback que recebe o router
     * @param array<int, MiddlewareInterface|PsrMiddlewareInterface|callable> $middlewares Middlewares aplicados a todas as rotas do grupo
     *
     * @example
     * $router->group('/api/v1', function($router) {
     *     $router->get('/users', $handler);      // /api/v1/users
     *     $router->post('/users', $handler);     // /api/v1/users
     * }, [new AuthMiddleware($expectedToken)]);
     */
    public function group(string $prefix, callable $callback, array $middlewares = []): void
    {
        // Salva estado anterior
        $previousPrefix = $this->groupPrefix;
        $previousMiddlewares = $this->groupMiddlewares;

        // Aplica novo estado
        $this->groupPrefix = $this->buildGroupPath($prefix);
        $this->groupMiddlewares = array_merge($this->groupMiddlewares, $middlewares);

        try {
            $callback($this);
        } finally {
            $this->groupPrefix = $previousPrefix;
            $this->groupMiddlewares = $previousMiddlewares;
        }
    }

    /**
     * Constrói o caminho completo considerando o prefixo do grupo
     *
     * @param string $path Caminho da rota
     * @return string Caminho completo com prefixo
     */
    private function buildGroupPath(string $path): string
    {
        $prefix = trim($this->groupPrefix, '/');
        $path = trim($path, '/');

        if ($prefix === '') {
            return '/' . $path;
        }

        if ($path === '') {
            return '/' . $prefix;
        }

        return '/' . $prefix . '/' . $path;
    }

    /**
     * Adiciona uma rota
     *
     * @param string $method Método HTTP (GET, POST, PUT, DELETE, etc)
     * @param string $path Padrão da rota (/users/:id)
     * @param callable|array<int|string, mixed> $handler Handler da rota
     * @param array<int, MiddlewareInterface|PsrMiddlewareInterface|callable> $middlewares Middlewares opcionais
     */
    public function addRoute(string $method, string $path, callable|array $handler, array $middlewares = []): void
    {
        // Valida e normaliza o método
        $method = HttpMethod::fromString($method)->value;

        // Valida e normaliza o handler
        $handler = $this->validateAndNormalizeHandler($handler);

        // Aplica prefixo do grupo se existir e normaliza o path
        $fullPath = $this->normalizePath(
            $this->groupPrefix ? $this->buildGroupPath($path) : $path
        );

        // Combina middlewares do grupo com os da rota
        $allMiddlewares = array_merge($this->groupMiddlewares, $middlewares);
        /** @var list<MiddlewareInterface|PsrMiddlewareInterface> $allMiddlewares */

        // A tabela de rotas mudou; nenhum resultado derivado pode sobreviver.
        $this->clearCache();

        // Adiciona método ao caminho para evitar conflitos
        $routePath = $method . '::' . $fullPath;

        // normalize without excessive trimming
        $p = ltrim($routePath, '/');

        // register static fast-path (only quando o caminho não tem parâmetros)
        if (!str_contains($fullPath, ':')) {
            $this->staticMap['/' . $p] = [
                'handler' => $handler,
                'middlewares' => $allMiddlewares,
                'params' => [],
                'routeId' => $this->nextRouteId,
            ];
        }

        $currentNode = $this->root;
        $parts = $p === '' ? [] : explode('/', $p);

        $parameterNames = [];
        foreach ($parts as $segment) {
            if ($segment === '') {
                continue;
            }

            if ($segment[0] === ':') {
                $placeholder = substr($segment, 1);
                $dot = strpos($placeholder, '.');
                $name = $dot === false ? $placeholder : substr($placeholder, 0, $dot);
                $suffix = $dot === false ? null : substr($placeholder, $dot);
                $suffixKey = $suffix ?? '';
                if (!isset($currentNode->paramChildren[$suffixKey])) {
                    $currentNode->paramChildren[$suffixKey] = new TreeNode();
                }
                $currentNode->paramChild ??= $currentNode->paramChildren[$suffixKey];
                $currentNode->paramName ??= $name;
                $currentNode->paramSuffix ??= $suffix;
                uksort(
                    $currentNode->paramChildren,
                    static function (string $left, string $right): int {
                        if ($left === $right) {
                            return 0;
                        }
                        if ($left === '') {
                            return 1;
                        }
                        if ($right === '') {
                            return -1;
                        }
                        $lengthComparison = strlen($right) <=> strlen($left);
                        return $lengthComparison !== 0 ? $lengthComparison : $left <=> $right;
                    },
                );
                $parameterNames[] = $name;
                $currentNode = $currentNode->paramChildren[$suffixKey];
                continue;
            }

            $currentNode->children[$segment] ??= new TreeNode();
            $currentNode = $currentNode->children[$segment];
        }

        $currentNode->isEndOfRoute = true;
        $currentNode->handler = $handler;
        $currentNode->middlewares = $allMiddlewares;
        $currentNode->parameterNames = $parameterNames;
        $currentNode->routeId = $this->nextRouteId++;
    }

    /**
     * Valida e normaliza o handler
     *
     * @param callable|array<int|string, mixed> $handler
     * @return callable
     * @throws InvalidArgumentException
     */
    private function validateAndNormalizeHandler(callable|array $handler): callable
    {
        if (is_array($handler)) {
            return $this->normalizeArrayHandler($handler);
        }

        if (is_string($handler)) {
            // Bloquear funções perigosas
            $dangerous = [
                'system', 'exec', 'passthru', 'shell_exec', 'eval',
                'assert', 'create_function', 'call_user_func', 'call_user_func_array'
            ];

            if (in_array(strtolower($handler), $dangerous, true)) {
                throw new InvalidArgumentException("Dangerous callable not allowed: {$handler}");
            }
        }

        return $handler;
    }

    /**
     * @param array<int|string, mixed> $handler
     * @return callable
     */
    protected function normalizeArrayHandler(array $handler): callable
    {
        if (count($handler) !== 2) {
            throw new InvalidArgumentException(
                'Array handler must be [ControllerClass, method]'
            );
        }

        $values = array_values($handler);
        [$controller, $method] = $values;

        if (!is_string($controller) || !is_string($method)) {
            throw new InvalidArgumentException(
                'Invalid array handler format'
            );
        }

        // Valida que a classe existe
        if (!class_exists($controller)) {
            throw new InvalidArgumentException(
                "Controller class does not exist: {$controller}"
            );
        }

        // Valida namespace se configurado
        if (!empty($this->allowedNamespaces)) {
            $isAllowed = false;
            foreach ($this->allowedNamespaces as $namespace) {
                if (str_starts_with($controller, rtrim($namespace, '\\') . '\\')) {
                    $isAllowed = true;
                    break;
                }
            }

            if (!$isAllowed) {
                throw new InvalidArgumentException(
                    "Controller must be in allowed namespace: {$controller}. " .
                    "Allowed: " . implode(', ', $this->allowedNamespaces)
                );
            }
        }

        return static function (...$args) use ($controller, $method) {
            $instance = new $controller();

            if (!method_exists($instance, $method)) {
                throw new RuntimeException(
                    "Method {$method} does not exist on {$controller}"
                );
            }

            return $instance->$method(...$args);
        };
    }

    /**
     * Normaliza e valida o path da rota
     *
     * @param string $path
     * @return string
     * @throws InvalidArgumentException
     */
    private function normalizePath(string $path): string
    {
        // Remove slashes duplicados
        if (str_contains($path, '//')) {
            $path = (string) preg_replace('#/+#', '/', $path);
        }

        // Remove trailing slash (exceto root)
        $path = $path !== '/' ? rtrim($path, '/') : '/';

        // Detecta path traversal
        // Without percent escapes, decoding cannot introduce traversal tokens.
        $decoded = str_contains($path, '%') ? urldecode($path) : $path;
        if (str_contains($decoded, '..') || str_contains($decoded, '\\')) {
            throw new InvalidArgumentException('Path traversal detected in route: ' . $path);
        }

        return $path;
    }

    /**
     * Busca e executa uma rota com middlewares
     *
     * @param string $method Método HTTP
     * @param string $path Caminho da requisição
     * @param array<string, mixed> $initialData Dados iniciais para o contexto
     * @return Response Resposta processada
     * @throws RuntimeException Se rota não for encontrada
     * @throws InvalidArgumentException Se método HTTP for inválido
     */
    public function dispatch(string $method, string $path, array $initialData = []): Response
    {
        // Valida o método HTTP
        $validatedMethod = HttpMethod::fromString($method);
        $originalMethod = $validatedMethod->value;

        $searchMethod = $originalMethod;
        $route = $this->findRouteInternal($searchMethod, $path);
        if ($route === null && $originalMethod === 'HEAD') {
            $searchMethod = 'GET';
            $route = $this->findRouteInternal($searchMethod, $path);
        }

        // Se não encontrou e é OPTIONS, retorna lista de métodos permitidos
        if ($route === null && $originalMethod === 'OPTIONS') {
            $options = $this->handleOptions($path);
            if ($options !== null) {
                return $options;
            }
        }

        if ($route === null && $this->pathHasAnyRoute($path)) {
            return (new Response())->withStatus(405)->withHeader('Allow', $this->allowedMethods($path));
        }

        if ($route === null) {
            throw new RuntimeException("Route not found: {$originalMethod} {$path}");
        }

        // Cria contexto da requisição
        $context = new RequestContext($originalMethod, $path, $route['params'], $initialData);
        $handler = $route['handler'];

        // Combina middlewares: globais + específicos da rota
        if ($this->globalMiddlewares === [] && $route['middlewares'] === []) {
            $result = $handler($context, new Response());
            $response = $result instanceof Response ? $result : new Response($result);
            return $originalMethod === 'HEAD' ? $response->withBody(null) : $response;
        } elseif ($this->globalMiddlewares === []) {
            $pipelineKey = $route['routeId'];
            $chain = $this->getOrBuildPipeline($pipelineKey, $handler, $route['middlewares']);
            /** @var Response $response */
            $response = $chain($context);
            return $originalMethod === 'HEAD' ? $response->withBody(null) : $response;
        }

        if ($route['middlewares'] === []) {
            $allMiddlewares = $this->globalMiddlewares;
        } else {
            /** @var list<MiddlewareInterface|PsrMiddlewareInterface> $allMiddlewares */
            $allMiddlewares = array_values(array_merge($this->globalMiddlewares, $route['middlewares']));

        }

        // Cria a cadeia de execução (middlewares + handler)

        // Constrói a cadeia de middlewares (de trás para frente)
        /** @var list<MiddlewareInterface|PsrMiddlewareInterface> $allMiddlewares */
        $allMiddlewares = array_values($allMiddlewares);
        $chain = $this->getOrBuildPipeline($route['routeId'], $handler, $allMiddlewares);

        /** @var Response $response */
        $response = $chain($context);

        // Se era HEAD, remove o body
        if ($originalMethod === 'HEAD') {
            $response = $response->withBody(null);
        }

        return $response;
    }

    /**
     * Busca uma rota sem executar
     *
     * @param string $method Método HTTP
     * @param string $path Caminho da requisição
     * @return array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>}|null
     */
    public function findRoute(string $method, string $path): ?array
    {
        // Valida e normaliza o método
        $method = HttpMethod::fromString($method)->value;

        $route = $this->findRouteInternal($method, $path);
        if ($route !== null) {
            unset($route['routeId']);
        }
        return $route;
    }

    /**
     * Internal matcher for dispatch, which already has a normalized method.
     *
     * @param string $method
     * @param string $path
     * @return array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>,routeId:int}|null
     */
    private function findRouteInternal(string $method, string $path): ?array
    {

        $fullPath = $method . '::' . $path;
        $normalized = '/' . $fullPath;

        // An exact registered path has already passed normalization and validation.
        if (isset($this->staticMap[$normalized])) {
            return $this->staticMap[$normalized];
        }

        $normalizedPath = $this->normalizePath($path);
        if ($normalizedPath !== $path) {
            $fullPath = $method . '::' . $normalizedPath;
            $normalized = '/' . $fullPath;
            if (isset($this->staticMap[$normalized])) {
                return $this->staticMap[$normalized];
            }
        }

        // cache
        if (isset($this->routeCache[$normalized])) {
            $entry = $this->routeCache[$normalized];
            $this->clockReferences[$normalized] = true;
            return $entry;
        }

        $parts = explode('/', $fullPath);
        /** @var list<string> $emptyParams */
        $emptyParams = [];
        $result = $this->matchNode($this->root, $parts, 0, $emptyParams);

        if ($result !== null) {

            $this->clockInsert($normalized, $result);

            return $result;
        }

        return null;
    }

    /** @param array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>,routeId:int} $entry */
    private function clockInsert(string $key, array $entry): void
    {
        if ($this->cacheLimit < 1) {
            return;
        }
        if ($this->clockFill < $this->cacheLimit) {
            $slot = $this->clockFill++;
            $this->clockRing[$slot] = $key;
            $this->clockReferences[$key] = false;
            $this->routeCache[$key] = $entry;
            return;
        }

        while (true) {
            $slot = $this->clockHand;
            $victim = $this->clockRing[$slot];
            $this->clockHand = ($slot + 1) % $this->cacheLimit;
            if ($victim !== null && !empty($this->clockReferences[$victim])) {
                $this->clockReferences[$victim] = false;
                continue;
            }
            if ($victim !== null) {
                unset($this->routeCache[$victim], $this->clockReferences[$victim]);
            }
            $this->clockRing[$slot] = $key;
            $this->clockReferences[$key] = false;
            $this->routeCache[$key] = $entry;
            return;
        }
    }

    /**
     * Match exact children before parameter children, falling back when an
     * exact branch does not lead to a complete route.
     *
     * @param list<string> $parts
     * @param list<string> $params
     * @return array{handler:callable,middlewares:array<int,MiddlewareInterface|PsrMiddlewareInterface|callable>,params:array<string,string>,routeId:int}|null
     */
    private function matchNode(TreeNode $node, array $parts, int $index, array $params): ?array
    {
        if ($index >= count($parts)) {
            if (!$node->isEndOfRoute || $node->handler === null) {
                return null;
            }
            return [
                'handler' => $node->handler,
                'middlewares' => $node->middlewares,
                'params' => $this->mapParameters($node, $params),
                'routeId' => $node->routeId,
            ];
        }

        $segment = $parts[$index];
        if (isset($node->children[$segment])) {
            $result = $this->matchNode($node->children[$segment], $parts, $index + 1, $params);
            if ($result !== null) {
                return $result;
            }
        }

        foreach ($node->paramChildren as $suffix => $paramChild) {
            if ($segment === '') {
                continue;
            }
            $value = $segment;
            if ($suffix !== '') {
                if (!str_ends_with($segment, $suffix)) {
                    continue;
                }
                $value = substr($segment, 0, -strlen($suffix));
                if ($value === '') {
                    continue;
                }
            }
            if (strlen($value) > $this->maxParamLength) {
                throw new RuntimeException(
                    "Route parameter exceeds maximum length of {$this->maxParamLength} characters",
                );
            }
            $nextParams = $params;
            $nextParams[] = $value;
            $result = $this->matchNode($paramChild, $parts, $index + 1, $nextParams);
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Trata requisições OPTIONS retornando métodos permitidos
     *
     * @param string $path
     * @return Response
     */
    private function handleOptions(string $path): ?Response
    {
        $methods = [];
        foreach (['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'HEAD'] as $method) {
            if ($this->findRoute($method, $path) !== null) {
                $methods[] = $method;
            }
        }

        if (in_array('GET', $methods, true) && !in_array('HEAD', $methods, true)) {
            $methods[] = 'HEAD';
        }

        if ($methods === []) {
            return null;
        }

        $methods[] = 'OPTIONS';

        return (new Response())
            ->withHeader('Allow', implode(', ', array_unique($methods)))
            ->withStatus(204);
    }

    private function pathHasAnyRoute(string $path): bool
    {
        foreach (HttpMethod::values() as $method) {
            if ($this->findRouteInternal($method, $path) !== null) {
                return true;
            }
        }
        return false;
    }

    private function allowedMethods(string $path): string
    {
        $methods = [];
        foreach (HttpMethod::values() as $method) {
            if ($this->findRouteInternal($method, $path) !== null) {
                $methods[] = $method;
            }
        }
        if (in_array('GET', $methods, true) && !in_array('HEAD', $methods, true)) {
            $methods[] = 'HEAD';
        }
        if (!in_array('OPTIONS', $methods, true)) {
            $methods[] = 'OPTIONS';
        }
        return implode(', ', $methods);
    }

    /**
     * @param list<string> $values
     * @return array<string, string>
     */
    private function mapParameters(TreeNode $node, array $values): array
    {
        $params = [];
        foreach ($node->parameterNames as $index => $name) {
            if (isset($values[$index])) {
                $params[$name] = $values[$index];
            }
        }
        return $params;
    }

    /**
     * Encapsula um middleware na cadeia
     *
     * @param callable|MiddlewareInterface $middleware
     * @param callable $next
     * @return callable
     */
    private function wrapMiddleware(callable|MiddlewareInterface|PsrMiddlewareInterface $middleware, callable $next): callable
    {
        return function (RequestContext $context) use ($middleware, $next): Response {
            try {
                if ($middleware instanceof MiddlewareInterface) {
                    return $middleware->process($context, $next);
                }

                if ($middleware instanceof PsrMiddlewareInterface) {
                    $request = $this->createPsrRequest($context);
                    $handler = new class ($next, $context) implements \Psr\Http\Server\RequestHandlerInterface {
                        /** @param callable(RequestContext): Response $next */
                        private Closure $next;
                        public function __construct(callable $next, private RequestContext $context)
                        {
                            $this->next = Closure::fromCallable($next);
                        }
                        public function handle(ServerRequestInterface $request): ResponseInterface
                        {
                            $this->context->set('__psr_request', $request);
                            /** @var Response $response */
                            $response = ($this->next)($this->context);
                            $psr = new DiactorosResponse();
                            $psr = $psr->withStatus($response->statusCode);
                            foreach ($response->headers as $name => $value) {
                                $psr = $psr->withHeader($name, $value);
                            }
                            if ($response->body !== null) {
                                $psr->getBody()->write(is_string($response->body) ? $response->body : (string) json_encode($response->body));
                            }
                            return $psr;
                        }
                    };
                    $psrResponse = $middleware->process($request, $handler);
                    $body = (string) $psrResponse->getBody();
                    $headers = [];
                    /** @var array<string,list<string>> $psrHeaders */
                    $psrHeaders = $psrResponse->getHeaders();
                    foreach ($psrHeaders as $name => $values) {
                        $headers[$name] = implode(', ', $values);
                    }
                    return new Response($body, $psrResponse->getStatusCode(), $headers);
                }

                $result = $middleware($context, $next);
                if ($result instanceof Response) {
                    return $result;
                }

                return new Response($result);
            } catch (Throwable $e) {
                // Retorna erro 500
                // Nota: Em produção, considere usar um logger para registrar erros
                return (new Response())
                    ->withStatus(500)
                    ->withBody(['error' => 'Internal server error']);
            }
        };
    }

    /**
     * Cria a mensagem PSR-7 preservando os dados fornecidos no contexto.
     *
     * @param RequestContext $context
     * @return ServerRequestInterface
     */
    private function createPsrRequest(RequestContext $context): ServerRequestInterface
    {
        $existing = $context->get('__psr_request', $context->get('psr_request'));
        if ($existing instanceof ServerRequestInterface) {
            $request = $existing;
        } else {
            $body = $context->get('body', '');
            if (is_string($body)) {
                $stream = new Stream('php://temp', 'w+');
                $stream->write($body);
                $stream->rewind();
                $body = $stream;
            } elseif (!is_resource($body) && !$body instanceof StreamInterface) {
                $body = new Stream('php://temp', 'w+');
            }
            $headersValue = $context->get('headers', []);
            /** @var array<non-empty-string, string|list<string>> $headers */
            $headers = [];
            if (is_array($headersValue)) {
                foreach ($headersValue as $name => $value) {
                    if (!is_string($name) || $name === '' || !(is_string($value) || is_array($value))) {
                        continue;
                    }
                    if (is_array($value)) {
                        if (!array_is_list($value) || array_filter($value, static fn (mixed $item): bool => !is_string($item)) !== []) {
                            continue;
                        }
                        /** @var list<string> $value */
                    }
                    $headers[$name] = $value;
                }
            }
            $query = $context->get('query', []);
            $parsedBody = $context->get('parsed_body', $context->get('body_params'));
            $cookies = $context->get('cookies', []);
            $server = $context->get('server', []);
            $request = new ServerRequest(
                is_array($server) ? $server : [],
                [],
                $context->path,
                $context->method,
                $body,
                $headers,
                is_array($cookies) ? $cookies : [],
                is_array($query) ? $query : [],
                is_array($parsedBody) || is_object($parsedBody) ? $parsedBody : null,
            );
        }

        foreach ($context->params as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }
        $attributes = $context->get('attributes', []);
        if (is_array($attributes)) {
            foreach ($attributes as $name => $value) {
                if (is_string($name)) {
                    $request = $request->withAttribute($name, $value);
                }
            }
        }
        return $request;
    }

    /** @param array<int, MiddlewareInterface|PsrMiddlewareInterface|callable> $middlewares */
    private function buildMiddlewarePipeline(callable $handler, array $middlewares): callable
    {
        $chain = static function (RequestContext $ctx) use ($handler): Response {
            $result = $handler($ctx, new Response());
            return $result instanceof Response ? $result : new Response($result);
        };
        foreach (array_reverse($middlewares) as $middleware) {
            $chain = $this->wrapMiddleware($middleware, $chain);
        }
        return $chain;
    }

    /**
     * Retorna ou admite uma pipeline pela identidade da rota.
     *
     * @param int $routeId
     * @param callable $handler
     * @param array<int, MiddlewareInterface|PsrMiddlewareInterface|callable> $middlewares
     * @return callable
     */
    private function getOrBuildPipeline(int $routeId, callable $handler, array $middlewares): callable
    {
        $chain = $this->compiledRoutePipelines[$routeId] ?? null;
        if ($chain !== null) {
            $this->pipelineReferences[$routeId] = true;
            return $chain;
        }

        $chain = $this->buildMiddlewarePipeline($handler, $middlewares);
        if ($this->pipelineFill < $this->pipelineCapacity) {
            $slot = $this->pipelineFill++;
            $this->pipelineRing[$slot] = $routeId;
        } else {
            while (true) {
                $slot = $this->pipelineHand;
                $victim = $this->pipelineRing[$slot];
                $this->pipelineHand = ($slot + 1) % $this->pipelineCapacity;
                if ($victim !== null && !empty($this->pipelineReferences[$victim])) {
                    $this->pipelineReferences[$victim] = false;
                    continue;
                }
                if ($victim !== null) {
                    unset($this->compiledRoutePipelines[$victim], $this->pipelineReferences[$victim]);
                }
                $this->pipelineRing[$slot] = $routeId;
                break;
            }
        }
        $this->compiledRoutePipelines[$routeId] = $chain;
        $this->pipelineReferences[$routeId] = false;
        return $chain;
    }


    /**
     * Retorna estatísticas do router
     *
     * @return array{static_routes:int,cached_routes:int,cache_limit:int,global_middlewares:int}
     */
    public function getStats(): array
    {
        return [
            'static_routes' => count($this->staticMap),
            'cached_routes' => count($this->routeCache),
            'cache_limit' => $this->cacheLimit,
            'global_middlewares' => count($this->globalMiddlewares),
        ];
    }

    /**
     * Limpa o cache de rotas
     *
     * @return void
     */
    public function clearCache(): void
    {
        $this->routeCache = [];
        $this->clockReferences = [];
        $this->clockRing = array_fill(0, $this->cacheLimit, null);
        $this->clockFill = 0;
        $this->clockHand = 0;
        $this->compiledRoutePipelines = [];
        $this->pipelineReferences = [];
        $this->pipelineRing = array_fill(0, $this->pipelineCapacity, null);
        $this->pipelineFill = 0;
        $this->pipelineHand = 0;
    }

    /**
     * Define o limite do cache
     *
     * @param int $limit
     * @return void
     */
    public function setCacheLimit(int $limit): void
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('Cache limit must be zero or greater');
        }
        $this->cacheLimit = $limit;
        $this->routeCache = [];
        $this->clockReferences = [];
        $this->clockRing = array_fill(0, max(1, $limit), null);
        $this->clockFill = 0;
        $this->clockHand = 0;
        $this->clearPipelineCaches();
    }

    /**
     * Define o tamanho máximo de parâmetro de rota
     *
     * @param int $length
     * @return void
     */
    public function setMaxParamLength(int $length): void
    {
        if ($length < 1) {
            throw new InvalidArgumentException('Maximum parameter length must be greater than zero');
        }
        $this->maxParamLength = $length;
        $this->clearCache();
    }

    private function clearPipelineCaches(): void
    {
        $this->compiledRoutePipelines = [];
        $this->pipelineReferences = [];
        $this->pipelineRing = array_fill(0, $this->pipelineCapacity, null);
        $this->pipelineFill = 0;
        $this->pipelineHand = 0;
    }

    /**
     * Define os namespaces permitidos para controllers
     *
     * @param array<string> $namespaces
     * @return void
     */
    public function setAllowedNamespaces(array $namespaces): void
    {
        $this->allowedNamespaces = $namespaces;
    }
}
