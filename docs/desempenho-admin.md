# Desempenho do Admin em 15/12/2026

A revisão partiu de `41483d2`. A área do cliente, o login, o processamento das zonas RPZ e o esquema do banco permaneceram inalterados.

## O que mudou

- **Fontes.** Antes, cada fonte ANATEL disparava uma consulta para determinar a última atualização, inclusive fora da página visível. Agora uma única consulta agrupa as importações concluídas por fonte e recupera a data mais recente. Sem fontes ANATEL, a consulta é dispensada. Importações sem conclusão ou com falha não alteram a data. A ordenação ocorre antes da paginação e preserva o catálogo botnet.cl.
- **Dashboard.** As contagens de empresas, listas e endpoints foram agrupadas por tabela. A contagem das pendências operacionais segue a regra do filtro de endpoints. Ativos e inativos continuam incluídos no resumo de consultas. O limite de dois dias usa o mesmo instante para os dois grupos.
- **Domínios.** Em uma experiência com 250 mil domínios sintéticos, agrupar as contagens não mostrou ganho consistente. Foram mantidas as consultas anteriores.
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
