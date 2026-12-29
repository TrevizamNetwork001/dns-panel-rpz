"""Weekly SQLite maintenance. Only the scheduler passes --apply."""
import argparse
import fcntl
import json
import os
import re
import sqlite3
import tempfile
import uuid
import zipfile
from contextlib import ExitStack, closing
from datetime import datetime, timedelta
from pathlib import Path

JOBS = {r'App\Jobs\BuildRpzZone', r'App\Jobs\NotifyRpzZone'}
KEY = re.compile(r's:7:"zoneKey";s:\d+:"((?:server|company):[1-9]\d*)";')
ARCHIVE = re.compile(r'rpz-cleanup-(\d{8}T\d{6})-[a-f0-9]{32}\.zip')
STAMP = '%Y-%m-%d %H:%M:%S'


def rows(db, sql, *args):
    return [dict(row) for row in db.execute(sql, args)]


def orphan(db, key):
    scope, number = key.split(':')
    table = {'server': 'servidores', 'company': 'empresas'}[scope]
    return not db.execute(f'SELECT 1 FROM {table} WHERE id=?', (number,)).fetchone()


def candidates(db, cutoff):
    zones, versions, failures = [], [], []
    for z in rows(db, """SELECT * FROM rpz_zones WHERE empresa_id IS NULL
            AND servidor_id IS NULL AND desired_generation=built_generation
            AND datetime(updated_at) < ? ORDER BY id""", cutoff):
        key, zid = z['zone_key'], z['id']
        if not re.fullmatch(r'(server|company):[1-9]\d*', key):
            continue
        if db.execute("SELECT 1 FROM jobs WHERE instr(payload, ?) LIMIT 1", (key,)).fetchone():
            continue
        if key.split(':')[0] != z['scope_type'] or not orphan(db, key):
            continue
        # Reject incoming references even if a foreign key would silently null them.
        if db.execute("""SELECT 1 FROM rpz_zone_versions v WHERE v.rpz_zone_id=? AND (
            EXISTS(SELECT 1 FROM rpz_zones WHERE id<>? AND current_version_id=v.id)
            OR EXISTS(SELECT 1 FROM rpz_zone_versions WHERE rpz_zone_id<>?
                      AND previous_version_id=v.id)) LIMIT 1""", (zid, zid, zid)).fetchone():
            continue
        if db.execute("""SELECT 1 FROM rpz_zone_versions WHERE rpz_zone_id<>?
                      AND file_path LIKE ? LIMIT 1""", (zid, f'rpz/{zid}/%')).fetchone():
            continue
        vs = rows(db, 'SELECT * FROM rpz_zone_versions WHERE rpz_zone_id=? ORDER BY id', zid)
        ids = {v['id'] for v in vs}
        if z['current_version_id'] is not None and z['current_version_id'] not in ids:
            continue
        if any(v['status'] == 'building' or not v['updated_at'] or v['updated_at'] >= cutoff
               or v['file_path'] not in (None, f"rpz/{zid}/versions/{v['id']}.zone") for v in vs):
            continue
        zones.append(z)
        versions.extend(vs)

    for row in db.execute("""SELECT * FROM failed_jobs WHERE datetime(failed_at) < ?
                             ORDER BY id""", (cutoff,)):
        try:
            payload = json.loads(row['payload'])
            if payload['displayName'] not in JOBS:
                continue
            key = KEY.search(payload['data']['command']).group(1)
        except (ValueError, KeyError, TypeError, AttributeError):
            continue
        # Never deserialize queued PHP objects or retry stale notifications.
        recovered = db.execute("""SELECT 1 FROM rpz_zones z JOIN rpz_zone_versions v
            ON v.id=z.current_version_id AND v.rpz_zone_id=z.id
            WHERE z.zone_key=? AND z.desired_generation=z.built_generation
            AND v.status='published' AND v.published_at>?""", (key, row['failed_at'])).fetchone()
        if recovered or orphan(db, key):
            failures.append(dict(row))
    return {'rpz_zones': zones, 'rpz_zone_versions': versions, 'failed_jobs': failures}


def artifacts(root, data):
    files = {}
    for z in data['rpz_zones']:
        base = root / 'rpz' / str(z['id'])
        if base.resolve() != base:
            raise ValueError('Diretório de zona não canônico')
        allowed = {str(v['id']) for v in data['rpz_zone_versions'] if v['rpz_zone_id'] == z['id']}
        if not base.exists():
            continue
        for item in base.iterdir():
            if item.is_symlink() or not item.is_dir() or item.name not in ('versions', 'staging'):
                raise ValueError('Entrada inesperada na zona')
            for path in item.iterdir():
                match = re.fullmatch(r'(\d+)\.zone(?:\.gz)?', path.name)
                if (item.name != 'versions' or not match or match[1] not in allowed
                        or path.is_symlink() or not path.is_file()):
                    raise ValueError('Arquivo inesperado ou construção em curso')
                stat = path.stat()
                files[str(path.relative_to(root))] = (stat.st_ino, stat.st_size, stat.st_mtime_ns)
    return files


