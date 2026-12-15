<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RecursiveDnsServer;
use App\Services\RecursiveDnsDiagnostic;
use App\Services\RecursiveDnsInstaller;
use App\Services\RecursiveDnsSsh;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class RecursiveDnsServerController extends Controller
{
    public function index()
    {
        return view('dns-recursivo.index', [
            'activeCount' => RecursiveDnsServer::where('diagnostic->active', '0')->count(),
            'recent' => AuditLog::where('target_type', 'recursive_dns_server')
                ->where('action', 'unbound.install.completed')
                ->whereIn('target_id', RecursiveDnsServer::select('id'))
                ->latest('id')->limit(5)->get(),
            'servers' => RecursiveDnsServer::with('empresa:id,nome')->orderBy('name')->paginate(25),
        ]);
    }

    public function manage(RecursiveDnsServer $server, RecursiveDnsInstaller $installer)
    {
        $current = null;
        $failure = null;
        try {
            $current = $installer->readInstallation($server);
        } catch (ProcessTimedOutException) {
            $failure = 'Tempo limite ao consultar a VM pelo SSH.';
        } catch (RuntimeException $exception) {
            $failure = get_class($exception) === RuntimeException::class
                ? $exception->getMessage() : 'Não foi possível consultar a VM pelo SSH.';
        }

        return view('dns-recursivo.manage', compact('server', 'current', 'failure'));
    }

    public function history(RecursiveDnsServer $server)
    {
        $events = AuditLog::where('target_type', 'recursive_dns_server')->where('target_id', $server->id)
            ->with('user:id,name')->latest('id')->paginate(25);

        return view('dns-recursivo.history', compact('server', 'events'));
    }

    public function change(Request $request, RecursiveDnsServer $server, RecursiveDnsInstaller $installer)
    {
        $size = 'regex:/\A[0-9]{1,6}(?:[.,][0-9]{1,3})?\s*[mg]\z/i';
        $data = $request->validate([
            'operation' => ['required', 'in:acl,memory'],
            'config_hash' => ['required', 'regex:/\A[a-f0-9]{64}\z/'],
            'dropin_hash' => ['required', 'regex:/\A(?:absent|[a-f0-9]{64})\z/'],
            'allowed_networks' => ['exclude_unless:operation,acl', 'nullable', 'string', 'max:4096'],
            'memory_limit' => ['exclude_unless:operation,memory', 'required', 'string', $size],
            'message_cache' => ['exclude_unless:operation,memory', 'sometimes', 'required', 'string', $size],
            'record_cache' => ['exclude_unless:operation,memory', 'sometimes', 'required', 'string', $size],
            'confirmed' => ['accepted'],
        ], [
            'confirmed.accepted' => 'Confirme a aplicação do ajuste.',
            'regex' => 'Use m ou g para indicar a unidade de memória.',
        ]);
        $editingAcl = $data['operation'] === 'acl';
        $networks = $editingAcl ? RecursiveDnsInstallController::allowedNetworks($data['allowed_networks'] ?? '') : null;
        $memory = $editingAcl ? null : RecursiveDnsInstallController::memoryLimitMib($data['memory_limit']);
        $label = $editingAcl ? 'ACL' : 'Memória do Unbound';
        $redirect = redirect()->route('dns-recursivo.manage', $server);
        $audit = fn ($status, $message) => AuditLog::record(
            'unbound.update.'.$status, $label.' · '.$message, $server->empresa_id, 'recursive_dns_server', $server->id
        );
        try {
            $current = $installer->readInstallation($server);
            if (! $current['active'] || $current['config_hash'] !== $data['config_hash']
                || $current['dropin_hash'] !== $data['dropin_hash']) {
                return $redirect->withErrors(['change' => 'O serviço ou a configuração mudou. Confira os dados atuais antes de confirmar.']);
            }
            $previous = $editingAcl ? implode(', ', $current['networks']) : ($current['memory'] === null ? 'sem limite' : $current['memory'].' MiB');
            $requested = $editingAcl ? implode(', ', $networks) : $memory.' MiB';
            $changes = $previous === $requested ? [] : [($previous ?: 'apenas loopback').' → '.($requested ?: 'apenas loopback')];
            $cacheChanges = [];
            if ($memory !== null) {
                if ($current['minimum'] === null) {
                    return $redirect->withErrors(['change' => 'O painel não conseguiu validar os caches atuais na VM.']);
                }
                $cacheTotal = 0;
                foreach (['msg-cache-size' => ['message_cache', 16], 'rrset-cache-size' => ['record_cache', 32]] as $setting => [$field, $minimum]) {
                    $old = $current['cache_sizes'][$setting];
                    $newMib = RecursiveDnsInstallController::memoryLimitMib($data[$field] ?? $old);
                    if (isset($data[$field]) && $newMib < $minimum) {
                        return $redirect->withInput()->withErrors([$field => "O valor de {$setting} deve ser de pelo menos {$minimum} MiB."]);
                    }
                    $cacheTotal += $newMib;
                    if ($newMib !== RecursiveDnsInstallController::memoryLimitMib($old)) {
                        $cacheChanges[$setting] = $newMib;
                        $changes[] = "{$setting} {$old} → {$newMib}m";
                    }
                }
                if ($memory < max(256, intdiv($cacheTotal * 5 + 1, 2)) || $memory > intdiv($current['ram'] * 3, 4)) {
                    return $redirect->withInput()->withErrors(['memory_limit' => 'O limite precisa comportar os caches informados e reservar RAM para o Debian.']);
                }
            }

            if ($changes === []) {
                return $redirect->with('dns_status', 'Os valores informados já estão aplicados.');
            }

            $audit('confirmed', implode(' · ', $changes));
            $installer->changeInstallation($server, $current, $networks, $memory, $cacheChanges);
            $audit('completed', 'Ajuste aplicado e resolução DNSSEC validada.');
        } catch (RuntimeException $exception) {
            $message = get_class($exception) === RuntimeException::class
                ? $exception->getMessage() : 'O painel não recebeu a confirmação da VM.';
            $audit('failed', $message);

            return $redirect->withErrors(['change' => $message]);
        }

        return $redirect->with('dns_status', $label.' atualizada.');
    }

    public function create()
    {
        return $this->form(new RecursiveDnsServer);
    }

    public function edit(RecursiveDnsServer $server)
    {
        return $this->form($server);
    }

    public function store(Request $request, RecursiveDnsSsh $ssh)
    {
        $hostname = $this->requestedHostname($request);
        $server = RecursiveDnsServer::create($this->validated($request));
        $redirect = redirect()->route('dns-recursivo.edit', $server);

        return $hostname !== null
            ? $this->applyHostname($server, $hostname, $ssh, $redirect)
            : $redirect->with('dns_status', 'Servidor cadastrado.');
    }

    public function update(Request $request, RecursiveDnsServer $server, RecursiveDnsSsh $ssh)
    {
        $hostname = $this->requestedHostname($request);
        $server->fill($this->validated($request, $server));
        if ($server->isDirty(['ssh_family', 'ssh_port']) || $server->sshAddress() !== $server->getRawOriginal($server->ssh_family == 6 ? 'ipv6' : 'ipv4')) {
            $server->ssh_fingerprint = '';
        }
        if ($server->isDirty(['ipv4', 'ipv6', 'ssh_family', 'ssh_port', 'ssh_user', 'ssh_fingerprint', 'ssh_password'])) {
            $server->diagnostic = null;
            $server->diagnosed_at = null;
        }
        $server->save();

        return $hostname !== null
            ? $this->applyHostname($server, $hostname, $ssh, back())
            : back()->with('dns_status', 'Cadastro atualizado.');
    }

    private function requestedHostname(Request $request): ?string
    {
        $data = $request->validate([
            'apply_debian_hostname' => ['sometimes', 'in:1'],
            'debian_hostname' => ['exclude_unless:apply_debian_hostname,1', 'required', 'string', 'max:63',
                'regex:/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\z/'],
        ], [
            'debian_hostname.regex' => 'Use letras minúsculas, números e hífens no hostname, sem hífen nas pontas.',
        ]);

        return $data['debian_hostname'] ?? null;
    }

    private function applyHostname(RecursiveDnsServer $server, string $hostname, RecursiveDnsSsh $ssh, \Illuminate\Http\RedirectResponse $redirect)
    {
        AuditLog::record('servidor.hostname.confirmed', "Host {$server->name}: alteração solicitada para $hostname.", $server->empresa_id, 'recursive_dns_server', $server->id);
        $name = escapeshellarg($hostname);
        $command = '. /etc/os-release && [ "$ID" = debian ] && hostnamectl --no-ask-password --static --transient hostname '
            .$name.' && [ "$(hostnamectl --static hostname)" = '.$name.' ] </dev/null';
        try {
            $changed = $ssh->executeAsRoot($server, $command, 18)->isSuccessful();
        } catch (RuntimeException) {
            $changed = false;
        }
        if (! $changed) {
            AuditLog::record('servidor.hostname.failed', "Host {$server->name}: alteração para $hostname não confirmada.", $server->empresa_id, 'recursive_dns_server', $server->id);

            return $redirect->withInput(['apply_debian_hostname' => '1', 'debian_hostname' => $hostname])
                ->withErrors(['debian_hostname' => 'Cadastro salvo. O painel não confirmou a alteração do hostname no Debian. Confira o SSH e as permissões.']);
        }

        $diagnostic = $server->diagnostic;
        if ($diagnostic !== null) {
            $diagnostic['hostname'] = $hostname;
        }
        $server->update(['name' => $hostname, 'hostname' => $hostname, 'diagnostic' => $diagnostic]);
        AuditLog::record('servidor.hostname.completed', "Hostname do Debian atualizado para $hostname.", $server->empresa_id, 'recursive_dns_server', $server->id);

        return $redirect->with('dns_status', "Cadastro salvo. Hostname do Debian alterado para $hostname.");
    }

    public function diagnose(RecursiveDnsServer $server, RecursiveDnsDiagnostic $diagnostic)
    {
        try {
            $result = $diagnostic->run($server);
        } catch (ProcessTimedOutException) {
            return back()->withErrors(['diagnostic' => 'Tempo limite da conexão ou do diagnóstico SSH.']);
        } catch (RuntimeException $exception) {
            $message = get_class($exception) === RuntimeException::class
                ? $exception->getMessage()
                : 'Não foi possível iniciar o cliente SSH no painel.';

            return back()->withErrors(['diagnostic' => $message]);
        }

        $server->fill(['diagnostic' => $result, 'diagnosed_at' => now()])->save();

        return back()->with('dns_status', 'Diagnóstico concluído.');
    }

    public function testSsh(RecursiveDnsServer $server, RecursiveDnsSsh $ssh)
    {
        $redirect = redirect()->route('dns-recursivo.edit', $server);

        return $ssh->responds($server)
            ? $redirect->with('dns_ssh_success', 'O serviço SSH respondeu no IP e na porta cadastrados.')
            : $redirect->withErrors(['ssh_test' => 'O serviço SSH não respondeu no IP e na porta cadastrados.']);
    }

    private function form(RecursiveDnsServer $server)
    {
        return view('dns-recursivo.form', [
            'server' => $server,
        ]);
    }

    private function validated(Request $request, ?RecursiveDnsServer $server = null): array
    {
        $fingerprint = $request->input('ssh_fingerprint');
        if (is_string($fingerprint) && strlen($fingerprint) <= 1024 &&
            preg_match('/(?:^|\s)(SHA256:[A-Za-z0-9+\/]{43})(?=\s|$)/', $fingerprint, $match)) {
            $request->merge(['ssh_fingerprint' => $match[1]]);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'hostname' => ['nullable', 'string', 'max:253', function ($attribute, $value, $fail) {
                if (! filter_var($value, FILTER_VALIDATE_IP) && ! preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i', $value)) {
                    $fail('Informe um hostname ou IP válido.');
                }
            }],
            'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'],
            'ipv4' => ['nullable', 'required_without:ipv6', 'ipv4'],
            'ipv6' => ['nullable', 'required_without:ipv4', 'ipv6', 'max:45'],
            'ssh_port' => ['required', 'integer', 'between:1,65535'],
            'ssh_user' => ['required', 'string', 'max:64', 'regex:/\A[a-z0-9_][a-z0-9_.-]*\z/i'],
            'ssh_fingerprint' => ['nullable', 'string', 'regex:/\ASHA256:[a-zA-Z0-9+\/]{43}\z/'],
            'password' => [$server ? 'nullable' : 'required', 'string', 'max:1024', 'regex:/\A[^\r\n\x00]*\z/'],
        ], [
            'ssh_fingerprint.regex' => 'Cole a impressão digital SHA256 ou a linha inteira do ssh-keygen.',
        ]);

        $ipv4 = $data['ipv4'] ?? null;
        $ipv6 = $data['ipv6'] ?? null;
        $data['ssh_family'] = $ipv6 && (! $ipv4 || $server?->ssh_family == 6) ? 6 : 4;
        $address = $data['ssh_family'] === 6 ? $ipv6 : $ipv4;
        $data['name'] = $data['name'] ?? $server?->name ?? $address;
        $data['hostname'] = $data['hostname'] ?? $server?->hostname ?? $address;
        if (! $server) {
            $data['ssh_fingerprint'] ??= '';
        }
        if ($request->has('ssh_fingerprint') && $request->input('ssh_fingerprint') === null) {
            $data['ssh_fingerprint'] = '';
        }

        if (isset($data['password'])) {
            $data['ssh_password'] = $data['password'];
        }
        unset($data['password']);

        return $data;
    }
}
