# Release readiness S4

## Escopo da decisão

Este parecer consolida os gates de qualidade, o resultado final de mutation
testing e a revisão independente dos sobreviventes. Não foram repetidos
benchmarks nem o Infection nesta revisão, e nenhum arquivo de produção foi
alterado.

## Gates

| Gate | Resultado |
|---|---|
| PHPUnit | PASS — 109 testes, 36.383 asserções |
| Cobertura de linhas | PASS — 97,03% (556/573) |
| PHPStan MAX (`src/`, `tests/`) | PASS — zero diagnósticos |
| PHP lint | PASS |
| Composer validate strict | PASS |
| Composer platform requirements | PASS no ambiente PHP 8.6 validado |
| Composer audit | PASS — sem advisories |
| PHP CS Fixer dry-run | PASS — 0 arquivos pendentes |
| Fuzz testing | PASS — 5.000 entradas, conforme evidência S4 |
| Infection MSI | PASS — 90,49% |
| Infection Covered MSI | PASS — 90,49% |
| PHP 8.4.25 | PASS — 109 testes, 36.383 asserções, Docker `php84-cli` |
| PHP 8.5.4 | PASS — 109 testes, 36.383 asserções |
| PHP 8.6.0 | PASS — 109 testes, 36.383 asserções |

Os thresholds de MSI, Covered MSI e cobertura não foram reduzidos.

## Validação dos oito timeouts

Os oito timeouts do Infection estão restritos aos processos mutados. Cada ID
altera exclusivamente uma condição, retorno ou `break` nos laços de expulsão:

- `c6327efb`, `8d131c2a`, `9109c6b0`: condições de segunda chance em
  `TreeRouter.php:544`;
- `d9d4aadb`: remoção do retorno após admissão em `TreeRouter.php:554`;
- `ce3aad7c`, `f7f2646a`, `f8d10a46`: condições de segunda chance em
  `TreeRouter.php:864`;
- `bbea9c58`: `break` convertido em `continue` em `TreeRouter.php:872`.

O código original não apresentou timeout nos seguintes cenários de churn:

- `RouteCacheRegressionTest`: churn sustentado de 12.000 lookups e teste de
  segunda chance, resize e clear;
- `DispatchPipelineTest`: 300 rotas e capacidade de 256 pipelines;
- `MutationRegressionTest`: 258 pipelines, retenção de rota aquecida e
  expulsão;
- execução isolada de 20 testes de cache/pipeline/CLOCK com limite externo de
  30 segundos: 20/20 aprovados em 0,176 s;
- suíte completa de 109 testes em PHP 8.4, 8.5 e 8.6.

O laço original termina porque a mão avança modularmente a cada iteração,
referências de segunda chance são limpas e uma entrada não referenciada é
expulsa; no pipeline, a entrada vítima é substituída e o `break` encerra a
admissão. Os timeouts aparecem quando os mutantes removem essa progressão ou
impedem a saída do laço. Portanto, não há evidência de timeout no código de
produção e esses eventos não são tratados como defeitos presentes no router.

## Revisão dos 56 sobreviventes

Os sobreviventes estão inventariados em
[`MUTATION_TESTING_REPORT.md`](MUTATION_TESTING_REPORT.md). A revisão final
confirmou:

- mutações de logging, reindexação, casts redundantes, visibilidade protegida
  e retornos reconstruídos são equivalentes ao contrato observável;
- campos legados `paramChild`, `paramName` e `paramSuffix` não participam do
  matcher, que usa `paramChildren` e `parameterNames`;
- comparações lexicais de sufixos de mesmo comprimento não alteram uma
  decisão possível de matching;
- mutações residuais de normalização PSR, lookup estático e estados internos
  não produziram falha funcional nos testes de contrato, isolamento, cache,
  PSR-15 ou precedência.

Nenhum dos 56 sobreviventes representa defeito real bloqueante comprovado.
Eles permanecem como dívida de observabilidade/testes internos, não como falhas
de produção. Não há justificativa técnica para alterar o código somente para
eliminar mutantes equivalentes.

## Segurança e comportamento

Os testes finais cobrem precedência da Trie, placeholders e sufixos,
canonicalização, limites, invalidação e expulsão de caches, isolamento entre
dispatches, pipelines por `routeId`, PSR-15, HEAD, OPTIONS, 404, 405 e Allow.
Não foram encontrados defeitos críticos ou altos pendentes nesta revisão.

## Parecer

**GO para release.**

O parecer é fundamentado em todos os gates obrigatórios aprovados, MSI e
Covered MSI acima de 90%, cobertura de linhas acima de 95%, PHPStan MAX sem
erros, suíte final verde nas versões PHP 8.4, 8.5 e 8.6, e na confirmação de
que os oito timeouts pertencem aos mutantes e não ao código original.

Limitações mantidas: benchmarks HTTP continuam sendo sanity/CLI conforme os
relatórios de benchmark, e a certificação de workers persistentes reais não é
inferida apenas pela suíte PHPUnit.
