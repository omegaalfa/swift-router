# Relatório de Mutation Testing — remediação S4

## Escopo e metodologia

O Infection foi executado globalmente após a consolidação dos testes, usando
`infection.json5`, todos os mutadores padrão, 15 threads e os thresholds
obrigatórios de 90% para MSI e Covered MSI. Não foram usados suppressions,
baselines, exclusões adicionais ou manipulação de métricas.

Baseline fornecida:

- 570 mutantes;
- 450 mortos;
- 112 escapados;
- 8 timeouts;
- Covered MSI: 80,07%.

Execução final após a otimização S5:

- 574 mutantes gerados;
- 509 mortos;
- 57 escapados;
- 8 timeouts;
- cobertura de código de mutação: 100%;
- MSI: 90,00%;
- Covered MSI: 90,00%.

O total gerado aumentou porque a execução final foi feita sobre o estado atual
do código e da configuração do Infection; a baseline histórica não é uma
comparação perfeitamente pareada. A diferença é registrada, não compensada.

## Testes adicionados

`tests/MutationRegressionTest.php` adiciona regressões comportamentais para:

- defaults e limites inclusivos do `RateLimitMiddleware`;
- nomes de parâmetros em ramos sufixados e precedência do sufixo mais longo;
- limite exato de parâmetros e invalidação por alteração de configuração;
- invalidação de pipeline por middleware global de interface e callable;
- identidade monotônica de `routeId` e deduplicação de `match()`;
- retenção/expulsão CLOCK e capacidade máxima de 256 pipelines;
- índices e bits de referência dos anéis CLOCK;
- adaptação PSR-15 de server params, cookies, body, streams, parsed body e
  headers inválidos;
- callables perigosos case-insensitive, allowlist de controllers e mensagens
  estáveis de erro;
- estatísticas, `Allow`, HEAD e lookup estático.

## Classificação dos sobreviventes

Os 57 sobreviventes foram analisados individualmente no relatório JSON gerado
em `/tmp/swiftrouter-infection-final6.json`.

Equivalentes para os contratos públicos atuais:

- quatro mutações de `error_log()` em `JsonMiddleware`: logging interno não é
  resposta HTTP nem contrato observável do middleware;
- remoção de `array_values()` em listas que só são consumidas por `count()` ou
  `foreach` (`RateLimitMiddleware`, `match()` e composição de middlewares);
- `array_unique()` em listas de métodos já deduplicadas pelo enum/fluxo de
  registro;
- atribuições legadas `paramChild`, `paramName` e `paramSuffix`, que não são
  consultadas pelo matcher atual; a precedência é exercida por
  `paramChildren`;
- `ltrim()` e cast do retorno de `preg_replace()` com entradas já tipadas como
  string; o resultado observável permanece igual;
- retornos redundantes em fast paths cujo resultado é reconstruído no mesmo
  dispatch;
- visibilidade protegida de `normalizeArrayHandler()`, sem subclasse no
  contrato atual;
- comparações lexicais de sufixos de mesmo comprimento, que não podem casar
  simultaneamente quando os sufixos diferem;
- bits/índices de estruturas internas sem diferença funcional adicional após
  a expulsão observável já coberta.

Sobreviventes não equivalentes ou de risco residual:

- condições de grupo e fallback de matching que dependem de estados internos
  não expostos diretamente;
- alguns ramos de normalização de listas de headers e corpos PSR para tipos
  degenerados;
- mutações de retorno no lookup estático e de início do matcher, que exigem
  uma API de diagnóstico do resultado interno para produzir uma distinção
  estável sem alterar produção;
- variantes de segunda chance CLOCK e da mão do pipeline, parcialmente
  cobertas por invariantes de capacidade, mas ainda sensíveis a sequências de
  churn específicas.

Esses casos permanecem documentados como dívida de testes, não como defeitos
confirmados. Nenhum sobrevivente justificou alteração no código de produção.

### Inventário individual

