import importlib.util
import io
import json
from contextlib import redirect_stdout
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SPEC = importlib.util.spec_from_file_location('prepare', Path(__file__).parents[1] / 'me_term1_prepare.py')
p = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(p)


class PreparationTest(unittest.TestCase):
    def test_exact_https_hosts_only(self):
        for url in ['http://drive.google.com/a', 'https://evil.test/a', 'https://drive.google.com.evil.test/a', 'https://u:p@drive.google.com/a', 'https://drive.google.com:444/a']:
            with self.assertRaises(ValueError):
                p.check_url(url)
        p.check_url('https://drive.usercontent.google.com/download?id=abc')

    def test_redirect_count_and_target(self):
        redirect = p.BoundedRedirect()
        req = p.Request('https://drive.google.com/uc')
        for _ in range(3):
            redirect.redirect_request(req, None, 302, '', {}, 'https://drive.google.com/next')
        with self.assertRaises(ValueError):
            redirect.redirect_request(req, None, 302, '', {}, 'https://drive.google.com/next')
        with self.assertRaises(ValueError):
            p.BoundedRedirect().redirect_request(req, None, 302, '', {}, 'https://localhost/a')

    def test_stream_enforces_size_and_declared_length(self):
        for data, declared in [(b'abc', 4), (b'abcde', 4)]:
            with self.assertRaises(ValueError):
                p.copy_bounded(io.BytesIO(data), io.BytesIO(), declared, limit=4)
        out = io.BytesIO()
        self.assertEqual(p.copy_bounded(io.BytesIO(b'abcd'), out, 4, limit=4), 4)

    def test_wrong_magic_and_unsafe_office_zip(self):
        import zipfile
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            f = Path(tmp) / 'file'
            f.write_bytes(b'<html>confirm</html>')
            with self.assertRaises(ValueError):
                p.validate_file(f, {'size_bytes': f.stat().st_size, 'mime_type': 'application/pdf'})
            with zipfile.ZipFile(f, 'w') as z:
                for name in ['[Content_Types].xml', '_rels/.rels', 'word/document.xml']:
                    z.writestr(name, '<document/>')
                z.writestr('../bad', 'bad')
            with self.assertRaises(ValueError):
                p.validate_file(f, {'size_bytes': f.stat().st_size, 'mime_type': p.DOCX})

    def test_mp3_requires_full_decode_and_verified_codec(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            original = Path(tmp) / 'audio'
            original.write_bytes(b'ID3' + b'x' * 100)
            metadata = {'streams': [{'codec_name': 'mp3', 'codec_type': 'audio'}], 'format': {'duration': '12'}}
            with patch.object(p.shutil, 'which', return_value='/installed'), patch.object(p, 'run', side_effect=['', json.dumps(metadata)]) as run:
                result = p.validate_file(original, {'size_bytes': 103, 'mime_type': 'audio/mpeg'})
            self.assertEqual(result['status'], 'valid')
            decode = run.call_args_list[0].args[0]
            self.assertIn('-xerror', decode)
            self.assertIn('explode', decode)
            self.assertIn('null', decode)
            self.assertNotIn('-t', decode)
            with patch.object(p.shutil, 'which', return_value='/installed'), patch.object(p, 'run', side_effect=ValueError('corrupt audio')):
                with self.assertRaises(ValueError):
                    p.validate_file(original, {'size_bytes': 103, 'mime_type': 'audio/mpeg'})

    def test_local_symlink_and_traversal_are_rejected(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            root = Path(tmp)
            (root / 'link').symlink_to('/etc')
            for name in ['../x', '/etc/passwd', 'link/passwd']:
                with self.assertRaises(ValueError):
                    p.contained(root, name)

    def test_dry_run_has_no_writes_or_network(self):
        with patch.object(p, 'load_approved', return_value=({}, [])), patch.object(p, 'prepare') as prepare, redirect_stdout(io.StringIO()):
            self.assertEqual(p.main(['--manifest', 'm', '--relationships', 'r']), 0)
            prepare.assert_not_called()

    def test_pdf_without_reader_is_pending(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            f = Path(tmp) / 'file'
            f.write_bytes(b'%PDF-1.4\n%%EOF')
            with patch.object(p.shutil, 'which', return_value=None):
                result = p.validate_file(f, {'size_bytes': f.stat().st_size, 'mime_type': 'application/pdf'})
            self.assertEqual(result['status'], 'pending')
            self.assertEqual(len(result['sha256']), 64)


class DownloaderTest(unittest.TestCase):
    def test_success_uses_only_approved_id_and_pins_exact_bytes(self):
        from email.message import Message
        headers = Message()
        headers['Content-Type'] = 'application/pdf'
        headers['Content-Length'] = '5'
        response = io.BytesIO(b'%PDF-')
        response.headers = headers
        response.status = 200
        response.geturl = lambda: 'https://drive.google.com/uc'
        opener = unittest.mock.Mock()
        opener.open.return_value = response
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp, patch.object(p, 'build_opener', return_value=opener):
            path = Path(tmp) / 'original'
            p.download({'drive_id': 'allowed_ID', 'source_url': 'https://evil.test', 'size_bytes': 5, 'mime_type': 'application/pdf'}, path)
            self.assertEqual(path.read_bytes(), b'%PDF-')
            self.assertEqual(opener.open.call_count, 1)
            request = opener.open.call_args.args[0]
            self.assertTrue(request.full_url.startswith('https://drive.google.com/uc?'))
            self.assertIn('id=allowed_ID', request.full_url)
            self.assertIsNone(request.get_header('Cookie'))
            self.assertEqual(opener.open.call_args.kwargs['timeout'], 20)

    def test_mime_interstitial_retried_only_twice_and_no_original_saved(self):
        from email.message import Message
        headers = Message()
        headers['Content-Type'] = 'text/html'
        def response(*args, **kwargs):
            value = io.BytesIO(b'<html>')
            value.headers = headers
            value.status = 200
            value.geturl = lambda: 'https://drive.google.com/uc'
            return value
        opener = unittest.mock.Mock()
        opener.open.side_effect = response
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp, patch.object(p, 'build_opener', return_value=opener):
            path = Path(tmp) / 'original'
            with self.assertRaises(ValueError):
                p.download({'drive_id': 'allowed_ID', 'size_bytes': 6, 'mime_type': 'application/pdf'}, path)
            self.assertEqual(opener.open.call_count, 2)
            self.assertFalse(path.exists())
            self.assertFalse(path.with_suffix('.part').exists())

    def test_declared_size_is_bounded_before_network(self):
        with self.assertRaises(ValueError):
            p.copy_bounded(io.BytesIO(b''), io.BytesIO(), p.LIMIT + 1)


class InventoryTest(unittest.TestCase):
    def fixture(self, root):
        sources = {f'id_{i}': {'category': 'key', 'mime_type': 'application/pdf', 'size_bytes': 8} for i in range(534)}
        pairs = [{'grade': g, 'exam_number': e, 'files': {'exam.pdf': f'id_{((g-1)*15+e-1)*2}', 'audio.mp3': f'id_{((g-1)*15+e-1)*2+1}'}, 'teacher_audio_drive_id': f'id_{150+(g-1)*15+e-1}'} for g in range(1, 6) for e in range(1, 16)]
        rows = [{'drive_id': i, 'path': None, 'status': 'missing'} for i in sources]
        data = {'version': 1, 'manifest_sha256': p.MANIFEST_SHA, 'relationships_sha256': p.RELATIONSHIPS_SHA, 'sources': rows}
        path = root / 'inventory.json'
        path.write_text(json.dumps(data))
        return sources, pairs, data, path

    def test_all_missing_originals_preserve_534_sources_and_75_outcomes(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            root = Path(tmp)
            sources, pairs, data, path = self.fixture(root)
            result = p.verify(sources, pairs, str(root), p.digest(path))
            self.assertEqual(len(result['sources']), 534)
            self.assertEqual(len(result['pairs']), 75)
            self.assertFalse(any(pair['ready'] for pair in result['pairs']))
            self.assertEqual(len(result['pending']), 534)

    def test_inventory_pin_membership_original_hash_and_escape_are_enforced(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            root = Path(tmp)
            sources, pairs, data, path = self.fixture(root)
            with self.assertRaises(ValueError):
                p.verify(sources, pairs, str(root), '0' * 64)
            data['sources'][1]['drive_id'] = data['sources'][0]['drive_id']
            path.write_text(json.dumps(data))
            with self.assertRaises(ValueError):
                p.verify(sources, pairs, str(root), p.digest(path))
            data['sources'][1]['drive_id'] = 'id_1'
            data['sources'][0].update(path='../outside', sha256='0' * 64, bytes=8)
            path.write_text(json.dumps(data))
            with self.assertRaises(ValueError):
                p.verify(sources, pairs, str(root), p.digest(path))
            original = root / p.generated_name('id_0')
            original.parent.mkdir()
            original.write_bytes(b'%PDF-bad')
            data['sources'][0].update(path=p.generated_name('id_0'))
            path.write_text(json.dumps(data))
            with self.assertRaises(ValueError):
                p.verify(sources, pairs, str(root), p.digest(path))

    def test_only_both_valid_members_can_publish_and_teacher_is_private(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            root = Path(tmp)
            sources, pairs, data, path = self.fixture(root)
            for index in range(2):
                row = data['sources'][index]
                original = root / p.generated_name(row['drive_id'])
                original.parent.mkdir(exist_ok=True)
                original.write_bytes(b'%PDF-ok!')
                row.update(path=p.generated_name(row['drive_id']), sha256=p.digest(original), bytes=8, status='valid')
            path.write_text(json.dumps(data))
            def validate(original, source):
                return {'status': 'valid', 'sha256': p.digest(original), 'bytes': 8, 'mime': source['mime_type']}
            with patch.object(p, 'validate_file', side_effect=validate):
                result = p.verify(sources, pairs, str(root), p.digest(path))
            self.assertEqual(sum(pair['ready'] for pair in result['pairs']), 1)
            teacher = next(row for row in result['sources'] if row['drive_id'] == 'id_150')
            self.assertEqual(teacher['role'], 'teacher_audio')
            self.assertEqual(teacher['visibility'], 'private')
            data['sources'][1]['status'] = 'pending'
            path.write_text(json.dumps(data))
            with patch.object(p, 'validate_file', side_effect=validate):
                result = p.verify(sources, pairs, str(root), p.digest(path))
            self.assertFalse(result['pairs'][0]['ready'])

    def test_resume_never_repins_tampered_original(self):
        with tempfile.TemporaryDirectory(dir=Path(__file__).parents[2]) as tmp:
            root = Path(tmp)
            source = {'drive_id': 'id', 'size_bytes': 8, 'mime_type': 'application/pdf'}
            original = root / p.generated_name('id')
            original.parent.mkdir()
            original.write_bytes(b'%PDF-bad')
            old_pin = 'a' * 64
            (root / 'inventory.json').write_text(json.dumps({'sources': [{'drive_id': 'id', 'path': p.generated_name('id'), 'status': 'valid', 'sha256': old_pin, 'bytes': 8}]}))
            report = p.prepare_locked({'id': source}, [], root)
            row = json.loads((root / 'inventory.json').read_text())['sources'][0]
            self.assertEqual(row['sha256'], old_pin)
            self.assertEqual(row['status'], 'failed')


if __name__ == '__main__':
    unittest.main()
