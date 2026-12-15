# Revisão do Admin de 15/12/2026

O [relatório inicial](relatorio.html) contém 30 capturas de 13 telas com dados fictícios. Para ver o relatório, baixe o HTML e abra no navegador. As capturas abaixo mostram a interface após as correções.

## Operação

- O dashboard prioriza endpoints ativos. Dentro desse grupo, exibe primeiro os que têm mais IPs pendentes, depois os sem consulta e os que estão há mais tempo sem consultar. O contador inclui cada ativo uma única vez se houver IP pendente, ausência de consulta ou última consulta há pelo menos dois dias.
- Em [Endpoints](depois/02-desk-servidores.jpg), pesquise por parte do nome do servidor ou da empresa e combine a busca com um filtro de situação. A paginação mantém os critérios.
- [Revisar IP](depois/03-mob-servidores-2.jpg) abre a janela de restrição de IP. A abertura não autoriza acesso. Confira empresa e endereço antes de liberar. Uma consulta recente não garante que todos os IPs estejam liberados.
- [Fontes](depois/04-mob-listas.jpg) usa cartões até 1100 px. O item adicional do catálogo fica separado dos totais persistidos. Os endpoints têm rótulos no celular.
- O [menu](depois/01b-menu.jpg) abre em uma janela lateral, fecha com Esc e devolve o foco ao botão. O favicon SVG do Admin usa o escudo do painel.
- Segurança e Configurações mostram a última verificação registrada. Em caso de vários alertas, consulte também o histórico de sete dias. A recuperação retira o destaque atual e preserva os registros antigos.
- Auditoria inicia com filtros recolhidos e mantém os filtros aplicados visíveis. A criação de fonte ANATEL fica no topo quando o catálogo está vazio. Também foram ajustados textos, contadores e a ação de cadastro de DNS recursivo.

## Instalação e validação

O Dockerfile já inclui as views e os controladores. Uma instalação nova a partir desta revisão incorpora as mudanças sem migração, configuração de favicon ou dependência adicional. Em instalações existentes, reconstrua a imagem da aplicação e atualize o serviço conforme o procedimento da instalação. Mantenha os volumes e as demais opções de Compose. Para reverter, volte à imagem anterior e recarregue o Nginx se o endereço interno do serviço tiver mudado.

A validação usou Laravel em contêiner isolado, SQLite temporário e Chromium em 1366 × 768 e 390 × 844. Para repetir, crie empresas de teste distintas, um endpoint sem consulta e outro com IP pendente e consulta recente. Confira o filtro do dashboard, a revisão de IP sem aprovação, o fechamento do menu, a leitura dos cartões e a aba do navegador. Simule alerta seguido de recuperação e confirme que o histórico permanece. Confira com um usuário cliente que os filtros administrativos não mudam o escopo da empresa. Os testes de regressão ficam em tests/Feature.

## Ajuste posterior em Endpoints RPZ

A lista administrativa voltou ao formato compacto. O indicador “Normal” significa consulta recente. A autorização de IP é independente e continua sinalizada separadamente. Use **Filtros** ao lado de **Novo endpoint** para pesquisar por nome, empresa ou situação. Os filtros permanecem abertos quando a URL contém uma busca ou situação ativa. Use **Limpar** para voltar à lista completa.

O ajuste de espaçamento usa a captura atualizada abaixo. Na primeira compactação, o título passou de 32 para 26 px em 1366 × 768. No cenário de seis endpoints fictícios, uma linha comum passou de 98 para 71 px. Couberam seis registros completos onde cabiam três. O teste em Chromium cobriu as larguras de 320, 390, 1280 e 1366 px, incluindo abertura e fechamento dos filtros, foco no campo de busca e persistência da situação selecionada.

## Espaçamento de Status e Ações

A [captura atual de Endpoints](depois/02-desk-servidores.jpg) mostra as colunas Status e Ações centralizadas com 150 e 96 px de largura. Em Chromium, o intervalo entre “Normal” e o lápis passou de 182 para 51 px em 1366 px e de 308 para 51 px em 1920 px. O teste também cobriu 1024 e 1280 px e os cartões móveis em 320 e 390 px. Na coluna Ações, use o lápis para editar o endpoint. O menu de três pontos contém apenas Ver detalhes e Remover. A remoção continua exigindo confirmação.

## Tipografia da Botnet C2