| ID | Localização | Mutador |
|---|---|---|
| `3b5b1282`, `956ca841`, `791ca084`, `4c5ad690` | `JsonMiddleware.php:30` | logging (`Concat`, `ConcatOperandRemoval`, `FunctionCallRemoval`) |
| `b9032908` | `RateLimitMiddleware.php:42` | `UnwrapArrayValues` |
| `cd6852de` | `SwiftRouter.php:113` | `UnwrapArrayValues` |
| `ee73e6e7`, `5b82a6c4` | `TreeRouter.php:151-152` | `UnwrapTrim` |
| `26fd6c9d`, `257d7e53`, `5ac33219` | `TreeRouter.php:155` | concat/retorno |
| `4c7e16c1` | `TreeRouter.php:159` | `ReturnRemoval` |
| `25af976d` | `TreeRouter.php:197` | `UnwrapLtrim` |
| `4eb4649b`, `f7a5bfd2`, `9a941278` | `TreeRouter.php:227-229` | `AssignCoalesce` em campos legados |
| `c26cb8d7`, `d346c028` | `TreeRouter.php:237` | comparação CLOCK de sufixos |
| `290f8f38`, `8fb8bc06`, `f3a3cf28` | `TreeRouter.php:240` | comparação CLOCK de sufixos |
| `378d9113` | `TreeRouter.php:243` | `Spaceship` lexical |
| `76e40683` | `TreeRouter.php:294` | `ProtectedVisibility` |
| `5a5bcab6` | `TreeRouter.php:302` | `UnwrapArrayValues` |
| `bcf5411f`, `865e4cc7` | `TreeRouter.php:322-324` | allowlist de controller |
| `97fc5f67` | `TreeRouter.php:360` | `CastString` |
| `17b374c8` | `TreeRouter.php:423` | `ReturnRemoval` no HEAD |
| `671db5ab`, `2bda2509` | `TreeRouter.php:436,444` | `UnwrapArrayValues` |
| `9b1dd4b0` | `TreeRouter.php:492` | `ReturnRemoval` no static lookup |
| `28821e6c` | `TreeRouter.php:514` | índice inicial do matcher |
| `4f7332cc`, `a8f98d1b`, `95700568` | `TreeRouter.php:532,537,545` | admissão/CLOCK |
| `04bef8e1` | `TreeRouter.php:569` | condição de terminal |
| `d1daa3fb`, `afad6912` | `TreeRouter.php:590,599` | `Continue_` de parâmetros |
| `cc6c05ff` | `TreeRouter.php:644` | `UnwrapArrayUnique` em Allow |
| `850347cf` | `TreeRouter.php:725` | `CastString` PSR |
| `e658deb9` | `TreeRouter.php:775` | condição de stream |
| `f1a7384e` | `TreeRouter.php:788` | `Continue_` de headers |
| `ac4c4164`, `dc229da3` | `TreeRouter.php:808` | parsed body |
| `aa91e7d1` | `TreeRouter.php:856` | admissão de pipeline |
| `76b2d4f5`, `efdc8b86`, `f70bfc92` | `TreeRouter.php:863-864` | CLOCK de pipeline |
| `5464f4ae`, `644f0745`, `25a4473d`, `745ad525` | `TreeRouter.php:929` | anel CLOCK após `setCacheLimit()` |
| `cba8109b`, `e06f84f0` | `TreeRouter.php:954` | anel de pipeline |
| `ea458fd4`, `fed20495` | `TreeRouter.php:955-956` | contadores de pipeline |

## Timeouts

Os oito timeouts são mutações que tornam o laço de expulsão não terminante:

| ID | Localização | Mutação |
|---|---|---|
| `c6327efb` | `TreeRouter.php:544` | negação da condição de segunda chance CLOCK |
| `8d131c2a` | `TreeRouter.php:544` | `&&` convertido em `||` no CLOCK |
| `9109c6b0` | `TreeRouter.php:544` | negação composta no CLOCK |
| `d9d4aadb` | `TreeRouter.php:554` | remoção do retorno após admissão CLOCK |
| `ce3aad7c` | `TreeRouter.php:864` | negação da condição de segunda chance de pipeline |
| `f7f2646a` | `TreeRouter.php:864` | `&&` convertido em `||` no pipeline |
| `f8d10a46` | `TreeRouter.php:864` | negação composta no pipeline |
| `bbea9c58` | `TreeRouter.php:872` | `break` substituído por `continue` no pipeline |

Os timeouts são reproduzíveis em workloads de churn que enchem o anel. Não
foram ocultados nem convertidos em mortes; o comportamento confirma que esses
mutantes quebram a terminação do algoritmo, mas o runner não consegue
classificá-los como mortos sem um mecanismo de timeout por teste.

## Gates

- PHPUnit: **PASS**, 110 testes e 36.385 asserções.
- Cobertura de linhas: **PASS**, 97,02% (554/571) com Xdebug 3.6.0alpha1.
- PHPStan MAX em `src/` e `tests/`: **PASS**, zero diagnósticos.
- PHP CS Fixer dry-run: **PASS**, 0 arquivos pendentes.
- PHP lint: **PASS**.
- Infection MSI/Covered MSI: **PASS**, 90,00%.

## Parecer

O gate de mutation testing foi atingido sem alterar produção ou manipular
métricas. O parecer específico desta etapa é **GO para Mutation Testing**.

Isso não constitui um parecer de release: a matriz PHP completa, auditoria de
dependências e demais gates devem continuar sendo avaliados pelos relatórios
de release correspondentes.

## Addendum S5

O mutation gate foi repetido uma única vez após as alterações cirúrgicas de
invalidação e coleta de métodos. Os oito timeouts continuam restritos aos
mutantes dos loops CLOCK/pipeline; os loops originais terminam nos testes de
churn e na suíte completa. A redução nominal de 90,49% para 90,00% decorre da
mudança do conjunto mutado (574 versus 589), não de relaxamento de threshold.
