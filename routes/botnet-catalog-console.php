<?php

use App\Models\Empresa;
use App\Models\Lista;
use App\Services\BotnetRpzPublication;
use App\Services\RpzDirtyMarker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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
    $rules = BotnetRpzPublication::rules();
    $hash = hash('sha256', implode("\n", $rules));
    $key = 'rpz:botnet-catalog:hash';
    if (Cache::get($key) === $hash) {
        return;
    }

    foreach (Lista::where('fonte_externa', Lista::BOTNET_C2)->where('status', 'active')->pluck('id') as $id) {
        $dirty->markForList($id);
    }

    Cache::forever($key, $hash);
})->purpose('Atualiza as zonas vinculadas quando a publicação botnet.cl muda');

Schedule::command('rpz:botnet-refresh')->everyMinute()->when(fn () => is_file(BotnetRpzPublication::path()))->withoutOverlapping(10);