O ajuste é exclusivo da página administrativa de detalhes da Botnet C2. Em 1366 px, o título passou de 32 para 24 px e o histórico de 24 para 14 px. Em 390 px, o título passou de 26 para 21 px. A contagem de IPs usa 15 px e os dados permanecem em 12 px. O Chromium confirmou essas medidas com dados fictícios. A página respondeu nos períodos de um, sete e trinta dias. O gráfico e a distribuição RPZ permaneceram inalterados.

## Tipografia das demais fontes e submenus

A escala da C2 foi incorporada ao componente Blade `listas.partials.admin-typography`. Em 1366 px, o título principal mede 24 px. Em 390 px, mede 21 px. Os títulos de seção usam 14 px e os indicadores de contagem destacados usam 15 px.

O teste em Chromium com dados fictícios cobriu 13 páginas internas nas duas larguras. Foram verificados os detalhes de fontes manuais, externas, ANATEL e C2, o histórico de alterações, a criação, a edição, a prévia RPZ e cinco telas ANATEL (central, histórico, exclusões, revisão de lote e prévia de importação). A lista principal de Fontes, Servidores e Sugestões serviram de controle e mantiveram seus tamanhos anteriores. A área do cliente não recebe a nova tipografia.

## Tipografia geral do Admin e Domínios em 15/12/2026

O parcial `layouts/partials/admin-operations.blade.php`, carregado somente para administradores, centraliza os títulos de 21 a 24 px e os subtítulos de 14 px. Os cabeçalhos ocupam menos espaço. Os totais do Dashboard ficam em 20 px e os indicadores de Auditoria, Segurança, Configurações e DNS Recursivo em 18 px. O histórico de Fontes mantém os totais de 15 px. Os valores, as consultas e as permissões permanecem iguais.

Em Domínios, até 1000 px cada registro mostra domínio, fontes, datas, situação e ações em um cartão. A partir de 1001 px o Admin mantém a tabela. A classe e os estilos dos cartões só aparecem no HTML administrativo.

A validação usou Laravel com SQLite temporário, dados fictícios e Chromium nas larguras de 320, 390, 768 e 1366 px. Foram 46 páginas ou estados do Admin e quatro controles do cliente (Dashboard, Domínios, Fontes e Servidores). As 200 verificações de largura passaram sem rolagem horizontal da página. No Admin também foram conferidos os tamanhos do título e do primeiro subtítulo disponível. Em Domínios foram abertos o menu de ações e o cadastro com filtro de fonte, sem enviar alterações. O teste de DNS Recursivo usou um ambiente sem rede e não executou instalações.

Para conferir uma instalação nova, abra Dashboard e Domínios nos dois perfis. No Admin, confira o menu de ações em uma tela estreita e os dois campos de data. Em seguida abra Auditoria, Perfil e as exceções de uma empresa para conferir a tipografia. As alterações estão nas views Blade e entram na imagem montada pelo projeto.

## Navegação em Fontes

A tabela do Admin tem seis colunas. Clique no nome da fonte para abrir os detalhes. A coluna de três pontos e o atalho repetido “Ver detalhes” foram removidos, inclusive no cartão para celular.

- As fontes cadastradas oferecem Histórico e Editar fonte no cabeçalho dos detalhes.
- Fontes externas permitem pausar ou reativar a sincronização. Fontes próprias oferecem Remover fonte, com confirmação no envio.
- Quando a zona da botnet.cl C2 está publicada, a página de detalhes oferece Abrir zona RPZ.

Em ambiente isolado, 36 testes passaram com 489 asserções. Em Chromium, conferimos nove linhas de exemplo, seis colunas, links pelos nomes, ausência do menu e disponibilidade das ações nos detalhes nas quatro larguras. A remoção de dados reais não foi executada.

## Auditoria por cliente em 15/12/2026

Em **Auditoria**, o resumo começa pelo cliente e pelo evento. A data e a hora à esquerda pertencem ao evento. Na aba Publicações RPZ, abaixo de cada publicação aparecem a última consulta registrada de cada IP e o respectivo horário. Quando a consulta ocorreu em outro dia, a linha inclui também a data. O painel identifica os servidores pelo nome quando o cadastro pertence à mesma empresa. Detalhes reúne o responsável, a categoria, a severidade, o alvo e o código do evento.

