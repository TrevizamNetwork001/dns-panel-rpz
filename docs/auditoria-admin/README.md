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
