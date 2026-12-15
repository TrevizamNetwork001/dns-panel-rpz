<?php

use App\Http\Controllers\AnatelController;
use App\Http\Controllers\AnatelDashboardController;
use App\Http\Controllers\AnatelImportController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConfiguracoesController;
use App\Http\Controllers\ConsultaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DominioController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EmpresaExceptionController;
use App\Http\Controllers\LicencaController;
use App\Http\Controllers\ListaController;
use App\Http\Controllers\MikrotikHostsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RpzController;
use App\Http\Controllers\RpzPreviewController;
use App\Http\Controllers\SegurancaController;
use App\Http\Controllers\ServidorController;
use App\Http\Controllers\SugestaoDominioController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt')->middleware('throttle:10,1');

Route::get('/cadastro', [RegistrationController::class, 'show'])->name('register');
Route::post('/cadastro', [RegistrationController::class, 'store'])->name('register.store')->middleware('throttle:10,1');

Route::get('/rpz/{identifier}.zone', [RpzController::class, 'show'])->middleware('throttle:60,1')
    ->where('identifier', '[A-Za-z0-9][A-Za-z0-9-]{0,79}')
    ->name('rpz.show');

Route::get('/mikrotik/{identifier}.hosts', [MikrotikHostsController::class, 'show'])->middleware('throttle:60,1')
    ->where('identifier', '[A-Za-z0-9][A-Za-z0-9-]{0,79}')
    ->name('mikrotik.hosts');

