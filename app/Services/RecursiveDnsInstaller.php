<?php

namespace App\Services;

use App\Models\RecursiveDnsServer;
use RuntimeException;
use Symfony\Component\Process\Process;

class RecursiveDnsInstaller
{
    public const DEFAULT_ALLOWED_NETWORKS = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'];

    public function __construct(private RecursiveDnsSsh $ssh) {}

    public function configuration(array $profile): string
    {
        $transport = $profile['dns_transport'] ?? 'auto';
        $addresses = $profile['listen_addresses'] ?? [];
        $hasIpv6Listener = array_filter($addresses, fn ($ip) => str_contains($ip, ':'));
        $network = match ($transport) {
            'ipv4' => $hasIpv6Listener ? "    interface: ::1\n    do-not-query-address: ::/0\n" : '',
            default => "    interface: ::1\n",
        };
        foreach ($addresses as $address) {
            $network .= "    interface: $address\n";
        }
        if (! empty($profile['allowed_networks'])) {
            $network .= "    access-control: 127.0.0.0/8 allow\n    access-control: 0.0.0.0/0 refuse\n";
            if ($transport !== 'ipv4' || $hasIpv6Listener) {
                $network .= "    access-control: ::1/128 allow\n    access-control: ::/0 refuse\n";
            }
        }
        foreach ($profile['allowed_networks'] ?? [] as $cidr) {
            $network .= "    access-control: $cidr allow\n";
        }

        $transportSettings = [
            'do-ip4' => 'yes',
            'do-ip6' => $transport !== 'ipv4' || $hasIpv6Listener ? 'yes' : 'no',
            'do-udp' => 'yes',
            'do-tcp' => 'yes',
            'prefer-ip6' => $transport === 'prefer_ipv6' ? 'yes' : 'no',
        ];
        $settings = [
            'verbosity' => 1,
            'extended-statistics' => 'yes',
            'module-config' => '"respip validator iterator"',
            'num-threads' => $profile['threads'],
            'so-reuseport' => 'yes',
            'port' => 53,
        ] + $transportSettings;
        $configuration = "server:\n".$this->settings($settings)."    interface: 127.0.0.1\n".$network;

        $ram = $profile['ram_mib'] ?? 4096;
        $slabs = $this->cacheSlabs((int) $profile['threads']);
        $configuration .= $this->settings([
            'msg-cache-size' => $profile['message_cache'].'m',
            'rrset-cache-size' => $profile['record_cache'].'m',
            'msg-cache-slabs' => $slabs,
            'rrset-cache-slabs' => $slabs,
            'infra-cache-slabs' => $slabs,
            'key-cache-slabs' => $slabs,
            'num-queries-per-thread' => $ram < 2800 ? 1024 : ($ram < 12288 ? 2048 : 4096),
            'outgoing-range' => $ram < 12288 ? 4096 : 8192,
            'jostle-timeout' => 200,
            'so-rcvbuf' => '4m',
            'so-sndbuf' => '4m',
            'edns-buffer-size' => 1232,
            'cache-min-ttl' => 0,
            'cache-max-ttl' => 86400,
            'prefetch' => 'yes',
            'prefetch-key' => 'yes',
            'minimal-responses' => 'yes',
            'qname-minimisation' => 'yes',
            'deny-any' => 'yes',
            'hide-identity' => 'yes',
            'hide-version' => 'yes',
            'harden-glue' => 'yes',
            'harden-dnssec-stripped' => 'yes',
            'harden-below-nxdomain' => 'yes',
            'aggressive-nsec' => 'yes',
            'serve-expired' => 'yes',
            'rrset-roundrobin' => 'yes',
            'val-clean-additional' => 'yes',
            'tls-cert-bundle' => '"/etc/ssl/certs/ca-certificates.crt"',
            'root-hints' => '"/etc/unbound/root.hints"',
        ]);

        // ICANN (LAX/IAD), followed by the F and K operators.
        $primaries = ['192.0.32.132', '192.0.47.132', '192.5.5.241', '193.0.14.129'];
        if ($transport !== 'ipv4') {
            array_push(
                $primaries,
                '2620:0:2d0:202::132',
                '2620:0:2830:202::132',
                '2001:500:2f::f',
                '2001:7fd::1',
            );
        }

        return $configuration
            .$this->authZone('.', 'root.zone', $primaries)
            .$this->authZone('arpa.', 'arpa.zone', $primaries)
            ."\nremote-control:\n    control-enable: yes\n";
    }

