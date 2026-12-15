<?php

namespace App\Http\Controllers;

use App\Models\RecursiveDnsServer;
use App\Services\RecursiveDnsZabbix;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class RecursiveDnsZabbixController extends Controller
{
    public function preview(Request $request, RecursiveDnsServer $server)
    {
        $data = $request->validate([
            'zabbix_ips' => ['required', 'string', 'max:500'],
            'zabbix_hostname' => ['required', 'string', 'max:128', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_.-]*\z/'],
        ]);
        $addresses = preg_split('/[\s,]+/', trim($data['zabbix_ips']), -1, PREG_SPLIT_NO_EMPTY);
        if (! $addresses || array_filter($addresses, fn ($ip) => ! filter_var($ip, FILTER_VALIDATE_IP))) {
            return back()->withInput()->withErrors(['zabbix_ips' => 'Informe somente endereços IPv4 ou IPv6, separados por vírgula.']);
        }

        $profile = [
            'hostname' => $data['zabbix_hostname'],
            'endpoints' => array_values(array_unique(array_map(
                fn ($ip) => (str_contains($ip, ':') ? "[$ip]" : $ip).':10051',
                $addresses,
            ))),
        ];
        $token = Str::random(48);
        $request->session()->put('recursive_dns_zabbix', [
            'token' => $token,
            'server' => $server->id,
            'revision' => $this->revision($server),
            'expires' => now()->addMinutes(10)->timestamp,
            'profile' => $profile,
        ]);

        return view('dns-recursivo.zabbix-preview', compact('server', 'token', 'profile'));
    }

    public function apply(Request $request, RecursiveDnsServer $server, RecursiveDnsZabbix $installer)
    {
        $redirect = redirect()->route('dns-recursivo.edit', $server);
        $plan = $request->session()->pull('recursive_dns_zabbix');
        if (! $plan || $plan['server'] !== $server->id || $plan['expires'] <= now()->timestamp
            || ! hash_equals($plan['token'], $request->string('plan')->toString())
            || ! hash_equals($plan['revision'], $this->revision($server))) {
            return $redirect->withErrors(['zabbix_install' => 'Gere uma nova prévia do Zabbix. A anterior expirou ou o cadastro mudou.']);
        }

        try {
            $installer->install($server, $plan['profile']);
        } catch (ProcessTimedOutException) {
            return $redirect->withErrors(['zabbix_install' => 'Tempo limite na instalação do Zabbix. Confira o estado da VM antes de tentar novamente.']);
        } catch (RuntimeException $exception) {
            return $redirect->withErrors(['zabbix_install' => get_class($exception) === RuntimeException::class
                ? $exception->getMessage()
                : 'Não foi possível iniciar a instalação do Zabbix via SSH.']);
        }

        return $redirect->with('dns_status', 'Zabbix Agent 2 ativo na VM. O coletor unbound.stats foi validado localmente.');
    }

    private function revision(RecursiveDnsServer $server): string
    {
        return hash('sha256', json_encode($server->getRawOriginal(), JSON_THROW_ON_ERROR));
    }
}
