# Desempenho do Admin em 15/12/2026

A revisão partiu de `41483d2`. A área do cliente, o login, o processamento das zonas RPZ e o esquema do banco permaneceram inalterados.

## O que mudou

- **Fontes.** Antes, cada fonte ANATEL disparava uma consulta para determinar a última atualização, inclusive fora da página visível. Agora uma única consulta agrupa as importações concluídas por fonte e recupera a data mais recente. Sem fontes ANATEL, a consulta é dispensada. Importações sem conclusão ou com falha não alteram a data. A ordenação ocorre antes da paginação e preserva o catálogo botnet.cl.
- **Dashboard.** As contagens de empresas, listas e endpoints foram agrupadas por tabela. A contagem das pendências operacionais segue a regra do filtro de endpoints. Ativos e inativos continuam incluídos no resumo de consultas. O limite de dois dias usa o mesmo instante para os dois grupos.
- **Domínios.** A listagem usa o índice por lista e domínio para limitar as linhas antes do agrupamento. Veja a [validação de dezembro](desempenho-painel-2026-12.md).
- **Licenças.** A imagem recuperada da VM exibia a palavra “servidor” na coluna de uso. Ela foi alinhada ao texto “endpoint” já presente no GitHub.

Não há cache compartilhado de resultados entre contas. A revisão não adicionou bibliotecas JavaScript. O volume de HTML das duas telas avaliadas permaneceu igual. O catálogo de fontes ainda é ordenado em memória. Em uma instalação com milhares de fontes, vale medir memória e custo da ordenação antes de considerar paginação integral no banco.

## Medição

Laravel em contêiner sem rede, SQLite temporário, seis empresas, seis endpoints e seis listas manuais. Cada fonte ANATEL adicional recebeu uma importação concluída e uma com falha. Para cada cenário houve uma requisição de aquecimento e sete medições com registro das consultas. A tabela mostra a mediana do tempo de processamento HTTP dentro do Laravel. Não inclui rede nem renderização pelo navegador.

| Tela | Fontes ANATEL | Consultas antes → depois | Mediana antes → depois |
|---|---:|---:|---:|
| Fontes | 0 | 3 → 3 | 11,67 → 12,15 ms |
| Fontes | 1 | 4 → 4 | 11,44 → 14,34 ms |
| Fontes | 25 | 28 → 4 | 31,85 → 27,98 ms |
| Fontes | 100 | 103 → 4 | 74,30 → 34,13 ms |
| Fontes, página 2 | 100 | 102 → 3 | 83,66 → 34,60 ms |
| Dashboard | 100 | 16 → 10 | 10,68 → 9,80 ms |

A melhoria mais consistente é a redução de consultas quando cresce o catálogo. Com zero ou uma fonte ANATEL não houve redução de consultas em Fontes. Os tempos variam com a carga da VM. O texto visível normalizado coincidiu nas duas páginas de Fontes e no dashboard em todos os cenários.

## Validação e instalação

Os testes em `tests/Feature/AdminPerformanceTest.php` conferem a consulta agrupada, a prioridade da última conclusão válida, uma fonte sem importação, o catálogo vazio e o limite exato de dois dias. Para repetir em ambiente de teste com dependências de desenvolvimento, execute `php artisan test --filter=AdminPerformanceTest`. Os testes de navegação existentes cobrem o escopo do cliente.

Novas instalações recebem o código pelo Dockerfile normal. Na VM recuperada, o serviço app usa a imagem local indicada por `compose.admin.yml`, o último arquivo da sequência Compose. Em uma reversão, restaure a imagem `dns-panel-rpz-app:admin-operations-v4` nesse arquivo, recrie apenas app com os mesmos volumes, aguarde o estado saudável e recarregue o Nginx após validar a configuração. Confira a rota /up e as duas telas. Não há migração para reverter.

## Referências

