<?php

namespace Tests\Feature;

use App\Models\Dominio;
use App\Models\Empresa;
use App\Models\Lista;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSourcesPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_botnet_feed_runs_every_forty_minutes_across_hour_boundaries(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->sole(fn ($event) => str_contains((string) $event->command, 'scripts/update-botnet-rpz.py'));
        $start = today()->startOfDay();
        $runs = [];
        for ($minute = 0; $minute < 1440; $minute++) {
            $this->travelTo($start->copy()->addMinutes($minute));
            if ($event->isDue($this->app) && $event->filtersPass($this->app)) {
                $runs[] = $minute;
            }
        }
        $this->travelBack();
        $this->assertCount(36, $runs);
        $this->assertSame(range($runs[0], 1439, 40), $runs);
        $this->actingAs(User::factory()->admin()->create())->get(route('listas.botnet-c2'))
            ->assertOk()->assertSeeText('40 minutos');
    }

    public function test_botnet_catalog_label_does_not_change_its_company_or_display_the_name(): void
    {
        $empresa = Empresa::factory()->create(['nome' => 'Empresa vinculada de teste']);
        Empresa::factory()->create();
        $source = Lista::factory()->create([
            'empresa_id' => $empresa->id, 'nome' => 'botnet.cl — C2',
            'origem' => 'externa', 'fonte_externa' => Lista::BOTNET_C2,
        ]);

        $this->actingAs(User::factory()->admin()->create())->get(route('listas.index'))
            ->assertOk()->assertSeeText('Catálogo · RPZ por IP')->assertDontSeeText($empresa->nome);
        $this->assertSame($empresa->id, $source->fresh()->empresa_id);
    }

    public function test_admin_counts_shared_botnet_source_once_for_six_companies(): void
    {
        foreach (Empresa::factory()->count(6)->create() as $index => $empresa) {
            Lista::factory()->externa(Lista::BOTNET_C2)->create([
                'empresa_id' => $empresa->id,
                'nome' => 'botnet.cl — C2',
                'status' => $index === 0 ? 'active' : 'inactive',
            ]);
        }

        $response = $this->actingAs(User::factory()->admin()->create())->get(route('listas.index'));
        $response->assertOk()->assertSeeText('Todas as empresas')->assertDontSeeText('Catálogo · RPZ por IP')
            ->assertViewHas('cadastradas', 1)->assertViewHas('listasAtivas', 1);
        $this->assertSame(1, $response->viewData('listas')->total());
        $this->assertSame(1, substr_count($response->getContent(), 'botnet.cl — C2'));
        $this->assertSame(6, Lista::where('fonte_externa', Lista::BOTNET_C2)->count());
    }

    public function test_admin_sources_show_latest_updates_first_without_sort_controls(): void
    {
        $admin = User::factory()->admin()->create();
        $zulu = Lista::factory()->create(['nome' => 'Zulu', 'last_sync_at' => now()->subDays(3), 'updated_at' => now()]);
        $alpha = Lista::factory()->create(['nome' => 'Alpha', 'last_sync_at' => null, 'updated_at' => now()->subDays(2)]);
        $beta = Lista::factory()->create(['nome' => 'Beta', 'last_sync_at' => now()->subDay()]);

        $this->actingAs($admin)->get(route('listas.index'))
            ->assertOk()
            ->assertDontSee('Ordenar por')
            ->assertDontSee('name="ordenacao"', false)
            ->assertViewHas('listas', fn ($listas) => $listas->pluck('id')->all() === [$beta->id, $alpha->id, $zulu->id, null]);
    }

    public function test_admin_alphabetical_tiebreaker_is_applied_before_pagination(): void
    {
        $this->freezeTime();
        $admin = User::factory()->admin()->create();
        Lista::factory()->count(21)->sequence(fn ($sequence) => ['nome' => sprintf('Fonte %02d', 20 - $sequence->index)])->create();

        $this->actingAs($admin)->get(route('listas.index'))
            ->assertOk()
            ->assertViewHas('listas', fn ($listas) => $listas->first()->nome === 'Fonte 00'
                && $listas->last()->nome === 'Fonte 19');
    }

    public function test_global_manual_and_anatel_sources_are_maintained_in_house(): void
    {
        Lista::factory()->anatel()->create(['empresa_id' => null]);
        Lista::factory()->create(['origem' => 'manual', 'empresa_id' => null]);
        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('listas.index'))->assertOk();
        $this->assertSame(2, substr_count($response->getContent(), '>Própria</span>'));
        $this->assertSame(2, substr_count($response->getContent(), '>Todas as empresas</td>'));
    }

    public function test_admin_listing_formats_counts_types_dates_and_real_actions(): void
    {
        $admin = User::factory()->admin()->create();
        $empresa = Empresa::factory()->create();
        Lista::factory()->create(['nome' => 'ANATEL', 'origem' => 'anatel', 'empresa_id' => null]);
        $externa = Lista::factory()->externa()->create(['nome' => 'Anatel', 'empresa_id' => null, 'last_sync_at' => now()->subHours(2)]);
        $manual = Lista::factory()->create(['nome' => 'Fonte própria', 'origem' => 'manual', 'empresa_id' => $empresa->id]);
        Dominio::factory()->for($externa)->count(1001)->create();

        $response = $this->actingAs($admin)->get(route('listas.index'));

        $response->assertOk()
            ->assertSee('admin-fontes-table')
            ->assertSee('1.001')
            ->assertSee('há 2 h')
            ->assertSee('Catálogo')
            ->assertSee('Externa')
            ->assertSee('Própria')
            ->assertDontSee('Ver detalhes')
            ->assertDontSee('class="actions-menu-toggle"', false)
            ->assertSee(route('listas.show', $externa))
            ->assertSee(route('listas.botnet-c2'));

        $this->get(route('listas.show', $externa))->assertOk()
            ->assertSee('Histórico')->assertSee('Editar fonte')
            ->assertSee('Pausar sincronização')->assertDontSee('Remover fonte');
        $this->get(route('listas.show', $manual))->assertOk()
            ->assertSee('Remover fonte')->assertSee('value="DELETE"', false);
    }

    public function test_source_detail_uses_limited_preview_and_operational_summary(): void
    {
        $admin = User::factory()->admin()->create();
        $lista = Lista::factory()->externa()->create(['last_sync_at' => now()->subDay()]);
        Dominio::factory()->for($lista)->count(11)->sequence(
            fn ($sequence) => ['dominio' => sprintf('dominio-%02d.example', $sequence->index)]
        )->create();

        $response = $this->actingAs($admin)->get(route('listas.show', $lista));

        $response->assertOk()
            ->assertSee('Resumo operacional')
            ->assertSeeText('11')
            ->assertDontSee('mostrando os primeiros')
            ->assertDontSee('dominio-09.example')
            ->assertDontSee('dominio-10.example')
            ->assertSee('há 1 dia');
    }

    public function test_admin_form_keeps_real_feed_minimum_and_distribution_context(): void
    {
        $admin = User::factory()->admin()->create();
        $lista = Lista::factory()->externa()->create(['empresa_id' => null]);

        $this->actingAs($admin)->get(route('listas.edit', $lista))
            ->assertOk()
            ->assertSee('rows="3"', false)
            ->assertSee('mínimo de 100 domínios')
            ->assertSee('Servidores vinculados')
            ->assertSee('selecione os servidores de cada empresa');
    }

    public function test_client_listing_does_not_receive_admin_sources_scope(): void
    {
        $empresa = Empresa::factory()->create();
        $cliente = User::factory()->cliente()->for($empresa)->create();
        Lista::factory()->for($empresa)->create();

        $this->actingAs($cliente)->get(route('listas.index'))
            ->assertOk()
            ->assertDontSee('admin-fontes-page')
            ->assertDontSee('admin-fontes-table');
    }
}
