<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAuditPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unconfirmed_notifications_require_rpz_filter_or_individual_events(): void
    {
        AuditLog::create(['action' => 'rpz.notify.unconfirmed', 'created_at' => now(),
            'description' => 'NOTIFY company:1 serial 2 para 192.0.2.1: unconfirmed (3 tentativa(s)); No matching NOTIFY response']);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('auditoria.index'))->assertOk()->assertViewHas('totalFiltered', 0);
        foreach ([['categoria' => 'endpoint'], ['ocultar_rotina' => '0']] as $params) {
            $this->get(route('auditoria.index', $params))->assertOk()->assertViewHas('totalFiltered', 1)
                ->assertSeeText('Aviso de atualização sem confirmação');
        }
    }

    public function test_latest_request_per_company_is_ordered_by_request_time_and_searchable(): void
    {
        $this->freezeTime();
        $company = Empresa::factory()->create(['nome' => 'Uniao Teste']);
        $other = Empresa::factory()->create();
        foreach ([[$company, 72], [$other, 20], [$company, 12]] as [$client, $minutes]) {
            AuditLog::create([
                'empresa_id' => $client->id, 'action' => 'rpz.endpoint.downloaded',
                'description' => 'Endpoint RPZ empresarial solicitado (100 domínios, revision 187, artefato estático)',
                'created_at' => now()->subMinutes($minutes), 'ip_address' => '2001:db8::'.$minutes,
            ]);
        }
        AuditLog::create(['action' => 'auth.login', 'description' => 'Login', 'created_at' => now()->subMinutes(15)]);
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get(route('auditoria.index'))->assertOk()->assertViewHas('totalFiltered', 4)
            ->assertSeeTextInOrder(['Uniao Teste', 'RPZ consultada', 'Versão 187', '2001:db8::12', 'Login realizado', '2001:db8::20'])
            ->assertDontSeeText('2001:db8::72')->assertSeeText('IP 2001:db8::12')->assertDontSeeText('IP da consulta');
        $this->assertSame(3, $response->viewData('visibleLogs')->total());
        $this->get(route('auditoria.index', ['visao' => 'consultas', 'q' => 'União']))->assertOk()
            ->assertViewHas('totalFiltered', 2)->assertSeeText('2001:db8::72')->assertSeeText('Versão 187');
    }
    public function test_disk_repeats_keep_times_and_separate_changes(): void
    {
        $this->freezeTime();
        foreach ([85, 85, 86, 85] as $minutes => $usage) {
            AuditLog::create([
                'action' => 'health.disk_low',
                'description' => "Disco do servidor em $usage% de uso (limite de alerta: 85%)",
                'created_at' => today()->addHours(12)->subMinutes($minutes),
            ]);
        }
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('auditoria.index'))->assertOk()
            ->assertSeeTextInOrder(['4 ocorrências', '12:00:00', '11:59:00', 'Disco com 85% de uso',
                '11:58:00', 'Disco com 86% de uso', '11:57:00', 'Disco com 85% de uso']);
        $this->assertSame(1, substr_count(strip_tags($response->getContent()), '12:00:00'));
        $this->assertSame(2, substr_count($response->getContent(), 'Disco com 85% de uso'));
    }

    public function test_summary_mixes_categories_and_groups_only_repeated_activity(): void
    {
        $this->travelTo(today()->addHours(12));
        foreach ([
            ['auth.login', 'Login de teste'],
            ['lista.externa.sync', 'Lista externa "A" sincronizada: 1 ativos no feed, 1 novos, 1 desativados'],
            ['lista.externa.sync', 'Lista externa "B" sincronizada: 10 ativos no feed, 2 novos, 0 desativados'],
            ['lista.externa.sync', 'Lista externa "C" sincronizada: 10 ativos no feed, 0 novos, 0 desativados'],
            ['health.disk_low', 'Disco do servidor em 85% de uso (limite de alerta: 85%)'],
            ['health.disk_low', 'Disco do servidor em 86% de uso (limite de alerta: 85%)'],
            ['rpz.build_failed', 'Candidato descartado por ficar obsoleto durante o build (server:1)'],
            ['rpz.build_failed', 'Falha inesperada'],
            ['lista.externa.sync', 'Lista externa "D" sincronizada: 10 ativos no feed, 1 novos, 0 desativados'],
        ] as $i => [$action, $description]) {
            AuditLog::create(compact('action', 'description') + ['created_at' => now()->subMinutes($i)]);
        }
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get(route('auditoria.index'))->assertOk()->assertViewHas('totalFiltered', 7)
            ->assertSeeText('A · 1 novo · 1 desativado')->assertSeeText('1 ativo')->assertDontSeeText('Totais por evento')
            ->assertDontSeeText('RPZ por cliente')->assertDontSee('audit-clients');
        $this->assertSame(1, substr_count(strip_tags($response->getContent()), '11:59:00'));
        $this->assertSame(2, substr_count($response->getContent(), '<details open>'));
        $this->assertMatchesRegularExpression('/<details class="audit-details"\s+open\s*>/', $response->getContent());
        $this->assertSame(['auth.login', 'lista.externa.sync', 'health.disk_low', 'rpz.build_failed', 'lista.externa.sync'],
            $response->viewData('visibleLogs')->pluck('action')->all());
        $this->assertSame(9, $this->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk()->viewData('visibleLogs')->total());
    }


    public function test_daily_totals_include_events_beyond_window_and_respect_filters(): void
    {
        $at = today()->addHours(10);
        $ban = ['action' => 'security.ip_banned', 'created_at' => $at,
            'description' => 'IP 192.0.2.1 bloqueado pelo fail2ban (jail sshd)'];
        $unban = ['action' => 'security.ip_unbanned', 'created_at' => $at,
            'description' => 'IP 192.0.2.1 desbloqueado pelo fail2ban (jail sshd)'];
        AuditLog::create(array_replace($ban, ['created_at' => $at->copy()->subDay()]));
        AuditLog::create(array_replace($ban, ['description' => 'IP 192.0.2.2 bloqueado pelo fail2ban (jail sshd)']));
        AuditLog::create($unban);
        for ($i = 0; $i < 10; $i++) {
            DB::table('audit_logs')->insert(array_fill(0, 100, $ban));
        }
        $this->actingAs(User::factory()->admin()->create());
        foreach (['resumo', 'seguranca'] as $mode) {
            $this->get(route('auditoria.index', ['visao' => $mode]))->assertOk()
                ->assertViewHas('totalFiltered', 1000)->assertSeeText('1001 bloqueios · 1 desbloqueio');
        }
        $this->get(route('auditoria.index', ['bucket' => 'warning']))->assertOk()
            ->assertSeeText('1001 bloqueios · 0 desbloqueios');
        $this->get(route('auditoria.index', ['q' => '192.0.2.1']))->assertOk()
            ->assertSeeText('1000 bloqueios · 1 desbloqueio');
    }

    public function test_daily_security_summary_preserves_counts_search_and_individual_history(): void
    {
        $this->freezeTime();
        foreach (range(1, 52) as $i) {
            $ban = $i % 2 === 0;
            $ip = '192.0.2.'.$i;
            AuditLog::create([
                'action' => $ban ? 'security.ip_banned' : 'security.ip_unbanned',
                'description' => "IP $ip ".($ban ? 'bloqueado' : 'desbloqueado').' pelo fail2ban (jail sshd)',
                'created_at' => $i <= 2 ? now()->subDay() : now(),
            ]);
        }
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get(route('auditoria.index'))->assertOk()->assertViewHas('totalFiltered', 52)
            ->assertSeeText('25 bloqueios · 25 desbloqueios')->assertSeeText('1 bloqueio · 1 desbloqueio')
            ->assertSeeText('Ver IPs')->assertDontSeeText('192.0.2.52');
        $this->get(route('auditoria.index', ['visao' => 'seguranca']))->assertOk()
            ->assertSeeText('192.0.2.52')->assertSeeText('192.0.2.1');
        $this->assertSame(2, $response->viewData('visibleLogs')->total());
        $this->get(route('auditoria.index', ['q' => '192.0.2.42']))->assertOk()
            ->assertViewHas('totalFiltered', 1)->assertSeeText('IP bloqueado · 192.0.2.42');
        $this->assertSame(52, $this->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk()->viewData('visibleLogs')->total());
    }

    public function test_old_company_request_is_distinguished_from_an_individual_server_and_respects_date_filter(): void
    {
        $server = \App\Models\Servidor::factory()->create();
        $key = 'company:'.$server->empresa_id;
        AuditLog::create([
            'empresa_id' => $server->empresa_id, 'action' => 'rpz.version_published',
            'description' => "Nova versão RPZ publicada ($key, revision 386, 100 bytes, 10ms)", 'created_at' => now(),
        ]);
        foreach ([[$key, 304, 17], ['server:'.$server->id, 385, 1]] as [$zone, $revision, $days]) {
            \App\Models\ServerSyncLog::create([
                'servidor_id' => $server->id, 'zone_key' => $zone, 'revision' => $revision,
                'ip_address' => '192.0.2.1', 'dominios_count' => 1, 'created_at' => now()->subDays($days),
            ]);
        }
        $this->actingAs(User::factory()->admin()->create())->get(route('auditoria.index'))->assertOk()
            ->assertSeeTextInOrder(['RPZ publicada', 'Versão 386', 'Aguardando atualização', 'Última consulta · Versão 304'])->assertSeeText(now()->subDays(17)->format('d/m/Y'));
        $this->get(route('auditoria.index', ['data_inicio' => today()->toDateString()]))->assertOk()
            ->assertSeeText('Sem consulta registrada')->assertDontSeeText('Última consulta · Versão 304');
    }

    public function test_recognized_admin_events_are_readable_without_duplicate_details(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Operador']);
        $events = [
            'security.ip_banned' => ['IP 192.0.2.1 bloqueado pelo fail2ban (jail sshd) após tentativas de força bruta', 'IP bloqueado · 192.0.2.1'],
            'security.ip_unbanned' => ['IP 2001:db8::1 desbloqueado pelo fail2ban (jail sshd)', 'IP desbloqueado · 2001:db8::1'],
            'auth.login' => ['Login de operador@example.test', 'Login realizado'],
            'auth.logout' => ['Logout de operador@example.test', 'Sessão encerrada'],
            'auth.login_failed' => ['Tentativa de login falhou para conta@example.test', 'Conta informada · conta@example.test'],
            'user.created' => ['Usuário novo@example.test criado (papel admin)', 'Usuário criado · novo@example.test'],
            'user.password_reset' => ['Senha de cliente@example.test redefinida pelo admin', 'Senha redefinida · cliente@example.test'],
            'anatel.import.completed' => ['Importação ANATEL aprovada: 1465 novos', 'Importação ANATEL aprovada · 1.465 novos domínios'],
            'health.disk_low' => ['Disco do servidor em 85% de uso (limite de alerta: 85%)', 'Disco com 85% de uso'],
            'rpz.notify.unconfirmed' => ['NOTIFY company:11 serial 385 para 2001:db8::11: unconfirmed (3 tentativa(s)); No matching NOTIFY response', 'Aviso de atualização sem confirmação'],
            'rpz.build_failed' => ['Candidato descartado por ficar obsoleto durante o build (server:9)', 'Nova geração solicitada'],
            'lista.externa.sync' => ['Lista externa "Ameaças Gerais" sincronizada: 125133 ativos no feed, 0 novos, 0 desativados', 'Ameaças Gerais · Sem alterações'],
            'lista.externa.sync_falhou' => ['Sincronização da lista externa "Phishing e Golpes" falhou: feed retornou apenas 0 domínios (mínimo esperado 100) — abortando para não esvaziar a lista por engano', 'Phishing e Golpes · Sincronização interrompida'],
            'unbound.release.security' => ['Release "release-1.26.3" do Unbound saiu e o changelog menciona CVE (aprox. 22 identificador(es)). Revise e atualize manualmente a página /unbound-seguranca se aplicável.', 'Unbound 1.26.3 · Alerta de segurança'],
        ];
        foreach ($events as $action => [$description]) {
            AuditLog::create([
                'user_id' => in_array($action, ['auth.login', 'auth.logout', 'user.created', 'user.password_reset', 'anatel.import.completed']) ? $admin->id : null,
                'action' => $action, 'description' => $description, 'created_at' => now(),
                'ip_address' => '192.0.2.24',
            ]);
        }
        $response = $this->actingAs($admin)->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk()
            ->assertDontSee('<details class="audit-details"', false)
            ->assertDontSeeText('Sem usuário identificado')->assertDontSeeText('No matching NOTIFY response')
            ->assertSeeText('Por Operador')->assertSeeText('125.133 ativos')->assertSeeText('3 tentativas')
            ->assertSeeText('0 domínios recebidos')->assertSeeText('Mínimo de 100')->assertSeeText('Lista anterior mantida')
            ->assertSeeText('22 menções a CVEs nas notas da versão')->assertSee(route('servidores.unbound-seguranca'))
            ->assertSeeText('SSH')->assertSeeText('Servidor #9')->assertSeeText('Administrador');
        foreach ($events as [$original, $label]) {
            $response->assertSeeText($label)->assertDontSeeText($original);
        }
        $this->get(route('auditoria.index', ['q' => 'operador@example.test']))->assertOk()->assertViewHas('totalFiltered', 2);
        $this->assertDatabaseCount('audit_logs', count($events));
        $this->assertNull((new AuditLog(['action' => 'rpz.build_failed', 'description' => 'Falha ao publicar']))->adminSummary(null, null));
        $stopped = new AuditLog(['action' => 'rpz.build_failed', 'description' => 'Falha ao gerar/validar artefato RPZ (company:11): The process has been signaled with signal "9".']);
        $this->assertSame(['Validação da RPZ interrompida', [null, 'Processo encerrado pelo sistema (sinal 9)']], $stopped->adminSummary(null, null));
        $failure = new AuditLog(['action' => 'lista.externa.sync_falhou', 'description' => 'Sincronização da lista externa "Teste" falhou: feed respondeu com status 502']);
        $this->assertSame(['Teste · Falha na sincronização', ['feed respondeu com status 502']], $failure->adminSummary(null, null));
        $disk = new AuditLog(['action' => 'health.disk_low', 'description' => 'Disco em 85,1% de uso. 14,6 GiB livres de 98,2 GiB. Alerta a partir de 85%.']);
        $this->assertSame('Disco com 85,1% de uso', $disk->adminSummary(null, null)[0]);
    }

    public function test_stream_preserves_metrics_labels_raw_actions_and_searchable_metadata(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin']);
        $empresa = Empresa::factory()->create(['nome' => 'Empresa teste']);
        $labels = [
            'auth.login' => 'Login realizado',
            'auth.logout' => 'Sessão encerrada',
            'user.password_reset' => 'Senha de usuário redefinida por um admin',
            'rpz.endpoint.downloaded' => 'Servidor consultou a lista RPZ',
            'health.ok' => 'Verificação do sistema: tudo normal',
            'custom.action_name' => 'Custom action name',
            'auth.login_failed' => 'Falha de login',
            'sugestao.created' => 'Sugestão de domínio recebida',
        ];
        foreach ($labels as $action => $label) {
            AuditLog::create([
                'user_id' => $admin->id, 'empresa_id' => $empresa->id,
                'action' => $action, 'description' => 'Evento de teste', 'target_type' => 'empresa', 'target_id' => 11,
                'ip_address' => '198.51.100.100', 'created_at' => now(),
            ]);
        }

        $response = $this->actingAs($admin)->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk();
        foreach (['Eventos encontrados', 'Eventos recentes (24h)', 'Falhas de autenticação', 'Ações sensíveis', 'Severidade', 'Categoria'] as $text) {
            $response->assertSeeText($text);
        }
        $response->assertDontSee('Audit log')
            ->assertDontSee('<table', false)->assertSee('<ul class="audit-stream"', false)
            ->assertSee('Nenhum evento corresponde à busca.')
            ->assertViewHas('totalFiltered', 8)->assertViewHas('recentCount', 8)
            ->assertViewHas('authFailureCount', 1)->assertViewHas('destructiveCount', 1);
        foreach ($labels as $action => $label) {
            $response->assertSee('title="'.$action.'"', false)->assertSeeText($label);
            $this->assertDatabaseHas('audit_logs', ['action' => $action]);
        }
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $events = (new \DOMXPath($dom))->query('//li[@data-audit-search]');
        $this->assertCount(8, $events);
        $xpath = new \DOMXPath($dom);
        $login = $xpath->query('//li[@data-audit-search][.//strong[@title="auth.login"]]')[0];
        $this->assertStringContainsString('audit-severity-info', $login->getAttribute('class'));
        $this->assertStringContainsString('Severidade: Info', $login->textContent);
        foreach ($events as $event) {
            $search = $event->getAttribute('data-audit-search');
            foreach (['admin', 'empresa #11', 'empresa teste', '198.51.100.100', now()->format('d/m/Y')] as $term) {
                $this->assertStringContainsString($term, $search);
            }
            $this->assertSame(mb_strtolower($search), $search);
            $this->assertStringContainsString('Severidade:', $event->textContent);
        }
        foreach (['Alto', 'Médio', 'Info', 'Baixo'] as $severity) {
            $response->assertSee('Severidade: '.$severity);
        }
        $this->assertSame(2, substr_count($response->getContent(), ' audit-event-routine"'));
        $this->assertDatabaseCount('audit_logs', 8);
    }

    public function test_events_beyond_page_size_are_paginated_without_query_growth(): void
    {
        $admin = User::factory()->admin()->create();
        $actors = User::factory()->count(3)->create();
        $empresas = Empresa::factory()->count(3)->create();
        $addLogs = function (int $count) use ($actors, $empresas): void {
            foreach (range(1, $count) as $index) {
                AuditLog::create([
                    'user_id' => $actors[$index % 3]->id, 'empresa_id' => $empresas[$index % 3]->id,
                    'action' => 'custom.pagination_test', 'description' => 'Evento de teste', 'created_at' => now(),
                ]);
            }
        };
        $addLogs(3);
        $this->actingAs($admin)->get(route('auditoria.index'))->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('auditoria.index'))->assertOk();
        $smallQueryCount = count(DB::getQueryLog());
        $addLogs(202);
        DB::flushQueryLog();
        $response = $this->get(route('auditoria.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame($smallQueryCount, count($queries));
        $this->assertCount(1, array_filter($queries, fn ($query) => str_contains($query['query'], 'from "audit_logs"')));
        $logs = $response->viewData('visibleLogs');
        $this->assertSame(50, $logs->count(), 'A primeira página deve trazer 50 eventos.');
        $this->assertSame(205, $logs->total(), 'O total deve refletir todos os eventos que batem com os filtros, não um corte fixo.');
        $this->assertSame(range(205, 156), $logs->pluck('id')->all());
        foreach ($logs as $log) {
            $this->assertTrue($log->relationLoaded('user'));
            $this->assertTrue($log->relationLoaded('empresa'));
        }
        $this->assertSame(50, substr_count($response->getContent(), '<li class="audit-event '));
        $response->assertViewHas('totalFiltered', 205);
        $this->assertDatabaseCount('audit_logs', 205);

        // Página 2 deve trazer o restante.
        $page2 = $this->get(route('auditoria.index', ['page' => 2]))->assertOk();
        $this->assertSame(range(155, 106), $page2->viewData('visibleLogs')->pluck('id')->all());
    }

    public function test_backend_filters_and_empty_state_remain_available(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['auth.login', 'auth.login_failed', 'health.ok'] as $action) {
            AuditLog::create(['action' => $action, 'description' => 'Evento de teste', 'created_at' => now()]);
        }
        $this->actingAs($admin)->get(route('auditoria.index', ['q' => 'auth', 'bucket' => 'danger']))
            ->assertOk()->assertViewHas('totalFiltered', 1)->assertSeeText('Falha de login')
            ->assertDontSee('title="auth.login"', false)
            ->assertSee('name="q"', false)->assertSee('name="bucket"', false)->assertSeeText('Aplicar');
        $this->get(route('auditoria.index', ['q' => 'inexistente']))->assertOk()
            ->assertSeeText('Nenhum evento encontrado')->assertDontSee('<ul class="audit-stream"', false);
    }

    public function test_category_filter_narrows_results_at_the_database_level(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create(['action' => 'anatel.import.completed', 'description' => 'Evento ANATEL', 'created_at' => now()]);
        AuditLog::create(['action' => 'servidor.created', 'description' => 'Evento servidor', 'created_at' => now()]);

        $response = $this->actingAs($admin)->get(route('auditoria.index', ['categoria' => 'anatel']))->assertOk();

        $response->assertViewHas('totalFiltered', 1)->assertSeeText('Importação de PDF/planilha ANATEL concluída');
        $response->assertDontSeeText('Servidor criado');
    }

    public function test_user_filter_including_system_events(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create(['user_id' => $admin->id, 'action' => 'auth.login', 'description' => 'Login', 'created_at' => now()]);
        AuditLog::create(['user_id' => null, 'action' => 'health.ok', 'description' => 'Automático', 'created_at' => now()]);

        $this->actingAs($admin)->get(route('auditoria.index', ['usuario' => 'sistema', 'ocultar_rotina' => '0']))
            ->assertOk()->assertViewHas('totalFiltered', 1)->assertSeeText('Sistema (automático)');
    }

    public function test_date_range_filter(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create(['action' => 'auth.login', 'description' => 'Antigo', 'created_at' => now()->subDays(10)]);
        AuditLog::create(['action' => 'auth.login', 'description' => 'Recente', 'created_at' => now()]);

        $this->actingAs($admin)->get(route('auditoria.index', ['data_inicio' => now()->subDay()->toDateString()]))
            ->assertOk()->assertViewHas('totalFiltered', 1)->assertSeeText('Recente');
    }

    public function test_audit_route_remains_protected_for_guests_and_clients(): void
    {
        $route = app('router')->getRoutes()->getByName('auditoria.index');
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('admin', $route->gatherMiddleware());
        $this->get(route('auditoria.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->cliente()->create())->get(route('auditoria.index'))->assertForbidden();
    }
    public function test_manual_domain_event_shows_list_name_and_does_not_invent_an_automatic_actor(): void
    {
        $admin = User::factory()->admin()->create();
        $list = \App\Models\Lista::factory()->create(['nome' => 'Segurança manual']);
        AuditLog::create(['action' => 'dominio.created', 'target_type' => 'lista', 'target_id' => $list->id,
            'description' => 'Bloqueio manual autorizado: malware.example', 'created_at' => now()]);
        $this->actingAs($admin)->get(route('auditoria.index', ['categoria' => 'dominio']))
            ->assertOk()->assertViewHas('totalFiltered', 1)
            ->assertSeeText('Domínio adicionado ao bloqueio')->assertSeeText('Segurança manual')
            ->assertSeeText('Sem usuário identificado')->assertDontSeeText('Ver detalhes')
            ->assertSeeText('Bloqueio manual autorizado: malware.example')
            ->assertDontSee('Endpoints (RPZ / Mikrotik)');
    }

    public function test_server_event_identifies_server_company_and_authenticated_actor(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Operador de teste']);
        $company = Empresa::factory()->create(['nome' => 'Provedor de teste']);
        $server = \App\Models\Servidor::factory()->for($company)->create(['nome' => 'DNS de teste']);
        AuditLog::create(['action' => 'servidor.lista_vinculada', 'target_type' => 'servidor', 'target_id' => $server->id,
            'description' => 'Lista de teste vinculada ao servidor', 'empresa_id' => $company->id, 'user_id' => $admin->id, 'created_at' => now()]);
        $this->actingAs($admin)->get(route('auditoria.index'))->assertOk()
            ->assertSeeText('Lista vinculada ao servidor')->assertSeeText('Operador de teste')
            ->assertSeeText('DNS de teste')->assertSeeText('Empresa: Provedor de teste');
    }

    public function test_routine_events_are_hidden_by_default_and_shown_when_requested(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create(['user_id' => $admin->id, 'action' => 'auth.login', 'description' => 'Login', 'created_at' => now()]);
        AuditLog::create(['user_id' => null, 'action' => 'health.ok', 'description' => 'Automático', 'created_at' => now()]);
        AuditLog::create(['user_id' => null, 'action' => 'rpz.endpoint.downloaded', 'description' => 'Sync', 'created_at' => now()]);
        AuditLog::create(['user_id' => null, 'action' => 'backup.r2_uploaded', 'description' => 'Backup', 'created_at' => now()]);

        $default = $this->actingAs($admin)->get(route('auditoria.index'))->assertOk();
        $default->assertViewHas('totalFiltered', 1)->assertViewHas('ocultarRotina', true)
            ->assertSeeText('Login realizado')
            ->assertDontSeeText('Verificação do sistema: tudo normal')
            ->assertDontSeeText('Servidor consultou a lista RPZ')
            ->assertDontSeeText('Backup enviado');

        $hidden = $this->get(route('auditoria.index', ['ocultar_rotina' => '1']))->assertOk();
        $hidden->assertViewHas('totalFiltered', 1)->assertViewHas('ocultarRotina', true)
            ->assertSeeText('Login realizado')
            ->assertDontSeeText('Verificação do sistema: tudo normal')
            ->assertDontSeeText('Servidor consultou a lista RPZ')
            ->assertDontSeeText('Backup enviado');

        $todos = $this->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk();
        $todos->assertViewHas('totalFiltered', 4)->assertViewHas('ocultarRotina', false)
            ->assertSeeText('Login realizado')
            ->assertSeeText('Verificação do sistema: tudo normal')
            ->assertSeeText('Servidor consultou a lista RPZ')
            ->assertSeeText('Backup enviado');
    }

    public function test_publication_matches_only_consultations_for_this_zone_and_revision_since_publication(): void
    {
        $server = \App\Models\Servidor::factory()->create(['nome' => 'DNS teste']);
        $company = $server->empresa_id;
        $event = AuditLog::create([
            'empresa_id' => $company, 'action' => 'rpz.version_published',
            'description' => "Nova versão RPZ publicada (company:$company, revision 903, 14320201 bytes, 15972ms)",
            'ip_address' => '127.0.0.1', 'created_at' => now()->subMinute(),
        ]);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('auditoria.index'))->assertOk()->assertSeeText('Sem consulta registrada');
        foreach ([
            ["company:$company", 903, '2001:db8::1', now()],
            ["company:$company", 903, '192.0.2.1', now()],
            ["company:$company", 903, '192.0.2.1', now()->subSeconds(15)],
            ["company:$company", 902, '192.0.2.2', now()],
            ["server:$server->id", 903, '192.0.2.3', now()],
            ["company:$company", 903, '192.0.2.4', now()->subDay()],
            ["company:$company", 903, '::1', now()],
        ] as [$key, $revision, $ip, $date]) {
            \App\Models\ServerSyncLog::create([
                'servidor_id' => $server->id, 'zone_key' => $key, 'revision' => $revision,
                'ip_address' => $ip, 'dominios_count' => 1, 'created_at' => $date,
            ]);
        }
        $this->get(route('auditoria.index', ['visao' => 'publicacoes']))->assertOk()
            ->assertSeeText($server->empresa->nome)->assertSeeText('Versão 903')
            ->assertSeeText('2001:db8::1')->assertSeeText('192.0.2.1')
            ->assertDontSee('192.0.2.2')->assertDontSee('192.0.2.3')->assertDontSee('192.0.2.4')
            ->assertDontSee('127.0.0.1')->assertDontSee('14320201')->assertDontSee('15972ms')
            ->assertViewHas('rpzContext', fn ($contexts) => $contexts[$event->id]['requests']->count() === 2);
    }

    public function test_summary_keeps_failures_and_allows_inspecting_legacy_steps_and_requests(): void
    {
        $server = \App\Models\Servidor::factory()->create(['nome' => 'DNS da filial']);
        foreach (['rpz.build_started', 'rpz.build_validated', 'rpz.build_failed', 'rpz.endpoint.downloaded'] as $action) {
            AuditLog::create([
                'action' => $action, 'empresa_id' => $server->empresa_id,
                'description' => "Evento (server:$server->id)", 'created_at' => now(), 'ip_address' => '192.0.2.5',
            ]);
        }
        $this->actingAs(User::factory()->admin()->create())->get(route('auditoria.index'))
            ->assertOk()->assertViewHas('totalFiltered', 2)->assertSeeText('DNS da filial')->assertSee('rpz.build_failed');
        $this->get(route('auditoria.index', ['ocultar_rotina' => '0']))->assertOk()->assertViewHas('totalFiltered', 4);
        $this->get(route('auditoria.index', ['visao' => 'consultas']))->assertOk()
            ->assertViewHas('totalFiltered', 1)->assertSeeText('192.0.2.5');
    }

    public function test_summary_groups_across_pages_while_keeping_independent_versions_and_last_consultation(): void
    {
        $server = \App\Models\Servidor::factory()->create(['nome' => 'DNS Alfa']);
        $company = $server->empresa_id;
        $other = Empresa::factory()->create();
        foreach (range(1, 55) as $version) {
            AuditLog::create([
                'empresa_id' => $company, 'action' => 'rpz.version_published',
                'description' => "Nova versão RPZ publicada (company:$company, revision $version, 100 bytes, 10ms)",
                'created_at' => now()->subMinutes(60 - $version),
            ]);
        }
        foreach ([[$company, "server:$server->id", 100], [$other->id, "company:$other->id", 54]] as [$owner, $key, $version]) {
            AuditLog::create([
                'empresa_id' => $owner, 'action' => 'rpz.version_published',
                'description' => "Nova versão RPZ publicada ($key, revision $version, 100 bytes, 10ms)",
                'created_at' => now(),
            ]);
        }
        \App\Models\ServerSyncLog::create([
            'servidor_id' => $server->id, 'zone_key' => "company:$company", 'revision' => 54,
            'ip_address' => '192.0.2.11', 'dominios_count' => 1, 'created_at' => now()->subMinutes(6)->addSeconds(20),
        ]);
        // Consulta mais recente de outra zona não pode substituir a da empresa.
        \App\Models\ServerSyncLog::create([
            'servidor_id' => $server->id, 'zone_key' => "server:$server->id", 'revision' => 100,
            'ip_address' => '192.0.2.12', 'dominios_count' => 1, 'created_at' => now()->addSecond(),
        ]);
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('auditoria.index'))
            ->assertOk()->assertViewHas('totalFiltered', 56)->assertDontSeeText('DNS Alfa')->assertDontSeeText('Últimas versões')
            ->assertDontSeeText('Zona da empresa')
            ->assertDontSeeText('Versão 100')->assertSeeText('192.0.2.11')->assertDontSeeText('192.0.2.12')
            ->assertSeeText('Aguardando atualização')->assertSeeTextInOrder(['RPZ publicada', 'Versão 55', 'Última consulta · Versão 54']);
        $this->assertSame(2, $response->viewData('visibleLogs')->total());
        $summaries = collect($response->viewData('summaries'))->values();
        $this->assertNull($summaries[0]['last']);
        $this->assertSame('54', $summaries[1]['last']['revision']);
        $this->assertSame('55', $summaries[1]['primary']['revision']);
        \App\Models\ServerSyncLog::create([
            'servidor_id' => $server->id, 'zone_key' => "company:$company", 'revision' => 55,
            'ip_address' => '192.0.2.13', 'dominios_count' => 1, 'created_at' => now(),
        ]);
        $this->get(route('auditoria.index'))->assertOk()->assertSeeText('Versão atual consultada')
            ->assertSeeTextInOrder(['RPZ publicada', 'Versão 55', 'Última consulta · Versão 55'])->assertSeeText('192.0.2.13')
            ->assertDontSeeText('Aguardando atualização');
        $publications = $this->get(route('auditoria.index', ['visao' => 'publicacoes']))->assertOk()
            ->assertSeeText('DNS Alfa')->assertSeeText('Versão 100');
        $this->assertSame(57, $publications->viewData('visibleLogs')->total());
    }
}