O projeto usa Laravel 13, Blade e SQLite. A [triagem das 71 skills](skills-rpz.md) identifica as recomendações compatíveis. A skill react-performance foi salva no ambiente de trabalho e usada para investigar trabalho repetido por requisição. As referências de implementação são a [documentação de consultas do Laravel](https://laravel.com/docs/13.x/queries) e a [documentação de relações do Eloquent](https://laravel.com/docs/13.x/eloquent-relationships).

## Resultado da entrega

- Código do repositório em PHP 8.4 e SQLite isolado, com o filtro PHPUnit `Admin.*Test|ServidorIpPendenteTest`. Passaram 101 testes com 1.030 asserções.
- Imagem da VM com os mesmos casos, exceto os cinco testes de criação inicial de administrador. Essa imagem recuperada não contém o comando do instalador. Passaram 96 testes com 1.007 asserções. Os dois conjuntos se sobrepõem.
- A validação HTTP isolada cobriu 13 telas administrativas, nove variações de filtros, duas verificações após recuperação e dois acessos de cliente. As 26 respostas retornaram HTTP 200.
- Na implantação, os arquivos alterados foram conferidos por SHA-256. O serviço app ficou saudável, a configuração do Nginx passou na validação e as verificações de /up local e público e /login público retornaram HTTP 200.
- A auditoria local do Composer identificou avisos em oito pacotes do arquivo de versões, incluindo dependências de desenvolvimento. Essa etapa já falhava antes da revisão. Os testes direcionados foram executados separadamente. A suíte completa e a atualização das dependências ficam pendentes. Nenhuma verificação de CI foi desativada.

## Ações → Ver detalhes e identificação da Botnet C2

Revisão adicional de 15/12/2026 a partir de `813e1ec`. O tempo de abertura vinha principalmente dos dois agrupamentos diários de domínios. O menu e o nome do servidor levam à mesma página.

A rota continua autorizando o acesso antes da consulta. O histórico mantém a janela de até 30 dias, respeita a criação do servidor e o momento do vínculo e retorna até 80 eventos, dos quais cinco aparecem na prévia. Quando já existem 80 eventos de consulta, publicação ou notificação, as mudanças de listas anteriores ao dia do 80º evento não podem entrar no resultado. A consulta inclui o dia inteiro do corte para manter os totais corretos. O Admin também dispensa a consulta de listas disponíveis usada pelo formulário de cliente.

A migração `2026_12_15_130000_index_endpoint_history` cria dois índices de domínios por lista e data e um índice de auditoria por destino. A cópia SQLite testada passou a usar cerca de 70 MiB adicionais. Esses índices também têm custo de manutenção em gravações. A migração não remove dados nem altera vínculos.

### Comparação

Uma cópia temporária do SQLite com 1.138.969 domínios foi aberta em contêiner sem rede. Para cada versão, foi feita uma chamada ao controlador com renderização Blade para cada um dos oito servidores. Os dados de cada histórico foram comparados no próprio contêiner. Nenhum conteúdo de cliente foi incluído no relatório.

| Mesmo conjunto de oito servidores | Mediana | Maior tempo |
|---|---:|---:|
| Antes | 2.032 ms | 2.427 ms |
| Apenas índices | 757 ms | 919 ms |
| Índices e cálculo limitado aos dias relevantes | 89 ms | 282 ms |

Os 640 eventos retornados permaneceram idênticos, inclusive na ordenação. Cada mediana compara servidores distintos em uma execução por cenário. Não representa um SLA nem inclui rede, autenticação HTTP ou pintura no navegador. A migração e sua reversão foram ensaiadas em outra cópia e a verificação de integridade passou.

### Atualização e verificação

Em nova instalação, a migração faz parte do procedimento normal. Ao atualizar, mantenha um backup verificado e execute a migração da aplicação em período de baixa escrita. Na cópia de teste a construção dos índices levou cerca de quatro segundos. Na VM a migração levou 11 segundos. O backup anterior foi verificado e o SQLite retornou ok após a migração. Durante essa etapa o SQLite pode atrasar gravações. Para aplicar apenas esta revisão, use o comando abaixo na versão atualizada do serviço app.

```sh
php artisan migrate --path=database/migrations/2026_12_15_130000_index_endpoint_history.php --force
```

Confira o histórico recente e completo de um servidor com muitas listas. Para reverter o código, a versão anterior funciona com os novos índices. Se também for necessário removê-los, confirme primeiro que a migração é a última do lote mais recente e execute a reversão restrita ao mesmo arquivo.

Os testes direcionados passaram em SQLite isolado, com 152 testes e 1.240 asserções, incluindo o corte no meio do dia, o limite por vínculo, o acesso por empresa e o rótulo em Fontes.

### Botnet C2 em Fontes

O Admin agrupa os cadastros de botnet.cl antes de contar, ordenar e paginar. A coluna Empresa · Escopo mostra **Todas as empresas** quando existe cadastro global ou todas as empresas possuem cadastro. Nos demais casos, inclusive quando a fonte aparece apenas como opção adicional, mostra **Catálogo · RPZ por IP**. Essa indicação descreve a disponibilidade no catálogo. A entrega depende dos vínculos com os servidores.

### Fontes mantidas pela equipe

A coluna Tipo indica como a fonte é mantida. A coluna Empresa · Escopo informa a disponibilidade. Estar disponível para todas as empresas não vincula a fonte automaticamente aos servidores.

| Fonte | Tipo no Admin | Escopo exibido |
|---|---|---|
| Importação ANATEL mantida pela equipe | Própria | Todas as empresas, quando global |
| Lista manual mantida pela equipe | Própria | Todas as empresas, quando global |
| Lista manual de uma empresa | Própria | Nome da empresa |
| Feed externo comum | Externa | Todas as empresas ou nome da empresa, conforme o cadastro |
| botnet.cl — C2 | Externa | Todas as empresas ou Catálogo · RPZ por IP, conforme a cobertura |

A classificação usa a origem cadastrada. Uma fonte externa com ANATEL no nome continua externa. A quantidade de domínios pode mudar sem afetar a classificação. O formulário e os detalhes dos endpoints administrativos seguem a mesma distinção. Os rótulos do cliente, os vínculos, as importações e a distribuição permaneceram iguais.

A validação em uma cópia temporária identificou duas fontes próprias e seis externas. A bateria ampliada passou com 205 testes e 1.554 asserções, incluindo testes de isolamento por empresa e apresentação do cliente.

## Nova medição de Detalhes em 15/12/2026

Após publicar a revisão de tipografia, a leitura do histórico e a renderização Blade foram medidas diretamente no controlador com SQLite em modo de consulta. Cada rodada percorreu os oito servidores e retornou 80 eventos por servidor. A mediana anterior à otimização era de 2.032,3 ms. Na primeira rodada após recriar o contêiner foi de 138,2 ms, com um primeiro acesso de 1.413,2 ms. Nas duas repetições as medianas foram de 74,7 e 69,2 ms, com tempos individuais entre 40,7 e 247,5 ms.

A primeira abertura pode demorar mais. A comparação é indicativa, pois a carga e o estado dos caches variam. O teste não inclui trânsito de rede, autenticação HTTP, execução de JavaScript ou pintura da página no dispositivo.
