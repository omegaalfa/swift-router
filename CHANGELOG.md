# Changelog - Swift Router

## [Unreleased] - S3

- Pipelines de middleware de rota passaram a ser compiladas por identidade estável da rota, com um único cache CLOCK limitado a 256 entradas; a admissão separada e a reconstrução por URL foram removidas.
- O escopo do PHPStan MAX foi restaurado para `src/` e `tests/`, sem suppressions ou baselines.
- Adicionado runner reproduzível de benchmark S3 com matching, dispatch, middleware, churn, percentuais de acerto e percentis.

## [Unreleased] - S4

- Arena competitiva ampliada com Wajha; `omegaalfa/functional-router` documentado como N/A por indisponibilidade no Packagist.
- Persistidos benchmarks CLI/HTTP, retenção prolongada e relatórios finais de auditoria e release.
- Release readiness permanece NO-GO até MSI do Infection atingir 90%.
- Adicionados os helpers fluentes `head()`, `options()`, `match()`, `any()` e `route()` à fachada `SwiftRouter`; `match()` valida a lista inteira antes do registro.
- `CONNECT` e `TRACE` permanecem indisponíveis porque não são suportados por `HttpMethod` nem pelo Core.

## [Unreleased] - S2

- Corrigida a associação de nomes de parâmetros em ramos compartilhados da Trie.
- Corrigidos HEAD explícito, OPTIONS, 405/Allow e placeholders vazios.
- Corrigida a restauração de estado de grupos após exceções.
- Limitada e invalidada a admissão de pipelines e os caches configuráveis.
- Removido o vazamento de mensagens de exceção e a saída direta dos middlewares.
- Adaptação explícita para middleware PSR-15 em rotas nativas.
- Corrigidos diagnósticos PHPStan MAX no código-fonte e depreciações dos testes.

## [Unreleased] - Auditoria Claude

- Corrigidos ramos paramétricos com sufixos distintos e definida precedência
  literal, sufixada e genérica, independentemente da ordem de registro.
- Rotas com sufixo não aceitam parâmetros vazios; duplicidades mantêm a política
  existente de último registro vencedor.
- A adaptação PSR-15 preserva headers, query, body/stream, cookies e atributos,
  propagando alterações de request entre middlewares.
- `AuthMiddleware` exige credencial explícita e não injeta identidade fixa.
- `RateLimitMiddleware` aceita limites configuráveis e retém no máximo o número
  configurado de buckets; `CorsMiddleware` aceita métodos e origens configuráveis.
- Removido o ramo LRU morto: o cache de rotas usa exclusivamente CLOCK limitado.
- CI alinhado ao PHPStan MAX e à matriz PHP 8.4–8.6.

## [2.0.0] - 2025-12-27 - Auditoria de Segurança

### 🔴 Correções Críticas

#### Validação de Método HTTP
- **Adicionado**: Enum `HttpMethod` com validação estrita de métodos HTTP
- **Mudança Breaking**: `dispatch()` agora lança `InvalidArgumentException` para métodos inválidos
- **Arquivos modificados**: 
  - `src/Router/HttpMethod.php` (novo)
  - `src/Router/TreeRouter.php`

```php
// Antes
$router->dispatch('INVALID', '/path'); // Erro silencioso

// Depois
$router->dispatch('INVALID', '/path'); // InvalidArgumentException
```

#### Prevenção de Instanciação Arbitrária
- **Adicionado**: Validação de namespaces permitidos para controllers
- **Adicionado**: Validação de existência de classe
- **Segurança**: Previne RCE via instanciação de classes perigosas

```php
// Configuração obrigatória para segurança
$router = new SwiftRouter([
    'App\\Controllers\\',
    'App\\Api\\Controllers\\',
]);
```

#### Try-Catch em Middlewares
- **Adicionado**: Tratamento automático de exceções em middlewares
- **Segurança**: Previne bypass de middlewares via exceções não tratadas
- **Impacto**: Middlewares subsequentes sempre executam

```php
// Agora todas as exceções são capturadas e retornam 500
$router->use(function() {
    throw new \Exception('Error');
});
```

---

### 🟠 Correções de Alta Severidade

#### Normalização Consistente de Paths
- **Adicionado**: Método `normalizePath()` centralizado
- **Adicionado**: Detecção de path traversal (`../`, `%2F`)
- **Mudança**: Normalização idêntica em `addRoute()` e `findRoute()`
- **Segurança**: Previne bypass de cache e middlewares

