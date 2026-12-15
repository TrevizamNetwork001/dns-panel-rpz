<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class BotnetRpzPublication
{
    public const POLL_MINUTES = 40;

    public const FEED_URL = 'https://botnet.cl/api/v2/c2';

    private const CATALOG_HASH = 'rpz:botnet-catalog:hash';

    public static function pendingHash(): ?string
    {
        $hash = hash('sha256', implode("\n", self::rules()));

        return Cache::get(self::CATALOG_HASH) === $hash ? null : $hash;
    }

    public static function needsRefresh(): bool
    {
        if (! is_file(self::path())) {
            return false;
        }

        try {
            return self::pendingHash() !== null;
        } catch (\RuntimeException) {
            // O comando registra o erro sem interromper os outros filtros do agendador.
            return true;
        }
    }

    public static function markRefreshed(string $hash): void
    {
        Cache::forever(self::CATALOG_HASH, $hash);
    }

    /** O download tem uma única execução por vez, protegida por withoutOverlapping. */
    public static function recordPoll(bool $success): void
    {
        $path = storage_path('logs/botnet-c2.json');
        $now = now();
        $cutoff = $now->getTimestamp() - 86400;
        $rows = is_file($path) ? json_decode(File::get($path), true) : [];
        $recent = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $at = $row['timestamp'] ?? null;
            if (is_int($at) && $at > $cutoff && $at < $now->getTimestamp() && is_bool($row['success'] ?? null)) {
                $recent[] = ['timestamp' => $at, 'success' => $row['success']];
            }
        }
        $recent[] = ['timestamp' => $now->getTimestamp(), 'success' => $success];
        File::replace($path, json_encode($recent, JSON_THROW_ON_ERROR)."\n", 0640);
    }

    public static function path(): string
    {
        return storage_path('app/botnet-c2.zone');
    }

    /** @return list<string> RPZ trigger owners from the last published zone. */
    public static function rules(): array
    {
        $contents = @file_get_contents(self::path());
        if ($contents === false) {
            throw new \RuntimeException('Zona botnet.cl — C2 indisponível.');
        }

        preg_match_all('/^((?:32(?:\.[0-9]{1,3}){4}|128(?:\.(?:[0-9a-f]{1,4}|zz)){1,8})\.rpz-ip) IN CNAME \.$/m', $contents, $matches);
        if ($matches[1] === []) {
            throw new \RuntimeException('Zona botnet.cl — C2 sem regras válidas.');
        }

        return $matches[1];
    }

    /** @return array{publishedAt: ?Carbon, ipCount: ?int, diario?: array} */
    public static function status(?int $days = null): array
    {
        $daily = [];
        if ($days !== null) {
            $today = now()->startOfDay();
            for ($offset = $days - 1; $offset >= 0; $offset--) {
                $date = $today->copy()->subDays($offset)->toDateString();
                $daily[$date] = ['dia' => $date, 'adicionados' => 0, 'removidos' => 0];
            }
        }

        $zone = @fopen(self::path(), 'rb');
        if ($zone === false) {
            return ['publishedAt' => null, 'ipCount' => null, 'diario' => array_values($daily)];
        }

        try {
            $contents = stream_get_contents($zone);
            $stat = fstat($zone);
            if ($contents !== false && $stat !== false) {
                if ($daily) {
                    preg_match_all('/^; change (\d+) (\d+) (\d+)$/m', $contents, $events, PREG_SET_ORDER);
                    foreach ($events as [, $timestamp, $added, $removed]) {
                        $date = Carbon::createFromTimestamp((int) $timestamp, config('app.timezone'))->toDateString();
                        if (isset($daily[$date])) {
                            $daily[$date]['adicionados'] += (int) $added;
                            $daily[$date]['removidos'] += (int) $removed;
                        }
                    }
                }

                return [
                    'publishedAt' => Carbon::createFromTimestamp($stat['mtime'], config('app.timezone')),
                    'ipCount' => substr_count($contents, '.rpz-ip IN CNAME .'),
                    'diario' => array_values($daily),
                ];
            }
        } finally {
            fclose($zone);
        }

        return ['publishedAt' => null, 'ipCount' => null, 'diario' => array_values($daily)];
    }
}
