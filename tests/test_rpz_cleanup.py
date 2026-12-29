import json
import sqlite3
import sys
import tempfile
import unittest
import zipfile
from datetime import datetime
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'scripts'))
import rpz_cleanup as maintenance


class Cleanup(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.folder = self.root / 'backup'
        self.file = self.root / 'rpz/1/versions/3.zone'
        self.file.parent.mkdir(parents=True)
        self.file.write_bytes(b'zone')
        db = self.db = sqlite3.connect(':memory:')
        self.addCleanup(db.close)
        db.executescript("""
            CREATE TABLE servidores(id, ativo);
            INSERT INTO servidores VALUES('2',0);
            CREATE TABLE empresas(id);
            CREATE TABLE jobs(payload);
            CREATE TABLE audit_logs(action,description,created_at);
            CREATE TABLE failed_jobs(id INTEGER PRIMARY KEY,payload,failed_at);
            CREATE TABLE rpz_zones(id INTEGER PRIMARY KEY,empresa_id,servidor_id,
                desired_generation,built_generation,updated_at,zone_key,scope_type,current_version_id);
            INSERT INTO rpz_zones VALUES
                (1,NULL,NULL,1,1,'2026-01-01','server:1','server',3),
                (2,NULL,NULL,1,1,'2026-01-01','server:2','server',4);
            CREATE TABLE rpz_zone_versions(id INTEGER PRIMARY KEY,rpz_zone_id REFERENCES
                rpz_zones(id) ON DELETE CASCADE,previous_version_id,file_path,status,updated_at,published_at);
            INSERT INTO rpz_zone_versions VALUES
                (3,1,NULL,'rpz/1/versions/3.zone','published','2026-01-01','2026-01-01'),
                (4,2,NULL,NULL,'published','2026-03-01','2026-03-01');
        """)
        for date in ['2026-01-01', '2026-03-02', '2026-04-01']:
            db.execute("INSERT INTO failed_jobs VALUES(NULL,?,?)", (json.dumps({
                'displayName': r'App\Jobs\BuildRpzZone',
                'data': {'command': 's:7:"zoneKey";s:8:"server:2";'}
            }), date))
        db.commit()

    def clean(self, apply=True):
        return maintenance.cleanup(self.db, self.root, self.folder, datetime(2026, 4, 10), apply)

    def test_archive(self):
        self.assertEqual(self.clean(False)['rpz_zones'], 1)
        self.assertFalse(self.folder.exists())
        result = self.clean()
        self.assertEqual(result['failed_jobs'], 1)
        with zipfile.ZipFile(self.folder / result['archive']) as saved:
            self.assertEqual(saved.read('rpz/1/versions/3.zone'), b'zone')
            self.assertEqual(json.loads(saved.read('records.json'))['failed_jobs'][0]['id'], 1)
        self.assertFalse(self.file.exists())
        self.assertEqual(self.clean()['rpz_zones'], 0)
        self.assertEqual(self.db.execute('SELECT count(*) FROM audit_logs').fetchone()[0], 1)

    def test_blockers(self):
        for sql in ["INSERT INTO jobs VALUES('server:1')",
                    "UPDATE rpz_zone_versions SET previous_version_id=3 WHERE id=4",
                    "UPDATE rpz_zone_versions SET status='building'",
                    "UPDATE rpz_zones SET updated_at='2026-04-09'"]:
            self.db.execute(sql)
            self.assertEqual(self.clean(False)['rpz_zones'], 0)
            self.db.rollback()

    def test_backup_error(self):
        with patch.object(maintenance, 'archive', side_effect=OSError):
            with self.assertRaises(OSError):
                self.clean()
        self.assertEqual(self.clean(False)['rpz_zones'], 1)
        self.assertTrue(self.file.exists())

    def test_symlink(self):
        self.file.with_suffix('.zone.gz').symlink_to(self.file)
        with self.assertRaises(ValueError):
            self.clean()
        self.assertTrue(self.file.exists())


if __name__ == '__main__':
    unittest.main()
