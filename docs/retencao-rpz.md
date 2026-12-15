# Retenção de arquivos RPZ

## Incidente de 15/12/2026

O painel alertou quando o uso atingiu 85%. O histórico acumulava arquivos de cada publicação. O repositório local ocupava 67 MiB e os backups do painel, 1,2 GiB. A intervenção se limitou aos arquivos de versões substituídas.

| Medição | Antes | Depois |
|---|---:|---:|
| Uso calculado pelo painel | 85% | 64,8% |
| Disponível em /data | 14,7 GiB | 34,6 GiB |
| Arquivos .zone | 4.126 | 2.470 |
| Diretório RPZ | 53,2 GiB | 33,4 GiB |

A simulação selecionou 1.656 arquivos. A execução das 10h21 UTC removeu os mesmos 1.656 arquivos, totalizando 21.319.059.671 bytes (19,85 GiB). A simulação seguinte encontrou zero candidatos. O painel calcula o uso a partir do espaço disponível e do total, incluindo os blocos reservados no cálculo. O comando df indicou 64%.

Os 16 identificadores atuais permaneceram iguais. Os hashes SHA-256 de 15 arquivos atuais conferiram antes e depois. A zona 8 já estava sem o arquivo da versão 8 e o servidor 14 associado não constava no cadastro. A rotina ignorou a zona inteira. Confirmar o destino desse cadastro antes de qualquer reconciliação. O painel e o Nginx permaneceram saudáveis, sem reinicialização. O limite do alerta continua em 85%.

## Política

O serviço rpz-retention do compose.staging.yml executa na inicialização e a cada 24 horas após uma execução bem-sucedida. Em caso de erro no processo PHP, tenta novamente em uma hora. Uma zona ignorada aparece em skipped_zones e não impede o processamento das demais.

- Preserva a versão atual e as dez publicações mais recentes por zona, ordenadas por data de publicação e ID. Tentativas com falha não contam.
- Exige mais de 14 dias tanto na publicação (horário de São Paulo) quanto na modificação do arquivo. Só remove versões superseded sem referência atual.
- Verifica o caminho canônico e o hash da versão atual antes de processar a zona. Exige caminho exato e tamanho registrado para cada arquivo antigo. Ignora links simbólicos.
- Mantém os registros históricos no SQLite, inclusive os caminhos de arquivos expirados. Não monta o volume de backups e usa o banco somente para leitura. O contêiner roda como www-data sem rede.
- Pressupõe o fluxo de publicação imutável do painel. Se for implementada a promoção direta de versões antigas, revisar a concorrência com a retenção antes da implantação.

## Operação

Executar no diretório do projeto com os volumes externos existentes e a imagem local indicada no Compose. Confirmar o mapeamento do banco e do armazenamento para o mesmo ambiente. O primeiro comando PHP testa dados sintéticos com PDO SQLite. A simulação usa os volumes reais sem excluir arquivos.

```sh
php tests/rpz-retention.php
docker compose -f compose.staging.yml config -q
docker compose -f compose.staging.yml run --rm --no-deps rpz-retention php /retention.php --dry-run
```

Conferir verified, skipped_zones, eligible e bytes antes de ativar. A ativação já executa a limpeza.

```sh
docker compose -f compose.staging.yml up -d --no-deps --no-build rpz-retention
docker compose -f compose.staging.yml logs --tail 20 rpz-retention
docker compose -f compose.staging.yml exec -T rpz-retention php /retention.php --dry-run
df -h /
```

Verificar diariamente a data do último registro, removed e as zonas ignoradas. Para suspender a rotina, executar `docker compose -f compose.staging.yml stop rpz-retention`. Retirar o serviço da configuração antes de uma nova implantação se a suspensão for permanente. A exclusão é definitiva no volume. Para recuperar um arquivo expirado é necessária uma cópia anterior que inclua os arquivos RPZ. O backup isolado do SQLite contém apenas os metadados dessas versões.

## Revisão da VM após a primeira limpeza

Em 15/12/2026, a segunda etapa elevou o espaço livre de 34,6 para 41,8 GiB. Foram recuperados mais 7,21 GiB e 27,06 GiB no conjunto das duas etapas. O painel indicou 57,4% de uso e df indicou 56%.

