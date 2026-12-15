<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class BotnetRpzPublication
{
    public const POLL_MINUTES = 40;

    public const FEED_URL = 'https://botnet.cl/api/v2/c2';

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
