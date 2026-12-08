<p align="center">
  <img src="docs/assets/swiftrouter-banner.svg" alt="SwiftRouter — Trie-based HTTP routing for modern PHP" width="100%">
</p>

<p align="center">
  <a href="https://github.com/omegaalfa/swift-router/actions/workflows/ci.yaml"><img src="https://github.com/omegaalfa/swift-router/actions/workflows/ci.yaml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/omegaalfa/swiftrouter"><img src="https://img.shields.io/packagist/v/omegaalfa/swiftrouter?label=Packagist" alt="Packagist"></a>
  <a href="https://packagist.org/packages/omegaalfa/swiftrouter"><img src="https://img.shields.io/packagist/php-v/omegaalfa/swiftrouter?label=PHP" alt="PHP 8.4+"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/omegaalfa/swift-router" alt="MIT license"></a>
</p>

# SwiftRouter

SwiftRouter é um roteador HTTP para PHP 8.4+ baseado em Trie. Ele separa
registro, matching, dispatch e middleware, mantendo um fast path para rotas
estáticas e caches limitados para workloads persistentes.

> Esta documentação descreve o estado implementado no código-fonte atual.
> Benchmarks são acompanhados de ambiente e limitações; cenários incompatíveis
> são marcados como N/A.

## Sumário

