<?php

use App\Services\BotnetRpzPublication;
use Illuminate\Support\Facades\Route;

Route::get('/rpz-feeds/botnet-c2.zone', function () {
    $file = BotnetRpzPublication::path();
    abort_unless(is_file($file), 503);

    return response()->file($file, ['Content-Type' => 'text/plain; charset=us-ascii']);
})->middleware('throttle:60,1')->name('rpz.botnet-c2');

Route::get('/fontes/botnet-c2', function () {
    $periodos = ['hoje' => 1, '7dias' => 7, '30dias' => 30];
    $periodo = request()->query('periodo');
    if (! is_string($periodo) || ! isset($periodos[$periodo])) {
        $periodo = '7dias';
    }

    return view('listas.botnet-details', BotnetRpzPublication::status($periodos[$periodo]) + compact('periodo'));
})->middleware(['auth', 'admin'])->name('listas.botnet-c2');
