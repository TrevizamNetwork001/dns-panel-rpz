<?php

declare(strict_types=1);

// Read back the stored gzip, including its trailer. A truncated file can
// yield all payload bytes without ever reaching ZLIB_STREAM_END.
function verifyRpzGzip(string $path, object $version): bool
{
    $input = fopen($path, 'rb');
    if (!$input) {
        return false;
    }
    $decoder = inflate_init(ZLIB_ENCODING_GZIP);
    $hash = hash_init('sha256');
    $size = 0;
    try {
        while (!feof($input)) {
            $chunk = fread($input, 16384);
            if ($chunk === false || $chunk === '') {
                return false;
            }
            $data = @inflate_add($decoder, $chunk);
            if ($data === false || ($size += strlen($data)) > $version->file_size) {
                return false;
            }
            hash_update($hash, $data);
            if (inflate_get_status($decoder) === ZLIB_STREAM_END) {
                return inflate_get_read_len($decoder) === filesize($path)
                    && $size === (int) $version->file_size
                    && hash_equals($version->file_hash, hash_final($hash));
            }
        }
        return false;
    } finally {
        fclose($input);
    }
}

function archiveRpz(string $path, object $version, int $mtime): int
{
    $gzip = $path.'.gz';
    $tmp = $gzip.'.part';
    // Only the process holding the retention lock can write this temporary file.
    if (is_link($tmp) || (file_exists($tmp) && (!is_file($tmp) || !unlink($tmp)))) {
        throw new RuntimeException('Temporário inválido');
    }
    if (!file_exists($gzip)) {
        $output = fopen($tmp, 'xb');
        if (!$output) {
            throw new RuntimeException('Falha ao criar temporário');
        }
        try {
            $input = fopen($path, 'rb');
            if (!$input || !chmod($tmp, 0440)) {
                throw new RuntimeException('Falha ao abrir versão');
            }
            $encoder = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 1]);
            while (!feof($input)) {
                $chunk = fread($input, 262144);
                if ($chunk === false) {
                    throw new RuntimeException('Falha de leitura');
                }
                $data = deflate_add($encoder, $chunk, feof($input) ? ZLIB_FINISH : ZLIB_NO_FLUSH);
                if ($data === false || fwrite($output, $data) !== strlen($data)) {
                    throw new RuntimeException('Falha de compactação');
                }
            }
            fclose($input);
            if (!touch($tmp, $mtime) || !fsync($output)) {
                throw new RuntimeException('Falha ao gravar arquivo');
            }
            fclose($output);
            clearstatcache(true, $tmp);
            if (filesize($tmp) >= $version->file_size) {
                return 0;
            }
            if (!verifyRpzGzip($tmp, $version) || !rename($tmp, $gzip)) {
                throw new RuntimeException('Falha na validação ou publicação do gzip');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    } elseif (!verifyRpzGzip($gzip, $version)) {
        throw new RuntimeException('Gzip anterior inválido');
    }
    // A restart between rename and unlink leaves two valid copies.
    $saved = $version->file_size - filesize($gzip);
    if (!unlink($path)) {
        throw new RuntimeException('Original preservado após compactação');
    }
    return $saved;
}