- **Resumo** apresenta a atividade recente de todas as categorias em ordem decrescente de data e hora. Cada grupo ocupa a posição da ocorrência mais recente. Os indicadores contam os eventos selecionados antes do agrupamento. Use **Pesquisar e filtrar eventos** para restringir por categoria, usuário, período, severidade ou texto.
- As publicações de servidores individuais ficam fora do resumo e dos respectivos indicadores, mesmo quando não há publicação empresarial. Para conferir as revisões individuais, abra **Servidores → Detalhes** ou **Auditoria → Publicações RPZ**. As versões de cada servidor têm numeração independente. Para investigar etapas técnicas antigas, abra **Pesquisar e filtrar eventos** e marque **Mostrar eventos individuais, rotina e etapas técnicas**.
- **Publicações RPZ** mostra as versões publicadas por empresa ou servidor. A página cruza os registros de sincronização por zona, revisão e instante igual ou posterior à publicação. Só faz essa consulta para as publicações da página atual. O IP local do processo de geração não identifica o cliente. Sem correspondência, o painel informa que não há consulta registrada. Registros antigos incompletos podem não permitir essa associação.
- **Consultas RPZ** lista as solicitações do endpoint empresarial gravadas na auditoria. As consultas individuais a zonas de servidor ficam nos registros de sincronização e aparecem junto da versão correspondente em Publicações RPZ. Consultar a lista não comprova sua aplicação no DNS do cliente.

Os indicadores contam os eventos originais dentro da janela de até 1.000 resultados. O agrupamento ocorre depois dos filtros e antes da paginação de 50 linhas, sem alterar o banco. A lista dispensa tamanho e duração nas publicações. O banco conserva os registros originais. A geração continua validando o arquivo e registrando a validação na versão. O serviço deixa de gravar os eventos intermediários `rpz.build_started` e `rpz.build_validated` em `audit_logs`. Publicações, falhas, restaurações e consultas continuam registradas. Na amostra de 24 horas anterior à mudança, as duas etapas representaram 460 de 1.012 eventos (45,5%). Essa proporção varia com o uso e não mede espaço em disco.

### Atualização e verificação

Distribua o código atualizado para a aplicação, a fila e o agendador. Não há migração de dados. Para verificar, consulte uma publicação conhecida e confira a zona, a versão e o horário da consulta. Confira também uma versão sem consulta, uma tentativa com falha e a busca com rotina incluída. A reversão consiste em restaurar as imagens anteriores desses três serviços. As duas etapas intermediárias voltam a ser registradas a partir da reversão.

A validação em SQLite isolado passou em 43 testes com 428 asserções, incluindo agrupamento de 55 versões de uma mesma zona. Em Chromium foram verificados resumo, publicações, consultas, rotina e resultado vazio em 320, 390, 768 e 1366 px, incluindo a abertura dos detalhes e filtros do resumo. Os testes usam clientes e endereços fictícios.

## Leitura dos eventos na Auditoria do Admin

O resumo usa os dados já gravados e remove o painel de detalhes repetidos dos formatos reconhecidos. Os filtros de categoria e severidade permanecem disponíveis. Para pesquisar um registro, use o endereço IP, o e-mail original ou o código do evento. As descrições originais e os registros de segurança permanecem no banco.

| Evento | Informação em destaque |
| --- | --- |
| Fail2ban | Bloqueio ou desbloqueio, IP afetado, serviço e motivo quando informado |
| Login e saída | Usuário e IP de origem. A conta informada em uma tentativa de login malsucedida não identifica quem fez a tentativa |
| Criação de usuário e redefinição de senha | Conta afetada, perfil no cadastro, responsável e IP quando disponíveis |
| ANATEL | Total de novos domínios aprovados, responsável, número da importação e IP |
| Disco | Uso e limite de alerta no momento do registro, com espaço livre quando informado |
| Aviso RPZ sem confirmação | Servidor, destino e tentativas. O estado da atualização no DNS continua desconhecido |
| Versão descartada durante a geração | Mudança nos dados e solicitação de nova geração. Falhas de validação e publicação mantêm a descrição completa |
| Sincronização externa | Nome da fonte, total ativo e alterações, ou indicação de que nada mudou |

O formato completo é usado quando a descrição não permite produzir um resumo seguro. A mudança é exclusiva da apresentação administrativa. Não altera bloqueios, alertas, geração de zonas, sincronização ou retenção.

