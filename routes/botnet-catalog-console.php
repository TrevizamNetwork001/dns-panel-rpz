<?php

use App\Models\Empresa;
use App\Models\Lista;
use App\Services\BotnetRpzPublication;
use App\Services\RpzDirtyMarker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Artisan::command('rpz:botnet-catalog {empresa}', function (): void {
    $empresa = Empresa::findOrFail($this->argument('empresa'));
    BotnetRpzPublication::rules();

    $lista = Lista::firstOrCreate([
        'empresa_id' => $empresa->id,
        'fonte_externa' => Lista::BOTNET_C2,
    ], [
        'nome' => 'botnet.cl — C2',
        'descricao' => 'Endereços IPv4 e IPv6 de servidores de comando e controle bloqueados por RPZ no Unbound.',
        'status' => 'active',
        'origem' => 'externa',
        'sync_ativo' => false,
        'tenant_api_write' => false,
    ]);

    $this->info("Fonte disponível para {$empresa->nome} (lista {$lista->id}).");
})->purpose('Disponibiliza a fonte botnet.cl no catálogo da empresa');

Artisan::command('rpz:botnet-refresh', function (RpzDirtyMarker $dirty): void {
    $hash = BotnetRpzPublication::pendingHash();
    if ($hash === null) {
        return;
    }

    foreach (Lista::where('fonte_externa', Lista::BOTNET_C2)->where('status', 'active')->pluck('id') as $id) {
        $dirty->markForList($id);
    }

    BotnetRpzPublication::markRefreshed($hash);
})->purpose('Atualiza as zonas vinculadas quando a publicação botnet.cl muda');

Schedule::command('rpz:botnet-refresh')->everyMinute()
    ->when(fn (): bool => BotnetRpzPublication::needsRefresh())
    ->withoutOverlapping(10);

// A publicação pode chegar depois do cadastro da empresa. Repetir sem alterar vínculos.
Schedule::call(function (): void {
    $missing = Empresa::whereDoesntHave('listas', fn ($query) => $query
        ->where('fonte_externa', Lista::BOTNET_C2))->pluck('id');

    foreach ($missing as $id) {
        Artisan::call('rpz:botnet-catalog', ['empresa' => $id]);
    }
})->name('rpz:botnet-catalog-sync')->everyFiveMinutes()
    ->when(fn (): bool => is_file(BotnetRpzPublication::path()))
    ->withoutOverlapping(10);
