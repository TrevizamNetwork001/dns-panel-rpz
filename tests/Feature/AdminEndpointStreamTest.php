<?php

namespace Tests\Feature;

use App\Models\Dominio;
use App\Models\Lista;
use App\Models\Servidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminEndpointStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_stream_formats_real_events_without_changing_source_data(): void
    {
        $admin = User::factory()->admin()->create();
        $server = Servidor::factory()->create();
        $list = Lista::factory()->create(['nome' => 'Fonte 1007']);
        $server->listas()->attach($list);
        Dominio::factory()->for($list)->count(1007)->create(['ativo' => false]);
        $sync = $server->syncLogs()->create(['dominios_count' => 244493, 'ip_address' => '2001:db8::249', 'created_at' => now()]);

        $response = $this->actingAs($admin)->get(route('servidores.show', $server));
        // Rotulos/mensagens atuais (24eefd6/2710250): "Zona consultada" /
        // "Domínios adicionados" / "Domínios removidos", sem IP nem nome do
        // servidor no evento de sync (redundante, ja estamos na pagina dele).
        $response->assertOk()->assertSee('endpoint-event-stream')
            ->assertSee('Domínios adicionados')->assertSee('Domínios removidos')->assertSee('Zona consultada')
            ->assertSee('Fonte 1007')->assertSee('ganhou 1.007 domínios')->assertSee('perdeu 1.007 domínios')
            ->assertSee('Zona consultada — 244.493 domínios')
            ->assertDontSee('Fonte +')->assertDontSee('Fonte -');
        $events = collect($response->viewData('logServidor'));
        $this->assertEqualsCanonicalizing(['sync', 'lista_add', 'lista_remove'], $events->pluck('tipo')->all());
        $this->assertSame('RPZ solicitada — 244493 domínio(s)', $events->firstWhere('tipo', 'sync')['detalhe']);
        $this->assertSame(244493, $sync->fresh()->dominios_count);
        $this->assertSame(1007, $list->dominios()->where('ativo', false)->count());
    }

    public function test_stream_preserves_eighty_event_limit_order_and_constant_query_count(): void
    {
        $admin = User::factory()->admin()->create();
        $server = Servidor::factory()->create(['created_at' => now()->subDays(5)]);
        $server->listas()->attach(Lista::factory()->create());
        $this->actingAs($admin);
        // Aquece o cache do indicador de saude (rodape do layout, 5 min) antes
        // de medir -- senao a 1a chamada tem 1 query a mais so por causa do
        // cache frio, o que nao e crescimento real ligado aos dados do teste.
        $this->get(route('servidores.show', $server))->assertOk();
        DB::enableQueryLog();
        $this->get(route('servidores.show', $server))->assertOk();
        $baseline = count(DB::getQueryLog());
        DB::disableQueryLog();
        $server->listas()->attach(Lista::factory()->count(10)->create());
        foreach (range(1, 85) as $i) {
            $server->syncLogs()->create(['dominios_count' => $i, 'created_at' => now()->subMinutes($i)]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get(route('servidores.show', $server));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertOk();
        $this->assertSame($baseline, $queries, 'Mais fontes e eventos não devem adicionar queries.');
        preg_match('/<div class="panel endpoint-history-card">(.*?)<dialog id="endpoint-history"/s', $response->getContent(), $recent);
        $this->assertSame(5, substr_count($recent[1], '<li class="endpoint-event '));
        $this->assertSame(85, substr_count($response->getContent(), '<li class="endpoint-event '));
        $events = $response->viewData('logServidor');
        $this->assertCount(80, $events);
        $this->assertSame('RPZ solicitada — 1 domínio(s)', $events[0]['detalhe']);
        $this->assertSame('RPZ solicitada — 80 domínio(s)', $events[79]['detalhe']);
    }

    public function test_event_limit_preserves_the_full_day_of_the_last_visible_batch(): void
    {
        $this->freezeSecond();
        $day = today()->subDays(2);
        $server = Servidor::factory()->create(['created_at' => $day->copy()->subDay()]);
        $list = Lista::factory()->create();
        $server->listas()->attach($list, ['created_at' => $day->copy()->setTime(7, 0)]);
        foreach ([6, 8, 20] as $hour) {
            $time = $day->copy()->setTime($hour, 0);
            Dominio::factory()->for($list)->inativo()->create(['created_at' => $time, 'updated_at' => $time]);
        }

        // O 80º evento é ao meio-dia. Somar também às 8h, mas não antes do vínculo.
        foreach (range(0, 79) as $minute) {
            $server->syncLogs()->create([
                'dominios_count' => 2,
                'created_at' => $day->copy()->setTime(12, 0)->addMinutes($minute),
            ]);
        }

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('servidores.show', $server))->assertOk();
        $events = collect($response->viewData('logServidor'));
        $this->assertCount(80, $events);
        $this->assertStringContainsString('ganhou 2 domínio(s)', $events->firstWhere('tipo', 'lista_add')['detalhe']);
        $this->assertStringContainsString('perdeu 2 domínio(s)', $events->firstWhere('tipo', 'lista_remove')['detalhe']);
    }

    public function test_client_has_recent_history_and_admin_has_no_legacy_panel(): void
    {
        $server = Servidor::factory()->create();
        $client = User::factory()->cliente($server->empresa)->create();
        $server->syncLogs()->create(['dominios_count' => 244493, 'created_at' => now()]);
        $this->actingAs($client)->get(route('servidores.show', $server))->assertOk()
            ->assertSee('endpoint-event-stream')
            ->assertSee('Histórico recente')->assertSee('244.493 domínios')
            ->assertSee('Cole este bloco no');
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->get(route('servidores.show', $server));
        $response->assertOk()->assertSee('Status cadastral')->assertSee('Estado operacional');
        $response->assertDontSee('legacy-token-access')->assertDontSee('Acesso legado por token');
        $this->assertSame(1, substr_count($response->getContent(), 'Última consulta'));
    }
}
