# Etapa S2 — correções de correctness, segurança e qualidade

## Escopo

Esta etapa preserva a Trie, os caminhos rápidos estáticos e a API nativa de
`dispatch()` e `findRoute()`. A adaptação PSR-15 só é usada quando uma rota
contém middleware PSR-15. O caminho nativo continua usando `RequestContext` e
`Response`.

## Correções aplicadas

- parâmetros dinâmicos são associados ao terminal da rota que venceu o match;
- segmentos vazios não satisfazem placeholders;
- `HEAD` explícito tem precedência e `GET` continua sendo fallback;
- `OPTIONS` retorna `204` somente para recursos existentes, e `405` inclui
  `Allow` quando o recurso existe com outro método;
- exceções de middleware retornam mensagem genérica;
- grupos restauram prefixo e middlewares em `finally`;
- admissão e caches são invalidados quando rotas, limites ou middlewares mudam;
- limites negativos de cache e limites de parâmetros menores que um são
  rejeitados;
- o middleware de autenticação demonstrativo aceita token configurável e não
  escreve diretamente na saída;
- o rate limiter não escreve na saída e tipa o estado por IP;
- o cronômetro usa relógio monotônico;
- middleware PSR-15 é adaptado explicitamente para a resposta nativa;
- os testes deixam de usar `Reflection*::setAccessible()`.

## Compatibilidade observável

Uma rota inexistente continua lançando `RuntimeException`. Um recurso existente
sem o método solicitado retorna `Response` 405 com `Allow`. `OPTIONS` para um
caminho inexistente segue o contrato anterior de exceção de rota inexistente.

O parâmetro de uma rota usa o nome registrado no terminal selecionado. Ramos
paramétricos com sufixos distintos agora possuem terminais independentes e a
precedência é literal, sufixada e genérica; uma duplicidade exata mantém o
último registro como vencedor.

## Validação

Os testes de regressão cobrem raiz dinâmica, nomes compartilhados, grupo após
exceção, HEAD explícito, OPTIONS, 405, limites e middleware PSR-15. PHPUnit
passou com 65 testes e 16.528 assertions em PHP 8.4.25, 8.5.4 e 8.6.0.
Cobertura em PHP 8.6 ficou em 91,85% das linhas (68 testes, 33.483 asserções). PHPStan MAX passou em `src` e `tests`,
lint passou nos arquivos verificados, Composer validate/audit passaram e o
PHP CS Fixer dry-run terminou sem diferenças. Infection não faz parte desta
etapa.