def archive(root, folder, data, files, now):
    folder.mkdir(mode=0o700, exist_ok=True)
    name = f"rpz-cleanup-{now:%Y%m%dT%H%M%S}-{uuid.uuid4().hex}.zip"
    with tempfile.NamedTemporaryFile(dir=folder, delete=False) as handle:
        temp = Path(handle.name)
    try:
        with zipfile.ZipFile(temp, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=1) as out:
            out.writestr('records.json', json.dumps(data))
            for path in files:
                out.write(root / path, path)
        with zipfile.ZipFile(temp) as saved:
            if saved.testzip() or json.loads(saved.read('records.json')) != data:
                raise ValueError('Falha ao verificar o arquivo de recuperação')
            if set(saved.namelist()) != set(files) | {'records.json'}:
                raise ValueError('Arquivo de recuperação incompleto')
        with temp.open('rb') as stream:
            os.fsync(stream.fileno())
        temp.rename(folder / name)
        fd = os.open(folder, os.O_DIRECTORY)
        try:
            os.fsync(fd)
        finally:
            os.close(fd)
    finally:
        temp.unlink(missing_ok=True)
    return name


def cleanup(db, root, folder, now, apply=False):
    db.row_factory = sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    cutoff = (now - timedelta(days=30)).strftime(STAMP)
    with ExitStack() as stack:
        # Same directory lock as scripts/rpz-retention.php.
        fd = os.open(root, os.O_DIRECTORY)
        stack.callback(os.close, fd)
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        data = candidates(db, cutoff)
        stats = {table: len(records) for table, records in data.items()}
        stats['apply'] = apply
        for z in data['rpz_zones']:
            locks = root / 'rpz' / 'locks'
            if locks.resolve() != locks:
                raise ValueError('Diretório de locks inválido')
            if apply:
                locks.mkdir(parents=True, exist_ok=True)
            lock = locks / (z['zone_key'].replace(':', '_') + '.lock')
            if apply or lock.exists():
                fd = os.open(lock, os.O_NOFOLLOW | (os.O_CREAT | os.O_RDWR if apply else os.O_RDONLY), 0o600)
                stack.callback(os.close, fd)
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        files = artifacts(root, data)
        stats['files'] = len(files)
        if not apply:
            return stats
        if folder.is_symlink():
            raise ValueError('Destino de backup inválido')
        if any(data.values()):
            name = archive(root, folder, data, files, now)
            # Keep the SQLite writer lock short. Recheck all eligibility after compression.
            with db:
                db.execute('BEGIN IMMEDIATE')
                if candidates(db, cutoff) != data or artifacts(root, data) != files:
                    raise RuntimeError('Dados alterados durante o backup')
                if not db.execute("PRAGMA foreign_keys").fetchone()[0]:
                    raise RuntimeError("Chaves estrangeiras desativadas")
                for table in ('failed_jobs', 'rpz_zones'):
                    db.executemany(f'DELETE FROM {table} WHERE id=?', [(r['id'],) for r in data[table]])
                if any(db.execute("SELECT 1 FROM rpz_zone_versions WHERE rpz_zone_id=?", (z["id"],)).fetchone()
                       for z in data["rpz_zones"]):
                    raise RuntimeError("Versões remanescentes")
                if db.execute('PRAGMA foreign_key_check').fetchone():
                    raise RuntimeError('Falha de integridade')
                db.execute("""INSERT INTO audit_logs(action,description,created_at)
                    VALUES('rpz.maintenance',?,?)""",
                    (f"Limpeza RPZ: {stats['rpz_zones']} zonas órfãs, {stats['failed_jobs']} falhas. {name}",
                     now.strftime(STAMP)))
            for path in files:
                (root / path).unlink()
            for z in data['rpz_zones']:
                base = root / 'rpz' / str(z['id'])
                for path in (base / 'versions', base / 'staging', base):
                    if path.exists():
                        path.rmdir()
            stats['archive'] = name
        stats['expired'] = 0
        for path in folder.glob('rpz-cleanup-*.zip'):
            match = ARCHIVE.fullmatch(path.name)
            if match and not path.is_symlink() and datetime.strptime(match[1], '%Y%m%dT%H%M%S') < now - timedelta(days=90):
                path.unlink()
                stats['expired'] += 1
        return stats


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('database', type=Path)
    parser.add_argument('root', type=Path)
    parser.add_argument('backups', type=Path)
    parser.add_argument('timestamp')
    parser.add_argument('--apply', action='store_true')
    args = parser.parse_args()
    mode = 'rw' if args.apply else 'ro'
    with closing(sqlite3.connect(args.database.resolve().as_uri() + '?mode=' + mode,
                                 uri=True, timeout=10)) as db:
        print(json.dumps(cleanup(db, args.root.resolve(), args.backups / 'rpz-cleanup',
                                 datetime.strptime(args.timestamp, STAMP), args.apply)))
