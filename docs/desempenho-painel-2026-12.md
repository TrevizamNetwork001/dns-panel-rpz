# Desempenho e operação do painel em 29/12/2026

## Medições

As medições abaixo são amostras do processamento no servidor com SQLite, em modo somente leitura. Excluem rede, navegador e tempo de autenticação. O estado do cache e a carga do servidor influenciam o resultado.

| Operação | Antes | Depois |
|---|---:|---:|
| Dashboard do cliente, execução do controlador | 1.944 ms | 323 ms |
| Domínios do cliente, primeira página com renderização | 3.815 ms | 181 ms |
| Domínios do administrador, primeira página com renderização | 3.278 ms | 232 ms |

O Dashboard identifica as listas vinculadas aos servidores da empresa e conta o total e os ativos em uma consulta. Uma lista vinculada a dois servidores entra uma vez. Sem servidores, os dois totais são zero.

Em Domínios, a unicidade de `(lista_id, dominio)` permite ler os primeiros `50 × página + 1` registros ordenados de cada fonte antes de agrupar os nomes. A linha adicional indica se há próxima página. O painel combina os resultados com `UNION ALL` e agrupa os nomes repetidos. A estratégia vale até a página 20, com até 50 fontes selecionadas e busca textual vazia. Nos demais casos usa o agrupamento completo sobre as fontes permitidas. A busca textual pode levar cerca de um segundo. Os contadores gerais consideram todos os registros das fontes visíveis, independentemente dos filtros.

## Catálogo botnet.cl

Quando o arquivo da publicação existe, a tarefa `rpz:botnet-catalog-sync` verifica a cada cinco minutos quais empresas ainda precisam de cadastro. O comando `rpz:botnet-catalog` mantém os registros existentes. A tarefa preserva a escolha de listas de cada servidor e o intervalo de atualização do feed. A tela administrativa reúne os cadastros pelo identificador da fonte antes da paginação e considera a fonte ativa se algum cadastro estiver ativo. Veja os [critérios de escopo](desempenho-admin.md#botnet-c2-em-fontes).

## Validação de zonas grandes

Um encerramento por sinal 9 pode ter várias causas. Compare os horários das falhas na Auditoria com os eventos de falta de memória do Docker. Na instalação recuperada, o grupo de processos do agendador atingiu cerca de 483 MiB em uma validação bem-sucedida, acima do limite anterior de 384 MiB. O limite de 768 MiB aplica-se ao serviço `scheduler` em `compose.yml`, `compose.install.yml`, `compose.staging.yml` e `compose.contabo.yml`. Confira a capacidade disponível no host antes de adotar esse valor em outro ambiente.

Com os arquivos Compose da instalação selecionados, execute os comandos abaixo para consultar o limite, o pico e os eventos em cgroup v2.

```sh
docker compose exec -T scheduler cat /sys/fs/cgroup/memory.max /sys/fs/cgroup/memory.peak /sys/fs/cgroup/memory.events
docker compose logs --since 30m scheduler
```

Compare o contador `oom_kill` antes e depois do ciclo. Ele é cumulativo durante a vida do grupo de processos. Verifique a publicação na Auditoria e compare `built_generation` com `desired_generation` após o processamento das alterações pendentes. Uma publicação bem-sucedida não confirma que todos os servidores já baixaram a zona. Preserve a validação com `named-checkzone`.

## Testes e reversão

Execute `vendor/bin/phpunit` em ambiente de teste com SQLite isolado. Confira páginas consecutivas, domínios repetidos entre fontes, filtros, escopo por empresa e o caso sem servidores. Verifique os avatares no perfil e no menu. As chaves persistidas `servidor`, `escudo` e `tecnico` correspondem a Ninja, Atleta e Flamingo.

Não há migração de banco. Para reverter o painel, restaure a imagem anterior do serviço web. Para reverter o agendamento, restaure a configuração anterior do agendador preservando os cadastros já criados. Reduzir o limite de memória pode interromper novamente a validação de zonas grandes.
