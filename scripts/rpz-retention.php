<?php

declare(strict_types=1);

// Publicações são imutáveis. O painel promove apenas novos candidatos e
// mantém os metadados das versões substituídas para auditoria.
function retainRpz(PDO $db, string $root, bool $apply, int $now): array
{
    $root = realpath($root) ?: throw new RuntimeException('Diretório privado ausente');
    $cutoff = $now - 14 * 86400;
    $date = (new DateTimeImmutable('@'.$cutoff))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s');
    $stats = ['apply' => $apply, 'verified' => 0, 'skipped_zones' => [], 'eligible' => 0, 'bytes' => 0, 'removed' => 0];
    $zones = $db->query("SELECT z.id, z.current_version_id, v.file_path, v.file_hash
        FROM rpz_zones z LEFT JOIN rpz_zone_versions v
          ON v.id=z.current_version_id AND v.rpz_zone_id=z.id AND v.status='published'
        WHERE z.current_version_id IS NOT NULL")->fetchAll(PDO::FETCH_OBJ);
    if (!$zones) {
        throw new RuntimeException('Nenhuma zona publicada');
    }
    $candidates = $db->prepare("SELECT * FROM (
        SELECT id, file_path, file_size, published_at, status,
               row_number() OVER (ORDER BY published_at DESC, id DESC) AS position
        FROM rpz_zone_versions WHERE rpz_zone_id=? AND status IN ('published','superseded')
        ) AS history WHERE position > 10 AND status='superseded'
        AND datetime(published_at) < datetime(?)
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
        $candidates->execute([$zone->id, $date]);
        foreach ($candidates->fetchAll(PDO::FETCH_OBJ) as $version) {
            $relative = $prefix.$version->id.'.zone';
            $path = "$root/$relative";
            if ($version->file_path !== $relative || realpath($path) !== $path || !is_file($path)) {
                continue;
            }
            $info = stat($path);
            if (!$info || $info['mtime'] >= $cutoff || $info['size'] !== (int) $version->file_size) {
                continue;
            }
            $stats['eligible']++;
            $stats['bytes'] += $info['size'];
            if ($apply) {
                if (!unlink($path)) {
                    throw new RuntimeException("Falha ao remover $relative");
                }
                $stats['removed']++;
            }
        }
    }

    return $stats;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc > 2 || !in_array($argv[1] ?? '--dry-run', ['--dry-run', '--apply'], true)) {
        throw new InvalidArgumentException('Use --dry-run ou --apply');
    }
    $db = new PDO('sqlite:file:/data/database.sqlite?mode=ro');
    $db->exec('PRAGMA query_only=ON');
    $stats = retainRpz($db, '/var/www/html/storage/app/private', ($argv[1] ?? '') === '--apply', time());
    echo gmdate('c').' '.json_encode($stats, JSON_THROW_ON_ERROR).PHP_EOL;
}
