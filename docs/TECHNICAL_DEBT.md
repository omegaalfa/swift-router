# Dívida técnica

- Infection atingiu 90,49% de MSI/Covered MSI (525/581 mutantes cobertos mortos); 56 sobreviventes equivalentes ou de risco residual e 8 timeouts de expulsão CLOCK/pipeline permanecem classificados em [`MUTATION_TESTING_REPORT.md`](audit/MUTATION_TESTING_REPORT.md).
- PHP 8.5 foi validado no serviço Docker disponível; a matriz precisa ser
  mantida no CI.
- Os números HTTP atuais usam o sanity server sequencial e não certificam
  workers persistentes.
- O baseline histórico usa metodologia diferente da campanha S4; comparações
  absolutas exigem uma execução pareada no mesmo ambiente.
- A adaptação PSR-15 agora preserva os dados de entrada fornecidos em
  `dispatch()`; uma API PSR-7 completa de entrada/saída permanece fora do
  caminho nativo e deve ser adicionada somente com contrato público explícito.

O detalhamento de S3 permanece em [`technical-debt.md`](technical-debt.md).