    private function authZone(string $name, string $file, array $primaries): string
    {
        $zone = "\nauth-zone:\n    name: \"$name\"\n";
        foreach ($primaries as $primary) {
            $zone .= "    primary: $primary\n";
        }

        return $zone.$this->settings([
            'fallback-enabled' => 'yes',
            'for-downstream' => 'no',
            'for-upstream' => 'yes',
            'zonefile' => '"'.'/var/lib/unbound/'.$file.'"',
        ]);
    }


    private function settings(array $options): string
    {
        $configuration = '';
        foreach ($options as $name => $value) {
            $configuration .= "    $name: $value\n";
        }

        return $configuration;
    }

    private function cacheSlabs(int $threads): int
    {
        $lower = $upper = 1;
        while ($upper < $threads) {
            $lower = $upper;
            $upper *= 2;
        }

        return $threads - $lower <= $upper - $threads ? $lower : $upper;
    }

    public function readInstallation(RecursiveDnsServer $server): array
    {
        $script = <<<'SH'
            export LC_ALL=C
            target=/etc/unbound/unbound.conf.d/55-dns-recursivo.conf
            dropin=/etc/systemd/system/unbound.service.d/55-dns-recursivo-memory.conf
            [ -f "$target" ] && [ ! -L "$target" ] && [ "$(wc -c < "$target")" -le 16384 ] || exit 3
            systemctl is-active unbound.service || true
            awk '/^MemTotal:/ {print int($2/1024)}' /proc/meminfo
            systemctl show -p MemoryMax --value unbound.service
            if [ -f "$dropin" ]; then sha256sum < "$dropin" | cut -d' ' -f1; else echo absent; fi
            stat -c %W "$target"
            cat "$target"
            SH;
        $result = $this->ssh->execute($server, 'sh -se', $script, 15);
        if (! $result->isSuccessful()) {
            throw new RuntimeException($result->getExitCode() === 3
                ? 'O arquivo gerenciado pelo painel não foi encontrado na VM ou está fora do formato esperado.'
                : 'Não foi possível ler a instalação pelo SSH.');
        }

        $parts = explode("\n", $result->getOutput(), 6);
        if (count($parts) !== 6 || ! ctype_digit($parts[1]) || ! preg_match('/\A(?:absent|[a-f0-9]{64})\z/', $parts[3])) {
            throw new RuntimeException('A VM não retornou os dados esperados.');
        }
        [$state, $ram, $memory, $dropin, $created, $config] = $parts;
        preg_match_all('/^    access-control: (\S+) allow$/m', $config, $acl);
        preg_match_all('/^    ((?:msg|rrset)-cache-size): (\d+)([mMgG])$/m', $config, $caches, PREG_SET_ORDER);
        $cacheSizes = [];
        $cacheMib = 0;
        foreach ($caches as [, $key, $amount, $unit]) {
            $cacheSizes[$key] = $amount.$unit;
            $cacheMib += (int) $amount * (strtolower($unit) === 'g' ? 1024 : 1);
        }

        return [
            'active' => $state === 'active',
            'ram' => (int) $ram,
            'memory' => ctype_digit($memory) ? intdiv((int) $memory, 1048576) : null,
            'networks' => array_values(array_diff($acl[1], ['127.0.0.0/8', '::1/128'])),
            'config' => $config,
            'config_hash' => hash('sha256', $config),
            'dropin_hash' => $dropin,
            'created' => (int) $created,
            'cache_sizes' => $cacheSizes,
            'minimum' => count($caches) === 2 && count($cacheSizes) === 2 ? max(256, intdiv($cacheMib * 5 + 1, 2)) : null,
        ];
    }

