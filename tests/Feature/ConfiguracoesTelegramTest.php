<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Setting;
use App\Models\User;
use App\Services\TelegramNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfiguracoesTelegramTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_configuracoes_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('configuracoes.index'))
            ->assertOk()
            ->assertSee('Instalação')
            ->assertSee('Proteções da aplicação')
            ->assertSee('Fontes gerenciadas')
            ->assertDontSee('Nada configurado aqui ainda.');
    }

    public function test_cliente_cannot_view_configuracoes_page(): void
    {
        $empresa = Empresa::factory()->create();
        $cliente = User::factory()->cliente($empresa)->create();

        $this->actingAs($cliente)->get(route('configuracoes.index'))->assertStatus(403);
    }

    public function test_admin_can_save_telegram_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('configuracoes.telegram.update'), [
            'ativo' => '1',
            'bot_token' => 'meu-token-secreto',
            'chat_id' => '-1001234',
            'thread_id' => '99',
        ])->assertRedirect();

        $this->assertSame('meu-token-secreto', Setting::getEncrypted('telegram_bot_token'));
        $this->assertSame('-1001234', Setting::get('telegram_chat_id'));
        $this->assertSame('99', Setting::get('telegram_thread_id'));
        $this->assertSame('1', Setting::get('telegram_ativo'));
    }

    public function test_saving_without_new_token_keeps_the_existing_one(): void
    {
        $admin = User::factory()->admin()->create();
        Setting::set('telegram_bot_token', 'token-ja-salvo');

        $this->actingAs($admin)->put(route('configuracoes.telegram.update'), [
            'ativo' => '1',
            'chat_id' => '-1009999',
        ]);

        $this->assertSame('token-ja-salvo', Setting::get('telegram_bot_token'));
    }

    public function test_unchecking_ativo_pauses_notifications(): void
    {
        $admin = User::factory()->admin()->create();
        Setting::set('telegram_ativo', '1');

        $this->actingAs($admin)->put(route('configuracoes.telegram.update'), [
            'chat_id' => '-1009999',
        ]);

        $this->assertSame('0', Setting::get('telegram_ativo'));
    }

    public function test_test_button_sends_a_message_when_configured(): void
    {
        $admin = User::factory()->admin()->create();
        Setting::set('telegram_ativo', '1');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $this->actingAs($admin)->post(route('configuracoes.telegram.test'))->assertRedirect();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org/botfake-token/sendMessage'));
    }

    public function test_paused_notification_does_not_send_on_cadastro(): void
    {
        Setting::set('telegram_ativo', '0');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');

        Http::fake();

        $this->post(route('register.store'), [
            'empresa_nome' => 'Provedor Pausado',
            'responsavel_nome' => 'Fulano',
            'email' => 'fulano@pausado.example',
            'password' => 'SenhaForte123!',
            'password_confirmation' => 'SenhaForte123!',
        ])->assertRedirect(route('dashboard'));

        Http::assertNothingSent();
    }

    public function test_health_problems_send_a_single_telegram_alert(): void
    {
        Setting::set('telegram_ativo', '1');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $sent = app(TelegramNotifier::class)->notifyHealthProblems([
            ['action' => 'health.disk_low', 'description' => 'Disco em 90% de uso'],
            ['action' => 'health.site_down', 'description' => 'Site indisponível'],
        ]);

        $this->assertTrue($sent);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Disco em 90% de uso')
            && str_contains($request['text'], 'Site indisponível'));
    }

    public function test_site_recovery_uses_brasilia_time_and_omits_unrelated_disk_usage(): void
    {
        Setting::set('telegram_ativo', '1');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');
        config(['health.url' => 'https://example.test/up']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 04:01:00 UTC'));

        app(TelegramNotifier::class)->notifyHealthRecovered(
            'Disco em 23,6% de uso.',
            ['health.site_down'],
            new \DateTimeImmutable('2026-12-30 03:31:00 UTC'),
        );

        Http::assertSent(fn ($request) => str_contains($request['text'], 'example.test')
            && str_contains($request['text'], 'site voltou a responder')
            && str_contains($request['text'], '30/12/2026 00:31')
            && str_contains($request['text'], '30/12/2026 01:01')
            && str_contains($request['text'], 'Horário de Brasília')
            && ! str_contains($request['text'], 'Disco'));
    }

    public function test_health_filters_transient_failures_duplicates_and_unannounced_recoveries(): void
    {
        Setting::set('telegram_ativo', '1');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'example.test'], $key);
        $path = tempnam(sys_get_temp_dir(), 'health-test-');
        openssl_x509_export_to_file(openssl_csr_sign($csr, null, $key, 90), $path);
        config(['health.url' => 'https://example.test/up', 'health.certificate_path' => $path, 'health.disk_path' => sys_get_temp_dir()]);
        $site = Http::sequence();
        foreach ([503, 200, 503, 503, 503, 503, 503, 503, 200, 200, 503, 503, 503, 200] as $status) {
            $site->push('', $status);
        }
        Http::fake([
            'example.test/*' => $site,
            'api.telegram.org/*' => Http::sequence()->push(['ok' => true])->push(['ok' => true])->push(['ok' => false], 500),
        ]);
        \Illuminate\Support\Sleep::fake();
        try {
            foreach ([0, 1, 1, 0, 0, 1, 0] as $exit) {
                $this->artisan('health:check')->assertExitCode($exit);
            }
            $posts = Http::recorded(fn ($request) => $request->method() === 'POST')->values();
            $this->assertCount(3, $posts);
            $this->assertStringContainsString('normalizado', $posts[1][0]['text']);
            $this->assertTrue($site->isEmpty());
        } finally {
            \Illuminate\Support\Sleep::fake(false);
            unlink($path);
        }
    }

    public function test_reboot_during_startup_is_audited_once_and_retried_until_accepted(): void
    {
        Setting::set('telegram_ativo', '1');
        Setting::set('telegram_bot_token', 'fake-token');
        Setting::set('telegram_chat_id', '-1001234');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 03:31:00 UTC'));
        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => false], 500)->push(['ok' => true])]);
        $command = new class extends \App\Console\Commands\HealthCheck
        {
            public string $id;

            protected function uptimeSeconds(): int
            {
                return 120;
            }

            protected function bootId(): string
            {
                return $this->id;
            }
        };
        $command->setLaravel($this->app);
        foreach (['first', 'first', 'second', 'second', 'second'] as $index => $id) {
            $command->id = $id;
            $command->run(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput());
            Http::assertSentCount([0, 0, 1, 2, 2][$index]);
        }
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'server.reboot')->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'health.ok']);
        Http::assertSent(fn ($request) => str_contains($request['text'], '30/12/2026 00:29')
            && str_contains($request['text'], '0h 02min 00s'));
    }
}
