# Arquitetura

O SwiftRouter usa uma Trie para matching, `staticMap` para o fast path de
rotas estáticas e `routeId` interno para indexar pipelines compilados. Ramos
paramétricos são indexados pelo sufixo e avaliados por precedência literal,
sufixada e genérica. O cache de rotas e de pipelines usa CLOCK com limites
explícitos e é invalidado quando rotas, middlewares ou limites mudam. A
adaptação PSR-15 é explícita e não é executada no caminho nativo.

Detalhes de decisões e medições S3 permanecem em
[`architecture.md`](architecture.md) e nos relatórios de `docs/benchmarks/`.
