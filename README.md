<!--
Repositório privado — TrevizamNetwork001/dns-panel-rpz.
Uso interno. Não publicar nem distribuir fora da equipe.
-->

<div align="center">

# DNS Panel RPZ

[Versão 1.1.1 e segurança](docs/seguranca-1.1.1.md) · [Histórico de alterações](docs/CHANGELOG.md)

**Painel para provedores de internet distribuírem listas de bloqueio DNS (RPZ) aos servidores Unbound dos clientes.**

Sem agente instalado, sem SSH permanente, sem cron — o próprio Unbound puxa a zona via HTTP.

Produção: **[rpz.trevizamnetwork.com.br](https://rpz.trevizamnetwork.com.br)** · Repositório **privado**

[Quick start](#quick-start) · [Arquitetura](#arquitetura) · [Como funciona a distribuição](#distribuicao) · [RUNBOOK (incidentes)](RUNBOOK.md)

</div>

---

> [!IMPORTANT]
> Problema em produção agora? Vá direto pro **[`RUNBOOK.md`](RUNBOOK.md)** — site fora do ar, RPZ não sincroniza, banco corrompido, disco cheio, certificado expirando, SSH travado, reverter deploy.

Este é um projeto novo e separado do painel antigo (`dns-panel-central`, que gerencia provisionamento/tuning de servidores Unbound via SSH). Os dois não compartilham banco, código ou usuários.

## 📌 Sumário

- [🚀 Quick start](#quick-start)
- [🗺️ Arquitetura](#arquitetura)
- [📡 Como funciona a distribuição de listas](#distribuicao)
- [🌐 Listas externas (sincronização de feeds)](#listas-externas)
- [📋 Importação ANATEL (PDF / Excel)](#anatel)
- [🧩 Entidades](#entidades)
- [🔑 Papéis e permissões](#papeis)
- [✍️ Cadastro público e aprovação](#cadastro)
- [📜 Auditoria](#auditoria)
- [📊 Dashboard do cliente](#dashboard-cliente)
- [🏷️ Listas: nomes e descrições](#listas-nomes)
- [🔐 Segurança implementada](#seguranca)
- [🖥️ Segurança do host (SSH / fail2ban)](#seguranca-host)
- [💓 Healthcheck](#healthcheck)
- [📲 Notificação por Telegram](#telegram)
- [☁️ Backup externo (Cloudflare R2)](#backup)
- [🧹 Limpeza de servidores inativos](#limpeza)
- [🚧 Página de bloqueio (não implementada)](#pagina-bloqueio)
- [💡 Notificação proativa (planejado)](#planejado)
- [🏗️ Infraestrutura (produção)](#infraestrutura)
- [💻 Rodando localmente](#local)
- [🧪 VM de staging sob demanda](#staging)
- [✅ Testes automatizados](#testes)
- [⚙️ CI](#ci)
- [🛣️ Estrutura de rotas](#rotas)
- [🎨 Identidade visual](#visual)

Documentação complementar: [Servidores do cliente](docs/SERVIDORES-CLIENTE.md) · [Listas do cliente](docs/LISTAS-CLIENTE.md) · [Empresas](docs/EMPRESAS.md) · [Interface de endpoints e servidores](docs/INTERFACE-ENDPOINTS.md)

<a id="quick-start"></a>
## 🚀 Quick start

### Desenvolvimento local (servidor embutido do PHP)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Cadastre o primeiro admin via `php artisan tinker`:

```php
App\Models\User::create([
    'name' => 'Admin',
    'email' => 'admin@example.com',
    'password' => Hash::make('SenhaForte123!'),
    'role' => 'admin',
]);
```

### Painel independente em VPS nova (instalador)

Para instalar outro painel do zero, use o [passo a passo com um único `.sh`](docs/INSTALACAO-NOVA.md). O instalador constrói as imagens a partir do código, cria banco e administrador próprios e sobe HTTPS e serviços automáticos com `compose.install.yml`. A instalação pela `master` inclui o módulo DNS recursivo, o catálogo botnet.cl e a [compactação e retenção automática do histórico RPZ](docs/retencao-rpz.md).

### Ambiente legado de produção (Docker)

Os comandos abaixo pertencem ao ambiente legado. Para uma VPS nova, use o instalador acima; não copie IPs, nomes de volumes ou imagens do servidor existente.


```bash
docker compose build app nginx
RPZ_ENV_FILE=/etc/dns-panel-rpz/app.env docker compose --profile cutover up -d
docker compose restart nginx
docker compose exec app php artisan migrate --force   # só se houver migration nova
```

Passo a passo completo, pegadinhas e rollback: [seção de deploy do RUNBOOK](RUNBOOK.md#fazer-um-deploy).

<a id="arquitetura"></a>
## 🗺️ Arquitetura

```text
Unbound do cliente (rpz: + url:)
        │ HTTP GET periódico — /rpz/{token}.zone
        ▼
   nginx (borda, TLS) ──► nginx interno :8082 ──► app (PHP-FPM, Laravel)
                                                       │
                                                       ▼
                                                  SQLite (/data)
                                                       ▲
                        ┌──────────────┬───────────────┼──────────────┐
                        │              │               │              │
                     queue        scheduler      external-sync     backup
               (extração PDF/   (limpeza de      (feeds HaGeZi/     (SQLite →
                Excel ANATEL,    inativos,        URLhaus/ThreatFox/  gzip →
                build/publish    rpz:build         Phishing Army/     R2, semanal)
                RPZ, NOTIFY)     --dirty)          ANATEL legado,
                                                    6h)

   rpz-primary (UDP/53) ──sondagem SOA + NOTIFY──► Unbound do cliente
   (evita reload desnecessário quando o conteúdo não mudou — ver RUNBOOK)
```

| Container | Responsabilidade |
|---|---|
| `app` | Web/PHP-FPM — painel, endpoint RPZ dinâmico e estático |
| `nginx` | Proxy interno (`127.0.0.1:8082`), atrás do nginx de borda (TLS) do host |
| `queue` | `queue:work` — extração ANATEL, build/publish de zona RPZ, envio de NOTIFY |
| `scheduler` | `schedule:work` — limpeza de servidores inativos, reconciliação `rpz:build --dirty` |
| `external-sync` | Loop próprio, sincroniza listas externas a cada `AUTOMATION_INTERVAL` (padrão 6h) |
| `backup` | Loop próprio, backup semanal do SQLite (XZ) pro R2, retenção local 14 dias |
| `rpz-primary` | Serviço UDP/53 dedicado — sondagem SOA + NOTIFY pro mecanismo `primary:` do Unbound (opcional, ver RUNBOOK) |

Stack: Laravel 13 + SQLite + PHP 8.4-FPM (Alpine) + Nginx, tudo em Docker (`compose.yml` / `Dockerfile`). Detalhe completo em [Infraestrutura](#infraestrutura).

<a id="distribuicao"></a>
## 📡 Como funciona a distribuição de listas

1. O admin (ou o próprio cliente, dentro do limite da licença) cadastra um **Servidor**, que recebe um **token** único gerado automaticamente.
2. O servidor Unbound do cliente é configurado com a cláusula `rpz:` (não `auth-zone:` — essa é a cláusula certa do Unbound para aplicar Response Policy Zones) apontando via `url:` para:
   ```
   https://rpz.trevizamnetwork.com.br/rpz/{token}.zone
   ```
   Antes disso, o módulo `respip` precisa estar habilitado no bloco `server:` do Unbound do cliente: `module-config: "respip validator iterator"` (a ordem importa — `respip` primeiro; se já existe uma linha `module-config`, acrescente `respip` no início dela em vez de duplicar). Sem esse módulo o Unbound aceita o bloco `rpz:` mas não bloqueia nada. A tela do servidor mostra esse passo 1, o bloco `rpz:` do passo 2, o passo 3 (validar com `unbound-checkconf` e só então `systemctl restart unbound`), o passo 4 (conferir com `dig @127.0.0.1 blocktest.<host-do-painel>`, esperando NXDOMAIN) e uma legenda de cada campo (`name`, `zonefile`, `url`, `rpz-log`, `rpz-log-name`) e uma caixa de pontos de atenção. O `rpz-log` sai **comentado** por padrão no bloco gerado (loga cada consulta bloqueada — não deve ficar ligado em produção, só para diagnóstico).
   O bloco `rpz:` precisa ficar **depois** do fim do bloco `server:` no `unbound.conf` (antes dele, se você usar `hyperlocal`). Rode `unbound-checkconf` antes de reiniciar o serviço, para garantir que a config está válida e o Unbound não caia no reload.
3. O Unbound busca essa URL periodicamente. O painel responde com um zonefile RPZ válido: cabeçalho `SOA` com serial (timestamp Unix — cresce a cada geração, cabe em 32 bits), um domínio canário fixo (`blocktest.<host-do-painel>`, sempre `CNAME .`, usado para o cliente testar se a sincronização está funcionando) e uma linha `dominio CNAME <alvo>` + `*.dominio CNAME <alvo>` por domínio ativo nas listas vinculadas àquele servidor. O `<alvo>` depende do **modo de bloqueio** configurado em cada servidor:
   - `nxdomain` (padrão) — `CNAME .`, o domínio parece inexistente.
   - `redirect` — `CNAME rpz.trevizamnetwork.com.br.`: o domínio bloqueado passa a resolver para o IP do painel. **Não é um redirecionamento HTTP**, só uma resposta de DNS; quem mostra a página é o servidor web daquele IP. **Não usar em produção hoje** — ver [Página de bloqueio (não implementada)](#pagina-bloqueio). Nenhum servidor usa esse modo; todos estão em `nxdomain`.
4. A rota é pública (não exige login — o Unbound não tem sessão), mas exige token válido, servidor ativo, **empresa ativa e licença ativa e vigente** (`Empresa::possuiLicencaAtiva()`), e tem rate-limit (60 req/min por IP). Sem licença ativa, a zona para de ser entregue mesmo que a empresa continue com status `active` — não é preciso um admin desativar a empresa manualmente quando a licença vence.
   **Liberação de IP (fluxo do cliente):** o cliente só informa o IP de saída do DNS dele ao cadastrar o servidor (IPv4 ou IPv6, pelo menos um — obrigatório para cliente; para admin continua opcional). Esse IP entra como **pendente** (`server_allowed_ips.status = 'pending'`) e **não dá acesso** à zona: a checagem de ACL só considera IPs `active`. O admin recebe um aviso no Telegram ("IP aguardando liberação", com link do servidor), vê o selo "IP aguardando liberação" na lista de endpoints e abre **Restrição de IP → Gerenciar IPs → Liberar** no servidor; o Unbound do cliente pega a zona sozinho na tentativa seguinte, sem reiniciar. Enquanto está pendente, a tela do servidor do cliente explica o estado. **Admin que cadastra o servidor** já libera o IPv4/IPv6 informado na hora (ACL ativa, com registro na auditoria) — só na criação; na edição esses campos continuam informativos, pra editar um nome não liberar um IP que estava de fora de propósito. Só o admin libera, adiciona ou remove IPs (rotas com middleware `admin`); pendentes que o cliente troca no formulário são descartados e IPs já liberados nunca são alterados. Sem IP liberado, o endpoint por empresa responde **403** (com aviso em `/auditoria`: "Acesso negado ao endpoint RPZ") e o legado por token responde 404.
5. Validado com `named-checkzone` (pacote `bind9-utils`) — sintaticamente correto mesmo com dezenas de milhares de domínios.

**Evitar reload desnecessário do Unbound (`primary:` + NOTIFY):** documentado em detalhe no [`RUNBOOK.md`](RUNBOOK.md#rpz-unbound-lab-1-e-o-primary-nativo-do-rpz-30092026) — mecanismo validado e em piloto, cobrindo o problema de pausa nas consultas DNS ao recarregar zonas grandes.

### Antecipar a sincronização do Unbound

Na tela do servidor Unbound, **Sincronizar agora** abre **Configuração técnica → Solução de problemas**, disponível ao administrador e ao cliente autorizado. O botão abre as instruções; não inicia uma execução remota. Use quando as listas forem vinculadas depois da primeira consulta ou quando a zona não atualizar.

Clique em **Copiar** e execute no terminal do DNS do cliente, como root ou com sudo:

```bash
unbound-control auth_zone_transfer rpz.trevizamnetwork.com.br
```

O controle local do Unbound deve estar habilitado. Use o nome definido no bloco `rpz:`; se foi personalizado, substitua o nome acima. A opção **Se o comando apresentar erro** oferece `unbound-control list_auth_zones` para consultar os nomes configurados.

O botão apenas copia: o painel não tem acesso remoto ao DNS. O retorno `ok` indica solicitação aceita, não download concluído. Confira a nova consulta e a quantidade de domínios no histórico do painel e confirme o carregamento nos logs do Unbound. Reiniciar o serviço pode reutilizar a zona salva; para antecipar a busca, use o comando de transferência.

Os campos de comando e a prévia RPZ acompanham o tema claro/escuro. Detalhes do diagnóstico e da implementação no [registro de 20/09/2026](docs/RELATORIO-2026-09-20.md).

### MikroTik RouterOS v7

Servidores cadastrados como **MikroTik RouterOS v7 (Adlist)** recebem um feed adicional em formato hosts:

```text
https://rpz.trevizamnetwork.com.br/mikrotik/{token-ou-slug}.hosts
```

Cada domínio ativo é entregue como `0.0.0.0 dominio.example`. O endpoint usa as mesmas listas, licença, ACL por IP, deduplicação e logs de sincronização do RPZ. No RouterOS, configure com `/ip dns adlist add url="..." ssl-verify=yes`. O Adlist não oferece a página de bloqueio do modo `redirect`; ele responde com `0.0.0.0`. Verifique a disponibilidade de `/ip dns adlist` e dimensione cache, RAM e armazenamento antes de carregar listas grandes.

<a id="listas-externas"></a>
## 🌐 Listas externas (sincronização de qualquer feed de blacklist)

Além de listas manuais, o admin pode criar uma **Lista externa**: aponta uma URL (qualquer feed público ou privado de domínios maliciosos) e o painel sincroniza sozinho, periodicamente. Não é fixo num único provedor — dá pra apontar pra vários feeds diferentes, cada um sua própria lista.

- Ao criar/editar uma lista, escolha "Origem: Externa", informe a **URL do feed** e o **formato**:
  - `hostfile` — formato hosts file (`127.0.0.1 dominio.com` por linha), usado pelo [URLhaus](https://urlhaus.abuse.ch/) (abuse.ch) e outros feeds de threat intel.
  - `plain` — um domínio por linha, sem prefixo.
  - `unbound_local_zone` — formato nativo do Unbound (`local-zone: "dominio.com" redirect` + linhas `local-data`), lê só a linha `local-zone`.
- Comando: `php artisan external:sync` — roda **todas** as listas externas ativas de uma vez (idempotente, seguro rodar a qualquer hora). Uma lista com feed quebrado não impede as outras de sincronizarem.
- Domínios que não batem com a regex de FQDN válido (ex: entradas corrompidas por extração de PDF, URLs com path) são descartados silenciosamente na sincronização — não travam o processo nem entram errados no banco.
- Agendado via `systemd timer` a cada 6h (`dns-panel-rpz-external-sync.timer`) — não usa o scheduler do Laravel, mesmo padrão do backup. Também dá pra forçar na hora pelo botão "Sincronizar agora" na página da lista.
- Edição manual de domínios é bloqueada na UI e no controller pra listas externas (seria sobrescrita na próxima sync).
- Admin pode pausar/reativar a sincronização por lista (não some a lista, só para de atualizar) — botão em `/listas` ou na página da lista.
- **Proteção contra feed quebrado**: se um feed retornar menos de 100 domínios (sinal de formato mudado ou feed fora do ar), aquela lista específica é pulada sem ser alterada — evita esvaziar o bloqueio por engano. As outras listas continuam sincronizando normalmente.
- Como qualquer lista de catálogo (`empresa_id = null`), fica disponível pra qualquer empresa vincular a um servidor normalmente.
- Já vêm quatro listas pré-configuradas: [URLhaus](https://urlhaus.abuse.ch/) (malware/phishing ativo), [ThreatFox](https://threatfox.abuse.ch/) (C2/botnet), [Phishing Army](https://phishing.army/) (phishing) — as três gratuitas e sem chave de API — e **Anatel** (bloqueio judicial/regulatório), alimentada de duas formas complementares: um feed legado externo (pipeline próprio que extrai domínios dos PDFs, monta um `.txt` em formato `local-zone`, sobe via FTP — o painel só consome a URL a cada 6h) e upload manual de PDF/planilha direto no painel (ver [Importação ANATEL](#anatel)). Pode editar a URL delas ou criar outras do zero. Testado com URLhaus+ThreatFox+Phishing Army somadas (~245k domínios, ~492k linhas no zonefile) em ~1,3s sem estourar memória.
- **Histórico de alterações** (`/listas/{id}/historico`, acessível a admin e cliente): mostra domínios adicionados/removidos num período (hoje / 7 dias / 30 dias), com data e hora de cada mudança. Em listas grandes (muitas mudanças no período), a tabela domínio-por-domínio fica escondida automaticamente — só o resumo numérico aparece, pra não travar a página com milhares de linhas. "Removido" aqui é desativado (`ativo=false`), não apagado do banco.
  - A mesma página tem um gráfico de barras (adicionados/removidos por dia, agregado via SQL — não sofre o limite de linhas da tabela detalhada), SVG inline sem biblioteca JS de gráfico, com tooltip nativo (`<title>`) ao passar o mouse na barra. Cores validadas com o `validate_palette.js` da skill `dataviz` (verde `#1f9d73` / âmbar `#b87b28` — tons mais escuros que os tokens de UI padrão `--green`/`--amber`, porque os originais são claros demais pra marca de gráfico em modo escuro).
- A lista **ANATEL principal** também incorpora, a cada `external:sync`, o feed legado configurado em `ANATEL_LEGACY_FEED_URL` (padrão: `https://trevizamnetwork.com.br/dns/lista_bloqueios.txt`). O arquivo pode continuar no formato antigo do Unbound (`local-zone`/`local-data`): o painel lê somente os domínios de `local-zone` e os converte internamente para o RPZ. Essa incorporação é aditiva: não remove domínios provenientes de PDFs e respeita as exclusões cadastradas na ANATEL.
- **Histórico do servidor** (`/servidores/{id}`): mostra até 5 eventos recentes. **Ver histórico completo** abre o painel lateral com os dados já carregados: até 80 eventos dos últimos 30 dias. Inclui consultas do DNS ao painel (domínios entregues e nome do servidor), adições/remoções nas listas vinculadas, e — pra zonas com artefato estático/`primary` ativo — publicação de versão nova e confirmação do aviso (NOTIFY), tudo na mesma linha do tempo ordenada cronologicamente. Sincronização em ciano, adição em verde e remoção em laranja. Eventos de lista levam ao histórico da fonte. O escopo e o corte por vínculo continuam iguais; "completo" não significa arquivo ilimitado.
- **Interface de servidores:** detalhes compactos para admin/cliente, listas e gerenciamento de IPs em painéis laterais, configuração técnica recolhível; listagem e edição do admin modernizadas. Comportamento, validação e publicação em [Interface de endpoints e servidores](docs/INTERFACE-ENDPOINTS.md).

<a id="anatel"></a>
## 📋 Importação ANATEL (PDF / Excel)

Além do feed legado citado acima, a lista ANATEL também é alimentada manualmente: um admin sobe os ofícios oficiais (PDF ou planilha `.xlsx`) em `/anatel`, o painel extrai os domínios e monta uma **prévia** — nada é aplicado à lista até alguém aprovar.

- **Formatos aceitos**: PDF e `.xlsx`. O tipo real do arquivo é validado pela assinatura binária (`%PDF-` ou ZIP com `xl/workbook.xml` dentro), nunca pela extensão que o navegador informou — um `.docx` renomeado pra `.xlsx`, por exemplo, é rejeitado. Até `ANATEL_MAX_FILES` arquivos por vez, `ANATEL_MAX_PDF_KB` cada.
- **Extração** (`scripts/anatel_pdf_extract.py`, roda num venv Python isolado dentro do container): pra PDF, varre tabelas e texto de cada página (`pdfplumber`); pra Excel, varre célula por célula com `openpyxl` (não assume layout fixo de coluna). Os dois usam o mesmo regex de detecção de domínio e viram um único fluxo de normalização (`App\Services\DomainNormalizer`) — minúsculas, remove `www.` (redundante: o zonefile já gera `*.dominio`, então `www.x` cai no bloqueio de `x` de qualquer jeito), valida formato de FQDN, suporta IDN.
- **Prévia antes de aplicar**: depois de extraído, cada domínio é classificado comparando com o que já está ativo na lista de destino — **Novo** (não existe ainda), **Existente** (já ativo, nada muda), **Reativado** (existia mas estava inativo) ou **Excluído** (bate com uma regra de exclusão manual da lista, ver `/listas/{id}/anatel/exclusions`). Como cada ofício da ANATEL costuma vir com a lista inteira atualizada (não só as novidades), a maioria de um arquivo novo normalmente já é "Existente" — só o que é de fato inédito aparece como "Novo".
- **Proteção contra extração incoerente**: se o arquivo tiver 100+ candidatos mas menos de `ANATEL_BLOCKED_RATIO` (padrão 10%) resultarem em domínios válidos, a importação é bloqueada automaticamente (status `blocked`) sem tocar na lista — sinal de PDF/planilha corrompido ou formato mudado.
- **Timeout de extração**: `ANATEL_EXTRACT_TIMEOUT` (padrão 300s/5min) — ofícios grandes (170+ páginas) podem levar 1-2min pra extrair. O timeout do worker da fila (`queue:work --timeout`, ver `compose.yml`) precisa ficar sempre acima desse valor, senão a fila mata o job antes do limite interno da extração disparar (foi exatamente isso que causou uma falha real: PDF de 170 páginas com processamento de ~1m40s estourando um timeout de 120s).
- **Arquivo duplicado**: reenviar o mesmo arquivo (mesmo hash SHA-256) enquanto uma importação anterior dele ainda está pendente, processando ou já aplicada é rejeitado com mensagem clara — não deixa duplicar o trabalho nem a prévia.
- Ação final em `/anatel/imports/{id}/preview`: **Aprovar e atualizar lista** (aplica os domínios de verdade) ou **Não enviar ao RPZ** (rejeita, lista intocada). Dá pra excluir a prévia e o arquivo a qualquer momento antes de aprovar.
- Auditoria completa em `/auditoria` (quem subiu, quem aprovou/rejeitou, de qual IP) e histórico em `/listas/{id}/anatel/history`.
- **Cadastro manual direto na lista ANATEL** (admin): serve para ofícios em formato imagem, que o extrator não lê. É seguro porque a importação de PDF (`AnatelImporter`) **só adiciona ou reativa** domínios e nunca apaga o que não está no PDF novo — um domínio cadastrado à mão não some numa importação futura. Isso vale só para a ANATEL: listas `externa` (HaGeZi etc.) são sobrescritas a cada sync (o `ExternalListaSyncer` desativa o que saiu do feed) e por isso não aceitam edição manual (`DominioController` bloqueia com `isExterna()`).
- **Exclusões** (`/listas/{id}/anatel/exclusions`, admin): domínios **exatos** ou **regex** que não devem ficar bloqueados. Abas Todos / Exato / Regex com contadores e botão **Editar** por linha. Cadastrar ou editar uma exclusão já **desativa na hora** os domínios ativos que batem (`inactive_reason = anatel_exclusion`); desativar ou apagar a exclusão **reativa** os que não batem em nenhuma outra. Não existe passo de "publicar": a zona é montada a cada consulta, então vale na próxima busca do Unbound do cliente.
  - **Regex sem delimitadores**: o sistema já embrulha o valor em `~(?:valor)~uD`. Use `gov\.br$`, **não** `/gov\.br$/` (com as barras a regex nunca casa, porque elas viram caracteres literais).
- **Revogação não é detectada**: o extrator não distingue ofício de bloqueio de ofício de desbloqueio; todo domínio do PDF é candidato a bloqueio. Para desbloquear, cadastre uma exclusão (ou desative o domínio).

<a id="entidades"></a>
## 🧩 Entidades

- **Empresa** — o cliente (provedor de internet). Status: `pending` (recém-cadastrada, aguardando aprovação), `active`, `inactive`.
- **Licença** — vinculada a uma empresa, com `starts_at`/`expires_at` e `max_servidores`. Uma empresa pode ter várias; a capacidade de servidores é a soma das licenças ativas e vigentes.
- **Servidor** — pertence a uma empresa, tem token único (usado na URL do RPZ), status e `bloqueio_modo` (`nxdomain` ou `redirect`).
- **Lista** — pode pertencer a uma empresa (lista privada) **ou não** (`empresa_id = null` = lista de catálogo, ex: lista da Anatel, reutilizável por qualquer empresa). Vinculada a servidores via tabela pivô `lista_servidor` (N:N). Pode ser `manual` ou `externa` (sincronizada de um feed público — ver [Listas externas](#listas-externas)).
- **Domínio** — pertence a uma lista, tem `dominio` + `ativo` (bool).
- **SugestaoDominio** — domínio sugerido por um cliente para bloqueio, com fluxo de aprovação pelo admin (aprovar escolhe em qual lista o domínio entra; rejeitar só marca o status).
- **User** — `role` (`admin` ou `cliente`) + `empresa_id` (só para clientes) + `avatar` (emoji opcional).

<a id="papeis"></a>
## 🔑 Papéis e permissões

| Ação | Admin | Cliente |
|---|---|---|
| Ver/editar qualquer empresa | ✅ | ❌ (só a própria) |
| Criar/editar/remover empresa | ✅ | ❌ |
| Criar/editar licença | ✅ | ❌ |
| Criar/editar/remover servidor | ✅ (qualquer empresa) | ✅ (só a própria, até o limite da licença) |
| Vincular/desvincular lista a um servidor | ✅ | ✅ (nos próprios servidores; listas de catálogo + próprias) |
| Criar/editar/remover lista, gerenciar domínios | ✅ | ❌ (só sugestão) |
| Pausar/reativar sincronização de lista externa | ✅ | ❌ |
| Sugerir domínio | ✅ | ✅ |
| Aprovar/rejeitar sugestão | ✅ | ❌ |
| Ver dashboard | Global (todas as empresas) | Escopado à própria empresa |
| Informar o IP do DNS do servidor | ✅ | ✅ (fica **pendente**; só o admin libera) |
| Liberar/adicionar/remover IP autorizado (ACL) | ✅ | ❌ |
| Cadastrar domínio manualmente na lista ANATEL, exclusões ANATEL | ✅ | ❌ |
| Ver origem das listas (feed, URL, sincronização, importação) | ✅ | ❌ |
| Ver token/URL do feed na tela de edição do servidor | ✅ | ❌ |

Controle de acesso é feito via middleware `auth` (tudo exceto login/cadastro/RPZ) + `admin` (rotas restritas), mais checagem de propriedade (`empresa_id`) dentro dos controllers para as rotas que ambos os papéis acessam.

**O cliente não vê como o sistema funciona por dentro.** Nas telas dele aparecem só o nome da lista, uma frase curta do que ela bloqueia e o estado. Ficam restritos ao admin: de onde a lista vem (nomes de provedores, URL do feed), sincronização automática, importação/PDF, `zonefile`, o token do servidor e qualquer dado de **outras empresas** (servidores, nomes, listas privadas). Ao criar uma tela nova para o cliente, siga essa regra e cubra com teste (`ListaShowIsolamentoTest`, `ClienteIsolamentoTest`); filtre por empresa **na consulta**, não só na view.

<a id="cadastro"></a>
## ✍️ Cadastro público e aprovação

`/cadastro` — a empresa se registra sozinha (nome, responsável, e-mail, senha). Protegido por honeypot (campo escondido, `website`) + rate-limit (10 req/min por IP) + **Cloudflare Turnstile** (CAPTCHA, opcional — só ativa se `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` estiverem configurados; sem eles, o formulário funciona normalmente sem CAPTCHA). A validação do token acontece direto com a API da Cloudflare (`App\Rules\ValidTurnstileToken`); falha de comunicação com a Cloudflare rejeita o cadastro com mensagem clara em vez de mascarar o problema.

Fica com status `pending` e o usuário já é logado automaticamente, mas **não consegue criar servidor** até o admin:

1. Editar a empresa e trocar o status para `active`;
2. Criar uma licença para ela.

Sem licença ativa, o formulário de criar servidor mostra o motivo do bloqueio em vez de deixar salvar.

<a id="auditoria"></a>
## 📜 Auditoria

`/auditoria` (admin) registra quem fez o quê, quando e de qual IP. Cada evento mostra data/hora, quem executou (ou **Sem usuário identificado** quando o registro antigo não tem autor), o rótulo em português, o alvo com o nome do servidor/lista quando disponível, a empresa, a categoria, a **descrição completa** em **Ver detalhes** e o IP. A categoria de endpoints é chamada **RPZ**.

- **Filtros**: busca livre (descrição, IP, ação, usuário, empresa), **Categoria** (incluindo **RPZ**), **Usuário**, **Período** (De/Até) e **Severidade**. Categoria, usuário e período são `WHERE` no banco (histórico completo); busca e severidade (heurística em PHP, `AuditLog::bucket()`) rodam sobre os 1.000 eventos mais recentes já reduzidos por esses filtros. Paginação de 50 por página.
- **Ao criar uma ação nova** (`area.verbo`, ex.: `servidor.ip_pendente`): registre com `AuditLog::record()` (pega usuário e IP da requisição) ou, em comando/job, com `AuditLog::create()` e `user_id` nulo; e **adicione o rótulo em `AuditLog::actionLabel()`**. Sem rótulo cai no texto cru. O prefixo define a categoria (`AuditLog::category()`). O dashboard do admin usa o mesmo dicionário.

<a id="dashboard-cliente"></a>
## 📊 Dashboard do cliente

Cartões (domínios bloqueados, listas, servidores em uso, licença), o gráfico **"Atualizações de servidores"** e, lado a lado, "Listas disponíveis" e "Meus servidores".

- O gráfico mostra quantas vezes os servidores **da empresa** buscaram a zona em cada um dos últimos 30 dias (dias sem consulta entram com 0). Vem de `server_sync_logs`, desenhado no servidor em SVG (sem JS nem CDN), com tooltip por ponto. A tabela ganha uma linha por consulta e **não é podada**; o índice `(servidor_id, created_at)` mantém a consulta rápida.
- Os dois painéis de baixo usam `.dashboard-grid-cliente` (alinhados no topo, altura pelo conteúdo: a lista de servidores cresce com o número de servidores). O dashboard do admin usa o mesmo `.dashboard-grid` sem esse modificador.
- **Static assets ficam na imagem do nginx**: mudança em `public/assets/app.css` só aparece depois de `docker compose build nginx` (ver [deploy no RUNBOOK](RUNBOOK.md#fazer-um-deploy)).

<a id="listas-nomes"></a>
## 🏷️ Listas: nomes e descrições

Cada lista tem um nome e uma descrição curta (`listas.descricao`), mostrados sob o nome no dashboard do cliente, na lista de fontes, na tela do servidor (fontes vinculadas e disponíveis) e no seletor do cadastro do servidor (a busca do seletor também considera a descrição). Edite em **Fontes → editar** (ou via tinker, registrando em `AuditLog`).

**Padrão de texto (cliente)**: só o propósito, em uma frase, sem origem nem nome de provedor. Catálogo atual:

| Lista | Para que serve |
|---|---|
| Malware e Vírus | Sites que espalham vírus e programas maliciosos |
| Botnets e Controle Remoto | Impede que computadores infectados falem com o criminoso |
| Phishing e Golpes | Falsos sites de banco, loja e login que roubam dados |
| ANATEL — Bloqueios Oficiais | Bloqueios determinados por órgãos oficiais e decisões judiciais |
| Mineração de Criptomoedas | Sites que usam o computador do visitante para minerar |
| Ransomware | Domínios usados em ataques de sequestro de dados |
| Ameaças Gerais | Lista ampla contra malware, phishing e golpes |

A origem de cada lista (feed, URL, estado da sincronização) continua visível ao admin na tela da lista.

<a id="seguranca"></a>
## 🔐 Segurança implementada

- Autenticação via sessão (Laravel `Auth`), rate-limit de tentativas de login, senha com política de complexidade (maiúscula/minúscula/número/especial, mín. 8 caracteres).
- CSRF ativo em todas as rotas de escrita (confirmado testando requisição sem token → `419`).
- `APP_DEBUG=false` / `APP_ENV=production` — sem stack trace exposto.
- `.env`, `.git` e arquivos de config bloqueados via Nginx (fora da webroot / regra de negação de dotfiles).
- Cookie de sessão com nome neutro (`dns_panel_session`), `secure` (HTTPS), `httponly`, `samesite=lax`.
- `expose_php` desligado (não revela versão do PHP no header).
- Endpoint público do RPZ (e o feed MikroTik) com rate-limit, checagem de empresa ativa (desativar uma empresa corta o serviço dos servidores dela) e **ACL de IP obrigatória**: um servidor sem nenhum IP cadastrado não recebe o zonefile de jeito nenhum, mesmo com token válido — o toggle "restrição de IP" só controla se a lista de IPs cadastrados é aplicada ou não, não serve mais de bypass total (`Servidor::ipAllowed()`).
- CAPTCHA (Cloudflare Turnstile) no cadastro público — ver [Cadastro público](#cadastro).
- Credenciais sensíveis salvas em `settings` (token do Telegram, Access Key/Secret do R2) ficam criptografadas (`Setting::getEncrypted()`/`setEncrypted()`, `Crypt::encryptString()` com a `APP_KEY`) — não é texto puro no banco.
- Sync de listas externas com proteção contra SSRF: resolve o DNS do `fonte_url` e recusa buscar se algum IP resolvido cair em faixa privada/reservada (`FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`) — impede apontar pra rede interna do servidor via `.local`/`localhost`/IP privado.
- Todos os models usam `$fillable` explícito (sem mass assignment amplo).
- **Isolamento entre empresas**: as rotas do cliente checam a empresa na consulta/controller e `tests/Feature/ClienteIsolamentoTest.php` trava isso (IDOR em servidor/lista/empresa, `empresa_id` e `lista_ids` forjados, busca e contadores de domínios, sugestões, rotas de admin respondendo 403). Foi validado por mutação (desligar uma guarda faz o teste falhar).
- **IP informado pelo cliente não dá acesso**: entra como `pending` e só o admin ativa; a ACL considera apenas `active`.
- **Token do servidor** não vai no HTML nem no JS da página do cliente.
- **Repositório GitHub privado.** Testes e documentação usam só faixas reservadas (RFC 5737: `198.51.100.0/24`, `203.0.113.0/24`; RFC 3849: `2001:db8::/32`) e nomes genéricos — nada de IP ou cliente real. O histórico anterior a 18/09/2026 ainda contém alguns valores reais antigos.

<a id="seguranca-host"></a>
## 🖥️ Segurança do host (SSH / fail2ban)

- `fail2ban` monitora o SSH via journal (`backend = systemd`): 5 tentativas de senha erradas em 10 minutos → IP banido por 1h. Config em `/etc/fail2ban/jail.local` (versionada em `deploy/fail2ban/`).
- Cada ban/unban dispara `php artisan security:log-ban {ip} {jail} {ban|unban}` (hook customizado em `deploy/fail2ban/dns-panel-hook.conf`), que grava em `security_bans` **e** no `audit_logs` normal — aparece tanto em `/seguranca` quanto em `/auditoria`.
- Página `/seguranca` (admin) mostra IPs banidos agora, histórico de bans/unbans e falhas de login no painel — visão consolidada de ameaças.
- **Pendente de decisão consciente**: `PermitRootLogin yes` e `PasswordAuthentication yes` continuam ativos no `sshd_config`. Já existe uma chave SSH (ed25519) instalada em `~/.ssh/authorized_keys` do root e testada com sucesso (login sem senha funciona), mas a decisão do dono do servidor foi manter login por senha habilitado por enquanto — a chave fica como opção extra, não obrigatória. Quando quiser travar (recomendado): mudar `PermitRootLogin` para `prohibit-password` e `PasswordAuthentication` para `no`, testar login por chave numa sessão nova **antes** de fechar a sessão atual.

<a id="healthcheck"></a>
## 💓 Healthcheck (disco, certificado, disponibilidade)

- `php artisan health:check` roda a cada 30min via `systemd timer` (`dns-panel-rpz-healthcheck.timer`), como **root** no host — chama [`deploy/scripts/dns-panel-rpz-healthcheck-docker`](deploy/scripts/dns-panel-rpz-healthcheck-docker), que sobe um container descartável (`docker compose run`) montando o certificado do Let's Encrypt (`/etc/nginx/tls/...`) como somente-leitura.
- Verifica: uso de disco (alerta a partir de 85%), validade do certificado TLS (alerta a partir de 14 dias), e se `https://rpz.trevizamnetwork.com.br/up` responde 200.
- Quando está tudo OK, grava um `health.ok` silencioso (só pra saber "checou pela última vez há X min"). Quando encontra algo, grava um evento por problema (`health.disk_low`, `health.cert_expiring`, `health.site_down`, `health.cert_unreadable`) — aparece em `/seguranca` (card dedicado + alertas) e em `/auditoria`.
- O Telegram informa o domínio e os horários de Brasília. O monitor confirma falhas do site em três tentativas, evita repetir alertas aceitos e avisa quando todos os problemas normalizam. O disco precisa ficar abaixo de 80% para encerrar o alerta.
- Após a primeira leitura, mudanças no identificador de boot geram um aviso de reinicialização e um registro `server.reboot`. Consulte o [guia de incidentes](RUNBOOK.md#reinicialização-e-alertas-do-telegram) para interpretar os horários, verificar o timer e investigar a causa.

<a id="telegram"></a>
## 📲 Notificação por Telegram

Quando alguém se cadastra pelo formulário público (`/cadastro`), o painel manda uma mensagem pra um grupo/tópico do Telegram (nome da empresa, responsável, e-mail) — pra saber na hora sem abrir o painel. A mesma integração envia alertas consolidados quando o healthcheck detecta problemas de disco, certificado ou disponibilidade. Se o envio falhar (bot mal configurado, Telegram fora do ar), o cadastro e o healthcheck **não são afetados**.

- Configurável 100% pela UI, sem precisar de SSH: `/configuracoes` (admin), painel "Notificação de cadastro via Telegram" — token do bot, chat ID, ID do tópico (se o grupo usar fóruns) e um toggle pra pausar sem perder a config. Tem botão "Enviar mensagem de teste".
- Guardado na tabela `settings` (chave/valor genérica, `App\Models\Setting`) — dá pra reaproveitar pra outras configurações futuras sem migration nova.
- Fallback pro `.env` (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_CADASTROS_CHAT_ID`, `TELEGRAM_CADASTROS_THREAD_ID`) enquanto ninguém configurou nada pela UI — assim que salvar algo pela tela, o banco tem prioridade.
- Como achar o Chat ID e o ID do tópico: adicione o bot ao grupo, mande qualquer mensagem nele, acesse `https://api.telegram.org/bot<TOKEN>/getUpdates` no navegador — `chat.id` (negativo, pra grupos/supergrupos) e `message_thread_id` (se o grupo usa tópicos) aparecem na resposta.

<a id="backup"></a>
## ☁️ Backup externo (Cloudflare R2)

O backup automático do SQLite ocorre uma vez por semana e gera `database.sqlite.auto-AAAAMMDD-HHMMSS.bak.xz`. Usa a API `.backup` do SQLite antes de comprimir com XZ e publica o arquivo apenas após verificar a compressão. O volume local `/backups` retém 14 dias. O serviço `backup` verifica a cada hora se passaram sete dias desde o último backup concluído; reinícios não reiniciam esse prazo. O botão **Fazer backup agora** permite execução manual e reinicia o prazo semanal.

- Configuração em `/configuracoes` → **Backup**, com credenciais R2 criptografadas em `settings` e fallback para `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`.
- Após um envio confirmado, ao atingir dez backups remotos, mantém os cinco mais recentes. A retenção por idade (padrão 30 dias) também preserva os cinco mais recentes. Reconhece `.bak`, `.bak.gz` e `.bak.xz` e preserva os demais arquivos. Os backups antigos não são recomprimidos.
- **Consultar espaço via API** soma todos os objetos do bucket, incluindo pastas diferentes de `backups/`, usando as credenciais existentes. Exibe quantidade, GB usados, data da consulta e margem estimada até 10 GB. A cada sete dias, o serviço de backup verifica o consumo e avisa pelo Telegram se o uso atingir 7 GB (70%) ou mais. A consulta manual atualiza a tela sem enviar mensagens ou alterar o intervalo semanal. A franquia Standard é de 10 GB-mês por conta: outros buckets e a média mensal não estão incluídos na estimativa; não é saldo de cobrança nem limite de capacidade.
- **Testar conexão** escreve e lê um objeto temporário exclusivo, apaga-o e verifica a exclusão antes de informar sucesso. Falhas na limpeza também são apresentadas.
- `php artisan backup:run` executa manualmente; `php artisan backup:run --scheduled` respeita o intervalo semanal. Uma trava compartilhada evita backups manuais e automáticos simultâneos.
- Os containers `app` e `backup` precisam montar `rpz-backups:/backups`. O backup cobre o banco SQLite, não todos os arquivos do servidor.
- Para restaurar, use `xz -dc backup.bak.xz > database-restaurado.sqlite` em um diretório separado. Para cópias antigas, use `gzip -dc backup.bak.gz > database-restaurado.sqlite`. Verifique `sqlite3 database-restaurado.sqlite 'PRAGMA integrity_check;'` antes de seguir o procedimento de restauração do RUNBOOK. Preserve a `APP_KEY` original para ler segredos criptografados.

<a id="limpeza"></a>
## 🧹 Limpeza de servidores inativos

Servidor que para de consultar a zona RPZ fica no banco indefinidamente, então existe uma rotina que avisa e depois remove — **desligada por padrão** (remover servidor é irreversível; apaga também o vínculo com as listas e o histórico de sincronização dele).

- Configurável em `/configuracoes` → aba **Geral** → "Limpeza de servidores inativos": liga/desliga, **dias sem consulta** (padrão 60, mínimo 30) e **dias entre o aviso e a remoção** (padrão 7, mínimo 1). A tela também mostra quantos servidores já estão além do prazo hoje.
- `php artisan servidores:limpar-inativos` roda todo dia às 03:30 pelo container `scheduler` (`routes/console.php`). Servidor que **nunca** consultou é medido pela data de criação.
- Fluxo em duas etapas (`App\Services\ServidoresInativosCleaner`): (1) passou do prazo → **aviso** no Telegram e na Auditoria (`servidor.inatividade_avisada`), e a tela do servidor mostra a data prevista de remoção; (2) se depois do prazo de aviso ele continuar parado → **remoção** (`servidor.removido_inatividade`). Se voltar a consultar antes, o aviso é cancelado sozinho. Ao ligar a função pela primeira vez, servidores já vencidos só são avisados no primeiro ciclo — nunca removidos no mesmo dia.
- `php artisan servidores:limpar-inativos --dry-run` lista o que seria avisado/removido **sem alterar nada** e funciona mesmo com a função desligada — use antes de ativar. No container: `docker compose exec app php artisan servidores:limpar-inativos --dry-run`.

<a id="pagina-bloqueio"></a>
## 🚧 Página de bloqueio (teste controlado disponível)

Atualização de 23/10/2026: página informativa publicada em `https://rpz.trevizamnetwork.com.br/bloqueado`, com HTTPS válido. Hosts HTTP desconhecidos são encaminhados pelo gateway para essa URL. O teste com Unbound isolado confirmou RPZ CNAME em IPv4/IPv6; HTTPS direto em domínio bloqueado continua sujeito à validação do certificado original. A opção em **Editar empresa → Bloqueio na URL RPZ da empresa** controla agora tanto o build estático quanto o fallback; todas as empresas existentes permanecem em NXDOMAIN. `RPZ_BLOCK_PAGE_HOST` configura um nome DNS de destino alternativo. Evidências em [correções de 23/10](docs/reviews/2026-10-23-ecosystem-corrections.txt). O texto abaixo registra a limitação histórica anterior à recuperação atual.

O modo `redirect` existe no código e no formulário do servidor, e o app estático da página está pronto em `/opt/dns-blocked-page/public/index.html` (arquivo único, sem dependências externas), mas **nada serve essa página** e o modo deve ficar desligado. Estado verificado em set/2026:

- Nginx de borda (compartilhado com o site `ircenter`): o `default_server` da porta 80 (`ircenter-gateway.conf`) faz `return 444` e o da 443 apresenta o certificado do `ircenter` e também derruba com 444 qualquer `Host` diferente. Um domínio bloqueado que apontasse pra cá receberia **conexão fechada, sem página** — pior que o NXDOMAIN.
- **HTTPS sempre dá alerta de certificado** nos sites bloqueados (o navegador espera o certificado do domínio pedido). Nenhum proxy contorna isso; a página só aparece limpa em acessos `http://`. Com HSTS nem dá pra continuar.
- **Carga**: com NXDOMAIN o acesso morre no DNS. Com `redirect`, cada tentativa de acesso a um domínio bloqueado (dezenas de milhares de domínios, apps que insistem em reconectar) vira conexão no IP do servidor.

Por isso a decisão é manter `nxdomain` e não alterar o nginx compartilhado. **Plano para quando houver um IP/VPS só pra isso**: (1) subir a página nessa máquina com um `default_server` próprio nas portas 80/443; (2) criar `bloqueado.trevizamnetwork.com.br` na Cloudflare apontando pro IP, com o proxy **desligado** (nuvem cinza); (3) tornar o destino do CNAME configurável no painel (hoje `RpzZoneBuilder` usa sempre o host do painel); (4) testar com **um** servidor pequeno, acompanhar a carga por alguns dias e voltar pra `nxdomain` se pesar.

<a id="planejado"></a>
## 💡 Notificação proativa de problemas detectados (planejado)

Hoje a detecção de versão afetada do Unbound (ver "Servidores e liberação de IP" e o RUNBOOK) é **passiva**: aparece na tela do servidor e um selo na listagem, mas só quem entrar no painel vê. Discutido em 24/09/2026, adiado por decisão consciente — combinado "anotar e ver no futuro". Fica registrado aqui pra não se perder:

- **"Ver todos de uma vez"** — filtro/aba em `/servidores` (admin) tipo "Unbound desatualizado (N)", listando todos os servidores afetados, todas as empresas juntas, com a versão de cada um. Não depende de nenhuma decisão de canal; dá pra fazer isso sozinho, a qualquer momento.
- **Fluxo de aviso/resolvido** (independe do canal escolhido, é só o gatilho): precisa de um estado persistido por servidor (não só a versão atual), no mesmo padrão já usado em `ServidoresInativosCleaner` (`inatividade_avisada_em`) e no fluxo de IP pendente:
  - servidor passa a sincronizar numa versão afetada **pela primeira vez** → dispara aviso de "problema", marca como avisado;
  - continua na mesma versão afetada em sincronizações seguintes → **não repete** o aviso;
  - atualiza e volta a sincronizar numa versão boa (≥ 1.26.1) → dispara aviso de "resolvido", uma vez, e limpa a marcação;
  - nunca esteve afetado → nunca dispara nada.
- **Canal ainda em aberto**, opções discutidas:
  - **Telegram pro admin** (equipe): mais barato, reaproveita 100% o `TelegramNotifier` já pronto — só falta a lógica de estado acima pra não virar spam a cada sincronização.
  - **Telegram por cliente**: o bot do painel hoje é um chat único (o de vocês); pra mensagem individual por cliente, o Telegram exige que **o cliente inicie a conversa primeiro** (`/start`, tipicamente via link único `t.me/bot?start=codigo`) — não dá pra mandar mensagem a frio só com um contato salvo. Precisaria de um campo novo (chat_id pessoal por empresa/usuário) e uma tela de vínculo. Se a Trevizam já tem um bot separado (de outro sistema, tipo o `dns-panel-central`) onde os clientes já têm esse vínculo feito, isso reduz bastante o trabalho — a decidir.
  - **E-mail**: hoje `MAIL_MAILER=log` (não envia de verdade pra ninguém) — precisaria configurar um provedor de envio (SMTP/SES/etc.) antes de cogitar esse canal.
  - **Sininho no painel** (central de notificações, com contador de não lidas e "marcar como lida"): resolve o aviso pro cliente sem depender de canal externo nenhum, e dá pra generalizar pra outros avisos futuros (não só Unbound). Também discutido em 24/09, adiado do mesmo jeito.

<a id="infraestrutura"></a>
## 🏗️ Infraestrutura (servidor `paineldns`)

Desde set/2026 a aplicação roda em **Docker** (`docker compose`, ver [`compose.yml`](compose.yml) e [`Dockerfile`](Dockerfile)). Só ficam direto no host: nginx de borda (TLS), Certbot, fail2ban e os timers systemd de healthcheck/renovação de certificado — tudo documentado com mais detalhe em [`deploy/README.md`](deploy/README.md) e no [`RUNBOOK.md`](RUNBOOK.md).

- Laravel 13 + SQLite (volume Docker `dns-panel-rpz-data`, `/data/database.sqlite` dentro do container), PHP 8.4-FPM (Alpine, container `app`), Nginx (container `nginx`, interno em `127.0.0.1:8082`, atrás de um Nginx de borda no host cuidando de TLS).
- Serviços: ver tabela de containers em [Arquitetura](#arquitetura).
- HTTPS via Let's Encrypt, emitido por um container `certbot/certbot` descartável (timer systemd `dns-panel-rpz-certbot-renew`, 2x/dia) e copiado/validado pro nginx de borda por [`deploy/scripts/dns-panel-rpz-deploy-certificate`](deploy/scripts/dns-panel-rpz-deploy-certificate) (com `nginx -t` + rollback automático se algo der errado).
- Config real do Nginx de borda e dos timers ficam em `/etc/nginx` e `/etc/systemd/system` — cópias de referência versionadas em [`deploy/`](deploy/) (ver `deploy/README.md`; **não são lidas automaticamente pelo servidor**, precisam ser copiadas manualmente se você editar a config real).
- Logs da aplicação/queue/scheduler/external-sync vão para `stdout`/`stderr` (`LOG_CHANNEL=stderr`), capturados pelo driver `json-file` do Docker com rotação embutida (`max-size 10m`, `max-file 3` por container) — não existe mais `storage/logs/*.log` nem `logrotate` pra isso. Ver com `docker compose logs -f <serviço>`.
- `dns-blocked-page` — app estático separado (`/opt/dns-blocked-page`, arquivos restaurados do backup da migração), pensado pra ser servido como `default_server` do Nginx de borda e exibir "Esta página está bloqueada" pra qualquer Host desconhecido (inclui o modo `redirect` do RPZ; ver [Página de bloqueio](#pagina-bloqueio)). **Não está ativo no servidor atual**: o `default_server` da porta 443 pertence a `ircenter-gateway.conf` (outro site, sem relação com o RPZ) — ver aviso em [`deploy/nginx/dns-blocked-page.conf`](deploy/nginx/dns-blocked-page.conf).
- Timezone da aplicação: `America/Sao_Paulo` (default do código em `config/app.php`, também setado explicitamente em `APP_TIMEZONE` no env de produção).
- `mem_limit` do container `app` em 768M (ver `compose.yml`) — a geração do zonefile RPZ consulta domínios via `DB::table()` puro (sem hidratar models Eloquent) de propósito, pra aguentar listas de dezenas de milhares de domínios (feeds de threat intel) sem estourar memória. Testado com 90k+ domínios reais e 20k num teste automatizado simulando 128M de limite.

<a id="local"></a>
## 💻 Rodando localmente

Ver [Quick start → Desenvolvimento local](#quick-start).

<a id="staging"></a>
## 🧪 Subindo em uma VM nova (staging ou uma segunda instância)

O projeto ainda não tem staging fixo rodando 24/7 — não compensa o custo/manutenção enquanto está em desenvolvimento, sem clientes reais dependendo dele. Em vez disso, o repositório privado no GitHub (`TrevizamNetwork001/dns-panel-rpz`) funciona como staging sob demanda: suba uma VM quando precisar testar algo mais a sério, derrube depois.

```bash
# na VM nova (Debian/Ubuntu, exemplo)
apt install -y php8.4-fpm php8.4-sqlite3 php8.4-mbstring php8.4-xml php8.4-curl composer nginx sqlite3 bind9-utils fail2ban

git clone https://github.com/TrevizamNetwork001/dns-panel-rpz.git
cd dns-panel-rpz
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate

# ajuste o .env: APP_ENV=staging, APP_DEBUG=false, APP_URL com o host/IP real da VM
```

Depois disso, siga o padrão do servidor de produção pra deixar realista:

- Vhost Nginx (adapte [`deploy/nginx/dns-panel-rpz-domain.conf`](deploy/nginx/dns-panel-rpz-domain.conf) trocando o `server_name`).
- Se quiser HTTPS de verdade, precisa de um subdomínio próprio (ex: `staging.rpz.trevizamnetwork.com.br`) apontando pro IP da VM — sem isso, o Certbot não emite certificado. Sem HTTPS também funciona pra teste, só perde a paridade com produção nesse ponto.
- `bind9-utils` é necessário pro teste que valida o zonefile com `named-checkzone` — sem ele, `php artisan test` falha um teste específico (mesma pegadinha que aconteceu no CI, ver `.github/workflows/tests.yml`).
- **Não** copie o `database.sqlite` de produção pra lá sem anonimizar antes (tem e-mail e dados reais de cliente) — comece com um banco vazio + o admin de teste do tinker acima.
- Timers/fail2ban de produção (`deploy/systemd/`, `deploy/fail2ban/`, `deploy/scripts/`) são opcionais numa VM de teste — copie só o que fizer sentido testar. Essa seção descreve um setup local sem Docker só pra teste rápido; produção roda em Docker (ver [Infraestrutura](#infraestrutura)).

<a id="testes"></a>
## ✅ Testes automatizados

```bash
php artisan test
```

404 testes / cerca de 2.400 assertions cobrindo os pontos mais críticos.

**Só com Docker** (a imagem de produção não traz PHPUnit; instale as dependências de dev num diretório temporário, sem tocar na imagem nem no repositório):

```bash
mkdir -p /tmp/rpz-vendor
docker run --rm -v "$(pwd):/app" -v /tmp/rpz-vendor:/vendor-out -w /app composer:2.11.4 \
  sh -c "composer install --no-interaction --no-scripts -q && cp -r vendor/* /vendor-out/"
docker run --rm -v "$(pwd):/var/www/html" -v /tmp/rpz-vendor:/var/www/html/vendor \
  -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync \
  -w /var/www/html --entrypoint php dns-panel-rpz-app:local vendor/bin/phpunit
rm -rf /tmp/rpz-vendor
```

Nesse ambiente **1 teste falha sempre**: `RpzZonefileTest::test_zonefile_is_valid_dns_zone_syntax`, porque a imagem não tem o `named-checkzone` (`bind9-utils`). É esperado; no CI ele passa.

Cobertura adicionada em set/2026:

- `tests/Feature/ClienteIsolamentoTest.php`, `ListaShowIsolamentoTest.php`, `ListaDescricaoVisivelTest.php` — isolamento entre clientes e o que o cliente não pode ver (URL do feed, sincronização, servidores/empresas de terceiros).
- `tests/Feature/ServidorIpPendenteTest.php` — fluxo de IP pendente/liberação (ACL só com IP ativo, Telegram, cliente não libera, admin libera no cadastro, edição não altera ACL).
- `tests/Feature/ServidoresInativosCleanerTest.php` — limpeza de servidores inativos (aviso antes de remover, prazo, servidor que voltou, `--dry-run`, desligada por padrão).
- `tests/Feature/ClienteDashboardGraficoTest.php` — gráfico de atualizações (agrupamento por dia, dias vazios, isolamento).
- `tests/Feature/AdminAuditPresentationTest.php` — auditoria (rótulos, paginação, filtros de categoria/usuário/período).

Cobertura anterior:

- `tests/Feature/RpzZonefileTest.php` — geração do zonefile (token inválido, servidor/empresa inativos, domínio canário, modo `nxdomain` vs `redirect`, ACL de IP obrigatória mesmo com restrição desligada, criação de sync log, validação com `named-checkzone` de verdade, memória sob carga de 20k domínios).
- `tests/Feature/RegistrationTurnstileTest.php` — CAPTCHA no cadastro público (sem configuração, sem token, token válido, token rejeitado pela Cloudflare, Cloudflare fora do ar).
- `tests/Feature/ConfiguracoesR2Test.php`, `tests/Unit/R2BackupUploaderTest.php` — backup externo R2 (persistência de config admin-only, secret preservada ao salvar sem repreencher, `isConfigured()` só true com tudo presente e ativo, falha rápida sem tocar rede quando não configurado).
- `tests/Feature/RegistrationTelegramTest.php`, `tests/Feature/ConfiguracoesTelegramTest.php` — notificação de cadastro via Telegram (payload correto, cadastro não quebra se o Telegram falhar ou não estiver configurado, tela de configuração admin-only, token preservado ao salvar sem preencher de novo, toggle de pausa).
- `tests/Feature/AuthTest.php` — login/logout, rate-limit de força bruta, log de falhas de autenticação.
- `tests/Feature/RoleAuthorizationTest.php` — isolamento admin vs cliente, inclusive entre empresas diferentes.
- `tests/Feature/ExternalListaSyncTest.php` — sincroniza múltiplas listas externas de uma vez, import, desativação de domínios que saíram do feed, feed quebrado não afeta as outras listas, pausa de sincronização, formatos `hostfile`/`plain`/`unbound_local_zone`, parsing de linhas inválidas/localhost.
- `tests/Feature/ListaCrudTest.php` — criação de lista manual e externa via HTTP real (POST), validação de URL obrigatória pra listas externas.
- `tests/Feature/ListaHistoryTest.php` — histórico de alterações por lista (acesso admin/cliente, domínios adicionados/removidos hoje, filtro de período, ocultação da tabela detalhada quando tem mudança demais).
- `tests/Feature/ServidorListaAtividadeTest.php` — atividade agregada das listas vinculadas a um servidor (isolamento entre listas vinculadas e não vinculadas, acesso cliente ao próprio servidor).
- `tests/Unit/ServidorIpMatchesCidrTest.php`, `tests/Unit/AuditLogBucketTest.php` — lógica pura (CIDR matching, classificação de severidade).
- `tests/Unit/DomainNormalizerTest.php` — normalização de domínio (URL/maiúsculas/ponto final, rejeita IP e lixo de PDF, remove prefixo `www.` redundante).

Usa banco SQLite em memória (`phpunit.xml`, `DB_DATABASE=:memory:`) — não toca no banco real. `Http::fake()` mockado nos testes que envolvem chamada externa (URLhaus).

<a id="ci"></a>
## ⚙️ CI

- Repositório **privado** no GitHub: `github.com/TrevizamNetwork001/dns-panel-rpz` (só espelha o código — deploy continua manual via SSH, não é automático a partir daqui). Ficou público por um tempo e foi tornado privado em 18/09/2026 (`gh repo edit --visibility private`). O trabalho recente vive no branch `feat/dockerize-rpz` (PR nº 1 para o `master`, ainda a juntar). Uma varredura por padrões de token/chave (Telegram, `APP_KEY`, AWS/R2, chave privada) nos 164 commits existentes em 18/09/2026 não encontrou segredos.
- `.github/workflows/tests.yml` roda a suite completa (`php artisan test`) a cada push/PR em qualquer branch. Instala PHP 8.4, `bind9-utils` (pro teste que valida o zonefile com `named-checkzone`) e sobrescreve `APP_URL` no `.env` de teste (senão o host do painel vira `localhost`, que colide com o NS fixo do RPZ e quebra a validação de zona).
- Hook local (`.git/hooks/pre-commit`, cópia em `deploy/git-hooks/`) roda a mesma suite antes de cada commit local — dupla camada, tanto local quanto no GitHub.

<a id="rotas"></a>
## 🛣️ Estrutura de rotas

- `GET /`, `/empresas`, `/servidores`, `/listas`, `/licencas`, `/sugestoes` — CRUD padrão Laravel (`Route::resource`), com fatias `only`/`except` diferentes por papel.
- `GET|POST /login`, `GET|POST /cadastro` — públicas.
- `GET /rpz/{token}.zone` — pública, sem sessão, throttle 60/min.
- `POST /servidores/{servidor}/listas/{lista}/attach` e `DELETE .../detach` — vínculo servidor↔lista (self-service do cliente).
- `PATCH /listas/{lista}/toggle-sync` — admin only, pausa/reativa sync de lista externa.
- `GET /perfil`, `PUT /perfil/avatar`, `GET|PUT /perfil/senha` — conta do usuário logado (qualquer papel).
- `POST /sugestoes/{sugestao}/aprovar|rejeitar` — admin only.
- `POST /servidores/{servidor}/ips`, `PATCH .../ips/{ip}/liberar`, `DELETE .../ips/{ip}` — IPs autorizados do servidor (ACL): adicionar, **liberar** um IP pendente e remover. Admin only.
- `PUT /listas/{lista}/anatel/exclusions/{exclusion}` — editar exclusão ANATEL (`GET .../exclusions?tipo=exact|regex` filtra por aba). Admin only.
- `PUT /configuracoes/limpeza-servidores` — liga/desliga e prazos da limpeza de servidores inativos. Admin only.
- `GET /auditoria` — filtros por query string: `q`, `categoria`, `usuario` (`sistema` = automático), `data_inicio`, `data_fim`, `bucket` (severidade), `page`. Admin only.

Lista completa: `php artisan route:list`.

<a id="visual"></a>
## 🎨 Identidade visual

O painel autenticado usa a marca **RPZ Control — Proteção DNS centralizada**, com símbolo SVG. Estilos base em `public/assets/app.css`, refinamentos do admin em `public/assets/admin.css` e parciais Blade por área. Temas claro/escuro, componentes compactos e layout responsivo. O login continua com sua implementação anterior. [Diretrizes de UI](docs/DIRETRIZES-UI-E-LOGIN-RPZ.md) e [registro da sessão de 10/11/2026](docs/SESSAO-2026-11-10.md).


### Auditoria dos RPZ publicados

`php artisan rpz:verify company:11` (ou `server:15`) confere a integridade do
arquivo publicado, regras CNAME, canário e limites DNS sem modificar dados.
Sem chave, verifica todas as zonas cadastradas. Retorna 0 se todas passaram e
1 quando há falha ou nenhuma zona; chave inválida retorna 2. As páginas de
servidor Unbound e empresa também oferecem diagnóstico local com
`list_auth_zones`, consultas A/AAAA e `stats_noreset`. Os contadores do Unbound
são globais: não são métricas por empresa. [Procedimento e validação](docs/contabo/rpz-diagnosticos-unbound-2026-10-26.txt).


### Origem de download independente da zona RPZ

Use `RPZ_FEED_BASE_URL=https://feeds.trevizamnetwork.com.br` para gerar URLs
RPZ em uma origem HTTPS fora do nome lógico da zona; não altere `APP_URL`
para isso. A origem deve ter DNS, TLS e proxy para os endpoints `/rpz/*.zone`,
preservando as ACL. Sem essa variável, as URLs seguem usando a origem atual.
No ambiente recuperado, feeds já está ativo em IPv4/IPv6; clientes existentes
precisam trocar somente `url:` no Unbound. [Migração e validação](docs/contabo/rpz-feeds-2026-10-26.txt).