Validação em ambiente isolado com 55 testes e 490 asserções. Em Chromium, verificamos cinco estados da tela em quatro larguras, com IPv4, IPv6, conteúdo sem duplicação e acesso aos detalhes dos eventos que ainda precisam deles.

## Alertas de sincronização, Unbound e validação RPZ

- Uma resposta abaixo do mínimo de domínios mostra o nome da fonte, a quantidade recebida, o limite e a indicação de que a lista anterior foi mantida. Outros erros de sincronização exibem o motivo informado. Consulte os eventos posteriores para saber se a fonte voltou a sincronizar.
- O alerta do Unbound identifica a versão e fornece um link para **Segurança do Unbound**. O número conta menções a identificadores CVE nas notas da versão. Pode haver repetições. A contagem não confirma vulnerabilidades no ambiente instalado.
- **Validação da RPZ interrompida** indica que o processo recebeu o sinal 9. Verifique o registro do sistema no mesmo horário e a próxima publicação da mesma zona antes de concluir a causa ou a duração do incidente.

Na instalação revisada, em 12/12/2026, o kernel registrou o encerramento do validador `named-checkzone` por falta de memória às 05h11min33s e às 11h11min48s de Brasília. Em ambos os casos o contêiner atingiu 384 MiB. A mesma zona teve publicações bem-sucedidas 33 e 31 segundos depois, respectivamente. O contêiner antigo já não estava disponível para identificar o serviço com certeza. Essa revisão mudou apenas a exibição dos eventos, sem modificar os limites de memória ou os procedimentos de validação.

Passaram 61 testes com 527 asserções, incluindo proteção das fontes externas e apresentação administrativa. A conferência em Chromium cobriu cinco estados da tela em quatro larguras.

## Atividade recente e situação dos clientes

O Resumo abre diretamente na atividade recente, sem quadro separado por cliente. Use os filtros de categoria, período ou busca por nome para localizar uma empresa. Grupos de atividade e detalhes dos eventos começam abertos e podem ser recolhidos. O Fail2ban mantém os totais diários compactos e o link **Ver IPs**. Os filtros permanecem recolhidos até o uso.

- A linha do tempo mantém a última publicação automática de cada cliente dentro da seleção. Abra **Publicações RPZ** para examinar versões individuais.
- O Fail2ban aparece no Resumo com os totais diários dentro da seleção. **Ver IPs** abre as ocorrências do dia. A aba **Segurança · Fail2ban** permite expandir cada dia. Uma ocorrência isolada aparece diretamente.
- Sincronizações de fontes distintas da mesma empresa em até cinco minutos aparecem juntas. É uma aproximação porque o histórico não identifica a execução. Uma fonte repetida inicia outro grupo. Falhas de sincronização ficam separadas.
- Alertas de disco são agrupados por dia. Os avisos de atualização sem confirmação ficam fora do Resumo padrão. Em **Pesquisar e filtrar eventos**, selecione a categoria **RPZ** para vê-los agrupados por dia, empresa, servidor e destino. Os horários já aparecem no grupo aberto.
- O resumo oculta sincronizações sem mudanças e candidatos RPZ descartados por obsolescência. Para conferir esses registros, marque **Mostrar eventos individuais, rotina e etapas técnicas**. A apresentação preserva os registros originais.

Validação em SQLite com 65 testes e 559 asserções. Em Chromium, seis estados da página foram verificados em 320, 390, 768 e 1366 pixels. A alteração é exclusiva do Admin e dispensa migração.

## Horário da consulta na atividade recente

O Resumo mostra a última consulta RPZ registrada para cada empresa dentro da seleção, na posição do horário do acesso. A publicação ocupa outra linha, com a hora em que a versão ficou disponível. Os indicadores incluem as consultas antes do agrupamento. Para conferir todos os acessos da seleção, abra **Consultas RPZ**. A versão vem do próprio evento quando disponível. O nome da empresa também pode ser pesquisado com acento quando o cadastro não tem acento.

Em **Servidores**, o horário da última consulta é específico do servidor. Compare com a mesma zona e o mesmo acesso. Uma consulta repetida à mesma versão atualiza o horário sem gerar uma publicação. Um aviso sem confirmação é uma tentativa de notificar o DNS e não comprova que ele tenha consultado a lista. Para ver os avisos separadamente, marque **Mostrar eventos individuais, rotina e etapas técnicas**.