    public function changeInstallation(RecursiveDnsServer $server, array $current, ?array $networks, ?int $memory, array $cacheChanges = []): void
    {
        $config = $current['config'];
        if ($networks !== null) {
            preg_match_all('/^\h*access-control:.*$/m', $config, $rules);
            foreach ($rules[0] as $rule) {
                if (! preg_match('/\A    access-control: (?:\S+ allow|(?:0\.0\.0\.0\/0|::\/0) refuse)\z/', $rule)) {
                    throw new RuntimeException('A ACL contém regras que precisam ser revisadas diretamente na VM.');
                }
            }
            $acl = "    access-control: 127.0.0.0/8 allow\n    access-control: 0.0.0.0/0 refuse\n";
            if (str_contains($config, "    do-ip6: yes\n")) {
                $acl .= "    access-control: ::1/128 allow\n    access-control: ::/0 refuse\n";
            }
            foreach ($networks as $network) {
                if (! in_array($network, ['127.0.0.0/8', '::1/128'], true)) {
                    $acl .= "    access-control: $network allow\n";
                }
            }
            $config = preg_replace('/^    access-control: \S+ (?:allow|refuse)\n/m', '', $config);
            $config = preg_replace('/^server:\n/m', "server:\n".$acl, $config, 1, $count);
            if ($count !== 1) {
                throw new RuntimeException('O bloco server da configuração gerenciada não foi encontrado.');
            }
        }
        foreach ($cacheChanges as $setting => $mib) {
            $config = preg_replace_callback(
                '/^    '.preg_quote($setting, '/').': \d+[mMgG]$/m',
                fn () => "    {$setting}: {$mib}m",
                $config, -1, $count
            );
            if ($count !== 1) {
                throw new RuntimeException('O tamanho do cache mudou na configuração gerenciada. Revise os dados atuais.');
            }
        }
        $script = file_get_contents(resource_path('scripts/update-recursive-unbound.sh'));
        $args = [$current['config_hash'], $current['dropin_hash'], $memory ?? 0, $networks === null && $cacheChanges === [] ? '' : $config];
        $command = 'timeout -k 10s 100s sh -c '.escapeshellarg($script).' dns-recursivo '
            .implode(' ', array_map(fn ($arg) => escapeshellarg((string) $arg), $args)).' </dev/null';
        $result = $this->ssh->executeAsRoot($server, $command, 115);
        if ($result->isSuccessful() && str_contains($result->getOutput(), "unbound-update:ok\n")) {
            return;
        }

        throw new RuntimeException(match (true) {
            str_contains($result->getOutput(), 'unbound-update:restore') => 'O painel não conseguiu confirmar a recuperação do Unbound. Verifique o serviço na VM.',
            str_contains($result->getOutput(), 'unbound-update:stale') => 'A configuração mudou. Confira os dados atuais e confirme novamente.',
            str_contains($result->getOutput(), 'unbound-update:busy') => 'Já existe uma operação do Unbound em andamento na VM.',
            str_contains($result->getOutput(), 'unbound-update:rolled-back') => 'A validação falhou. A configuração anterior foi restaurada.',
            default => 'Não foi possível confirmar o ajuste. Consulte a configuração e o estado atual do serviço.',
        });
    }