Route::get('/', [DashboardController::class, 'index'])
    ->middleware(\App\Http\Middleware\ShowPublicLanding::class)
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::view('/novidades', 'novidades.index')->name('novidades.index');

    Route::resource('servidores', ServidorController::class)->parameters(['servidores' => 'servidor']);
    Route::post('/servidores/{servidor}/listas/{lista}/attach', [ServidorController::class, 'attachLista'])->name('servidores.listas.attach');
    Route::delete('/servidores/{servidor}/listas/{lista}/detach', [ServidorController::class, 'detachLista'])->name('servidores.listas.detach');
    Route::get('/unbound-seguranca', [ServidorController::class, 'unboundSeguranca'])->name('servidores.unbound-seguranca');

    Route::resource('listas', ListaController::class)->only(['index']);

    Route::prefix('integracoes')->name('integracoes.')
        ->middleware(\App\Http\Middleware\EnsureTenantIntegrationAccess::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\TenantIntegrationController::class, 'index'])->name('index');
            Route::get('/openapi.json', [\App\Http\Controllers\TenantIntegrationController::class, 'openapi'])->name('openapi');
            Route::post('/credenciais', [\App\Http\Controllers\TenantIntegrationController::class, 'store'])->middleware('throttle:10,1')->name('credentials.store');
            Route::delete('/credenciais/{id}', [\App\Http\Controllers\TenantIntegrationController::class, 'destroy'])->whereNumber('id')->name('credentials.destroy');
            Route::post('/listas/{lista}/bloqueios', [\App\Http\Controllers\TenantRpzController::class, 'store'])->whereNumber('lista')->name('rules.store');
            Route::patch('/bloqueios/{id}', [\App\Http\Controllers\TenantRpzController::class, 'update'])->whereNumber('id')->name('rules.update');
            Route::delete('/bloqueios/{id}', [\App\Http\Controllers\TenantRpzController::class, 'destroy'])->whereNumber('id')->name('rules.destroy');
        });

    Route::get('/perfil', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/perfil/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::get('/perfil/senha', [ProfileController::class, 'editPassword'])->name('profile.password');
    Route::put('/perfil/senha', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    Route::resource('sugestoes', SugestaoDominioController::class)->only(['index', 'create', 'store']);

    Route::get('/consulta', [ConsultaController::class, 'index'])->name('consulta.index');
    Route::get('/dominios', [ConsultaController::class, 'pagina'])->name('dominios.index');

    Route::middleware('admin')->group(function () {
        Route::resource('dns-recursivo', \App\Http\Controllers\RecursiveDnsServerController::class)
            ->parameters(['dns-recursivo' => 'server'])->only(['index', 'create', 'store', 'edit', 'update']);
        Route::get('/dns-recursivo/{server}/gerenciar', [\App\Http\Controllers\RecursiveDnsServerController::class, 'manage'])
            ->middleware('throttle:12,1,dns-recursivo-gerenciar:')->name('dns-recursivo.manage');
        Route::post('/dns-recursivo/{server}/ajustes', [\App\Http\Controllers\RecursiveDnsServerController::class, 'change'])
            ->middleware('throttle:3,1,dns-recursivo-ajustes:')->name('dns-recursivo.change');
        Route::get('/dns-recursivo/{server}/historico', [\App\Http\Controllers\RecursiveDnsServerController::class, 'history'])
            ->name('dns-recursivo.history');
        Route::post('/dns-recursivo/{server}/diagnostico', [\App\Http\Controllers\RecursiveDnsServerController::class, 'diagnose'])
            ->middleware('throttle:4,1')->name('dns-recursivo.diagnose');
        Route::post('/dns-recursivo/{server}/testar-ssh', [\App\Http\Controllers\RecursiveDnsServerController::class, 'testSsh'])
            ->middleware('throttle:4,1,dns-recursivo-teste-ssh:')->name('dns-recursivo.test-ssh');
        Route::post('/dns-recursivo/{server}/instalacao/testar-ipv6', [\App\Http\Controllers\RecursiveDnsInstallController::class, 'testIpv6'])
            ->middleware('throttle:4,1,dns-recursivo-teste-ipv6:')->name('dns-recursivo.install.test-ipv6');
        Route::post('/dns-recursivo/{server}/instalacao/previa', [\App\Http\Controllers\RecursiveDnsInstallController::class, 'preview'])
            ->name('dns-recursivo.install.preview');
        Route::get('/dns-recursivo/{server}/instalacao/confirmar', [\App\Http\Controllers\RecursiveDnsInstallController::class, 'confirm'])
            ->name('dns-recursivo.install.confirm');
        Route::get('/dns-recursivo/{server}/instalacao/progresso/{token}', [\App\Http\Controllers\RecursiveDnsInstallController::class, 'progress'])
            ->where('token', '[A-Za-z0-9]{48}')->name('dns-recursivo.install.progress');
        Route::post('/dns-recursivo/{server}/instalacao', [\App\Http\Controllers\RecursiveDnsInstallController::class, 'apply'])
            ->middleware('throttle:3,1')->name('dns-recursivo.install.apply');
        Route::post('/dns-recursivo/{server}/zabbix/previa', [\App\Http\Controllers\RecursiveDnsZabbixController::class, 'preview'])
            ->name('dns-recursivo.zabbix.preview');
        Route::post('/dns-recursivo/{server}/zabbix', [\App\Http\Controllers\RecursiveDnsZabbixController::class, 'apply'])
            ->middleware('throttle:3,1')->name('dns-recursivo.zabbix.apply');
        Route::get('/anatel', [AnatelDashboardController::class, 'index'])->name('anatel.dashboard');
        Route::post('/anatel/imports', [AnatelDashboardController::class, 'store'])->name('anatel.dashboard.store');
        Route::post('/anatel/imports/email', [AnatelDashboardController::class, 'importLatestEmail'])->middleware('throttle:6,1')->name('anatel.email.import');
        Route::get('/anatel/imports/{import}/status', [AnatelDashboardController::class, 'status'])->name('anatel.dashboard.status');
        Route::get('/anatel/imports/{import}/preview', [AnatelDashboardController::class, 'preview'])->name('anatel.preview');
        Route::post('/anatel/imports/{import}/approve', [AnatelDashboardController::class, 'approve'])->name('anatel.approve');
        Route::post('/anatel/imports/{import}/reject', [AnatelDashboardController::class, 'reject'])->name('anatel.reject');
        Route::delete('/anatel/imports/{import}', [AnatelDashboardController::class, 'destroyPreview'])->name('anatel.preview.destroy');
        Route::get('/anatel/imports/{import}/preview.txt', [AnatelDashboardController::class, 'downloadPreview'])->name('anatel.preview.download');
        Route::get('/anatel/listas/{lista}/batch', [AnatelDashboardController::class, 'batchPreview'])->name('anatel.batch');
        Route::post('/anatel/listas/{lista}/batch/publish', [AnatelDashboardController::class, 'publishBatch'])->name('anatel.batch.publish');
        Route::post('/anatel/listas/{lista}/batch/reject', [AnatelDashboardController::class, 'rejectBatch'])->name('anatel.batch.reject');
        Route::resource('empresas', EmpresaController::class)->except(['show']);
        Route::get('/empresas/{empresa}/excecoes', [EmpresaExceptionController::class, 'index'])->name('empresas.exceptions.index');
        Route::post('/empresas/{empresa}/excecoes', [EmpresaExceptionController::class, 'store'])->name('empresas.exceptions.store');
        Route::delete('/empresas/{empresa}/excecoes/{exception}', [EmpresaExceptionController::class, 'destroy'])->name('empresas.exceptions.destroy');
        Route::post('/empresas/{empresa}/rpz-acl-test', [EmpresaController::class, 'testRpzAcl'])->name('empresas.rpz-acl-test');
        Route::resource('licencas', LicencaController::class);
        Route::resource('listas', ListaController::class)->except(['index', 'show']);
        Route::patch('/listas/{lista}/toggle-sync', [ListaController::class, 'toggleSync'])->name('listas.toggle-sync');
        Route::post('/listas/{lista}/sync-now', [ListaController::class, 'syncNow'])->name('listas.sync-now');
        Route::get('/listas/{lista}/preview-rpz', [RpzPreviewController::class, 'show'])->name('listas.rpz-preview');
        Route::get('/listas/{lista}/preview-rpz/download', [RpzPreviewController::class, 'download'])->name('listas.rpz-preview.download');
        Route::post('/listas/{lista}/anatel/imports', [AnatelImportController::class, 'store'])->name('anatel.imports.store');
        Route::get('/listas/{lista}/anatel/history', [AnatelController::class, 'history'])->name('anatel.history');
        Route::get('/listas/{lista}/anatel/imports/{import}/new.txt', [AnatelImportController::class, 'downloadNew'])->name('anatel.imports.new');
        Route::get('/listas/{lista}/anatel/exclusions', [AnatelController::class, 'exclusions'])->name('anatel.exclusions');
        Route::post('/listas/{lista}/anatel/exclusions', [AnatelController::class, 'storeExclusion'])->name('anatel.exclusions.store');
        Route::put('/listas/{lista}/anatel/exclusions/{exclusion}', [AnatelController::class, 'updateExclusion'])->name('anatel.exclusions.update');
        Route::patch('/listas/{lista}/anatel/exclusions/{exclusion}', [AnatelController::class, 'toggleExclusion'])->name('anatel.exclusions.toggle');
        Route::delete('/listas/{lista}/anatel/exclusions/{exclusion}', [AnatelController::class, 'destroyExclusion'])->name('anatel.exclusions.destroy');
        Route::post('/listas/{lista}/anatel/exclusions/legacy', [AnatelController::class, 'importLegacy'])->name('anatel.exclusions.legacy');

        Route::get('/listas/{lista}/dominios', [DominioController::class, 'index'])->name('listas.dominios.index');
        Route::post('/listas/{lista}/dominios', [DominioController::class, 'store'])->name('listas.dominios.store');
        Route::post('/listas/{lista}/dominios/bulk', [DominioController::class, 'bulkStore'])->name('listas.dominios.bulk');
        Route::patch('/dominios/{dominio}/toggle', [DominioController::class, 'toggle'])->name('dominios.toggle');
        Route::delete('/dominios/{dominio}', [DominioController::class, 'destroy'])->name('dominios.destroy');

        Route::post('/sugestoes/{sugestao}/aprovar', [SugestaoDominioController::class, 'aprovar'])->name('sugestoes.aprovar');
        Route::post('/sugestoes/{sugestao}/rejeitar', [SugestaoDominioController::class, 'rejeitar'])->name('sugestoes.rejeitar');

        Route::post('/servidores/{servidor}/ip-restriction/toggle', [ServidorController::class, 'toggleIpRestriction'])->name('servidores.ip-restriction.toggle');
        Route::post('/servidores/{servidor}/ips', [ServidorController::class, 'addAllowedIp'])->name('servidores.ips.store');
        Route::delete('/servidores/{servidor}/ips/{ip}', [ServidorController::class, 'removeAllowedIp'])->name('servidores.ips.destroy');
        Route::patch('/servidores/{servidor}/ips/{ip}/liberar', [ServidorController::class, 'approveAllowedIp'])->name('servidores.ips.approve');

        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::get('/seguranca', [SegurancaController::class, 'index'])->name('seguranca.index');

        Route::resource('usuarios', UserController::class)->except(['show']);
        Route::post('/usuarios/{usuario}/resetar-senha', [UserController::class, 'resetPassword'])->name('usuarios.reset-password');

        Route::get('/configuracoes', [ConfiguracoesController::class, 'index'])->name('configuracoes.index');
        Route::post('/configuracoes/hermes', [ConfiguracoesController::class, 'generateHermesCredential'])->middleware('throttle:6,1')->name('configuracoes.hermes.store');
        Route::delete('/configuracoes/hermes', [ConfiguracoesController::class, 'revokeHermesCredential'])->middleware('throttle:6,1')->name('configuracoes.hermes.destroy');
        Route::put('/configuracoes/imap', [ConfiguracoesController::class, 'updateImap'])->name('configuracoes.imap.update');
        Route::put('/configuracoes/telegram', [ConfiguracoesController::class, 'updateTelegram'])->name('configuracoes.telegram.update');
        Route::post('/configuracoes/telegram/testar', [ConfiguracoesController::class, 'testTelegram'])->name('configuracoes.telegram.test');
        Route::put('/configuracoes/limpeza-servidores', [ConfiguracoesController::class, 'updateLimpezaServidores'])->name('configuracoes.limpeza-servidores.update');
        Route::put('/configuracoes/r2', [ConfiguracoesController::class, 'updateR2'])->name('configuracoes.r2.update');
        Route::post('/configuracoes/r2/espaco', [ConfiguracoesController::class, 'r2Storage'])->middleware('throttle:6,1')->name('configuracoes.r2.storage');
        Route::post('/configuracoes/r2/testar', [ConfiguracoesController::class, 'testR2'])->name('configuracoes.r2.test');
        Route::post('/configuracoes/backup/executar', [ConfiguracoesController::class, 'runBackupNow'])->name('configuracoes.backup.run');
    });

    Route::get('/empresas/{empresa}', [EmpresaController::class, 'show'])->name('empresas.show');
    Route::get('/listas/{lista}', [ListaController::class, 'show'])->name('listas.show');
    Route::get('/listas/{lista}/historico', [ListaController::class, 'history'])->name('listas.historico');
});

require __DIR__.'/botnet-rpz.php';
