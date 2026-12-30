<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramNotifier
{
    public function config(): array
    {
        return [
            'ativo' => Setting::get('telegram_ativo', '1') === '1',
            'bot_token' => Setting::getEncrypted('telegram_bot_token') ?: config('services.telegram.bot_token'),
            'chat_id' => Setting::get('telegram_chat_id') ?: config('services.telegram.cadastros_chat_id'),
            'thread_id' => Setting::get('telegram_thread_id') ?: config('services.telegram.cadastros_thread_id'),
        ];
    }

    public function notifyCadastro(string $empresaNome, string $responsavelNome, string $email): bool
    {
        $texto = "🆕 <b>Novo cadastro no painel RPZ</b>\n\n"
            .'<b>Empresa:</b> '.e($empresaNome)."\n"
            .'<b>Responsável:</b> '.e($responsavelNome)."\n"
            .'<b>E-mail:</b> '.e($email)."\n\n"
            .'Status: aguardando aprovação.';

        return $this->send($texto);
    }

    public function notifyR2Usage(int $bytes): bool
    {
        $percent = number_format(100 * $bytes / R2BackupUploader::REFERENCE_BYTES, 2, ',', '.');
        $gb = number_format($bytes / 1_000_000_000, 3, ',', '.');

        return $this->send("⚠️ <b>DNS Panel RPZ · Espaço no R2</b>\n"
            ."O consumo atingiu ".R2BackupUploader::ALERT_PERCENT."% ou mais da referência de 10 GB.\n"
            ."Uso do bucket: {$gb} GB ({$percent}%). Confira Configurações → Backup.");
    }

    public function sendTest(): bool
    {
        return $this->send('✅ Teste de conexão do painel RPZ. Se você está vendo isso, a integração funciona.');
    }

    /**
     * @param  array<int, array{action: string, description: string}>  $problemas
     */
    public function notifyHealthProblems(array $problemas, bool $ongoing = false): bool
    {
        if ($problemas === []) {
            return false;
        }

        $title = $ongoing ? 'Ainda há falhas' : 'Falha na verificação';
        $lines = ["🚨 <b>DNS Panel RPZ · {$title}</b>", $this->healthHost(), ''];
        foreach ($problemas as $problem) {
            $lines[] = '• '.e($problem['description']);
        }
        $lines[] = "\nVerificação em ".$this->healthTime(now())."\nHorário de Brasília";

        return $this->send(implode("\n", $lines));
    }

    public function notifyServerReboot(\DateTimeInterface $boot, int $uptime): bool
    {
        return $this->send(implode("\n", [
            '🔄 <b>DNS Panel RPZ · Servidor reiniciado</b>',
            $this->healthHost(),
            '',
            'Inicialização em '.$this->healthTime($boot).' (horário de Brasília)',
            sprintf('Tempo ligado: %dh %02dmin %02ds', intdiv($uptime, 3600), intdiv($uptime, 60) % 60, $uptime % 60),
            'O monitor não identificou a causa da reinicialização.',
        ]));
    }

    private function healthTime(\DateTimeInterface $time): string
    {
        return \DateTimeImmutable::createFromInterface($time)
            ->setTimezone(new \DateTimeZone('America/Sao_Paulo'))
            ->format('d/m/Y H:i');
    }

    private function healthHost(): string
    {
        $host = parse_url(config('health.url') ?: config('app.url'), PHP_URL_HOST);

        return e($host ?: 'Painel RPZ');
    }

    /** @param  list<string>  $actions */
    public function notifyHealthRecovered(string $disk, array $actions, \DateTimeInterface $firstFailure): bool
    {
        $lines = ['✅ <b>DNS Panel RPZ · Tudo normalizado</b>', $this->healthHost(), ''];
        if (in_array('health.site_down', $actions, true)) {
            $lines[] = '• O site voltou a responder com sucesso.';
        }
        if (array_intersect($actions, ['health.cert_expiring', 'health.cert_unreadable'])) {
            $lines[] = '• Certificado TLS verificado e fora do período de alerta.';
        }
        if (array_intersect($actions, ['health.disk_low', 'health.disk_unreadable'])) {
            $lines[] = '• '.e($disk);
        }
        $lines[] = "\nPrimeira falha detectada em ".$this->healthTime($firstFailure);
        $lines[] = 'Normalização confirmada em '.$this->healthTime(now())."\nHorário de Brasília";

        return $this->send(implode("\n", $lines));
    }

    /**
     * @param  list<array{servidor: string, empresa: string, dias: int}>  $avisados
     * @param  list<array{servidor: string, empresa: string, dias: int}>  $removidos
     */
    public function notifyServidoresInativos(array $avisados, array $removidos, int $avisoDias): bool
    {
        $linhas = ['⚠️ <b>Servidores sem consultar a zona RPZ</b>'];

        if ($avisados !== []) {
            $linhas[] = "\n<b>Serão removidos em {$avisoDias} dia(s) se não voltarem a consultar:</b>";
            foreach ($avisados as $item) {
                $linhas[] = '• '.e($item['empresa']).' / '.e($item['servidor'])." — {$item['dias']} dia(s) sem consulta";
            }
        }

        if ($removidos !== []) {
            $linhas[] = "\n<b>Removidos por inatividade:</b>";
            foreach ($removidos as $item) {
                $linhas[] = '• '.e($item['empresa']).' / '.e($item['servidor'])." — {$item['dias']} dia(s) sem consulta";
            }
        }

        return $this->send(implode("\n", $linhas));
    }

    /**
     * @param  list<string>  $ips
     */
    public function notifyIpAguardandoLiberacao(string $empresa, string $servidor, array $ips, string $url): bool
    {
        return $this->send("🔐 <b>IP aguardando liberação</b>\n\n"
            .'<b>Empresa:</b> '.e($empresa)."\n"
            .'<b>Servidor:</b> '.e($servidor)."\n"
            .'<b>IP(s):</b> '.e(implode(', ', $ips))."\n\n"
            .'Libere em <b>Restrição de IP</b> do servidor: '.e($url));
    }

    public function notifyUnboundReleaseComCve(string $versao, string $url, int $qtdCves): bool
    {
        return $this->send("🛡️ <b>Novo release do Unbound com possível CVE</b>\n\n"
            .'<b>Versão:</b> '.e($versao)."\n"
            .'<b>Identificadores CVE no changelog:</b> ~'.$qtdCves."\n\n"
            .'Revise e, se aplicável, atualize a página /unbound-seguranca do painel: '.e($url));
    }

    public function notifyAnatelPublished(int $importId, int $added, int $reactivated): bool
    {
        return $this->send("<b>ANATEL · Feed RPZ publicado</b>\nImportação nº {$importId}\nDomínios novos: {$added}\nDomínios reativados: {$reactivated}");
    }

    private function send(string $texto): bool
    {
        $config = $this->config();

        if (! $config['ativo'] || ! $config['bot_token'] || ! $config['chat_id']) {
            return false;
        }

        $payload = [
            'chat_id' => $config['chat_id'],
            'text' => $texto,
            'parse_mode' => 'HTML',
        ];

        if ($config['thread_id']) {
            $payload['message_thread_id'] = $config['thread_id'];
        }

        try {
            $response = Http::timeout(5)->post("https://api.telegram.org/bot{$config['bot_token']}/sendMessage", $payload);

            if (! $response->successful() || $response->json('ok') !== true) {
                Log::warning('Falha ao enviar notificação Telegram', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Exceção ao enviar notificação Telegram', ['erro' => 'Falha de comunicação com Telegram.']);

            return false;
        }
    }
}