    public function install(RecursiveDnsServer $server, array $profile, ?callable $progress = null): void
    {
        $script = file_get_contents(resource_path('scripts/install-recursive-unbound.sh'));
        $probe = file_get_contents(resource_path('scripts/recursive-dns-ipv6-probe.sh'));
        $input = strtr($script, [
            '__UNBOUND_CONFIGURATION__' => rtrim($this->configuration($profile), "\n"),
            '__IPV6_PROBE__' => $probe,
            '__ROOT_HINTS_FETCH__' => file_get_contents(resource_path('scripts/recursive-dns-root-hints.sh')),
        ]);
        $command = sprintf(
            'timeout -k 5s 137s sh -c %s dns-recursivo %d %d %d %d %s %s </dev/null',
            escapeshellarg($input), $profile['threads'], $profile['message_cache'], $profile['record_cache'], $profile['memory_limit'] ?? 0,
            escapeshellarg($profile['dns_transport'] ?? 'legacy'),
            escapeshellarg(implode(' ', $profile['listen_addresses'] ?? [])),
        );
        $buffer = '';
        $onOutput = $progress === null ? null : function (string $type, string $chunk) use (&$buffer, $progress): void {
            if ($type !== Process::OUT) {
                return;
            }

            $lines = explode("\n", $buffer.$chunk);
            $buffer = array_pop($lines);
            foreach ($lines as $line) {
                if (preg_match('/\Aunbound-progress:(10|35|55|70|85|95)\r?\z/', $line, $match)) {
                    $progress((int) $match[1]);
                }
            }
        };
        $process = $this->ssh->executeAsRoot($server, $command, 146, $onOutput);
        preg_match_all('/^unbound-install:([a-z]+)$/m', $process->getOutput(), $status);
        $result = end($status[1]);

        if ($process->isSuccessful() && $result === 'ok') {
            return;
        }

        if (in_array($process->getExitCode(), [124, 137], true)) {
            throw new RuntimeException('A instalação atingiu o tempo limite no servidor. Execute o diagnóstico para conferir o estado dos pacotes e do Unbound.');
        }

        throw new RuntimeException(match ($result) {
            'busy' => 'Há outra instalação em execução nesse servidor.',
            'platform' => 'A instalação inicial requer Debian 13.',
            'existing' => 'Já existe Unbound ou configuração de Unbound no servidor. Use o fluxo de adoção quando estiver disponível.',
            'systemd' => 'O servidor precisa estar executando systemd.',
            'sockets' => 'Não foi possível verificar o uso da porta DNS.',
            'port' => 'A porta 53 já está em uso no servidor.',
            'resolvconf' => 'Este servidor usa resolvconf. Revise a integração do pacote antes de instalar o Unbound.',
            'resources' => 'CPU ou RAM do servidor não comportam o perfil aprovado.',
            'listen' => 'Um dos IPs de escuta aprovados deixou de estar ativo na VM. Gere uma nova prévia.',
            'ipv6' => 'A saída DNS por IPv6 deixou de responder. Gere uma nova prévia de instalação.',
            'memory' => 'O systemd não confirmou o limite de memória aprovado. Verifique a unidade do Unbound.',
            'packages' => 'O APT falhou. Verifique os repositórios e o estado dos pacotes antes de tentar novamente.',
            'hints' => 'Não foi possível preparar um arquivo root hints válido pela InterNIC nem pela cópia do Debian.',
            'control' => 'Não foi possível gerar as chaves locais do unbound-control.',
            'trust' => 'O pacote foi instalado, mas a chave raiz de DNSSEC não pôde ser inicializada.',
            'query' => 'Falhou a resolução DNS por UDP ou TCP em um dos endereços de escuta. O ajuste foi removido.',
            'dnssec' => 'O Unbound não retornou uma resposta validada por DNSSEC. O ajuste foi removido.',
            'config', 'service' => 'A validação falhou. O arquivo de ajuste foi removido. Verifique o estado do pacote e do serviço.',
            'restore' => 'A validação falhou e o serviço não voltou após remover o ajuste. Verifique o Unbound no servidor.',
            default => 'A instalação não foi concluída. Confira a conexão e se a conta pode elevar para root com sudo ou su.',
        });
    }
}
