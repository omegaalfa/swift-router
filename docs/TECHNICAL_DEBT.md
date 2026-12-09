# Dívida técnica

- Infection consolidado atingiu 90,00% de MSI/Covered MSI (574 mutantes; 509 mortos, 57 sobreviventes e 8 timeouts de mutantes CLOCK/pipeline), conforme [`MUTATION_TESTING_REPORT.md`](audit/MUTATION_TESTING_REPORT.md). O gate permanece aprovado; a S6 não aceitou alterações de produção.
- PHP 8.5 foi validado no serviço Docker disponível; a matriz precisa ser
  mantida no CI.
- Os números HTTP atuais usam o sanity server sequencial e não certificam
  workers persistentes.
- Os baselines S5 e S6 usam metodologias distintas; comparações absolutas só
  são válidas dentro da mesma campanha pareada. A S6 está encerrada e não há
  otimizações pendentes aceitas.
- A adaptação PSR-15 agora preserva os dados de entrada fornecidos em
  `dispatch()`; uma API PSR-7 completa de entrada/saída permanece fora do
  caminho nativo e deve ser adicionada somente com contrato público explícito.

O detalhamento de S3 permanece em [`technical-debt.md`](technical-debt.md).
