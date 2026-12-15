<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RecursiveDnsServer;
use App\Services\RecursiveDnsDiagnostic;
use App\Services\RecursiveDnsInstaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class RecursiveDnsInstallController extends Controller
{
    public function testIpv6(RecursiveDnsServer $server, RecursiveDnsDiagnostic $diagnostic)
    {
        try {
            $message = $diagnostic->testRegisteredIpv6($server);
        } catch (ProcessTimedOutException) {
            $message = 'Tempo limite ao validar o IPv6 cadastrado.';
        } catch (RuntimeException $exception) {
            $message = get_class($exception) === RuntimeException::class
                ? $exception->getMessage()
                : 'Não foi possível iniciar o teste IPv6 na VM.';
        }

        return redirect()->route('dns-recursivo.edit', ['server' => $server, 'instalar' => 1])
            ->with('dns_ipv6_status', $message);
    }

    public function preview(Request $request, RecursiveDnsServer $server, RecursiveDnsInstaller $installer, RecursiveDnsDiagnostic $diagnostic)
    {
        $mode = $request->validate(['profile_mode' => ['sometimes', 'in:recommended,custom']])['profile_mode'] ?? 'custom';
        if (! $server->diagnosed_at || $request->has('profile_mode')) {
            try {
                $result = $diagnostic->run($server);
            } catch (ProcessTimedOutException) {
                return back()->withInput()->withErrors(['install_precheck' => 'Tempo limite ao verificar o servidor por SSH.']);
            } catch (RuntimeException $exception) {
                return back()->withInput()->withErrors(['install_precheck' => get_class($exception) === RuntimeException::class
                    ? $exception->getMessage()
                    : 'Não foi possível verificar o servidor por SSH.']);
            }
            $server->fill(['diagnostic' => $result, 'diagnosed_at' => now()])->save();
        }

        $state = $server->diagnostic;
        if (($state['active'] ?? null) === '0') {
            return redirect()->route('dns-recursivo.manage', $server)
                ->with('dns_status', 'O Unbound está instalado e ativo na VM.');
        }
        if (! $server->canInstall()) {
            $reason = match (true) {
                ($state['unbound'] ?? null) === '0' => 'O Unbound já está instalado, mas o serviço está inativo.',
                ($state['platform'] ?? null) !== 'debian:13' => 'A instalação inicial requer uma VM com Debian 13.',
                isset($state['port_53']) && $state['port_53'] !== '0' => 'A porta 53 está em uso na VM.',
                default => 'O painel não conseguiu validar a porta 53 ou os recursos da VM.',
            };

            return back()->withInput()->withErrors(['install_precheck' => $reason]);
        }

        $profile = $mode === 'recommended'
            ? $server->diagnostic['recommended']
            : $request->validate([
                'threads' => ['required', 'integer', 'min:1', 'max:'.(int) $server->diagnostic['cpu']],
                'message_cache' => ['required', 'integer', 'min:16', 'max:32768'],
                'record_cache' => ['required', 'integer', 'min:32', 'max:65536'],
            ]);
        $memory = $request->validate([
            'memory_limit_mode' => ['sometimes', 'in:recommended,custom'],
            'memory_limit' => ['exclude_unless:memory_limit_mode,custom', 'required', 'string',
                'regex:/\A([0-9]{1,8}(?:[.,][0-9]{1,3})?)\s*(m(?:i?b)?|g(?:i?b)?)?\z/i'],
        ], [
            'memory_limit.regex' => 'Informe o limite como 512m, 1g ou 1,5g.',
        ]);
        $ram = (int) $server->diagnostic['ram_mib'];
        $caches = $profile['message_cache'] + $profile['record_cache'];
        $maximumLimit = intdiv($ram * 3, 4);
        $minimumLimit = max(256, intdiv($caches * 5 + 1, 2));
        if ($minimumLimit > $maximumLimit) {
            return back()->withInput()->withErrors([
                'record_cache' => 'Reduza os caches. O perfil reserva até 2,5 vezes a soma dos caches para o consumo do Unbound.',
            ]);
        }
        $memoryMode = $memory['memory_limit_mode'] ?? 'recommended';
        $limit = $memoryMode === 'custom'
            ? self::memoryLimitMib($memory['memory_limit'])
            : max(intdiv($ram, 2), $minimumLimit);
        if ($limit < $minimumLimit || $limit > $maximumLimit) {
            return back()->withInput()->withErrors([
                'memory_limit' => "O limite precisa ficar entre {$minimumLimit} e {$maximumLimit} MiB para os caches e a RAM atuais.",
            ]);
        }
        $profile['memory_limit'] = $limit;
        $profile['ram_mib'] = $ram;

        $network = $request->validate(['dns_transport' => ['sometimes', 'in:auto,ipv4,prefer_ipv6']]);
        $transport = $network['dns_transport'] ?? 'auto';
        $ipv6Available = ($server->diagnostic['ipv6_dns'] ?? null) === '1';
        if ($transport === 'prefer_ipv6' && ! $ipv6Available) {
            return back()->withInput()->withErrors([
                'dns_transport' => 'A VM não recebeu resposta DNS dos servidores raiz via IPv6. Escolha Automático ou IPv4.',
            ]);
        }
        if (isset($network['dns_transport'])) {
            $profile['dns_transport'] = $transport === 'ipv4' || ! $ipv6Available ? 'ipv4' : $transport;
        }

        $access = $request->validate(['allowed_networks' => ['required', 'string', 'max:4096']]);
        $addresses = $server->diagnostic['listen_ips'] ?? [];
        if (! $addresses) {
            return back()->withInput()->withErrors(['install_precheck' => 'Nenhum endereço de rede ativo foi detectado na VM.']);
        }

        $networks = self::allowedNetworks($access['allowed_networks']);
        if (! $networks) {
            return back()->withInput()->withErrors(['allowed_networks' => 'Informe pelo menos uma rede autorizada.']);
        }
        $profile['listen_addresses'] = array_map(fn ($ip) => inet_ntop(inet_pton($ip)), $addresses);
        $profile['allowed_networks'] = $networks;

        $configuration = $installer->configuration($profile);
        $token = Str::random(48);
        $request->session()->put('recursive_dns_install', [
            'token' => $token,
            'server' => $server->id,
            'user' => $request->user()->getAuthIdentifier(),
            'revision' => $this->revision($server),
            'config_hash' => hash('sha256', $configuration),
            'expires' => now()->addMinutes(10)->timestamp,
            'profile' => $profile,
        ]);

        if ($request->input('review_action') === 'continue') {
            return redirect()->route('dns-recursivo.install.confirm', $server);
        }

        return view('dns-recursivo.install', [
            'server' => $server,
            'configuration' => $configuration,
            'profile' => $profile,
            'profileMode' => $mode,
            'transportSelection' => $transport,
            'dnsTransport' => $profile['dns_transport'] ?? null,
            'ipv6Available' => $ipv6Available,
            'listenAddresses' => $profile['listen_addresses'] ?? [],
            'allowedNetworks' => $profile['allowed_networks'] ?? [],
        ]);
    }

    public function confirm(Request $request, RecursiveDnsServer $server)
    {
        $plan = $request->session()->get('recursive_dns_install');
        if (! $this->validPlan($request, $server, $plan)) {
            return redirect()->route('dns-recursivo.edit', $server)
                ->withErrors(['install' => 'Gere um novo plano de instalação.']);
        }

        return view('dns-recursivo.install-confirm', compact('server', 'plan'));
    }

    public function progress(Request $request, RecursiveDnsServer $server, string $token)
    {
        $state = Cache::get($this->progressKey($token));
        abort_unless($state && $state['server'] === $server->id && $state['user'] === $request->user()->getAuthIdentifier(), 404);

        return response()->json(['execution' => $state])->header('Cache-Control', 'no-store');
    }

    public function apply(Request $request, RecursiveDnsServer $server, RecursiveDnsInstaller $installer, RecursiveDnsDiagnostic $diagnostic)
    {
        $redirect = redirect()->route('dns-recursivo.edit', $server);
        $reject = fn (string $message) => $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : $redirect->withErrors(['install' => $message]);

        if (! $request->boolean('confirm_install')) {
            return $reject('Confirme a execução na tela de instalação.');
        }

        $plan = $request->session()->get('recursive_dns_install');
        if (! $this->validPlan($request, $server, $plan) ||
            ! hash_equals($plan['token'], $request->string('plan')->toString()) ||
            ! hash_equals($plan['config_hash'] ?? '', hash('sha256', $installer->configuration($plan['profile'])))) {
            return $reject('O plano expirou ou o cadastro mudou. Gere um novo plano de instalação.');
        }

        $key = $this->progressKey($plan['token']);
        $expires = now()->addMinutes(30);
        $state = [
            'server' => $server->id,
            'user' => $request->user()->getAuthIdentifier(),
            'status' => 'running',
            'percent' => 0,
            'events' => [['time' => now()->format('H:i:s'), 'message' => 'Execução confirmada. Conectando por SSH.']],
        ];
        if (! Cache::add($key, $state, $expires)) {
            return $reject('Este plano já foi executado.');
        }
        $request->session()->forget('recursive_dns_install');

        $update = function (int $percent, string $message, string $status = 'running') use (&$state, $key, $expires): void {
            if ($status === 'running' && $percent <= $state['percent']) {
                return;
            }
            $state['percent'] = $percent;
            $state['status'] = $status;
            $state['events'][] = ['time' => now()->format('H:i:s'), 'message' => $message];
            Cache::put($key, $state, $expires);
        };
        $steps = [
            10 => 'Checagens da VM concluídas.',
            35 => 'Pacotes instalados.',
            55 => 'Root hints e âncora DNSSEC preparados.',
            70 => 'Configuração e limites do serviço validados.',
            85 => 'Unbound iniciado. Testando DNS.',
            95 => 'UDP, TCP e DNSSEC validados.',
        ];

        try {
            $this->auditInstall($server, 'confirmed', 'Execução de instalação confirmada pelo painel.');
            $server->forceFill(['diagnostic' => null, 'diagnosed_at' => null])->save();
            $installer->install($server, $plan['profile'], fn (int $step) => $update($step, $steps[$step]));
        } catch (ProcessTimedOutException) {
            $message = 'A instalação excedeu o tempo limite. Confira o estado do servidor antes de tentar novamente.';
        } catch (RuntimeException $exception) {
            $message = get_class($exception) === RuntimeException::class
                ? $exception->getMessage()
                : 'Não foi possível executar a instalação via SSH.';
        }

        if (isset($message)) {
            $update($state['percent'], $message, 'failed');
            $this->auditInstall($server, 'failed', $message.' Última etapa: '.$state['percent'].'%.');

            return $request->expectsJson()
                ? response()->json(['execution' => $state], 422)
                : $redirect->withErrors(['install' => $message]);
        }

        $message = 'Unbound instalado. UDP, TCP e DNSSEC validados na VM.';
        try {
            $server->fill(['diagnostic' => $diagnostic->run($server), 'diagnosed_at' => now()])->save();
        } catch (RuntimeException) {
            $message = 'Unbound instalado e testado. O painel não conseguiu atualizar o estado do servidor.';
        }
        $update(100, $message, 'completed');
        $this->auditInstall($server, 'completed', $message);

        return $request->expectsJson() ? response()->json(['execution' => $state]) : $redirect->with('dns_status', $message);
    }

    private function validPlan(Request $request, RecursiveDnsServer $server, ?array $plan): bool
    {
        return $plan && $plan['server'] === $server->id &&
            ($plan['user'] ?? null) === $request->user()->getAuthIdentifier() &&
            $plan['expires'] > now()->timestamp &&
            hash_equals($plan['revision'], $this->revision($server)) && $server->canInstall();
    }

    private function progressKey(string $token): string
    {
        return 'dns-recursivo:install:'.hash('sha256', $token);
    }

    private function auditInstall(RecursiveDnsServer $server, string $status, string $message): void
    {
        AuditLog::record('unbound.install.'.$status, $server->name.': '.$message, $server->empresa_id, 'recursive_dns_server', $server->id);
    }

    public static function memoryLimitMib(string $value): int
    {
        $number = (float) str_replace(',', '.', $value);

        return (int) floor($number * (str_contains(strtolower($value), 'g') ? 1024 : 1));
    }

    public static function allowedNetworks(string $input): array
    {
        $networks = [];
        foreach (preg_split('/[\s,]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $network) {
            [$address, $prefix] = array_pad(explode('/', $network, 2), 2, null);
            $packed = filter_var($address, FILTER_VALIDATE_IP) ? inet_pton($address) : false;
            $prefix ??= (string) (strlen($packed ?: '') * 8);
            if ($packed === false || ! preg_match('/^[0-9]{1,3}$/D', $prefix)
                || (int) $prefix < 1 || (int) $prefix > strlen($packed) * 8) {
                throw ValidationException::withMessages([
                    'allowed_networks' => 'Informe um IPv4, IPv6 ou uma rede em formato CIDR. Não use /0.',
                ]);
            }

            $prefix = (int) $prefix;
            $networkBytes = '';
            for ($offset = 0; $offset < strlen($packed); $offset++) {
                $bits = max(0, min(8, $prefix - $offset * 8));
                $networkBytes .= chr(ord($packed[$offset]) & (0xff << (8 - $bits)));
            }
            $networks[] = inet_ntop($networkBytes).'/'.$prefix;
        }

        return array_values(array_unique($networks));
    }

    private function revision(RecursiveDnsServer $server): string
    {
        return hash('sha256', json_encode($server->getRawOriginal(), JSON_THROW_ON_ERROR));
    }
}
