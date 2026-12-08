# Arquitetura — S3

`TreeRouter` mantém a Trie como mecanismo de matching e preserva o fast path
`staticMap` para rotas sem parâmetros. Rotas terminais recebem uma identidade
interna monotônica (`routeId`) que não aparece em `findRoute()`; ela apenas
indexa o pipeline compilado durante `dispatch()`.

O cache de pipelines de rota agora usa uma única política CLOCK com capacidade
fixa de 256 entradas. A chave não contém método ou URL concreta, evitando uma
closure por valor de parâmetro. `addRoute()`, `use()`, `clearCache()`, alteração
do limite de cache e alteração do limite de parâmetros invalidam as estruturas
derivadas.

O caminho PSR-15 continua explícito e fora do caminho nativo: a adaptação para
Diactoros só é criada quando um middleware PSR é realmente usado. Headers,
query, body/stream, cookies e atributos podem ser fornecidos no contexto e são
propagados entre middlewares PSR-15; a execução nativa não cria essa mensagem.
