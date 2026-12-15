<?php

namespace App\Services;

use App\Models\RecursiveDnsServer;
use RuntimeException;
class RecursiveDnsDiagnostic
{
    public function __construct(private RecursiveDnsSsh $ssh) {}

    public function testRegisteredIpv6(RecursiveDnsServer $server): string
    {
        $address = $server->ipv6;
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return 'Cadastre e salve um endereço IPv6 na ficha do servidor.';
        }

        $interfaces = $this->ssh->execute($server, 'ip -6 -o addr show scope global', '', 12);
        if (! $interfaces->isSuccessful()) {
            return 'O painel não conseguiu consultar os endereços IPv6 da VM pelo SSH.';
        }

        preg_match_all('/\binet6\s+([^\/\s]+)\/\d+/', $interfaces->getOutput(), $matches);
        if (! in_array(inet_pton($address), array_map('inet_pton', $matches[1]), true)) {
            return 'O IPv6 cadastrado ainda não está configurado como endereço global na VM.';
        }

        $sourceProbe = file_get_contents(resource_path('scripts/recursive-dns-ipv6-source.pl'));
        $probe = $this->ssh->execute($server, 'perl - '.escapeshellarg($address), $sourceProbe, 12);

        return match ($probe->getExitCode()) {
            0 => 'O IPv6 cadastrado recebeu resposta de um servidor raiz de DNS.',
            1 => 'O IPv6 cadastrado está na VM, mas a consulta aos servidores raiz ficou sem resposta.',
            3 => 'O IPv6 está na VM, mas o sistema não conseguiu usá-lo como origem da consulta.',
            default => 'Não foi possível executar a sonda de DNS por IPv6 na VM.',
        };
    }

    public function run(RecursiveDnsServer $server): array
    {
        $probe = file_get_contents(resource_path('scripts/recursive-dns-ipv6-probe.sh'));
        $script = <<<'SH'
            export LC_ALL=C
            printf 'hostname=%s\n' "$(hostname)"
            printf 'system=%s\n' "$(sed -n 's/^PRETTY_NAME=//p' /etc/os-release | tr -d '"')"
            os_id="$(sed -n 's/^ID=//p' /etc/os-release | tr -d '"')"
            os_version="$(sed -n 's/^VERSION_ID=//p' /etc/os-release | tr -d '"')"
            printf 'platform=%s:%s\n' "$os_id" "$os_version"
            printf 'cpu=%s\n' "$(getconf _NPROCESSORS_ONLN)"
            printf 'ram_mib=%s\n' "$(awk '/^MemTotal:/ {print int($2/1024)}' /proc/meminfo)"
            command -v unbound >/dev/null 2>&1 || [ -x /usr/sbin/unbound ]
            printf 'unbound=%s\n' "$?"
            systemctl is-active --quiet unbound 2>/dev/null
            printf 'active=%s\n' "$?"
            if command -v ip >/dev/null 2>&1; then
                printf 'interfaces=%s\n' "$(ip -o link show | awk -F': ' '{print $2}' | paste -sd,)"
                default_iface="$( { ip -4 route show default; ip -6 route show default; } | awk '{ for (i = 1; i < NF; i++) if ($i == "dev") { print $(i + 1); exit } }')"
                listen_ips="$(ip -o addr show scope global up | awk -v device="$default_iface" '
                    ($3 == "inet" || $3 == "inet6") && $0 !~ / (tentative|dadfailed|deprecated)( |$)/ {
                        sub(/\/.*/, "", $4)
                        if (!($3 in first)) first[$3] = $4
                        if ($2 == device && !($3 in primary)) primary[$3] = $4
                    }
                    END {
                        ipv4 = ("inet" in primary) ? primary["inet"] : first["inet"]
                        ipv6 = ("inet6" in primary) ? primary["inet6"] : first["inet6"]
                        if (ipv4 != "") print ipv4
                        if (ipv6 != "") print ipv6
                    }' | paste -sd,)"
                printf 'listen_ips=%s\n' "$listen_ips"
            fi
            if command -v ss >/dev/null 2>&1; then
                printf 'port_53=%s\n' "$(ss -H -lntu 'sport = :53' | wc -l)"
            fi
            if dns_ipv6_root_responds; then
                printf 'ipv6_dns=1\n'
            else
                printf 'ipv6_dns=0\n'
            fi
            SH;
        $process = $this->ssh->execute($server, 'sh -s', $probe."\n".$script, 18);

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Falha na conexão, autenticação ou execução do diagnóstico SSH.');
        }

        $result = [];
        foreach (explode("\n", $process->getOutput()) as $line) {
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            if ($key === 'listen_ips') {
                $result[$key] = array_values(array_filter(explode(',', $value), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP)));
            }
            if (in_array($key, ['hostname', 'system', 'platform', 'cpu', 'ram_mib', 'unbound', 'active', 'interfaces', 'port_53', 'ipv6_dns'], true)) {
                $result[$key] = mb_strcut(mb_scrub($value, 'UTF-8'), 0, 240, 'UTF-8');
            }
        }
        if (! isset($result['hostname'], $result['unbound'], $result['active'])) {
            throw new RuntimeException('O servidor não retornou um diagnóstico válido.');
        }

        $memory = filter_var($result['ram_mib'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cpu = filter_var($result['cpu'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (($result['platform'] ?? null) === 'debian:13' && $memory && $cpu) {
            $result['recommended'] = self::recommendedProfile($cpu, $memory);
        }

        return $result;
    }

    public static function recommendedProfile(int $cpu, int $memory): array
    {
        $messageCache = match (true) {
            $memory < 6144 => 128,
            $memory < 12288 => 256,
            default => 512,
        };
        $messageCache = max(16, min($messageCache, intdiv($memory, 10)));

        return [
            'threads' => $cpu,
            'message_cache' => $messageCache,
            'record_cache' => $messageCache * 2,
        ];
    }
}
