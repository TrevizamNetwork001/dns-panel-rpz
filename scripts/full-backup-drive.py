#!/usr/bin/env python3
"""Encrypted full-panel backup to Google Drive, with download and restore checks."""
import argparse
import configparser
import datetime
import fcntl
import importlib.util
import json
import os
from pathlib import Path
import re
import signal
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('panel_full_backup', ROOT / 'scripts/full-backup.py')
full = importlib.util.module_from_spec(spec)
spec.loader.exec_module(full)
REMOTE = 'rpz-drive:'
BACKUP_NAME = re.compile(r'panel-full-(\d{8}T\d{6}Z)\.tar\Z')


def rclone(config, *args):
    try:
        return subprocess.check_output([
            'rclone', '--config', str(config), '--retries', '3',
            '--low-level-retries', '3', '--contimeout', '15s', '--timeout', '90s',
            *map(str, args),
        ], stderr=subprocess.DEVNULL, timeout=14400).decode()
    except (subprocess.SubprocessError, OSError) as exc:
        raise RuntimeError('Google Drive operation failed; check authorization, quota and connectivity') from None


def preflight(config):
    if not config.is_file() or config.stat().st_mode & 0o077:
        raise PermissionError('Rclone config must exist and have permissions 0600')
    parser = configparser.ConfigParser(interpolation=None)
    parser.read(config)
    if parser.get('rpz-drive', 'type', fallback='') != 'crypt':
        raise ValueError('rpz-drive must use crypt: full backups contain secrets')
    if parser.get('gdrive', 'type', fallback='') != 'drive':
        raise ValueError('gdrive must be a Google Drive remote')
    target = parser.get('rpz-drive', 'remote', fallback='')
    if not target.startswith('gdrive:') or not target.removeprefix('gdrive:').strip('/'):
        raise ValueError('rpz-drive must point to a dedicated folder inside gdrive')
    rclone(config, 'lsf', REMOTE, '--max-depth', '1')


def check(config):
    preflight(config)
    with tempfile.TemporaryDirectory(prefix='rpz-drive-check-') as temp:
        root = Path(temp)
        source, downloaded = root / 'probe', root / 'readback'
        source.write_bytes(os.urandom(256))
        remote = REMOTE + 'connection-test-' + os.urandom(12).hex() + '.txt'
        try:
            rclone(config, 'copyto', source, remote)
            rclone(config, 'copyto', remote, downloaded)
            if full.sha256(source) != full.sha256(downloaded):
                raise ValueError('Google Drive readback differs from original')
        finally:
            rclone(config, 'deletefile', remote)
    print('Google Drive: encrypted upload, download, integrity and test removal OK', flush=True)


def expired_backups(names, now):
    recognized = sorted({name for name in names if BACKUP_NAME.fullmatch(name)}, reverse=True)
    cutoff = now - datetime.timedelta(days=30)
    return [name for name in recognized[5:] if len(recognized) >= 10 or
            datetime.datetime.strptime(BACKUP_NAME.fullmatch(name)[1], '%Y%m%dT%H%M%SZ').replace(
                tzinfo=datetime.timezone.utc) < cutoff]


def record_verification(name):
    code = '''require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    App\\Models\\AuditLog::record('backup.drive_full_verified', 'Backup completo verificado no Google Drive: '.$argv[1]);'''
    subprocess.run(full.compose('exec', '-T', 'app', 'php', '-r', code, '--', name), check=True)


def activate():
    # Never turn off the previous destination without an enabled replacement schedule.
    subprocess.run(['systemctl', 'is-enabled', '--quiet', 'dns-panel-rpz-full-backup-drive.timer'], check=True)
    code = '''require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    Illuminate\\Support\\Facades\\DB::transaction(function () {
        App\\Models\\Setting::set('backup_destination', 'google_drive_full');
        App\\Models\\Setting::set('r2_ativo', '0');
        App\\Models\\AuditLog::record('backup.drive_full_activated', 'Backup completo no Google Drive validado por download e restauração isolada. Envio ao R2 desativado; arquivos anteriores preservados.');
    });'''
    subprocess.run(full.compose('exec', '-T', 'app', 'php', '-r', code), check=True)


def run(config, directory, enable=False):
    if os.geteuid() != 0:
        raise PermissionError('Full backup capture requires root')
    check(config)  # Refuse capture/downtime if authorization is already broken.
    bundle = full.create(directory)
    remote = REMOTE + bundle.name
    rclone(config, 'copyto', bundle, remote, '--immutable')
    with tempfile.TemporaryDirectory(prefix='.drive-readback-', dir=directory) as temp:
        downloaded = Path(temp) / bundle.name
        restored = Path(temp) / 'restored'
        rclone(config, 'copyto', remote, downloaded)
        if full.sha256(downloaded) != full.sha256(bundle):
            raise ValueError('Downloaded full backup checksum differs; previous backups preserved')
        full.verify(downloaded, restored)
        full.smoke_test(restored)
    receipt = {'backup': bundle.name, 'sha256': full.sha256(bundle),
               'verified_at': datetime.datetime.now(datetime.timezone.utc).isoformat(),
               'checks': ['encrypted-upload', 'download-sha256', 'payload-checksums',
                          'sqlite-integrity', 'foreign-keys', 'isolated-login-and-user-count']}
    receipt_path = directory / 'last-drive-verified.json'
    partial = receipt_path.with_suffix('.partial')
    partial.write_text(json.dumps(receipt, indent=2) + '\n')
    partial.replace(receipt_path)
    record_verification(bundle.name)
    if enable:
        activate()
    # Remote/local retention only after all download and recovery checks succeeded.
    now = datetime.datetime.now(datetime.timezone.utc)
    names = json.loads(rclone(config, 'lsjson', REMOTE, '--files-only', '--max-depth', '1'))
    for name in expired_backups([item['Path'] for item in names if not item.get('IsDir')], now):
        rclone(config, 'deletefile', REMOTE + name)
    for name in expired_backups([p.name for p in directory.iterdir() if p.is_file()], now):
        (directory / name).unlink()
    print(json.dumps(receipt), flush=True)


def main():
    os.umask(0o077)
    def interrupted(signum, frame):
        raise InterruptedError(f'Interrupted by signal {signum}')
    signal.signal(signal.SIGTERM, interrupted)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--config', type=Path, default=ROOT / '.recovery/google-drive/rclone.conf')
    sub = parser.add_subparsers(dest='command', required=True)
    sub.add_parser('check')
    command = sub.add_parser('run')
    command.add_argument('--directory', type=Path, default=ROOT / '.recovery/full-backups')
    command.add_argument('--activate', action='store_true')
    args = parser.parse_args()
    if args.command == 'check':
        check(args.config.resolve())
    else:
        with (ROOT / '.recovery/full-backup.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            run(args.config.resolve(), args.directory.resolve(), args.activate)


if __name__ == '__main__':
    main()