- [Por que usar o SwiftRouter?](#por-que-usar-o-swiftrouter)
- [Como instalar e quais versões são suportadas?](#como-instalar-e-quais-versões-são-suportadas)
- [Como executar o primeiro dispatch?](#como-executar-o-primeiro-dispatch)
- [Como registrar rotas?](#como-registrar-rotas)
- [Como funcionam parâmetros, sufixos e precedência?](#como-funcionam-parâmetros-sufixos-e-precedência)
- [Como usar grupos e controllers?](#como-usar-grupos-e-controllers)
- [Como compor middlewares?](#como-compor-middlewares)
- [Como usar PSR-7 e PSR-15?](#como-usar-psr-7-e-psr-15)
- [Como interpretar RequestContext e Response?](#como-interpretar-requestcontext-e-response)
- [Como tratar HEAD, OPTIONS, 404, 405 e Allow?](#como-tratar-head-options-404-405-e-allow)
- [Como configurar caches e limites?](#como-configurar-caches-e-limites)
- [Quais são os contratos públicos?](#quais-são-os-contratos-públicos)
- [Como operar com segurança em workers persistentes?](#como-operar-com-segurança-em-workers-persistentes)
- [Como reproduzir os benchmarks?](#como-reproduzir-os-benchmarks)
- [Como executar os quality gates?](#como-executar-os-quality-gates)
- [Onde encontro o guia operacional?](#onde-encontro-o-guia-operacional)
- [Quais são as limitações conhecidas?](#quais-são-as-limitações-conhecidas)
- [Qual é a licença?](#qual-é-a-licença)

## Por que usar o SwiftRouter?

- Trie com ramos literais, sufixados e genéricos, com precedência determinística.
- `staticMap` para rotas sem parâmetros e cache de matching com limite explícito.
- Pipelines de middleware compiladas por identidade estável da rota (`routeId`).
- API nativa `RequestContext`/`Response`, sem conversão PSR no hot path.
- Adaptação explícita para middleware PSR-15 quando uma rota realmente a utiliza.

## Como instalar e quais versões são suportadas?

Requisitos oficiais:

- PHP `^8.4` — validado no projeto com PHP 8.4, 8.5 e 8.6;
- `psr/http-message` `^1.1 || ^2.0`;
- `psr/http-server-handler` `^1.0`;
- `psr/http-server-middleware` `^1.0`;
- `laminas/laminas-diactoros` `^3.5`.

```bash
composer require omegaalfa/swiftrouter
```

O autoload PSR-4 público é `Omegaalfa\\SwiftRouter\\` → `src/`.

## Como executar o primeiro dispatch?

O exemplo abaixo é completo e usa apenas a API nativa:

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$router = new SwiftRouter();
$router->get('/hello/:name', static function (RequestContext $context, Response $response): Response {
    return $response->withBody(['hello' => $context->params['name']]);
});

$response = $router->dispatch('GET', '/hello/world');
echo json_encode($response->body, JSON_THROW_ON_ERROR), PHP_EOL;
```

Handlers podem receber `(RequestContext, Response)`, somente `RequestContext`,
ou nenhum argumento, desde que retornem uma `Response` ou um valor convertido
automaticamente em `Response`.

## Como registrar rotas?

### Métodos HTTP fluentes

Todos os helpers retornam `self` e delegam ao mesmo `addRoute()`:

| Método | Assinatura | Registro |
|---|---|---|
| `get` | `get(string $path, callable|array $handler, array $middlewares = []): self` | `GET` |
| `post` | `post(string $path, callable|array $handler, array $middlewares = []): self` | `POST` |
| `put` | `put(string $path, callable|array $handler, array $middlewares = []): self` | `PUT` |
| `delete` | `delete(string $path, callable|array $handler, array $middlewares = []): self` | `DELETE` |
| `patch` | `patch(string $path, callable|array $handler, array $middlewares = []): self` | `PATCH` |
| `head` | `head(string $path, callable|array $handler, array $middlewares = []): self` | `HEAD` explícito |
| `options` | `options(string $path, callable|array $handler, array $middlewares = []): self` | `OPTIONS` explícito |
| `match` | `match(string|array $methods, string $path, callable|array $handler, array $middlewares = []): self` | Um ou vários métodos |
| `any` | `any(string $path, callable|array $handler, array $middlewares = []): self` | Todos os métodos de `HttpMethod` |
| `route` | `route(string|array $methods, string $path, callable|array $handler, array $middlewares = []): self` | Alias de `match` |

`match()` valida todos os métodos antes de registrar o primeiro. Métodos
repetidos são deduplicados. `CONNECT` e `TRACE` não existem no enum
`HttpMethod` e são rejeitados pelo Core.

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$handler = static fn (): Response => new Response('ok');
$router = new SwiftRouter();

$router
    ->get('/health', $handler)
    ->head('/health', $handler)
    ->options('/health', $handler)
    ->match(['POST', 'PUT'], '/users', $handler)
    ->route('PATCH', '/users/:id', $handler)
    ->any('/fallback', $handler);
```

O registro duplicado da mesma combinação método/caminho mantém a política
compatível de último handler vencedor.

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$router = new SwiftRouter();
$router->get('/same', static fn (): string => 'first');
$router->get('/same', static fn (): string => 'last');

echo $router->dispatch('GET', '/same')->body, PHP_EOL;
```

### Registro genérico

`addRoute()` é o ponto comum para métodos suportados:

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$router = new SwiftRouter();
$router->addRoute('GET', '/reports/:name.json', static fn (): Response => new Response('json'));
```

## Como funcionam parâmetros, sufixos e precedência?

Um placeholder é escrito como `:nome`. Sufixos literais podem ser anexados,
por exemplo `:name.json`. Os ramos são armazenados separadamente por sufixo e
avaliados nesta ordem:

```mermaid
flowchart LR
    A[segmento recebido] --> B{literal completo?}
    B -- sim --> C[rota literal]
    B -- não --> D{placeholder com sufixo?}
    D -- sim --> E[rota sufixada]
    D -- não --> F{placeholder genérico?}
    F -- sim --> G[rota genérica]
    F -- não --> H[sem match]
```

Se um ramo literal falhar mais adiante, a Trie tenta o ramo paramétrico sem
reutilizar parâmetros da tentativa anterior. A ordem de registro não altera a
precedência. Valores vazios, como `/files/.json` para `:name.json`, não
satisfazem o placeholder. O valor capturado é disponibilizado em
`$context->params` com o nome registrado no terminal vencedor.

Canonicalização remove barras duplicadas e trailing slash, exceto na raiz.
Percent-encoding é mantido no caminho/valor capturado; sequências decodificadas
que introduzam `..` ou barra invertida são rejeitadas para impedir traversal.

## Como usar grupos e controllers?

`group(string $prefix, callable $callback, array $middlewares = []): void`
aplica prefixo e middlewares durante o callback. O estado anterior é restaurado
mesmo quando o callback lança exceção.

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

final class UserController
{
    public function show(RequestContext $context, Response $response): Response
    {
        return $response->withBody(['id' => $context->params['id']]);
    }
}

$router = new SwiftRouter();
$router->group('/api/v1', static function (SwiftRouter $router): void {
    $router->get('/users/:id', [UserController::class, 'show']);
});

$response = $router->dispatch('GET', '/api/v1/users/42');
echo json_encode($response->body, JSON_THROW_ON_ERROR), PHP_EOL;
```

Handlers em array exigem `[ControllerClass, method]`. A classe deve existir e,
quando `allowedNamespaces` é configurado no construtor, estar em um namespace
permitido. O método é validado no momento da execução do handler.

## Como compor middlewares?

### Middlewares nativos

Todos implementam `MiddlewareInterface::process(RequestContext $context,
callable $next): Response`:

| Middleware | Contrato |
|---|---|
| `AuthMiddleware` | Token esperado explícito; retorna `401` sem credencial válida. |
| `CorsMiddleware` | Métodos e origens configuráveis; adiciona headers CORS. |
| `JsonMiddleware` | Converte body array em JSON; falha de encoding retorna `500` genérico. |
| `RateLimitMiddleware` | Janela fixa em segundos, limite por bucket e retenção limitada. |
| `ResponseWrapperMiddleware` | Envolve respostas em `{success,data/error,timestamp}`. |
| `TimerMiddleware` | Adiciona `X-Response-Time` usando relógio monotônico. |
| `ValidationMiddleware` | Regras `required` e `numeric` para parâmetros. |

Construtores com configuração explícita:

| Classe | Assinatura |
|---|---|
| `AuthMiddleware` | `__construct(string $expectedToken)` |
| `CorsMiddleware` | `__construct(array $allowedMethods = ['GET','POST','PUT','DELETE'], string|array $allowedOrigins = '*')` |
| `RateLimitMiddleware` | `__construct(int $maxRequests = 3, int $window = 10, int $maxBuckets = 1024)` |
| `ValidationMiddleware` | `__construct(array $rules)` |

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Middleware\AuthMiddleware;
use Omegaalfa\SwiftRouter\Middleware\JsonMiddleware;
use Omegaalfa\SwiftRouter\Middleware\RateLimitMiddleware;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$token = getenv('APP_AUTH_TOKEN');
if (!is_string($token) || $token === '') {
    throw new RuntimeException('APP_AUTH_TOKEN is required');
}

$router = new SwiftRouter();
$router->use(new AuthMiddleware($token));
$router->use(new JsonMiddleware());
$router->get('/private', static fn (): Response => new Response(['ok' => true]), [
    new RateLimitMiddleware(maxRequests: 30, window: 60, maxBuckets: 2048),
]);

$response = $router->dispatch('GET', '/private', ['token' => $token, 'ip' => '203.0.113.10']);
echo json_encode($response->body, JSON_THROW_ON_ERROR), PHP_EOL;
```

Middlewares globais são adicionados com `use()`. Middlewares de grupo vêm
depois dos globais; os da rota vêm por último. Pipelines são compiladas por
`routeId` e invalidadas quando rotas, middlewares ou limites mudam.

## Como usar PSR-7 e PSR-15?

O caminho nativo não cria objetos PSR. Quando uma rota contém um middleware
PSR-15, o adaptador cria uma `Laminas\Diactoros\ServerRequest` somente naquele
limite. O terceiro argumento de `dispatch()` pode fornecer:

| Chave em `$initialData` | Dados PSR-7 preservados |
|---|---|
| `headers` | Headers string ou lista de strings |
| `query` | Query params |
| `body` | String, resource ou `StreamInterface` |
| `parsed_body` / `body_params` | Corpo desserializado |
| `cookies` | Cookies |
| `server` | Server params |
| `attributes` | Atributos adicionais; parâmetros da rota também viram atributos |
| `psr_request` | Uma `ServerRequestInterface` já construída |

Alterações imutáveis no request propagam-se para o próximo middleware PSR-15.
A resposta PSR é convertida para a `Response` nativa no retorno da cadeia.

## Como interpretar RequestContext e Response?

### `RequestContext`

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\RequestContext;

$context = new RequestContext('GET', '/users/42', ['id' => '42'], ['trace_id' => 'abc']);
$context->set('authenticated', true);

var_dump($context->method, $context->path, $context->params);
var_dump($context->get('trace_id'), $context->has('authenticated'));
```

API: `__construct(string $method, string $path, array $params = [], array
$data = [])`, `set(string $key, mixed $value): void`, `get(string $key, mixed
$default = null): mixed` e `has(string $key): bool`.

### `Response`

`Response` é mutável apenas por cópia: `withBody(mixed $body): self`,
`withStatus(int $code): self`, `withHeader(string $name, string $value): self`
e `getHeaders(): array`.

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\Response;

$response = (new Response(['ok' => true]))
    ->withStatus(201)
    ->withHeader('Content-Type', 'application/json');

var_dump($response->statusCode, $response->getHeaders());
```

### Tratamento de exceções

- Método HTTP inválido: `InvalidArgumentException`.
- Rota inexistente: `RuntimeException`; a mensagem não deve ser exposta
  diretamente ao cliente.
- Recurso existente com método não permitido: `405` com `Allow`.
- Exceção em middleware: resposta nativa `500` genérica.
- Handler array inválido, controller ausente, path traversal ou limites
  inválidos: `InvalidArgumentException`.

## Como tratar HEAD, OPTIONS, 404, 405 e Allow?

- `HEAD` explícito tem precedência sobre o fallback de `GET`; o body é removido.
- `OPTIONS` para um recurso existente retorna `204` e `Allow`.
- `OPTIONS` explícito continua sendo uma rota normal quando registrado.
- Método não permitido em recurso existente retorna `405` e `Allow`.
- Caminho inexistente lança `RuntimeException` (`404` deve ser mapeado pela
  aplicação emissora).

## Como configurar caches e limites?

### Cache de matching

O cache de rotas usa CLOCK e tem limite padrão de 2.048 entradas. O limite é
alterado por `setCacheLimit(int $limit): void`; `0` desabilita a admissão e
valores negativos são rejeitados. A inserção de rota, `clearCache()`, alteração
de limites e configurações derivadas invalidam o cache.

### Cache de pipelines

Pipelines compiladas são indexadas por `routeId`, não pela URL concreta ou pelo
valor dos parâmetros. A capacidade é limitada a 256 entradas e a expulsão usa
CLOCK com segunda chance. `use()`, `addRoute()`, `clearCache()`,
`setCacheLimit()` e `setMaxParamLength()` invalidam as pipelines.

### API de cache e estatísticas

| Método | Assinatura | Efeito |
|---|---|---|
| `getStats` | `getStats(): array` | Retorna `static_routes`, `cached_routes`, `cache_limit` e `global_middlewares`. |
| `clearCache` | `clearCache(): void` | Remove matching cache e pipelines compiladas. |
| `setCacheLimit` | `setCacheLimit(int $limit): void` | Define limite de matching; `0` desabilita. |
| `setMaxParamLength` | `setMaxParamLength(int $length): void` | Define limite de parâmetro; mínimo `1`. |

```php
<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Omegaalfa\SwiftRouter\Router\SwiftRouter;

$router = new SwiftRouter();
$router->setCacheLimit(512);
$router->setMaxParamLength(255);
$router->get('/users/:id', static fn (): string => 'ok');
$router->findRoute('GET', '/users/42');

var_dump($router->getStats());
$router->clearCache();
```

## Quais são os contratos públicos?

### `SwiftRouter` e `TreeRouter`

| Método | Retorno | Observação |
|---|---|---|
| `__construct(array $allowedNamespaces = [])` | `void` | Configura namespaces permitidos para controllers. |
| `use(callable|MiddlewareInterface $middleware)` | `self` | Adiciona middleware global. |
| `group(string $prefix, callable $callback, array $middlewares = [])` | `void` | Prefixo e middlewares temporários. |
| `addRoute(string $method, string $path, callable|array $handler, array $middlewares = [])` | `void` | Registro comum da Trie. |
| `dispatch(string $method, string $path, array $initialData = [])` | `Response` | Executa matching, pipeline e handler. |
| `findRoute(string $method, string $path)` | `?array` | Consulta sem executar handler. |
| `setAllowedNamespaces(array $namespaces): void` | `void` | Atualiza allowlist de controllers. |

### `HttpMethod`

O enum contém `GET`, `POST`, `PUT`, `DELETE`, `PATCH`, `OPTIONS` e `HEAD`.
`fromString(string $method): self` normaliza e valida; `isValid(string $method):
bool` consulta sem lançar; `values(): list<string>` retorna todos os valores.

### `MiddlewareInterface`

`process(RequestContext $context, callable $next): Response` é o contrato dos
middlewares nativos. Callables simples também são aceitos por `use()` e nas
rotas.

## Como operar com segurança em workers persistentes?

O objeto router pode permanecer residente em um worker, mas cada `dispatch()`
cria um `RequestContext` novo. Não armazene dados de uma requisição em
propriedades globais ou estáticas de handlers/middlewares.

Os caches são limitados e invalidados explicitamente. Controllers devem usar
`setAllowedNamespaces()`, handlers perigosos como `system`, `exec`, `eval` e
equivalentes são rejeitados, e tokens de autenticação devem vir da configuração
do ambiente — nunca de um valor fixo no código.

## Como reproduzir os benchmarks?

### Runner S3 — matching, dispatch e cache

O runner mede mediana, p95, p99, média e memória em processos PHP. O corpus
usa 10, 100, 1.000 e 10.000 rotas, com matching estático, cache hit/miss,
dispatch nativo, middleware e taxas de acerto de cache.

```bash
php docs/benchmarks/s3/benchmark.php 1000 300 40
```

### Arena competitiva

```bash
php benchmarks/competitors/benchmark.php 100 10000 3 swiftrouter
```

Resultados persistidos:

- [`docs/benchmarks/COMPETITIVE_BENCHMARK_REPORT.md`](docs/benchmarks/COMPETITIVE_BENCHMARK_REPORT.md)
- [`docs/benchmarks/s3/results.json`](docs/benchmarks/s3/results.json)
- [`docs/benchmarks/s4/claude-remediation.md`](docs/benchmarks/s4/claude-remediation.md)

### Resultados CLI verificados

Ambiente S4: PHP 8.6.0, Xdebug desligado, cinco rodadas, API direta; mediana
em ns/op. p95/p99 por requisição não foram inferidos da média.

| Rotas | Estático | Dinâmico warm | Bootstrap |
|---:|---:|---:|---:|
| 10 | 389,53 | 486,43 | 854.610 |
| 100 | 393,81 | 479,10 | 959.129 |
| 1.000 | 385,76 | 479,93 | 2.621.141 |
| 10.000 | 385,71 | 453,20 | 21.081.385 |

O HTTP persistido usa um sanity server TCP sequencial e `wrk`; os resultados
estáticos ficaram em 16.488–16.862 req/s e os dinâmicos em 16.467–16.577
req/s. Esses números não certificam FrankenPHP, PHP-FPM ou workers persistentes
reais. `omegaalfa/functional-router` permanece N/A na tabela competitiva porque
seu contrato funcional não é equivalente ao adapter direto; Wajha só é incluído
quando seu autoload está disponível na arena.

## Como executar os quality gates?

```bash
composer install
composer test
composer test:coverage
composer stan
composer lint
composer cs
composer validate --strict
composer check-platform-reqs
composer audit
composer quality
```

Mutation testing é separado e não é necessário para o uso da biblioteca:

```bash
composer infection:gate
```

## Onde encontro o guia operacional?

O [guia operacional](docs/USAGE.md) detalha o ciclo de dispatch, a adaptação
PSR-7/PSR-15, fronteiras de invalidação, emissão HTTP e recomendações para
workers persistentes.

## Quais são as limitações conhecidas?

- `CONNECT` e `TRACE` não são suportados pelo Core.
- A resposta nativa representa headers como strings; a adaptação PSR-15
  converte a mensagem PSR-7 no limite da cadeia.
- O benchmark HTTP publicado é um sanity server sequencial, não uma certificação
  de throughput de produção.
- A validação de release documentada permanece **NO-GO** enquanto Covered MSI
  do Infection estiver abaixo de 90%; isso não altera os contratos de execução
  da biblioteca.

## Qual é a licença?

SwiftRouter é distribuído sob a licença [MIT](LICENSE).
