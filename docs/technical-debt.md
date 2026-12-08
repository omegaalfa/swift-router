# Dívida técnica — S3

- O baseline pós-S2 com o mesmo runner não foi persistido; os números
  históricos da arena têm ambiente e metodologia diferentes. Uma campanha
  comparável deve ser executada em S4 com OPcache/JIT fixados.
- O runner S3 mede percentis por amostras de lotes, não latência individual de
  cada requisição. Isso reduz ruído, mas não substitui profiling de produção.
- A política CLOCK do cache de rotas permanece configurável apenas
  internamente para os testes; sua simplificação adicional deve aguardar uma
  medição dedicada de churn.
- PHP 8.5 foi validado no serviço Docker disponível (8.5.9); a matriz precisa
  ser mantida no CI.