// Publicações são imutáveis. O painel promove apenas novos candidatos e
// mantém os metadados das versões substituídas para auditoria.
function retainRpz(PDO $db, string $root, bool $apply, int $now): array
{
    $root = realpath($root) ?: throw new RuntimeException('Diretório privado ausente');
    $lock = fopen($root, 'r');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Retenção já em execução');
    }
    $cutoff = $now - 14 * 86400;
    $timezone = new DateTimeZone('America/Sao_Paulo');
    $stats = ['apply' => $apply, 'verified' => 0, 'skipped_zones' => [], 'eligible' => 0, 'bytes' => 0, 'removed' => 0,
        'to_compress' => 0, 'compress_bytes' => 0, 'compressed' => 0, 'saved' => 0, 'errors' => 0];
    $zones = $db->query("SELECT z.id, z.current_version_id, v.file_path, v.file_hash
        FROM rpz_zones z LEFT JOIN rpz_zone_versions v
          ON v.id=z.current_version_id AND v.rpz_zone_id=z.id AND v.status='published'
        WHERE z.current_version_id IS NOT NULL")->fetchAll(PDO::FETCH_OBJ);
    $candidates = $db->prepare("SELECT * FROM (
        SELECT id, file_path, file_size, file_hash, published_at, status,
               row_number() OVER (ORDER BY published_at DESC, id DESC) AS position
        FROM rpz_zone_versions WHERE rpz_zone_id=? AND status IN ('published','superseded')
        ) AS history WHERE position > 10 AND status='superseded'
        AND datetime(published_at) IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM rpz_zones WHERE current_version_id=history.id)");
    foreach ($zones as $zone) {
        $prefix = "rpz/{$zone->id}/versions/";
        $current = $prefix.$zone->current_version_id.'.zone';
        $path = "$root/$current";
        if ($zone->file_path !== $current || realpath($path) !== $path || !is_file($path)
            || !is_readable($path) || hash_file('sha256', $path) !== $zone->file_hash) {
            $stats['skipped_zones'][] = $zone->id;
            continue;
        }
        $stats['verified']++;
        $candidates->execute([$zone->id]);
        foreach ($candidates->fetchAll(PDO::FETCH_OBJ) as $version) {
            $relative = $prefix.$version->id.'.zone';
            $path = "$root/$relative";
            $gzip = $path.'.gz';
            if ($version->file_path !== $relative || is_link($path) || is_link($gzip)) {
                continue;
            }
            $published = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $version->published_at, $timezone);
            if (!$published || $published->format('Y-m-d H:i:s') !== $version->published_at) {
                continue;
            }
            foreach ([$path, $gzip] as $file) {
                if (realpath($file) !== $file || !is_file($file)) {
                    continue;
                }
                $info = stat($file);
                if (!$info || ($file === $path && $info['size'] !== (int) $version->file_size)) {
                    continue;
                }
                $last = max($info['mtime'], $published->getTimestamp());
                if ($last < $cutoff) {
                    $stats['eligible']++;
                    $stats['bytes'] += $info['size'];
                    if ($apply) {
                        if (!unlink($file)) {
                            throw new RuntimeException("Falha ao remover $file");
                        }
                        $stats['removed']++;
                    }
                } elseif ($file === $path && $last < $now - 86400) {
                    $stats['to_compress']++;
                    $stats['compress_bytes'] += $info['size'];
                    if ($apply) {
                        try {
                            $saved = archiveRpz($path, $version, $info['mtime']);
                            $stats['saved'] += $saved;
                            if ($saved > 0) {
                                $stats['compressed']++;
                                if ($stats['compressed'] % 100 === 0) {
                                    echo gmdate('c').' '.json_encode($stats).PHP_EOL;
                                }
                            }
                        } catch (Throwable $e) {
                            $stats['errors']++;
                            error_log($relative.' '.$e->getMessage());
                        }
                    }
                }
            }
        }
    }

    fclose($lock);
    return $stats;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc > 2 || !in_array($argv[1] ?? '--dry-run', ['--dry-run', '--apply'], true)) {
        throw new InvalidArgumentException('Use --dry-run ou --apply');
    }
    // On startup a read-only mount cannot create SQLite's WAL/SHM files.
    // Wait for the app or queue to open the database. Never ignore a live WAL.
    for ($attempt = 0; ; $attempt++) {
        try {
            $db = new PDO('sqlite:file:/data/database.sqlite?mode=ro');
            $db->exec('PRAGMA query_only=ON');
            $db->query('SELECT 1 FROM rpz_zones LIMIT 1')->closeCursor();
            break;
        } catch (PDOException $e) {
            if ($attempt >= 30 || !in_array($e->errorInfo[1] ?? null, [5, 14], true)) {
                throw $e;
            }
            $db = null;
            sleep(2);
        }
    }
    $stats = retainRpz($db, '/var/www/html/storage/app/private', ($argv[1] ?? '') === '--apply', time());
    echo gmdate('c').' '.json_encode($stats, JSON_THROW_ON_ERROR).PHP_EOL;
    exit($stats['errors'] ? 1 : 0);
}
