<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Lista;
use App\Services\BotnetRpzPublication;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BotnetSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandbox = sys_get_temp_dir().'/botnet-test-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->sandbox.'/logs');
        File::ensureDirectoryExists($this->sandbox.'/app');
        $this->app->useStoragePath($this->sandbox);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    public function test_catalog_provisions_missing_companies_without_changing_existing_lists(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => $event->description === 'rpz:botnet-catalog-sync');
        $existing = Empresa::factory()->create();
        $this->assertFalse($event->filtersPass($this->app));
        File::put(BotnetRpzPublication::path(), "32.1.2.0.192.rpz-ip IN CNAME .\n");
        $this->assertTrue($event->filtersPass($this->app));
        $event->run($this->app);
        $original = $existing->listas()->sole();
        $original->update(['status' => 'inactive']);
        $new = Empresa::factory()->create();
        $event->run($this->app);
        $event->run($this->app);
        $this->assertTrue($existing->listas()->sole()->is($original));
        $this->assertSame('inactive', $original->fresh()->status);
        $source = $new->listas()->sole();
        $this->assertSame(Lista::BOTNET_C2, $source->fonte_externa);
        $this->assertSame('active', $source->status);
        $this->assertFalse($source->servidores()->exists());
    }

    public function test_poll_callbacks_retain_only_last_day_and_preserve_unrelated_files(): void
    {
        $download = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => str_contains((string) $event->command, 'scripts/update-botnet-rpz.py'));
        $this->freezeTime();
        $start = now()->timestamp;
        File::put(storage_path('logs/security.log'), 'preservar');
        File::put(BotnetRpzPublication::path(), '; change 123 1 0');
        $download->finish($this->app, 0);
        $this->travel(40)->minutes();
        $download->finish($this->app, 1);
        $this->travel(1400)->minutes();
        $download->finish($this->app, 0);

        $this->assertSame([
            ['timestamp' => $start + 2400, 'success' => false],
            ['timestamp' => $start + 86400, 'success' => true],
        ], File::json(storage_path('logs/botnet-c2.json')));
        $this->assertSame('preservar', File::get(storage_path('logs/security.log')));
        $this->assertSame('; change 123 1 0', File::get(BotnetRpzPublication::path()));
    }

    public function test_refresh_runs_only_for_pending_rules_and_retries_until_processed(): void
    {
        $refresh = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => str_contains((string) $event->command, 'rpz:botnet-refresh'));
        $this->assertFalse($refresh->filtersPass($this->app));
        $rule = "32.1.2.0.192.rpz-ip IN CNAME .\n";
        File::put(BotnetRpzPublication::path(), $rule);
        $this->assertTrue($refresh->filtersPass($this->app));
        $this->assertTrue($refresh->filtersPass($this->app));
        $this->artisan('rpz:botnet-refresh')->assertSuccessful();
        $this->assertFalse($refresh->filtersPass($this->app));
        File::put(BotnetRpzPublication::path(), "; change 123 1 0\n".$rule);
        $this->assertFalse($refresh->filtersPass($this->app));
        File::append(BotnetRpzPublication::path(), "32.2.2.0.192.rpz-ip IN CNAME .\n");
        $this->assertTrue($refresh->filtersPass($this->app));
    }
}
