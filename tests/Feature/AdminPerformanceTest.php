<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Lista;
use App\Models\Servidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sources_use_one_grouped_import_query_before_pagination(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->admin()->create();
        $fontes = Lista::factory()->anatel()->count(25)->sequence(
            fn ($sequence) => ['nome' => 'ANATEL '.$sequence->index]
        )->create();

        foreach (['completed' => 3, 'failed' => 1] as $status => $days) {
            $fontes->last()->anatelImports()->create([
                'original_filename' => 'teste.pdf', 'storage_path' => 'teste.pdf',
                'sha256' => hash('sha256', $status), 'size_bytes' => 1,
                'status' => $status, 'finished_at' => now()->subDays($days),
            ]);
        }

        DB::enableQueryLog();
        $response = $this->actingAs($admin)->get(route('listas.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, array_filter($queries, fn ($q) => str_contains($q['query'], 'anatel_imports')));
        $this->assertTrue($response->viewData('listas')->first()->is($fontes->last()));
        $datas = $response->viewData('datas');
        $this->assertNull($datas[$fontes->first()->id]);
        $this->assertTrue($datas[$fontes->last()->id]->equalTo(now()->subDays(3)));
    }

    public function test_dashboard_keeps_consultation_and_registration_counts_separate(): void
    {
        $this->freezeSecond();
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertOk()->assertViewHas('totalServidoresTotal', 0)->assertViewHas('totalEmpresas', 0);

        $empresa = Empresa::factory()->create();
        Servidor::factory()->for($empresa)->create(['last_synced_at' => now()]);
        Servidor::factory()->for($empresa)->create(['last_synced_at' => now()->subDays(2)]);
        Servidor::factory()->for($empresa)->inactive()->create(['last_synced_at' => null]);
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('totalServidoresTotal', 3)->assertViewHas('totalServidoresAtivos', 2)
            ->assertViewHas('servidoresAtencao', 1)
            ->assertViewHas('resumoEndpoints', ['normal' => 1, 'atencao' => 1, 'sem_consulta' => 1]);
    }
}
