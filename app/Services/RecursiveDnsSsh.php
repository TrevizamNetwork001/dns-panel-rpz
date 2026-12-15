<?php

namespace App\Services;

use App\Models\RecursiveDnsServer;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Process\Process;

class RecursiveDnsSsh
{
    public function executeAsRoot(RecursiveDnsServer $server, string $command, int $timeout, ?callable $onOutput = null): Process
    {
        if ($server->ssh_user === 'root') {
            return $this->execute($server, $command, '', $timeout, $onOutput);
        }

        $escaped = escapeshellarg($command);
        $command = "if command -v sudo >/dev/null 2>&1; then sudo -S -p '' -- sh -c "
            .$escaped.'; else su - root -c '.$escaped.'; fi';

        return $this->execute($server, $command, $server->ssh_password."\n", $timeout, $onOutput);
    }

    public function execute(RecursiveDnsServer $server, string $command, string $input, int $timeout, ?callable $onOutput = null): Process
    {
        $address = $server->sshAddress();
        $cacheKey = $this->hostKeyCacheKey($server);
        $keys = Cache::get($cacheKey, []);
        if (! isset($keys[$server->ssh_fingerprint])) {
            $keys = $this->hostKeys($server);
            Cache::put($cacheKey, $keys, now()->addMinutes(15));
        }

        if ($server->ssh_fingerprint === '') {
            $fingerprint = array_search('ssh-ed25519', array_map(
                fn (string $key) => explode(' ', $key, 2)[0],
                $keys,
            ), true) ?: array_key_first($keys);
            $updated = $server->newQuery()->whereKey($server->getKey())
                ->where('ssh_family', $server->ssh_family)
                ->where($server->ssh_family == 6 ? 'ipv6' : 'ipv4', $address)
                ->where('ssh_port', $server->ssh_port)
                ->where('ssh_fingerprint', '')
                ->update(['ssh_fingerprint' => $fingerprint]);
            if (! $updated) {
                throw new RuntimeException('O cadastro SSH mudou durante a conexão. Tente novamente.');
            }
            $server->ssh_fingerprint = $fingerprint;
            $server->syncOriginalAttribute('ssh_fingerprint');
        }

        $key = $keys[$server->ssh_fingerprint] ?? null;
        if ($key === null) {
            throw new RuntimeException('A identidade SSH mudou. Verifique a identidade do servidor antes de usar o diagnóstico autenticado.');
        }
        $host = $server->ssh_port == 22 ? $address : "[$address]:{$server->ssh_port}";
        $hostKey = $host.' '.$key."\n";

        $directory = sys_get_temp_dir().'/recursive-dns-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Não foi possível preparar a conexão SSH.');
        }

        try {
            file_put_contents("$directory/known_hosts", $hostKey);
            file_put_contents("$directory/password", $server->ssh_password);

            $process = new Process([
                'ssh', '-F', '/dev/null', '-T', '-p', (string) $server->ssh_port, '-l', $server->ssh_user,
                '-o', 'StrictHostKeyChecking=yes', '-o', "UserKnownHostsFile=$directory/known_hosts",
                '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'ConnectTimeout=8',
                '-o', 'PubkeyAuthentication=no', '-o', 'PreferredAuthentications=password', '-o', 'NumberOfPasswordPrompts=1',
                '--', $address, $command,
            ], null, [
                'SSH_ASKPASS' => resource_path('scripts/recursive-dns-ssh-askpass.sh'),
                'SSH_ASKPASS_REQUIRE' => 'force',
                'DNS_RECURSIVE_SSH_PASSWORD_FILE' => "$directory/password",
            ]);
            $process->setTimeout($timeout)->setInput($input)->run($onOutput);

            return $process;
        } finally {
            foreach (['known_hosts', 'password'] as $file) {
                if (is_file("$directory/$file")) {
                    unlink("$directory/$file");
                }
            }
            rmdir($directory);
        }
    }

    public function responds(RecursiveDnsServer $server): bool
    {
        return ($server->ipv4 && $this->respondsAt($server->ipv4, $server->ssh_port))
            || ($server->ipv6 && $this->respondsAt($server->ipv6, $server->ssh_port));
    }

    private function respondsAt(string $address, int $port): bool
    {
        $host = str_contains($address, ':') ? "[$address]" : $address;
        $socket = @stream_socket_client("tcp://{$host}:{$port}", timeout: 3);

        if ($socket === false) {
            return false;
        }

        try {
            stream_set_timeout($socket, 3);
            // SSH servers may send a few text lines before their protocol identification.
            for ($line = 0; $line < 5; $line++) {
                $banner = fgets($socket, 256);
                if ($banner === false) {
                    return false;
                }
                if (preg_match('/\ASSH-(?:2\.0|1\.99)-[!-~]+(?: [ -~]*)?\r?\n\z/', $banner)) {
                    return true;
                }
            }

            return false;
        } finally {
            fclose($socket);
        }
    }

    private function hostKeyCacheKey(RecursiveDnsServer $server): string
    {
        return 'dns-recursivo:ssh-host-keys:'.hash('sha256', $server->sshAddress().'|'.$server->ssh_port);
    }

    private function hostKeys(RecursiveDnsServer $server): array
    {
        $scan = new Process(['ssh-keyscan', '-T', '8', '-p', (string) $server->ssh_port, '--', $server->sshAddress()]);
        $scan->setTimeout(10)->run();

        $keys = [];
        foreach (explode("\n", $scan->getOutput()) as $line) {
            $fields = preg_split('/\s+/', trim($line));
            if (count($fields) !== 3 || str_starts_with($fields[0], '#')) {
                continue;
            }

            $key = base64_decode($fields[2], true);
            if ($key !== false && $key !== '') {
                $fingerprint = 'SHA256:'.rtrim(base64_encode(hash('sha256', $key, true)), '=');
                $keys[$fingerprint] = $fields[1].' '.$fields[2];
            }
        }

        if ($keys === []) {
            throw new RuntimeException('O painel não recebeu uma chave SSH. Confira o IP, a porta e se o firewall permite acesso a partir do painel.');
        }

        return $keys;
    }
}
