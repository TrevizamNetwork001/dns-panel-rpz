<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\TelegramNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class HealthCheck extends Command
{
    protected $signature = 'health:check';

    protected $description = 'Verifica disco, validade do certificado TLS e se o site responde; registra anomalias na auditoria';

    private const DISK_WARNING_PERCENT = 85;

    private const CERT_WARNING_DAYS = 14;

    private const CERT_PATH = '/etc/letsencrypt/live/rpz.trevizamnetwork.com.br/cert.pem';

    private const HEALTH_URL = 'https://rpz.trevizamnetwork.com.br/up';

    public function handle(TelegramNotifier $telegram): int
    {
        $lock = Cache::lock('rpz-health-check', 150);
        if (! $lock->get()) {
            $this->info('Já existe uma verificação em andamento.');

            return self::SUCCESS;
        }

        try {
            $uptime = $this->uptimeSeconds();
            if ($uptime !== null) {
                $this->checkReboot($telegram, $uptime);
                if ($uptime < 300) {
                    $this->info('Servidor em inicialização. Verificação adiada até o próximo ciclo.');

                    return self::SUCCESS;
                }
            }

            return $this->checkHealth($telegram);
        } finally {
            $lock->release();
        }
    }

    protected function uptimeSeconds(): ?int
    {
        $raw = @file_get_contents('/proc/uptime');

        return $raw !== false && preg_match('/^([0-9]+)\./', $raw, $matches) ? (int) $matches[1] : null;
    }

    protected function bootId(): string
    {
        return trim((string) @file_get_contents('/proc/sys/kernel/random/boot_id'));
    }

    private function checkReboot(TelegramNotifier $telegram, int $uptime): void
    {
        $id = $this->bootId();
        if ($id === '') {
            return;
        }

        $key = 'server_boot_state';
        $state = json_decode(Setting::get($key, '{}'), true) ?: [];
        $boot = now()->subSeconds($uptime)->setTimezone('America/Sao_Paulo');
        if (($state['id'] ?? null) !== $id) {
            // A primeira leitura estabelece a referência sem anunciar um reboot antigo.
            $state = ['id' => $id, 'pending' => isset($state['id'])];
            DB::transaction(function () use ($key, $state, $boot) {
                Setting::set($key, json_encode($state, JSON_THROW_ON_ERROR));
                if ($state['pending']) {
                    AuditLog::create([
                        'action' => 'server.reboot',
                        'description' => 'Servidor reiniciado em '.$boot->format('d/m/Y H:i').' (horário de Brasília).',
                        'created_at' => now(),
                    ]);
                }
            });
        }

        if ($state['pending'] && $telegram->notifyServerReboot($boot, $uptime)) {
            $state['pending'] = false;
            Setting::set($key, json_encode($state, JSON_THROW_ON_ERROR));
        }
    }

    private function checkHealth(TelegramNotifier $telegram): int
    {
        $key = 'health_monitor_state';
        $state = json_decode(Setting::get($key, '{}'), true) ?: [];
        $start = now();
        [$disk, $problems] = $this->checkDisk($state['disk_low'] ?? false);
        foreach (range(1, 3) as $attempt) {
            $site = $this->checkSiteUp();
            if (($site[0]['action'] ?? null) !== 'health.site_down') {
                break;
            }
            if ($attempt < 3) {
                Sleep::sleep(30);
            } else {
                $site[0]['description'] .= ' Falha em três tentativas.';
            }
        }
        $problems = array_merge($problems, $site);
        if (config('health.certificate_path') !== 'https') {
            $problems = array_merge($problems, $this->checkCert());
        }

        $records = $problems ?: [['action' => 'health.ok', 'description' => $disk.' Certificado e site OK.']];
        foreach ($records as $record) {
            AuditLog::create($record + ['user_id' => null, 'empresa_id' => null, 'ip_address' => null, 'created_at' => now()]);
            if ($problems) {
                $this->warn($record['description']);
            } else {
                $this->info($record['description']);
            }
        }

        $sent = $state['sent'] ?? [];
        if (! $problems) {
            if ($sent) {
                $telegram->notifyHealthRecovered($disk, array_keys($sent), new \DateTimeImmutable(min($sent)));
            }
            if ($state) {
                Setting::set($key, '{}');
            }

            return self::SUCCESS;
        }

        $actions = array_column($problems, 'action');
        if (! in_array('health.disk_unreadable', $actions, true)) {
            $state['disk_low'] = in_array('health.disk_low', $actions, true);
        }
        // A falha pode voltar enquanto outro componente continua em alerta.
        $active = array_intersect_key($state['active'] ?? [], array_flip($actions));
        foreach ($actions as $action) {
            $active[$action] ??= ['since' => $start->toAtomString(), 'sent' => false];
        }
        $new = array_filter($problems, fn ($problem) => ! $active[$problem['action']]['sent']);
        if ($new && $telegram->notifyHealthProblems(array_values($new))) {
            foreach ($new as $problem) {
                $action = $problem['action'];
                $active[$action]['sent'] = true;
                $sent[$action] ??= $active[$action]['since'];
            }
        }
        $state['active'] = $active;
        $state['sent'] = $sent;
        Setting::set($key, json_encode($state, JSON_THROW_ON_ERROR));

        return self::FAILURE;
    }

    private static function diskAlert(float $usage, bool $active): bool
    {
        return $usage >= ($active ? 80 : self::DISK_WARNING_PERCENT);
    }

    /** @return array{string, list<array{action: string, description: string}>} */
    private function checkDisk(bool $active): array
    {
        $path = config('health.disk_path', '/');
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if ($total === false || $total <= 0 || $free === false) {
            return ['', [['action' => 'health.disk_unreadable', 'description' => 'Não foi possível consultar o espaço em disco.']]];
        }

        $usedPercent = 100 * ($total - $free) / $total;

        $summary = sprintf(
            'Disco em %s%% de uso. %s GiB livres de %s GiB. Alerta a partir de %d%%.',
            number_format($usedPercent, 1, ',', '.'),
            number_format($free / 1073741824, 1, ',', '.'),
            number_format($total / 1073741824, 1, ',', '.'),
            self::DISK_WARNING_PERCENT,
        );

        return [$summary, self::diskAlert($usedPercent, $active)
            ? [['action' => 'health.disk_low', 'description' => $summary.' Normalização abaixo de 80%.']]
            : []];
    }

    private function checkCert(): array
    {
        $path = config('health.certificate_path', self::CERT_PATH);
        if (! is_readable($path)) {
            return [[
                'action' => 'health.cert_unreadable',
                'description' => 'Não foi possível ler o certificado TLS para checar a validade.',
            ]];
        }

        return $this->checkCertificateContents((string) file_get_contents($path));
    }

    private function checkCertificateContents(string $pem): array
    {
        $cert = @openssl_x509_parse($pem);

        if (! $cert || empty($cert['validTo_time_t'])) {
            return [[
                'action' => 'health.cert_unreadable',
                'description' => 'Não foi possível interpretar o certificado TLS.',
            ]];
        }

        $diasRestantes = (int) floor(($cert['validTo_time_t'] - time()) / 86400);

        if ($diasRestantes <= self::CERT_WARNING_DAYS) {
            return [[
                'action' => 'health.cert_expiring',
                'description' => "Certificado TLS expira em {$diasRestantes} dia(s) — renovação automática do Certbot deveria cuidar disso, mas confira",
            ]];
        }

        return [];
    }

    private function checkSiteUp(): array
    {
        $url = config('health.url', self::HEALTH_URL);
        try {
            $remoteCertificate = config('health.certificate_path') === 'https';
            $request = Http::connectTimeout(5)->timeout(5);
            if ($remoteCertificate) {
                $request->withOptions(['curl' => [CURLOPT_CERTINFO => true], 'allow_redirects' => false]);
            }
            $response = $request->get($url);
        } catch (\Throwable $e) {
            return [[
                'action' => 'health.site_down',
                'description' => 'O endereço de verificação do painel não respondeu.',
            ]];
        }

        if (! $response->successful()) {
            return [[
                'action' => 'health.site_down',
                'description' => 'O painel respondeu à verificação com status '.$response->status().'.',
            ]];
        }

        if ($remoteCertificate) {
            return $this->checkCertificateContents($response->handlerStats()['certinfo'][0]['Cert'] ?? '');
        }

        return [];
    }
}
