<?php

namespace App\Services;

use App\Models\RecursiveDnsServer;
use RuntimeException;

class RecursiveDnsZabbix
{
    public function __construct(private RecursiveDnsSsh $ssh) {}

    public function install(RecursiveDnsServer $server, array $profile): void
    {
        $script = str_replace(
            '__UNBOUND_STATS__',
            file_get_contents(resource_path('scripts/recursive-dns-unbound-stats.sh')),
            file_get_contents(resource_path('scripts/install-recursive-zabbix.sh')),
        );
        $command = sprintf(
            'timeout -k 5s 125s sh -c %s zabbix-install %s %s </dev/null',
            escapeshellarg($script), escapeshellarg(implode(',', $profile['endpoints'])), escapeshellarg($profile['hostname']),
        );
        $result = $this->ssh->executeAsRoot($server, $command, 135);
        preg_match_all('/^zabbix-install:([a-z]+)$/m', $result->getOutput(), $statuses);
        $status = end($statuses[1]);
        if ($result->isSuccessful() && $status === 'ok') {
            return;
        }

        throw new RuntimeException(match ($status) {
            'busy' => 'Já há uma instalação do Zabbix em execução na VM.',
            'platform' => 'O instalador do Zabbix Agent 2 requer Debian 13.',
            'unbound' => 'O Unbound precisa estar ativo antes de instalar o coletor.',
            'existing' => 'Já existe uma instalação ou configuração do Zabbix Agent 2 na VM.',
            'packages' => 'Não foi possível instalar os pacotes do Zabbix Agent 2.',
            'config' => 'A validação da configuração do agente ou do sudoers falhou.',
            'collector' => 'O item unbound.stats não conseguiu ler as métricas do Unbound.',
            'service' => 'O Zabbix Agent 2 não iniciou.',
            default => 'Não foi possível concluir a instalação do Zabbix Agent 2 via SSH.',
        });
    }
}
