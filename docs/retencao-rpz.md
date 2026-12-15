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