Validação desta revisão em SQLite com 66 testes e 574 asserções, incluindo a abertura dos dados no Resumo, ordenação das consultas entre outras categorias, busca por nome e exibição dos avisos pelo filtro RPZ. Seis estados da página foram renderizados com HTTP 200.

## Leitura rápida do Resumo

- A atividade recente mantém a indicação de ordem e dispensa a legenda de totais. Os indicadores continuam contando os registros antes do agrupamento.
- A publicação empresarial mostra **RPZ publicada** e a versão. Quando a última consulta está fora da lista de acessos exibidos, a publicação pode mostrar o estado e a consulta anterior, com a respectiva versão, data, horário e IP. O horário principal da linha é o da publicação.
- As consultas identificam o endereço com **IP**. Endereços internos do processo continuam ocultos.
- As fontes usam o singular para um item ativo, novo ou desativado.
- Dentro do grupo diário de disco, ocorrências consecutivas com a mesma descrição compartilham o texto e preservam todos os horários. Mudanças de percentual, limite ou espaço livre continuam em linhas separadas. A contagem e o histórico individual permanecem disponíveis.

Validação em SQLite com 67 testes e 582 asserções, incluindo a sequência de uso de disco de 85%, 85%, 86% e 85%. Seis estados da Auditoria foram renderizados com HTTP 200.

## Horários e totais diários do Fail2ban

Nos grupos de disco, fontes e avisos RPZ, a coluna da esquerda exibe a data. Cada ocorrência mostra seu horário dentro do grupo, inclusive a primeira.

No Resumo e na aba Segurança, a linha diária do Fail2ban conta todos os bloqueios e desbloqueios do dia que correspondem aos filtros. Quando o limite de 1.000 eventos corta o dia mais antigo da seleção, uma consulta adicional conta os eventos desse dia por ação. A contagem respeita busca, período, usuário, categoria e severidade. Cada ocorrência conta uma vez, mesmo que o IP se repita.

Os indicadores gerais e a listagem individual continuam limitados aos 1.000 registros mais recentes da seleção. Se o grupo da aba Segurança tiver mais ocorrências do que as exibidas, o painel informa quantas estão visíveis. Use **Ver IPs** no Resumo para restringir a busca ao dia. Se o próprio dia exceder o limite, filtre também pelo IP.

Validação em SQLite com 68 testes e 594 asserções. Os testes cobrem 1.002 ocorrências no mesmo dia, exclusão de um registro do dia anterior, filtros por IP e severidade e horários únicos nos grupos de disco e fontes. Seis estados da página foram renderizados com HTTP 200.

## Como investigar uma versão publicada ainda sem consulta

1. Em **Publicações RPZ**, localize a versão da zona empresarial e anote o horário. Compare números de versão somente dentro da mesma zona.
2. Em **Consultas RPZ**, filtre pela empresa. Em **Servidores**, confira cada DNS separadamente. Compare o intervalo entre os últimos acessos de cada servidor com o tempo desde a publicação. Várias versões podem sair entre duas consultas. A linha mais recente da empresa pode representar apenas um dos servidores.
3. Se o intervalo habitual já passou, confira se a licença está ativa, se o servidor permanece ativo e se o endereço da última consulta ainda está autorizado. Procure recusas na auditoria. A ausência de recusas não garante que o pedido tenha chegado ao painel.
4. Verifique se a versão atual pertence à zona, está publicada e, quando a entrega estática estiver habilitada, se o arquivo existe, está legível e confere com o tamanho e o SHA-256 registrados.
5. No filtro **RPZ**, examine os avisos do servidor afetado. Um NOTIFY sem confirmação e uma consulta à lista são eventos distintos. A confirmação de um aviso não prova que o DNS carregou a zona.
6. Se a publicação estiver íntegra e não houver acesso recente, confira no DNS do cliente os registros de atualização, o endereço configurado para a zona e eventuais erros de conexão. Evite copiar URLs com tokens para chamados ou para o GitHub. Confira também os prazos configurados de aviso e remoção por inatividade.
7. Para confirmar a recuperação, verifique uma nova consulta do servidor esperado e a versão carregada no próprio DNS. Uma consulta de teste pelo painel pode distorcer o histórico de acessos.
