# S3 — benchmark controlado

O runner `benchmark.php` executa cada processo isoladamente e mede medianas,
p95, p99, média e delta de memória para matching, dispatch, middleware e
churn de cache. Os parâmetros são `rotas iterações amostras`; a campanha S3
usou `300 40` em PHP 8.6.0, sem OPcache CLI/JIT, no mesmo ambiente do projeto.

## Resultados pós-S3 (ns/op)

| Rotas | matching estático (med/p95) | dinâmico hit | dinâmico miss | dispatch nativo | dispatch middleware |
|---:|---:|---:|---:|---:|---:|
| 10 | 1.430 / 1.544 | 2.432 / 2.566 | 4.456 / 4.808 | 2.794 / 2.915 | 5.020 / 5.203 |
| 100 | 1.470 / 1.849 | 2.458 / 3.000 | 4.526 / 5.437 | 2.862 / 3.362 | 5.094 / 5.896 |
| 1.000 | 1.500 / 2.052 | 2.439 / 3.021 | 4.522 / 5.157 | 2.815 / 3.460 | 5.086 / 5.769 |
| 10.000 | 1.486 / 2.702 | 2.409 / 2.475 | 4.422 / 4.655 | 2.749 / 2.915 | 4.997 / 5.240 |

As taxas de acerto de 0%, 25%, 50%, 75% e 100% foram executadas pelo runner;
os JSON completos podem ser regenerados com o comando abaixo. O cenário de
middleware usa uma rota dinâmica e verifica que URLs distintas compartilham a
mesma pipeline compilada.

```sh
php docs/benchmarks/s3/benchmark.php 1000 300 40
```

## Comparabilidade

O baseline histórico em `benchmarks/competitors/results/latest/summary.md`
usa PHP 8.4.25, OPcache CLI ligado, JIT desligado, API pública direta e sete
rodadas; ele não mede p95/p99 nem pipelines. Portanto, seus números não são
comparados numericamente com esta campanha PHP 8.6 sem OPcache. O artefato
pós-S2 equivalente ao runner não foi persistido antes desta etapa; a diferença
é explicitamente mantida como limitação metodológica, não como ganho alegado.

O resultado comprovado da otimização é estrutural: o cache de pipeline é
limitado a 256 entradas e indexado pelo `routeId`, eliminando a reconstrução
por URL concreta e a admissão ilimitada. O teste de regressão verifica duas
URLs dinâmicas com uma única entrada compilada.
