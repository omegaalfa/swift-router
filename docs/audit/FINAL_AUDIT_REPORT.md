# Auditoria final S4

## Resultado

As correções S2 e a otimização S3 permanecem corretas nos testes de
precedência, placeholders, sufixos, canonicalização, limites, cache,
isolamento de requisições, HEAD/OPTIONS/405 e middleware PSR-15. A Trie e o
fast path estático não foram substituídos.

O cache de pipelines é limitado a 256 entradas e o teste prolongado confirma
que milhares de rotas não causam crescimento ilimitado. `use()` e `addRoute()`
invalidam pipelines derivados.

Não foram encontrados novos defeitos críticos ou altos comprovados nesta etapa.
Functional-router é N/A por indisponibilidade do pacote. Worker persistente real
é N/A: o ambiente disponível só fornece o sanity server CLI e FrankenPHP não
foi certificado nesta execução.

A fachada pública foi ampliada com `head()`, `options()`, `match()`, `any()` e
`route()`, mantendo delegação direta ao Core e validação atômica da lista de
métodos.

## Remediação independente do Claude

Foram corrigidas colisões entre placeholders sufixados, precedência
determinística, valores vazios, preservação de dados PSR-15, credencial padrão
do middleware de autenticação, retenção/configuração de rate limit, CORS
configurável e o ramo LRU inacessível. O último registro da mesma combinação
método/caminho continua substituindo o handler anterior, preservando a política
observável existente.

A suíte final contém 109 testes e 36.383 asserções, com 97,03% de cobertura de
linhas. Após as regressões de mutation testing, o Infection global gerou 589
mutantes: 525 mortos, 56 escapados e 8 timeouts. MSI e Covered MSI foram
90,49%, atingindo o gate mínimo sem alterar produção ou manipular métricas.
Os sobreviventes equivalentes e os timeouts de loops CLOCK/pipeline estão
classificados em [`MUTATION_TESTING_REPORT.md`](MUTATION_TESTING_REPORT.md).

## Limitações

PHP 8.4.25, PHP 8.5.9 e PHP 8.6.0 foram validados. O servidor HTTP manual não
deve ser usado como certificação de concorrência ou worker.