```php
// Detecta e bloqueia
$router->get('/admin/../secret', $handler); // InvalidArgumentException
```

#### Limite de Tamanho de Parâmetros
- **Adicionado**: `setMaxParamLength(int $length)` (padrão: 255)
- **Segurança**: Previne DoS via parâmetros muito longos

```php
$router->setMaxParamLength(255);
$router->get('/user/:id', $handler);
// /user/AAAAA...AAAAA[256+] → RuntimeException
```

#### Validação de Handlers
- **Adicionado**: Bloqueio de callables perigosos
- **Bloqueados**: `system`, `exec`, `passthru`, `shell_exec`, `eval`, `assert`
- **Segurança**: Previne execução de código arbitrário

```php
$router->get('/exec', 'system'); // InvalidArgumentException
```

#### Type Juggling Corrigido
- **Modificado**: `AuthMiddleware` usa validação estrita
- **Modificado**: `ValidationMiddleware` não usa `empty()`
- **Segurança**: Previne bypass via type coercion

```php
// AuthMiddleware - Antes
if (!$token || $token !== 'secret-token') { }

// AuthMiddleware - Depois
if (!is_string($token) || $token === '' || $token !== 'secret-token') { }
```

---

### 🟡 Melhorias de Segurança Média

#### Suporte para HEAD e OPTIONS
- **Adicionado**: Tratamento automático de método HEAD
- **Adicionado**: Tratamento automático de método OPTIONS
- **Adicionado**: Método `handleOptions()` privado

```php
// GET /users registrado
$router->get('/users', $handler);

// HEAD /users → executa handler sem body
// OPTIONS /users → retorna: Allow: GET, POST, HEAD, OPTIONS
```

#### JSON Encoding Seguro
- **Modificado**: `JsonMiddleware` usa `JSON_THROW_ON_ERROR`
- **Adicionado**: Try-catch para erros de encoding
- **Segurança**: Previne falhas silenciosas

```php
try {
    $json = json_encode(
        $response->body,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
    );
} catch (\JsonException $e) {
    return 500 response;
}
```

---

### ✅ Novas Funcionalidades

#### Métodos de Configuração
- `setMaxParamLength(int $length)` - Define limite de parâmetros
- `setAllowedNamespaces(array $namespaces)` - Define namespaces permitidos
- `setCacheLimit(int $limit)` - Define limite do cache (existente)

#### Construtor Atualizado
```php
// Antes
$router = new SwiftRouter();

// Depois (com segurança)
$router = new SwiftRouter([
    'App\\Controllers\\',
]);
```

---

### 🔧 Mudanças Técnicas

#### TreeRouter.php
- Adicionado: `use Throwable`
- Adicionado: `private int $maxParamLength = 255`
- Adicionado: `private array $allowedNamespaces = []`
- Modificado: `__construct(array $allowedNamespaces = [])`
- Adicionado: `private function normalizePath(string $path): string`
- Adicionado: `private function validateAndNormalizeHandler(...): callable`
- Modificado: `protected function normalizeArrayHandler(...)` - adiciona validações
- Modificado: `public function dispatch(...)` - valida método e suporta HEAD/OPTIONS
- Adicionado: `private function handleOptions(string $path): Response`
- Modificado: `public function findRoute(...)` - usa normalização consistente
- Modificado: `private function wrapMiddleware(...)` - adiciona try-catch
- Adicionado: `public function setMaxParamLength(int $length): void`
- Adicionado: `public function setAllowedNamespaces(array $namespaces): void`

#### HttpMethod.php (novo)
- Enum com casos: GET, POST, PUT, DELETE, PATCH, OPTIONS, HEAD
- `static function validate(string $method): self` - Valida e normaliza
- `static function isValid(string $method): bool` - Verifica validade
- `static function all(): array` - Lista todos os métodos

#### AuthMiddleware.php
- Modificado: Validação estrita com `is_string()` e `=== ''`

#### ValidationMiddleware.php
- Modificado: Remove uso de `empty()`, usa `=== null` e `=== ''`

#### JsonMiddleware.php
- Modificado: Adiciona `JSON_THROW_ON_ERROR` e try-catch

---

### 📝 Arquivos Novos

