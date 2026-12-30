@extends('layouts.app')

@section('title', 'Configurações')

@section('content')
    @include('configuracoes.partials.styles')
    <div class="admin-settings">
        <div class="page-heading page-heading-compact">
            <div>
                @if(auth()->user()->isAdmin())<div class="page-eyebrow"><x-ui-icon name="settings" size="14" />Administração</div>@endif
            <h1>Configurações</h1>
                <p>Integrações e ajustes gerais do painel.</p>
            </div>
        </div>

        <nav class="settings-tabs" role="tablist" aria-label="Configurações ADMIN">
            @foreach (['geral' => 'Geral', 'notificacoes' => 'Notificações', 'seguranca' => 'Segurança', 'integracoes' => 'Integrações', 'backup' => 'Backup'] as $tab => $label)
                <button type="button" id="settings-tab-{{ $tab }}" class="settings-tab {{ $tab === 'geral' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'geral' ? 'true' : 'false' }}" aria-controls="settings-panel-{{ $tab }}" tabindex="{{ $tab === 'geral' ? '0' : '-1' }}" data-settings-tab="{{ $tab }}"><x-ui-icon name="{{ match($tab){'geral'=>'settings','notificacoes'=>'activity','seguranca'=>'shield','integracoes'=>'link',default=>'server'} }}" size="15" />{{ $label }}</button>
            @endforeach
        </nav>

        <div id="settings-panel-geral" role="tabpanel" aria-labelledby="settings-tab-geral" data-settings-panel="geral">
            <section class="settings-section settings-installation">
                <div class="settings-heading"><h2>Instalação</h2><a class="inline-link" href="{{ route('seguranca.index') }}">Ver segurança</a></div>
                @include('configuracoes.partials.health')
                @if (! $fullDriveActive && $r2Usage)
                    <div class="settings-health r2-overview {{ $r2Usage['warning'] ? 'is-warning' : '' }}">
                        <div class="settings-health-heading">
                            <strong><i aria-hidden="true"></i>{{ $r2Usage['warning'] ? 'Alerta de uso no R2' : 'Espaço no R2' }}</strong>
                            <a class="inline-link" href="{{ route('configuracoes.index', ['aba' => 'backup', 'expandir' => 'r2']) }}#r2-usage">Ver detalhes</a>
                        </div>
                        <p>{{ number_format(100 * $r2Usage['bytes'] / \App\Services\R2BackupUploader::REFERENCE_BYTES, 2, ',', '.') }}% de 10 GB usados · Alerta a partir de {{ \App\Services\R2BackupUploader::ALERT_PERCENT }}%</p>
                        <time datetime="{{ $r2Usage['checked_at'] }}">Última consulta em {{ \Carbon\Carbon::parse($r2Usage['checked_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</time>
                    </div>
                @endif
                <dl class="settings-inventory">
                    <div><dt>Nome da aplicação</dt><dd>{{ $geral['nome'] }}</dd></div>
                    <div><dt>Endereço público</dt><dd class="settings-mono"><a class="inline-link" href="{{ $geral['url'] }}" target="_blank" rel="noopener">{{ $geral['url'] }}</a></dd></div>
                    <div><dt>Fuso horário</dt><dd class="settings-mono">{{ $geral['timezone'] }}</dd></div>
                    <div><dt>Ambiente</dt><dd class="settings-mono">{{ $geral['ambiente'] }}</dd></div>
                </dl>
                <p class="settings-note">Valores somente para leitura. Para alterá-los, edite o arquivo <code>.env</code> do servidor.</p>
            </section>
            <details class="settings-section settings-fold" @if($errors->hasAny(['dias', 'aviso_dias'])) open @endif>
                <summary class="settings-heading">
                    <div><h2>Limpeza de servidores inativos</h2><p>Remove servidores que pararam de consultar a zona RPZ</p></div>
                    <span class="settings-status {{ $limpeza['ativo'] ? 'is-enabled' : '' }}">{{ $limpeza['ativo'] ? 'Ativa' : 'Inativa' }}</span>
                </summary>
                <p class="settings-copy">A verificação acontece diariamente às <strong>03:30</strong>. O painel identifica servidores sem consultar a zona RPZ há mais de <strong>{{ $limpeza['dias'] }} dias</strong>.</p>
                <ol class="settings-steps"><li><strong>Aviso:</strong> registra na Auditoria e avisa pelo Telegram.</li><li><strong>Espera:</strong> aguarda o prazo configurado abaixo. Se o servidor voltar a consultar, cancela o aviso.</li><li><strong>Remoção:</strong> remove o servidor somente se ele continuar inativo após o prazo.</li></ol><p class="settings-callout">Hoje há {{ $limpeza['candidatos'] }} servidor(es) além do prazo de {{ $limpeza['dias'] }} dias. Ao ativar, eles serão apenas avisados no primeiro ciclo. </p><details class="settings-help"><summary>Como o prazo é calculado e como simular</summary><p>Para servidores que nunca consultaram, o prazo conta desde o cadastro.</p><p>Simulação sem alterar nada: <code>php artisan servidores:limpar-inativos --dry-run</code></p></details>
                <form id="settings-limpeza-save" class="settings-form" action="{{ route('configuracoes.limpeza-servidores.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <label class="settings-check">
                        <span><strong>Limpeza automática ativa</strong><small>Desligada por padrão — remoção de servidor é irreversível</small></span>
                        <input type="checkbox" name="ativo" value="1" @checked($limpeza['ativo'])>
                    </label>
                    <div class="settings-fields">
                        <div class="field-group">
                            <label for="limpeza_dias">Dias sem consulta para avisar</label>
                            <input type="number" class="form-control settings-mono" id="limpeza_dias" name="dias" value="{{ $limpeza['dias'] }}" min="30" max="365" required>
                        </div>
                        <div class="field-group">
                            <label for="limpeza_aviso_dias">Dias entre o aviso e a remoção</label>
                            <input type="number" class="form-control settings-mono" id="limpeza_aviso_dias" name="aviso_dias" value="{{ $limpeza['aviso_dias'] }}" min="1" max="30" required>
                        </div>
                    </div>
                </form>
                <div class="settings-actions">
                    <button type="submit" form="settings-limpeza-save" class="button button-primary">Salvar alterações</button>
                </div>
            </details>
            <section class="settings-section">
                <div class="settings-heading"><h2>Administração</h2></div>
                <ul class="settings-links">
                    <li><a href="{{ route('usuarios.index') }}"><strong>Usuários</strong><span>Gerencie contas e vínculos</span></a></li>
                    <li><a href="{{ route('auditoria.index') }}"><strong>Auditoria</strong><span>Consulte eventos e ações</span></a></li>
                    <li><a href="{{ route('seguranca.index') }}"><strong>Segurança</strong><span>Monitore autenticação e SSH</span></a></li>
                </ul>
            </section>
        </div>

        <div id="settings-panel-notificacoes" role="tabpanel" aria-labelledby="settings-tab-notificacoes" data-settings-panel="notificacoes" hidden>
            <details class="settings-section settings-fold" @if($errors->hasAny(['bot_token', 'chat_id', 'thread_id'])) open @endif>
                <summary class="settings-heading">
                    <div><h2>Telegram</h2><p>Notificações de novos cadastros de empresa</p></div>
                    <span class="settings-status {{ $telegram['ativo'] ? 'is-enabled' : '' }}">{{ $telegram['ativo'] ? 'Ativa' : 'Inativa' }}</span>
                </summary>
                <p class="settings-copy">Novos cadastros enviados pelo formulário público (<code>/cadastro</code>) podem gerar uma notificação no grupo configurado. Falhas no Telegram não interrompem o cadastro.</p>
                <p class="settings-note">Inclui empresa, responsável e e-mail.</p>

                <form id="settings-telegram-save" class="settings-form" action="{{ route('configuracoes.telegram.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <label class="settings-check">
                        <span><strong>Notificação ativa</strong><small>Notificações de novos cadastros no Telegram</small></span>
                        <input type="checkbox" name="ativo" value="1" @checked($telegram['ativo'])>
                    </label>
                    <div class="field-group">
                        <label for="bot_token">Token do bot</label>
                        <input type="password" class="form-control settings-mono" id="bot_token" name="bot_token" placeholder="{{ $telegram['bot_token'] ? '••••••••••••••••' : 'Cole o token do BotFather aqui' }}" autocomplete="off" aria-describedby="settings-token-help">
                        <small id="settings-token-help" class="settings-note">{{ $telegram['bot_token'] ? 'Já configurado · deixe em branco para manter' : 'Obtenha o token com o BotFather.' }}</small>
                    </div>
                    <div class="settings-fields">
                        <div class="field-group">
                            <label for="chat_id">Chat ID do grupo</label>
                            <input type="text" class="form-control settings-mono" id="chat_id" name="chat_id" value="{{ $telegram['chat_id'] }}" placeholder="-1001234567890">
                        </div>
                        <div class="field-group">
                            <label for="thread_id">ID do tópico (opcional)</label>
                            <input type="text" class="form-control settings-mono" id="thread_id" name="thread_id" value="{{ $telegram['thread_id'] }}" placeholder="Deixe em branco se não usa tópicos">
                        </div>
                    </div>
                </form>
                <div class="settings-actions">
                    <button type="submit" form="settings-telegram-save" class="button button-primary">Salvar alterações</button>
                    <form action="{{ route('configuracoes.telegram.test') }}" method="POST">
                        @csrf
                        <button type="submit" class="button button-secondary">Enviar teste</button>
                    </form>
                </div>
                <details class="settings-help">
                    <summary>Como encontrar Chat ID e tópico</summary>
                    <p>Adicione o bot ao grupo, envie uma mensagem e consulte <code>https://api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code>. Use <code>chat.id</code> e, em grupos com tópicos, <code>message_thread_id</code>.</p>
                </details>
            </details>
        </div>

        <div id="settings-panel-seguranca" role="tabpanel" aria-labelledby="settings-tab-seguranca" data-settings-panel="seguranca" hidden>
            <section class="settings-section">
                <div class="settings-heading"><h2>Proteções da aplicação</h2><span class="settings-status is-enabled">Ativas</span></div>
                <dl class="settings-inventory">
                    <div><dt>Login</dt><dd>Limite de tentativas e registro de falhas</dd></div>
                    <div><dt>Endpoints RPZ</dt><dd>Limite de 60 requisições por minuto e controle por IP</dd></div>
                    <div><dt>Permissões</dt><dd>Separação entre administradores e empresas clientes</dd></div>
                    <div><dt>Auditoria</dt><dd>Registro de acessos e alterações sensíveis</dd></div>
                </dl>
            </section>
            <section class="settings-section">
                <div class="settings-heading"><h2>Monitoramento</h2></div>
                <p class="settings-copy">Consulte falhas de login, IPs banidos, certificado, disco e disponibilidade do painel.</p>
                <a class="settings-shortcut" href="{{ route('seguranca.index') }}"><span aria-hidden="true">→</span> Abrir Segurança</a>
            </section>
        </div>

        <div id="settings-panel-integracoes" role="tabpanel" aria-labelledby="settings-tab-integracoes" data-settings-panel="integracoes" hidden>
            <section class="settings-section" aria-labelledby="hermes-settings-title">
                <div class="settings-heading">
                    <div>
                        <h2 id="hermes-settings-title">Hermes Agent</h2>
                        <p>Consulta de sincronização RPZ para todas as empresas</p>
                    </div>
                    <span class="settings-status {{ $hermesConfigured ? 'is-enabled' : '' }}">{{ $hermesConfigured ? 'Credencial ativa' : 'Sem credencial' }}</span>
                </div>
                <p class="settings-copy">A credencial dá acesso de leitura à situação da publicação, entrega e confirmação dos servidores.</p>

                @if ($hermesToken !== null)
                    <div class="field-group">
                        <label for="hermes-token">Credencial exibida uma vez</label>
                        <input id="hermes-token" class="form-control settings-mono" type="text" value="{{ $hermesToken }}" readonly aria-describedby="hermes-token-help">
                        <small id="hermes-token-help" class="settings-note">Copie para o arquivo privado do Hermes na VPS e mantenha a credencial fora do Telegram.</small>
                    </div>
                @endif

                <div class="settings-actions">
                    @if ($hermesConfigured)
                        <form method="POST" action="{{ route('configuracoes.hermes.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="button button-secondary">Revogar credencial</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('configuracoes.hermes.store') }}">
                        @csrf
                        <button type="submit" class="button button-primary">{{ $hermesConfigured ? 'Substituir credencial' : 'Gerar credencial de leitura' }}</button>
                    </form>
                </div>
                @if ($hermesConfigured)
                    <p class="settings-note">Gerar uma substituta invalida a credencial atual imediatamente.</p>
                @endif
            </section>

            <dl class="settings-summary">
                <div>
                    <dt>Fontes gerenciadas</dt>
                    <dd class="settings-summary-value">
                        <span>{{ $integracoes['total'] }}</span>
                        <span class="settings-summary-icon"><x-ui-icon name="list" size="20" /></span>
                    </dd>
                    <dd class="settings-summary-note">Externas e ANATEL</dd>
                </div>
                <div>
                    <dt>Sincronizações ativas</dt>
                    <dd class="settings-summary-value">
                        <span>{{ $integracoes['ativas'] }}</span>
                        <span class="settings-summary-icon"><x-ui-icon name="refresh" size="20" /></span>
                    </dd>
                    <dd class="settings-summary-note">Executadas automaticamente</dd>
                </div>
                <div>
                    <dt>Fontes pausadas</dt>
                    <dd class="settings-summary-value">
                        <span>{{ $integracoes['pausadas'] }}</span>
                        <span class="settings-summary-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M9 5v14m6-14v14"/></svg></span>
                    </dd>
                    <dd class="settings-summary-note">Sem atualização automática</dd>
                </div>
            </dl>
            <section class="settings-section" aria-labelledby="settings-feeds-title">
                <div class="settings-heading"><h2 id="settings-feeds-title">Listas e feeds</h2></div>
                <dl class="settings-inventory">
                    <div>
                        <dt>Última sincronização registrada</dt>
                        <dd class="settings-mono">{{ $integracoes['ultima_sync']?->format('d/m/Y H:i') ?? 'ainda não executada' }}</dd>
                    </div>
                </dl>
                <p class="settings-note">URLs, formatos e pausas são administrados diretamente em cada fonte.</p>
                <a class="settings-shortcut" href="{{ route('listas.index') }}">Gerenciar fontes</a>
            </section>
            <section class="settings-section" aria-labelledby="settings-imap-title">
                <div class="settings-heading">
                    <div>
                        <h2 id="settings-imap-title">Caixa de entrada Anatel</h2>
                        <p>IMAP com TLS desde a conexão</p>
                    </div>
                    <span class="settings-status {{ $imap['has_password'] ? 'is-enabled' : '' }}">{{ $imap['has_password'] ? 'Credenciais salvas' : 'Aguardando senha' }}</span>
                </div>
                <details class="settings-help" @if ($errors->getBag('imap')->any()) open @endif>
                    <summary>Editar configuração IMAP</summary>
                    <p class="settings-copy">Salve as credenciais da caixa que recebe os ofícios e anexos. A leitura automática depende da integração com o importador.</p>
                    <form class="settings-form" action="{{ route('configuracoes.imap.update') }}" method="POST">
                        @csrf
                        @method('PUT')
                        <div class="settings-fields">
                            <div class="field-group">
                                <label for="imap-email">E-mail da caixa</label>
                                <input class="form-control" type="email" id="imap-email" name="email" value="{{ old('email', $imap['email']) }}" maxlength="254" autocomplete="off" required>
                                @error('email', 'imap')<small class="settings-note" role="alert">{{ $message }}</small>@enderror
                            </div>
                            <div class="field-group">
                                <label for="imap-password">Senha da caixa</label>
                                <input class="form-control" type="password" id="imap-password" name="password" placeholder="{{ $imap['has_password'] ? '••••••••••••' : '' }}" maxlength="1024" autocomplete="new-password" aria-describedby="imap-password-help" @required(!$imap['has_password'])>
                                <small class="settings-note" id="imap-password-help">{{ $imap['has_password'] ? 'Deixe em branco para manter a senha da mesma conexão. Informe a senha ao alterar a caixa ou o servidor.' : 'A senha será armazenada criptografada.' }}</small>
                                @error('password', 'imap')<small class="settings-note" role="alert">{{ $message }}</small>@enderror
                            </div>
                            <div class="field-group">
                                <label for="imap-host">Servidor IMAP</label>
                                <input class="form-control settings-mono" type="text" id="imap-host" name="host" value="{{ old('host', $imap['host']) }}" maxlength="253" spellcheck="false" required>
                                @error('host', 'imap')<small class="settings-note" role="alert">{{ $message }}</small>@enderror
                            </div>
                            <div class="field-group">
                                <label for="imap-port">Porta IMAP com TLS</label>
                                <input class="form-control settings-mono" type="number" id="imap-port" name="port" value="{{ old('port', $imap['port']) }}" min="1" max="65535" required>
                                @error('port', 'imap')<small class="settings-note" role="alert">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        <div class="settings-actions">
                            <button type="submit" class="button button-primary">Salvar configuração IMAP</button>
                        </div>
                    </form>
                </details>
            </section>
        </div>

        <div id="settings-panel-backup" role="tabpanel" aria-labelledby="settings-tab-backup" data-settings-panel="backup" hidden>
            @if ($fullDriveActive)
                <details class="settings-section settings-fold">
                    <summary class="settings-heading">
                        <div><h2>Backup completo (Google Drive)</h2><p>Cópia semanal criptografada para recuperação do painel.</p></div>
                        <span class="settings-status is-enabled">Ativo</span>
                    </summary>
                    <p class="settings-copy">Inclui banco de dados, arquivos enviados, storage, código atual, configurações, certificados e imagens Docker utilizadas pelo painel.</p>
                    <p class="settings-callout">Cada pacote é baixado novamente para conferir a integridade e testar a abertura do painel com uma cópia isolada. A captura faz uma breve pausa nos serviços para manter os dados consistentes.</p>
                    <p class="settings-note">Agendamento semanal aos domingos, às 03h UTC, com até 10 minutos de variação. Retenção de 30 dias, preservando os 5 pacotes mais recentes; ao atingir 10, a limpeza reduz para 5. Arquivos anteriores no R2 foram preservados.</p>
                    <p class="settings-note">A execução manual e a autorização da conta são administradas no servidor. Este backup não inclui o sistema operacional inteiro nem serviços de outros projetos.</p>
                    @if ($ultimoBackup)
                        <p class="settings-note">Último evento: <strong>{{ $ultimoBackup->description }}</strong> — {{ $ultimoBackup->created_at->diffForHumans() }}</p>
                    @endif
                </details>
            @else
            <details class="settings-section settings-fold" {{ request()->query('expandir') === 'r2' || $errors->hasAny(['account_id', 'bucket', 'access_key_id', 'secret_access_key', 'keep_days']) ? 'open' : '' }}>
                <summary class="settings-heading">
                    <div><h2>Backup externo (Cloudflare R2)</h2><p>Backup semanal do banco de dados SQLite (.bak.xz)</p></div>
                    <span class="settings-status {{ $r2['ativo'] ? 'is-enabled' : '' }}">{{ $r2['ativo'] ? 'Ativo' : 'Inativo' }}</span>
                </summary>
                @if($r2['ativo'] && (!$r2['access_key_id'] || !$r2['secret_access_key']))<p class="settings-note">Preencha credenciais R2 válidas para retomar o envio externo. As credenciais antigas foram preservadas para recuperação.</p>@endif

                <p class="settings-callout"><strong>O que o backup inclui</strong><br>
                    O banco SQLite contém empresas, usuários, servidores, fontes, domínios e vínculos. A cópia local fica disponível por 14 dias.
                    Arquivos enviados, código, <code>.env</code>, certificados e configurações do servidor precisam de uma cópia separada.
                </p>
                <form id="settings-r2-save" class="settings-form" action="{{ route('configuracoes.r2.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <label class="settings-check">
                        <span><strong>Envio pro R2 ativo</strong><small>Envia uma cópia de cada backup local pro bucket configurado</small></span>
                        <input type="checkbox" name="ativo" value="1" @checked($r2['ativo'])>
                    </label>
                    <div class="settings-fields">
                        <div class="field-group">
                            <label for="account_id">Account ID (Cloudflare)</label>
                            <input type="text" class="form-control settings-mono" id="account_id" name="account_id" value="{{ $r2['account_id'] }}" placeholder="ex: bec407d758365446312d1c62e87d8acf">
                        </div>
                        <div class="field-group">
                            <label for="bucket">Nome do bucket</label>
                            <input type="text" class="form-control settings-mono" id="bucket" name="bucket" value="{{ $r2['bucket'] }}" placeholder="dns-panel-rpz-backups">
                        </div>
                    </div>
                    <div class="settings-fields">
                        <div class="field-group">
                            <label for="access_key_id">Access Key ID</label>
                            <input type="password" class="form-control settings-mono" id="access_key_id" name="access_key_id" placeholder="{{ $r2['access_key_id'] ? '••••••••••••••••' : 'Access Key ID do token R2' }}" autocomplete="off">
                            <small class="settings-note">{{ $r2['access_key_id'] ? 'Já configurado · deixe em branco para manter' : '' }}</small>
                        </div>
                        <div class="field-group">
                            <label for="secret_access_key">Secret Access Key</label>
                            <input type="password" class="form-control settings-mono" id="secret_access_key" name="secret_access_key" placeholder="{{ $r2['secret_access_key'] ? '••••••••••••••••' : 'Secret Access Key do token R2' }}" autocomplete="off">
                            <small class="settings-note">{{ $r2['secret_access_key'] ? 'Já configurado · deixe em branco para manter' : '' }}</small>
                        </div>
                    </div>
                    <div class="settings-fields">
                        <div class="field-group">
                            <label for="keep_days">Retenção no R2 (dias)</label>
                            <input type="number" class="form-control settings-mono" id="keep_days" name="keep_days" value="{{ $r2['keep_days'] }}" min="1" max="365">
                            <small class="settings-note">Padrão: 30 dias. A limpeza preserva pelo menos os 5 backups mais recentes. Ao atingir 10 backups, um envio confirmado dispara a redução para os 5 mais recentes.</small>
                        </div>
                    </div>
                </form>
                <div class="settings-actions">
                    <button type="submit" form="settings-r2-save" class="button button-primary">Salvar alterações</button>
                    <form action="{{ route('configuracoes.r2.test') }}" method="POST">
                        @csrf
                        <button type="submit" class="button button-secondary">Testar conexão</button>
                    </form>
                    <form action="{{ route('configuracoes.backup.run') }}" method="POST">
                        @csrf
                        <button type="submit" class="button button-secondary" onclick="return confirm('Rodar o backup agora? Pode levar alguns segundos.')">Fazer backup agora</button>
                    </form>
                </div>
                @include('configuracoes.partials.r2-usage')
                <details class="settings-help">
                    <summary>Como gerar o Access Key / Secret no Cloudflare</summary>
                    <p>No dashboard da Cloudflare: <strong>Armazenamento de objetos R2 → Gerenciar tokens de API → Create API Token</strong>. Escolha <strong>"Object Read &amp; Write"</strong> escopado só pro bucket deste backup (não "Admin Read &amp; Write" da conta toda). O Secret Access Key só aparece uma vez na criação — copie na hora.</p>
                </details>
                @if ($ultimoBackup)
                    <p class="settings-note">Último evento de backup: <strong>{{ $ultimoBackup->description }}</strong> — {{ $ultimoBackup->created_at->diffForHumans() }}</p>
                @endif
            </details>
            @endif
        </div>
    </div>
    @include('configuracoes.partials.tabs')
@endsection
