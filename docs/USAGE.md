# Guia operacional

Este guia complementa o [README](../README.md) com decisões de integração que
normalmente ficam fora do exemplo mínimo. Ele descreve somente contratos
presentes em `src/`.

## Ciclo de uma requisição

```mermaid
sequenceDiagram
    participant App as Aplicação
    participant R as SwiftRouter
    participant T as Trie/cache
    participant P as Pipeline
    participant H as Handler

    App->>R: dispatch(method, path, initialData)
    R->>T: canonicalizar e localizar rota
    T-->>R: routeId + parâmetros
    R->>P: obter pipeline por routeId
    P->>H: executar middlewares e handler
    H-->>R: Response
    R-->>App: Response nativa
```

O `RequestContext` é criado por dispatch. Portanto, dados específicos de uma
requisição não devem ser guardados em propriedades estáticas ou globais de
middlewares e handlers.

## Registro e precedência

Registre os helpers fluentes (`get`, `post`, `put`, `delete`, `patch`, `head`,
`options`, `match`, `any` e `route`) para manter a validação centralizada em
`addRoute()`. `match()` valida toda a lista de métodos antes de registrar
qualquer rota. A combinação método/caminho duplicada mantém o último handler
registrado.

Para um mesmo segmento, a Trie procura literal, placeholder com sufixo (sufixo
mais específico primeiro) e placeholder genérico. O backtracking não reutiliza
parâmetros de uma tentativa que falhou. Placeholders não aceitam valores vazios.

## Integração PSR-7/PSR-15

A API nativa recebe `RequestContext` e devolve `Response`. A adaptação PSR é
explícita: somente uma rota que contenha middleware PSR-15 cria um
`Laminas\\Diactoros\\ServerRequest`. Os campos aceitos em `initialData` são:

| Campo | Uso |
|---|---|
| `headers` | Headers do request PSR-7. |
| `query` | Query parameters. |
| `body` | String, resource ou `StreamInterface`. |
| `parsed_body` / `body_params` | Corpo já desserializado. |
| `cookies` / `server` | Cookies e parâmetros do servidor. |
| `attributes` | Atributos adicionais; os parâmetros da rota também são propagados. |
| `psr_request` | Mensagem `ServerRequestInterface` já construída. |

Mensagens PSR são imutáveis. O adaptador propaga para o próximo middleware as
alterações retornadas por `with*()` e converte a resposta PSR para a resposta
nativa no limite da cadeia. O caminho nativo não faz essa conversão.

## Caches e alteração de configuração

O cache de matching usa CLOCK e o limite padrão é 2.048 entradas. O limite `0`
desabilita a admissão; valores negativos são inválidos. O cache de pipeline é
limitado a 256 entradas e usa `routeId`, não a URL concreta. Rotas, middlewares
globais e alterações de limites invalidam as entradas derivadas.

Depois de uma alteração de configuração, `clearCache()` pode ser usado para
deixar explícita a fronteira operacional. `getStats()` é apropriado para
telemetria, não para inferir latência por requisição.

## Respostas e emissão HTTP

O Core não escreve diretamente em `STDOUT`. Uma aplicação HTTP deve adaptar a
`Response` para o emissor escolhido, copiar status e headers e então emitir o
body. Para `HEAD`, o status e headers são preservados, mas o body é removido.
`OPTIONS` automático responde `204` com `Allow`; uma rota `OPTIONS` explícita
tem precedência. Um caminho inexistente deve ser mapeado pela aplicação para
`404`; um método não permitido para um recurso existente resulta em `405` com
`Allow`.

Mensagens de exceções internas não devem ser devolvidas ao cliente. Registre o
detalhe no observability stack da aplicação e devolva uma mensagem genérica.

## Checklist de worker persistente

- Crie um `RequestContext` novo em cada dispatch (o Core já faz isso).
- Não reutilize arrays de parâmetros, body ou atributos entre requisições.
- Mantenha tokens e segredos fora do código e passe-os ao middleware por
  configuração segura.
- Defina `setCacheLimit()` e os limites do `RateLimitMiddleware` de acordo com
  a memória disponível.
- Invalide caches após registrar rotas ou alterar middlewares/configurações.
- Monitore `getStats()` e a memória residente do processo ao longo do tempo.

## Validação local

Os comandos abaixo são os quality gates declarados pelo projeto:

```bash
composer test
composer test:coverage
composer stan
composer lint
composer cs
composer validate --strict
composer check-platform-reqs
composer audit
```

Os benchmarks documentados em `docs/benchmarks/` são microbenchmarks e um
sanity server TCP sequencial; não devem ser tratados como certificação de
throughput de PHP-FPM, FrankenPHP ou workers concorrentes.