- Removido o cache de compilação Docker sem uso nas últimas 24 horas. O BuildKit informou 3,512 GB recuperados. A próxima compilação pode demorar mais.
- Removidos dez contêineres de testes encerrados, incluindo ferramentas de exceções, testes de bloqueio e publicação, túnel de prévia e versões antigas da homologação. Foram retiradas 23 tags de 21 imagens de testes, incluindo validações do instalador, navegador e laboratórios sem uso. Não houve remoção forçada nem exclusão de volumes.
- Os mesmos 15 contêineres seguiram ligados. Painel, Nginx e gateway passaram nos testes de saúde. A fila estava vazia e não havia falhas de jobs nas últimas 24 horas. A simulação de retenção voltou a verificar 15 zonas, ignorar a zona 8 e selecionar zero arquivos.
- O gateway com nome de preview atende o tráfego do painel. O volume cujo nome termina em test-data hospeda o banco em uso. O volume de recuperação, os backups, as imagens referenciadas pelos serviços e os cinco contêineres de laboratório em execução foram preservados. A VM de laboratório usa aproximadamente 1,6 GiB no tmpfs de /tmp, separado do disco raiz.
- Os oito servidores cadastrados tinham status ativo. As zonas dos servidores removidos 6, 13 e 14 somavam cerca de 31 MiB em arquivos restantes. Preservados os identificadores atuais e o histórico mínimo. O servidor 15 estava cadastrado como ativo, com última sincronização em 28/11/2026. Verificar com o responsável antes de alterar o cadastro.

### Logs e crescimento

| Origem | Medição | Tratamento |
|---|---:|---|
| Journal do sistema | 113,5 MiB | Configuração existente de 14 dias e 256 MiB |
| Logs JSON do Docker | 71 MiB | Serviços principais com até três arquivos de 10 MB por contêiner, retenção RPZ com três de 1 MB |
| Arquivos de log do Laravel | 20 KiB | Preservados |
| Sincronizações de clientes | 1,79 MiB sem índices | Preservadas para relatórios e última sincronização |
| Auditoria | 5,8 MiB sem índices | Preservada para rastreabilidade |

Os cinco laboratórios ativos não tinham limites explícitos no driver JSON. Ao recriá-los, usar a mesma rotação dos serviços principais. Evitar apagar arquivos de log geridos pelo Docker manualmente.

As zonas 3, 4 e 14, vinculadas à mesma empresa, somavam cerca de 28 GiB. Cada uma publicou 56 vezes nas últimas 24 horas observadas. A janela de 14 dias segue ativa. Na simulação feita em 15/12, preservar sete dias e as dez publicações mais recentes liberaria cerca de 16,23 GiB adicionais. Com três dias, a estimativa era de 26,43 GiB. Uma janela menor reduz o histórico disponível para investigação.

### Rotina para futuras revisões

Conferir referências em contêineres ativos e encerrados, arquivos Compose, imagens base de Dockerfiles e serviços agendados. Identificar os volumes por destino e conferir o banco efetivamente montado. Para cada teste encerrado, revisar as alterações com docker diff antes de remover o contêiner pelo nome. Remover apenas tags identificadas, sem forçar exclusão. Evitar limpeza genérica de volumes ou de todas as imagens sem contêiner ativo.

```sh
df -h /
docker system df
docker ps -a --size
docker buildx du --filter until=24h
journalctl --disk-usage
docker compose -f compose.staging.yml logs --tail 10 rpz-retention
```

Quando houver cache antigo dispensável, executar `docker buildx prune --filter until=24h` e conferir o espaço liberado. Usar df e a medição do painel após a limpeza, pois camadas compartilhadas impedem somar os tamanhos virtuais das imagens.

### Segunda passagem no cache Docker

Após remover as imagens de teste, outra passagem do BuildKit com filtro de 24 horas recuperou 4,438 GB (4,13 GiB medidos no disco). O painel passou de 57,4% para 53,2%, com 45,93 GiB livres. O ganho acumulado desde o alerta chegou a 31,19 GiB. Nenhum arquivo RPZ adicional foi excluído. Uma amostra de seis arquivos compactada em memória com gzip nível 1 reduziu o tamanho em 79,1%. A compactação do histórico não foi ativada.
