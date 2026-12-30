<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfiguracoesR2Test extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_backup_tab(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('configuracoes.index'))
            ->assertOk()
            ->assertSee('Backup externo (Cloudflare R2)');
    }

    public function test_cliente_cannot_reach_r2_routes(): void
    {
        $empresa = Empresa::factory()->create();
        $cliente = User::factory()->cliente($empresa)->create();

        $this->actingAs($cliente)->put(route('configuracoes.r2.update'), ['ativo' => '1'])->assertStatus(403);
        $this->actingAs($cliente)->post(route('configuracoes.r2.test'))->assertStatus(403);
        $this->actingAs($cliente)->post(route('configuracoes.r2.storage'))->assertStatus(403);
        $this->actingAs($cliente)->post(route('configuracoes.backup.run'))->assertStatus(403);
    }

    public function test_full_drive_destination_is_shown_without_partial_r2_controls(): void
    {
        $admin = User::factory()->admin()->create();
        Setting::set('backup_destination', 'google_drive_full');

        $this->actingAs($admin)->get(route('configuracoes.index'))
            ->assertOk()
            ->assertSee('Backup completo (Google Drive)')
            ->assertSee('imagens Docker')
            ->assertDontSee('Backup externo (Cloudflare R2)')
            ->assertDontSee('settings-r2-save');
    }

    public function test_admin_can_save_r2_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('configuracoes.r2.update'), [
            'ativo' => '1',
            'account_id' => 'conta-123',
            'bucket' => 'dns-panel-rpz-backups',
            'access_key_id' => 'chave-acesso',
            'secret_access_key' => 'chave-secreta',
            'keep_days' => '45',
        ])->assertRedirect(route('configuracoes.index', ['aba' => 'backup', 'expandir' => 'r2']));

        $this->assertSame('45', Setting::get('r2_keep_days'));

        $this->assertSame('1', Setting::get('r2_ativo'));
        $this->assertSame('conta-123', Setting::get('r2_account_id'));
        $this->assertSame('dns-panel-rpz-backups', Setting::get('r2_bucket'));
        $this->assertSame('chave-acesso', Setting::getEncrypted('r2_access_key_id'));
        $this->assertSame('chave-secreta', Setting::getEncrypted('r2_secret_access_key'));
    }

    public function test_saving_without_new_keys_preserves_existing_ones(): void
    {
        $admin = User::factory()->admin()->create();
        Setting::set('r2_access_key_id', 'chave-ja-salva');
        Setting::set('r2_secret_access_key', 'secreta-ja-salva');

        $this->actingAs($admin)->put(route('configuracoes.r2.update'), [
            'ativo' => '1',
            'account_id' => 'conta-123',
            'bucket' => 'meu-bucket',
        ]);

        $this->assertSame('chave-ja-salva', Setting::get('r2_access_key_id'));
        $this->assertSame('secreta-ja-salva', Setting::get('r2_secret_access_key'));
    }

    public function test_test_connection_fails_gracefully_when_not_configured(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('configuracoes.r2.test'))
            ->assertRedirect(route('configuracoes.index', ['aba' => 'backup', 'expandir' => 'r2']))
            ->assertSessionHas('error');
    }

    public function test_storage_query_reopens_backup_and_displays_results(): void
    {
        $usage = ['bytes' => 121_000_000, 'free_tier_remaining_bytes' => 9_879_000_000,
            'warning' => false, 'objects' => 3, 'checked_at' => now()->toIso8601String(), 'erro' => null];
        $this->mock(\App\Services\R2BackupUploader::class, function ($mock) use ($usage) {
            $mock->shouldReceive('storageUsage')->once()->andReturn($usage);
            $mock->shouldReceive('config')->andReturn(['ativo' => false, 'account_id' => '', 'bucket' => '',
                'access_key_id' => '', 'secret_access_key' => '', 'keep_days' => 30]);
        });
        $url = route('configuracoes.index', ['aba' => 'backup', 'expandir' => 'r2']);
        $this->actingAs(User::factory()->admin()->create())->post(route('configuracoes.r2.storage'))
            ->assertRedirect($url)->assertSessionHas('r2_usage');
        $this->get($url)->assertOk()->assertSee('settings-fold" open', false)
            ->assertSee('1,21%')->assertSee('9,879')->assertSee('0,121');
    }

    public function test_cached_threshold_warns_on_general_and_backup_without_opening_the_form(): void
    {
        $usage = ['bytes' => 7_000_000_000, 'free_tier_remaining_bytes' => 3_000_000_000,
            'warning' => true, 'objects' => 5, 'checked_at' => now()->toIso8601String()];
        $this->actingAs(User::factory()->admin()->create())->withSession(['r2_usage' => $usage])
            ->get(route('configuracoes.index'))->assertOk()
            ->assertSee('Alerta de uso no R2')->assertSee('70,00% de 10 GB')
            ->assertSee('atingiu 70% ou mais')->assertDontSee('settings-fold" open', false);
    }

    public function test_manual_backup_button_queues_the_backup_without_waiting_for_the_http_timeout(): void
    {
        $admin = User::factory()->admin()->create();

        \Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($admin)->post(route('configuracoes.backup.run'))
            ->assertRedirect(route('configuracoes.index', ['aba' => 'backup', 'expandir' => 'r2']))
            ->assertSessionHas('status');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RunDatabaseBackup::class);

        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.manual_triggered']);
    }
}
