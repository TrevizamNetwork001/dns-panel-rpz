<?php

require dirname(__DIR__).'/scripts/rpz-retention.php';

$root = sys_get_temp_dir().'/retention-'.bin2hex(random_bytes(6));
$dir = "$root/rpz/1/versions";
mkdir($dir, 0700, true);
$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE rpz_zones (id INTEGER, current_version_id INTEGER);
    CREATE TABLE rpz_zone_versions (id INTEGER, rpz_zone_id INTEGER, status TEXT, file_path TEXT,
        file_hash TEXT, file_size INTEGER, published_at TEXT);
    INSERT INTO rpz_zones VALUES (1,1),(2,99)');
$insert = $db->prepare('INSERT INTO rpz_zone_versions VALUES (?,1,?,?,?,1,?)');
$now = strtotime('2026-12-15 12:00 UTC');
for ($i=1; $i<=17; $i++) {
    $path = "$dir/$i.zone";
    file_put_contents($path, 'a');
    touch($path, $i === 3 ? $now - 14*86400 : $now - 30*86400);
    $insert->execute([$i, $i === 1 ? 'published' : 'superseded',
        $i === 4 ? '../backup' : "rpz/1/versions/$i.zone", hash('sha256','a'),
        $i === 17 ? '2026-12-14' : '2026-11-01']);
}
unlink("$dir/5.zone");
symlink("$dir/1.zone", "$dir/5.zone");
$db->exec("UPDATE rpz_zone_versions SET status='failed' WHERE id=6");
foreach ([false, true, true] as $index => $apply) {
    $stats = retainRpz($db, $root, $apply, $now);
    if ($stats['verified'] !== 1 || $stats['skipped_zones'] !== [2]
        || $stats['eligible'] !== ($index === 2 ? 0 : 2)
        || $stats['removed'] !== ($index === 1 ? 2 : 0)) {
        throw new RuntimeException(json_encode($stats));
    }
    for ($i=1; $i<=17; $i++) {
        if (is_file("$dir/$i.zone") !== (!$apply || !in_array($i, [2,7]))) {
            throw new RuntimeException("Arquivo inesperado: $i");
        }
    }
}
foreach (glob("$dir/*") as $file) {
    unlink($file);
}
rmdir($dir);
rmdir("$root/rpz/1");
rmdir("$root/rpz");
rmdir($root);
echo "OK\n";