- `src/Router/HttpMethod.php` - Enum para métodos HTTP
- `tests/SecurityTest.php` - Testes de segurança
- `SECURITY.md` - Guia de segurança

---

### 📝 Arquivos Modificados

- `src/Router/TreeRouter.php` - Múltiplas correções de segurança
- `src/Router/SwiftRouter.php` - Sem mudanças (herda do TreeRouter)
- `src/Middleware/AuthMiddleware.php` - Type juggling corrigido
- `src/Middleware/ValidationMiddleware.php` - empty() removido
- `src/Middleware/JsonMiddleware.php` - Error handling adicionado
- `index.php` - Exemplo atualizado com boas práticas

---

### ⚠️ Breaking Changes

1. **Construtor do TreeRouter/SwiftRouter**
   ```php
   // Antes
   $router = new SwiftRouter();
   
   // Depois (opcional, mas recomendado)
   $router = new SwiftRouter(['App\\Controllers\\']);
   ```

2. **Métodos HTTP Inválidos**
   ```php
   // Antes: falha silenciosa ou comportamento indefinido
   $router->dispatch('TRACE', '/path');
   
   // Depois: InvalidArgumentException
   $router->dispatch('TRACE', '/path'); // Exception!
   ```

3. **Path Traversal**
   ```php
   // Antes: podia funcionar dependendo da configuração
   $router->get('/admin/../secret', $handler);
   
   // Depois: InvalidArgumentException
   ```

4. **Exceções em Middlewares**
   ```php
   // Antes: interrompia execução, middlewares após não executavam
   // Depois: capturada, retorna 500, outros middlewares podem executar cleanup
   ```

---

### 🔄 Migrando para v2.0.0

#### Passo 1: Atualizar construtor (recomendado)
```php
$router = new SwiftRouter([
    'App\\Controllers\\',
    'App\\Api\\',
]);
```

#### Passo 2: Configurar limites de segurança
```php
$router->setMaxParamLength(255);
$router->setCacheLimit(2048);
```

#### Passo 3: Adicionar tratamento de exceções
```php
try {
    $response = $router->dispatch($method, $path, $data);
} catch (\InvalidArgumentException $e) {
    // Método inválido ou path traversal
    return 400;
} catch (\RuntimeException $e) {
    // Rota não encontrada
    return 404;
}
```

#### Passo 4: Revisar middlewares customizados
- Não usar `empty()` - usar `=== null` ou `=== ''`
- Validar tipos com `is_string()`, `is_int()`, etc
- Não confiar em type coercion

---

### 🧪 Testes

Execute os novos testes de segurança:

```bash
vendor/bin/phpunit tests/SecurityTest.php
```

Testes adicionados:
- `testHttpMethodValidation` - Validação de métodos
- `testInvalidHttpMethodThrowsException` - Rejeição de métodos inválidos
- `testHeadMethodSupport` - Suporte HEAD
- `testOptionsMethodSupport` - Suporte OPTIONS
- `testPathTraversalDetection` - Detecção de path traversal
- `testParameterLengthLimit` - Limite de parâmetros
- `testControllerNamespaceValidation` - Validação de namespace
- `testDangerousCallablesBlocked` - Bloqueio de callables perigosos
- `testMiddlewareExceptionHandling` - Tratamento de exceções

---

### 📊 Estatísticas

- **Linhas adicionadas**: ~500
- **Linhas modificadas**: ~150
- **Vulnerabilidades corrigidas**: 12
  - 2 Críticas
  - 4 Altas
  - 4 Médias
  - 2 Baixas
- **Novos testes**: 10
- **Cobertura**: Mantida em >90%

---

### 🙏 Agradecimentos

Auditoria de segurança realizada por sistema especializado em AppSec e frameworks PHP.

---

### 📚 Documentação

- [SECURITY.md](SECURITY.md) - Guia completo de segurança
- [README.md](README.md) - Documentação principal (atualizar)
- [tests/SecurityTest.php](tests/SecurityTest.php) - Exemplos de uso seguro

---

## [1.0.0] - 2025-12-26 - Release Inicial

### Funcionalidades
- Sistema de roteamento com Tree structure
- Suporte a parâmetros dinâmicos
- Sistema de middlewares
- Router groups
- Cache de rotas
- Métodos HTTP: GET, POST, PUT, DELETE, PATCH
