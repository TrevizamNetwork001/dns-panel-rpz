import datetime
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('drive_backup', Path(__file__).parents[2] / 'scripts/full-backup-drive.py')
drive = importlib.util.module_from_spec(spec)
spec.loader.exec_module(drive)


class FullBackupDriveTest(unittest.TestCase):
    def config(self, root, remote_type='crypt'):
        path = root / 'rclone.conf'
        path.write_text(f'[gdrive]\ntype = drive\n[rpz-drive]\ntype = {remote_type}\nremote = gdrive:RPZ Control Backups\n')
        path.chmod(0o600)
        return path

    def test_plaintext_or_publicly_readable_config_is_rejected_before_network(self):
        with tempfile.TemporaryDirectory() as temp, patch.object(drive, 'rclone') as network:
            config = self.config(Path(temp), 'drive')
            with self.assertRaisesRegex(ValueError, 'crypt'):
                drive.preflight(config)
            config = self.config(Path(temp))
            config.chmod(0o644)
            with self.assertRaises(PermissionError):
                drive.preflight(config)
            network.assert_not_called()

    def test_retention_keeps_five_and_never_selects_other_files(self):
        now = datetime.datetime(2026, 11, 15, tzinfo=datetime.timezone.utc)
        names = [f'panel-full-202610{i:02}T030000Z.tar' for i in range(1, 11)]
        candidates = drive.expired_backups(names + ['notes.txt', '../panel-full-20260101T030000Z.tar'], now)
        self.assertEqual(sorted(names[:5], reverse=True), candidates)
        self.assertEqual([], drive.expired_backups(names[:5], now))

    def test_recent_backups_are_not_pruned_before_ten_are_present(self):
        now = datetime.datetime(2026, 11, 15, tzinfo=datetime.timezone.utc)
        names = [f'panel-full-202611{i:02}T030000Z.tar' for i in range(1, 8)]
        self.assertEqual([], drive.expired_backups(names, now))

    def test_failed_download_never_disables_r2_or_prunes(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            bundle = root / 'panel-full-20261115T030000Z.tar'
            bundle.write_bytes(b'complete-backup')
            with patch.object(drive.os, 'geteuid', return_value=0), \
                 patch.object(drive, 'check'), \
                 patch.object(drive.full, 'create', return_value=bundle), \
                 patch.object(drive, 'rclone', side_effect=['', RuntimeError('download failed')]) as remote, \
                 patch.object(drive, 'activate') as activate:
                with self.assertRaisesRegex(RuntimeError, 'download failed'):
                    drive.run(root / 'config', root, True)
                activate.assert_not_called()
                self.assertFalse((root / 'last-drive-verified.json').exists())
                self.assertTrue(bundle.is_file())
                self.assertEqual(['copyto', 'copyto'], [call.args[1] for call in remote.call_args_list])

    def test_failed_restore_never_activates_or_prunes(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            bundle = root / 'panel-full-20261115T030000Z.tar'
            bundle.write_bytes(b'complete-backup')
            with patch.object(drive.os, 'geteuid', return_value=0), \
                 patch.object(drive, 'check'), \
                 patch.object(drive.full, 'create', return_value=bundle), \
                 patch.object(drive, 'rclone'), \
                 patch.object(drive.full, 'sha256', return_value='matching-checksum'), \
                 patch.object(drive.full, 'verify', side_effect=ValueError('invalid database')), \
                 patch.object(drive, 'activate') as activate:
                with self.assertRaisesRegex(ValueError, 'invalid database'):
                    drive.run(root / 'config', root, True)
                activate.assert_not_called()
                self.assertFalse((root / 'last-drive-verified.json').exists())

    def test_activation_refuses_to_disable_r2_without_enabled_timer(self):
        import subprocess
        with patch.object(drive.subprocess, 'run', side_effect=subprocess.CalledProcessError(1, 'systemctl')) as run:
            with self.assertRaises(subprocess.CalledProcessError):
                drive.activate()
            self.assertEqual(1, run.call_count)

    def test_activation_runs_only_after_download_verify_and_isolated_restore(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            bundle = root / 'panel-full-20261115T030000Z.tar'
            bundle.write_bytes(b'complete-backup')
            order = []
            def remote(config, operation, *args):
                order.append(operation)
                return '[]' if operation == 'lsjson' else ''
            with patch.object(drive.os, 'geteuid', return_value=0), \
                 patch.object(drive, 'check'), \
                 patch.object(drive.full, 'create', return_value=bundle), \
                 patch.object(drive, 'rclone', side_effect=remote), \
                 patch.object(drive.full, 'sha256', return_value='matching-checksum'), \
                 patch.object(drive.full, 'verify', side_effect=lambda *a: order.append('verify')), \
                 patch.object(drive.full, 'smoke_test', side_effect=lambda *a: order.append('restore')), \
                 patch.object(drive, 'record_verification', side_effect=lambda *a: order.append('record')), \
                 patch.object(drive, 'activate', side_effect=lambda: order.append('activate')):
                drive.run(root / 'config', root, True)
            self.assertEqual(['copyto', 'copyto', 'verify', 'restore', 'record', 'activate', 'lsjson'], order)
            self.assertTrue((root / 'last-drive-verified.json').is_file())


if __name__ == '__main__':
    unittest.main()
