<?php

use App\Services\BotnetRpzPublication;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('health.scheduled')) {
    Schedule::command('health:check')->everyThirtyMinutes()->withoutOverlapping(10);
}

Schedule::command('servidores:limpar-inativos')
    ->dailyAt('03:30')->withoutOverlapping(60);

Schedule::command('unbound:check-release')
    ->weeklyOn(1, '08:00')->withoutOverlapping(60);

// Recover durable dirty markers after failed/lost jobs, including first publication.
Schedule::command('rpz:build --dirty')->everyFiveMinutes()->withoutOverlapping(10);

Schedule::command('anatel:consultar-caixa --isolated')
    ->dailyAt(config('anatel.imap_scan_time'))
    ->when(fn (): bool => config('anatel.imap_list_id') > 0)
    ->withoutOverlapping(10);

Schedule::command('anatel:avisar-publicacao --isolated')
    ->everyFiveMinutes()
    ->when(fn (): bool => config('anatel.publication_notices_enabled'))
    ->withoutOverlapping(10);

Schedule::exec('/usr/bin/python3 '.escapeshellarg(base_path('scripts/update-botnet-rpz.py')).' --output '.escapeshellarg(storage_path('app/botnet-c2.zone')))
    ->everyMinute()
    // Minutos desde a época Unix mantêm o intervalo na virada da hora.
    ->when(fn (): bool => intdiv(now()->getTimestamp(), 60) % BotnetRpzPublication::POLL_MINUTES === 0)
    ->withoutOverlapping(5)
    ->onSuccess(fn () => BotnetRpzPublication::recordPoll(true))
    ->onFailure(fn () => BotnetRpzPublication::recordPoll(false));

require __DIR__.'/botnet-catalog-console.php';

Artisan::command('rpz:limpar-historico {--apply : Arquiva e remove os registros elegíveis}', function (): int {
    $db = \Illuminate\Support\Facades\DB::connection();
    if ($db->getDriverName() !== 'sqlite' || ! is_file($db->getDatabaseName())) {
        $this->error('A limpeza exige um banco SQLite em arquivo.');

        return 1;
    }

    $args = [
        'python3', base_path('scripts/rpz_cleanup.py'), $db->getDatabaseName(),
        \Illuminate\Support\Facades\Storage::disk('local')->path(''),
        env('BACKUP_DIR', '/backups'), now()->format('Y-m-d H:i:s'),
    ];
    if ($this->option('apply')) {
        $args[] = '--apply';
    }
    $result = \Illuminate\Support\Facades\Process::timeout(1200)->run($args);
    if ($result->failed()) {
        $this->error($result->errorOutput());

        return 1;
    }
    $this->line(trim($result->output()));

    return 0;
})->purpose('Simula ou executa a limpeza de zonas órfãs e falhas RPZ antigas');

Schedule::command('rpz:limpar-historico --apply')
    ->timezone('America/Sao_Paulo')->weeklyOn(0, '04:17')->withoutOverlapping(30);
