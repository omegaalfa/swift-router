# S4 — Competitive Benchmark Report

## Escopo e ambiente

Execução em PHP 8.6.0, Xdebug desligado, `memory_limit=-1`, processos CLI
isolados, arena `benchmarks/competitors`, 5 rodadas. Matching usa a API pública
preparada e não inclui bootstrap no loop. Percentis por requisição não são
produzidos pela arena CLI; p95/p99 ficam N/A para esses resultados, conforme a
metodologia do `AGENTS.md`.

O checkout local de `omegaalfa/functional-router` existe em
`/home/omegaalfa/php-projetos/applications/functional-router`, mas não foi
incluído na tabela: sua API funcional/imutável e requisito PHP ^8.6 não possuem
um adaptador de matching equivalente ao contrato direto desta arena. Portanto
FunctionalRouter permanece N/A, sem conversão artificial. Wajha foi executado pela API
nativa `WajhaCompiler`/`WajhaDispatcher`, com dependências isoladas em diretório
temporário. Os arquivos brutos estão em `docs/benchmarks/s4/raw/`.

## Matching — mediana ns/op

| Rotas | Router | Static | Dynamic warm | Bootstrap ns |
|---:|---|---:|---:|---:|
| 10 | SwiftRouter | 389,53 | 486,43 | 854.610 |
| 10 | FastRoute | 87,30 | 356,98 | 1.014.909 |
| 10 | Rammewerk | 785,83 | 2.013,51 | 2.005.757 |
| 10 | Symfony | 1.453,50 | 1.666,77 | 1.266.935 |
| 10 | Wajha | 91,86 | 426,67 | 797.491 |
| 100 | SwiftRouter | 393,81 | 479,10 | 959.129 |
| 100 | FastRoute | 89,94 | 360,22 | 1.082.508 |
| 100 | Rammewerk | 819,38 | 1.784,52 | 1.453.234 |
| 100 | Symfony | 1.879,98 | 2.112,70 | 1.322.265 |
| 100 | Wajha | 93,39 | 424,31 | 703.243 |
| 1.000 | SwiftRouter | 385,76 | 479,93 | 2.621.141 |
| 1.000 | FastRoute | 88,41 | 370,76 | 2.681.210 |
| 1.000 | Rammewerk | 791,30 | 1.783,42 | 6.846.533 |
| 1.000 | Symfony | 6.529,64 | 6.888,21 | 3.366.392 |
| 1.000 | Wajha | 93,80 | 423,45 | 1.300.385 |
| 10.000 | SwiftRouter | 385,71 | 453,20 | 21.081.385 |
| 10.000 | FastRoute | 96,93 | 345,19 | 12.186.673 |
| 10.000 | Rammewerk | 768,03 | 1.718,93 | 53.660.810 |
| 10.000 | Symfony | 83.059,31 | 81.973,55 | 24.117.271 |
| 10.000 | Wajha | 97,53 | 425,71 | 7.493.411 |

SwiftRouter permanece aproximadamente constante com a cardinalidade; FastRoute
e Wajha têm menor latência no cenário estático. Isso não é um ranking de
compatibilidade: os contratos de dispatch, constraints e middleware diferem.

## Memória e retenção

No benchmark de preparação, SwiftRouter mediu aproximadamente 780 KiB por
10.000 rotas (delta lógico 7.798.072 bytes). O teste prolongado de 10.000
rotas, 100.000 dispatches × 5 rodadas, manteve `compiled_pipelines=256` em
todas as rodadas; o delta após dispatch não cresceu além do registro inicial.
O JSON está em `raw/retention-10000.json`.

A medição equivalente do Wajha está em `raw/memory-wajha.jsonl`: 5.192.408
bytes de delta lógico para 10.000 rotas. Os processos e modelos de dados não
são idênticos, portanto bytes/rota não constituem ranking isolado.

## HTTP

`wrk -t10 -c10 -d30s`, 5 repetições, contra `benchmarks/sanity-http/swift.php`:

- estático: 16.488–16.862 req/s; latência média 525,92–539,32 µs;
- dinâmico: 16.467–16.577 req/s; latência média 538,21–541,40 µs.

`wrk` não foi configurado para exportar p95/p99; esses percentis HTTP são N/A
e não foram derivados da média/desvio.

Esse servidor aceita conexões sequencialmente e não representa FrankenPHP,
PHP-FPM ou um worker persistente real. Logo, os números são transporte/sanity,
não throughput de produção.

Contadores de CPU por processo não estavam disponíveis no runner; CPU é,
portanto, N/A, sem inferência a partir de `ns/op`.

## Comparação histórica

O histórico S3 usa PHP 8.4.25, OPcache CLI ativo, JIT desligado, 7 rodadas e
um corpus diferente. A execução S4 usa PHP 8.6.0, Xdebug desligado e 5 rodadas;
por isso diferenças absolutas não são atribuídas como ganho/regressão. O S3
completo está transcrito abaixo.

```json
{
  "environment": {"php": "8.6.0", "opcache_cli": false, "iterations": 300, "samples": 40},
  "post_s3_median_ns": {
    "10": {"static": 1430.2, "dynamic_hit": 2432.0, "dynamic_miss": 4456.2, "dispatch": 2793.8, "middleware": 5020.1},
    "100": {"static": 1469.5, "dynamic_hit": 2457.9, "dynamic_miss": 4525.9, "dispatch": 2861.5, "middleware": 5094.4},
    "1000": {"static": 1499.7, "dynamic_hit": 2438.5, "dynamic_miss": 4521.8, "dispatch": 2814.7, "middleware": 5085.6},
    "10000": {"static": 1486.1, "dynamic_hit": 2409.0, "dynamic_miss": 4421.6, "dispatch": 2749.1, "middleware": 4997.1}
  }
}
```

Após a ampliação da fachada, o smoke CLI de 10.000 iterações/3 rodadas
registrou SwiftRouter em 465,08 ns/op no dynamic-warm (Wajha 435,75 ns/op no
mesmo smoke). A alteração só afeta registro de rotas e não adiciona trabalho
ao hot path de matching/dispatch.
