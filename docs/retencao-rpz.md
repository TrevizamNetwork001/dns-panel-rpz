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

## Compactação automática e restauração

O serviço roda em `compose.install.yml`, `compose.yml` e `compose.staging.yml`. Em uma instalação nova use [o fluxo do instalador](INSTALACAO-NOVA.md). Os comandos de staging abaixo correspondem à VM recuperada.

A rotina mantém sem compactação a versão atual, as dez últimas publicações por zona e as versões com até 24 horas. Para cada versão substituída restante dentro da janela de 14 dias, grava um temporário gzip nível 1 na mesma pasta. Lê o resultado até o fim, verifica o tamanho descompactado e o SHA-256 registrado no SQLite. Só após validar e renomear o arquivo para `ID.zone.gz` remove o original. Mantém a data de modificação original. O banco permanece somente para leitura. Os caminhos registrados continuam terminando em `.zone`.

Uma trava por diretório impede duas execuções simultâneas. Em caso de interrupção a rotina refaz o temporário ou verifica a cópia já publicada. Se houver erro, confira o campo `errors` e o identificador da versão nos logs. O processo tenta novamente após uma hora. Para acompanhar o progresso, observe `compressed`, `saved` (bytes economizados) e `removed` (arquivos expirados). Há uma atualização a cada 100 compactações e outra ao fim da execução.

Para recuperar uma cópia histórica sem substituir a zona publicada, execute o procedimento no host da **instalação nova** com IDs numéricos. O arquivo fica em um diretório temporário privado. Não altere o ponteiro atual no banco.

```bash
set -euo pipefail
cd /opt/rpz-panel
zona=1
versao=123
destino=$(mktemp -d)
docker compose --env-file .env.install -f compose.install.yml exec -T rpz-retention \
  gzip -dc "/var/www/html/storage/app/private/rpz/$zona/versions/$versao.zone.gz" > "$destino/$versao.zone"
esperado=$(docker compose --env-file .env.install -f compose.install.yml exec -T rpz-retention \
  sqlite3 -readonly /data/database.sqlite "SELECT file_hash FROM rpz_zone_versions WHERE id=$versao AND rpz_zone_id=$zona")
printf '%s  %s\n' "$esperado" "$destino/$versao.zone" | sha256sum -c -
```

## Política

O serviço rpz-retention do compose.staging.yml executa na inicialização e a cada 24 horas após uma execução bem-sucedida. Em caso de erro no processo PHP, tenta novamente em uma hora. Uma zona ignorada aparece em skipped_zones e não impede o processamento das demais.

- Preserva a versão atual e as dez publicações mais recentes por zona, ordenadas por data de publicação e ID. Tentativas com falha não contam.
- Exige mais de 14 dias tanto na publicação (horário de São Paulo) quanto na modificação do arquivo. Só expira versões superseded sem referência atual.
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

Após remover as imagens de teste, outra passagem do BuildKit com filtro de 24 horas recuperou 4,438 GB (4,13 GiB medidos no disco). O painel passou de 57,4% para 53,2%, com 45,93 GiB livres. O ganho acumulado desde o alerta chegou a 31,19 GiB. Nenhum arquivo RPZ adicional foi excluído. Uma amostra de seis arquivos compactada em memória com gzip nível 1 reduziu o tamanho em 79,1%. A compactação só foi ativada em uma etapa posterior.


## Aviso de recuperação e implantação

No ambiente recuperado, o timer systemd existente continua executando o comando de saúde a cada 30 minutos. O aviso agora inclui uso, espaço livre, capacidade e limite do disco. O teste de entrega usa Telegram simulado. Nenhum aviso retroativo é enviado.

O arquivo opcional `compose.health.yml` monta os dois arquivos PHP atualizados na imagem antiga. Para manter a atualização em futuras recriações da VM recuperada, use a lista completa de arquivos Compose do serviço em produção, incluindo esse arquivo por último. Verifique a imagem, os volumes e as variáveis antes de recriar o serviço app. Recarregue o Nginx após a troca do contêiner PHP. Instalações novas recebem o código diretamente na imagem e dispensam esse arquivo.

A instalação limpa pelo script baixado do GitHub foi validada em 15/12/2026, em modo local, com volumes isolados. A configuração gerada permaneceu com permissão 0600. A imagem garante leitura da configuração do PHP e do Nginx, inclusive quando o checkout foi feito com permissões restritas.

## Resultado final da primeira compactação em 15/12/2026

Às 10h57 UTC o serviço concluiu a primeira execução. Os 2.182 arquivos selecionados somavam 32.185.743.834 bytes. A compactação economizou 25.445.958.540 bytes (23,70 GiB ou 79,1%). Nenhuma versão expirou nesse ciclo. O diretório RPZ passou de 33,4 para 9,7 GiB. Nenhum temporário ficou pendente. A simulação seguinte registrou zero candidatos e zero erros.

Foram conferidas novamente as 15 versões atuais disponíveis, todas em formato original e com SHA-256 correto. A zona 8 permaneceu sem intervenção. O processo usou até uma CPU na primeira carga e voltou ao limite normal de 0,25 CPU. Os contêineres, imagens e volumes do laboratório de instalação foram removidos.

Na leitura final, o painel indicou 30,3% de uso e 68,51 GiB livres, com ganho líquido de 53,77 GiB desde o alerta inicial. A economia dos arquivos e a variação líquida do disco são medições diferentes, pois houve builds e gravações simultâneas. O painel, o gateway e o Nginx passaram nas verificações. A rota pública /up retornou HTTP 200.

### Downloads da Botnet C2

A cada tentativa concluída do download agendado, o painel atualiza `storage/logs/botnet-c2.json`. Cada item contém apenas o horário de conclusão em segundos Unix (`timestamp`) e o resultado (`success`). Um resultado positivo confirma a execução do atualizador, inclusive quando a lista não mudou. O horário de publicação do arquivo pode permanecer igual nesse caso.

A rotina descarta registros com 24 horas ou mais ao gravar o próximo resultado, mesmo se o download falhar. Se o agendador parar, a limpeza será retomada quando um download agendado terminar. O arquivo fica no volume de armazenamento, fora da área pública. Para conferir as tentativas em uma instalação independente, execute na raiz da instalação

```bash
docker compose --env-file .env.install -f compose.install.yml exec -T scheduler php -r '
foreach (json_decode(file_get_contents("storage/logs/botnet-c2.json"), true, 512, JSON_THROW_ON_ERROR) as $row) {
    echo gmdate("Y-m-d H:i:s", $row["timestamp"]), " UTC ", $row["success"] ? "OK" : "FALHA", PHP_EOL;
}'
```

Antes da primeira execução o arquivo ainda não existe. O agendador verifica o conteúdo local a cada minuto sem iniciar um processo de atualização para regras já processadas. Se o processamento falhar, o hash anterior permanece em cache e a próxima verificação pode tentar de novo. Os logs gerais do Docker, a auditoria, o gráfico da fonte e as versões RPZ seguem suas próprias políticas de retenção.

Validação em 15/12/2026 com 111 testes e 751 asserções. Os testes simulam o vencimento de registros de sucesso e falha, preservam o histórico e o log de segurança e conferem que a verificação local pula regras já processadas. Em produção, a consulta agendada das 11h40 de Brasília terminou com sucesso e detectou a remoção de um IP.
