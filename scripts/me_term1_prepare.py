#!/usr/bin/env python3
"""Private, offline-by-default preparation and verification for the approved ME inventory."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import subprocess
import sys
import time
from urllib.parse import urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, ProxyHandler, Request, build_opener
import zipfile
import uuid

MANIFEST_SHA = '036c039c8ef3b897f35cc901cc3e0629c098cebb6f7801a06029f861d612425a'
RELATIONSHIPS_SHA = '0043bda1d668d40adc35f39560ac960be56ca158e6b78ba6eb7e160d0ed89db2'
ROOT_ID = '1hilgrJvGtDfSBT4MU12NsI5c0VH0O54X'
LIMIT = 35 * 1024 * 1024
DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation'
MIMES = {'application/pdf', 'audio/mpeg', DOCX, PPTX}
REPO = Path(__file__).resolve().parents[1]


def digest(path: Path) -> str:
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def load_approved(manifest: str, relationships: str) -> tuple[dict, list]:
    values = []
    for path, expected in [(manifest, MANIFEST_SHA), (relationships, RELATIONSHIPS_SHA)]:
        raw = Path(path).read_bytes()
        if hashlib.sha256(raw).hexdigest() != expected:
            raise ValueError('Approved discovery hash mismatch')
        values.append(json.loads(raw))
    m, pairs = values
    files = m['files']
    if m['summary']['root_drive_id'] != ROOT_ID or len(files) != 534 or len({f['drive_id'] for f in files}) != 534:
        raise ValueError('Invalid approved inventory')
    sources = {f['drive_id']: f for f in files}
    if len(pairs) != 75 or {(p['grade'], p['exam_number']) for p in pairs} != {(g, e) for g in range(1, 6) for e in range(1, 16)}:
        raise ValueError('Invalid approved pairs')
    for p in pairs:
        for kind, category, mime in [('exam.pdf', 'exam', 'application/pdf'), ('audio.mp3', 'audio', 'audio/mpeg')]:
            f = sources[p['files'][kind]]
            expected_prefix = f"ME - CUỐI KÌ I LỚP {p['grade']}/Đề {p['exam_number']:02d}/"
            if (f['grade'], f['exam_number'], f['category'], f['mime_type'], f['archived']) != (p['grade'], p['exam_number'], category, mime, False) or not f['relative_path'].startswith(expected_prefix):
                raise ValueError('Approved source role/path mismatch')
    return sources, pairs


def check_url(url: str) -> None:
    u = urlsplit(url)
    if u.scheme != 'https' or u.hostname not in {'drive.google.com', 'drive.usercontent.google.com'} or u.username or u.password or u.port not in (None, 443) or u.fragment:
        raise ValueError('Disallowed download/redirect URL')


class BoundedRedirect(HTTPRedirectHandler):
    def __init__(self) -> None:
        self.count = 0

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        check_url(newurl)
        self.count += 1
        if self.count > 3:
            raise ValueError('Redirect limit exceeded')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def copy_bounded(source, target, declared: int, limit: int = LIMIT) -> int:
    if not 0 < declared <= limit:
        raise ValueError('Invalid declared size')
    count, deadline = 0, time.monotonic() + 120
    while True:
        chunk = source.read(min(65536, limit - count + 1))
        if time.monotonic() > deadline:
            raise ValueError('Download deadline exceeded')
        if not chunk:
            break
        count += len(chunk)
        if count > limit or count > declared:
            raise ValueError('Download exceeds size limit')
        target.write(chunk)
    if count != declared:
        raise ValueError('Declared size mismatch')
    return count


def contained(root: Path, name: str) -> Path:
    rel = PurePosixPath(name)
    if not name or rel.is_absolute() or '..' in rel.parts or '\\' in name:
        raise ValueError('Unsafe local path')
    root = root.absolute()
    # Reject symlinks in the root and every child, even links pointing inside it.
    for part in [root, *root.parents]:
        if part.is_symlink():
            raise ValueError('Symlink root')
    path = root
    for part in rel.parts:
        path /= part
        if path.is_symlink():
            raise ValueError('Symlink local path')
    if not path.resolve().is_relative_to(root.resolve()):
        raise ValueError('Local path escaped inventory directory')
    return path


def run(args: list[str], timeout: int = 180) -> str:
    result = subprocess.run(args, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=timeout, check=False)
    if result.returncode:
        raise ValueError('Validator failed: ' + Path(args[0]).name)
    return result.stdout.decode('utf-8', errors='replace')


def validate_file(path: Path, source: dict) -> dict:
    size = path.stat().st_size
    if not path.is_file() or size != source['size_bytes'] or not 0 < size <= LIMIT:
        raise ValueError('Declared size mismatch')
    with path.open('rb') as f:
        magic = f.read(16)
    mime = source['mime_type']
    result = {'sha256': digest(path), 'bytes': size, 'mime': mime, 'status': 'valid', 'inspection': {}}
    if mime == 'application/pdf':
        if not magic.startswith(b'%PDF-'):
            raise ValueError('PDF signature mismatch')
        if shutil.which('pdfinfo') and shutil.which('pdftotext'):
            info = run(['pdfinfo', str(path)])
            if not re.search(r'Pages:\s+[1-9][0-9]*', info) or re.search(r'Encrypted:\s+yes', info):
                raise ValueError('Unreadable/encrypted PDF')
            # Parse all pages; text is a bounded representative excerpt, never OCR.
            text = run(['pdftotext', str(path), '-'])
            result['inspection'] = {'pdf_info': info[:2000], 'text_excerpt': text[:4000]}
        elif shutil.which('php') and (REPO / 'vendor/autoload.php').is_file():
            result['inspection'] = json.loads(run(['php', '-d', 'memory_limit=256M', str(REPO / 'scripts/me_term1_pdf.php'), str(path)]))
        else:
            result.update(status='pending', error='PDF reader unavailable; readability pending')
    elif mime == 'audio/mpeg':
        if not (magic.startswith(b'ID3') or (len(magic) >= 2 and magic[0] == 255 and magic[1] & 224 == 224)):
            raise ValueError('MP3 signature mismatch')
        if not shutil.which('ffmpeg') or not shutil.which('ffprobe'):
            result.update(status='pending', error='Audio validators unavailable')
        else:
            # Decode the entire stream; xerror and err_detect prevent silent corruption recovery.
            run(['ffmpeg', '-nostdin', '-v', 'error', '-xerror', '-err_detect', 'explode', '-i', str(path), '-map', '0:a:0', '-f', 'null', '-'])
            metadata = json.loads(run(['ffprobe', '-v', 'error', '-show_entries', 'format=duration:stream=codec_name,codec_type,sample_rate,channels', '-of', 'json', str(path)]))
            streams = metadata.get('streams', [])
            if len(streams) != 1 or streams[0].get('codec_name') != 'mp3' or float(metadata.get('format', {}).get('duration', 0)) <= 0:
                raise ValueError('Not a single readable MP3 stream')
            result['inspection'] = metadata
    elif mime in {DOCX, PPTX}:
        if not magic.startswith(b'PK\x03\x04'):
            raise ValueError('Office signature mismatch')
        with zipfile.ZipFile(path) as z:
            infos = z.infolist()
            if len(infos) > 5000 or len({i.filename for i in infos}) != len(infos) or sum(i.file_size for i in infos) > 200 * 1024 * 1024:
                raise ValueError('Unsafe Office archive limits')
            names = {i.filename for i in infos}
            required = 'word/document.xml' if mime == DOCX else 'ppt/presentation.xml'
            if not {'[Content_Types].xml', '_rels/.rels', required} <= names:
                raise ValueError('Invalid Office structure')
            for i in infos:
                parts = PurePosixPath(i.filename)
                if parts.is_absolute() or '..' in parts.parts or '\\' in i.filename or i.flag_bits & 1 or stat.S_ISLNK(i.external_attr >> 16) or 'vbaproject' in i.filename.lower() or i.file_size > 50 * 1024 * 1024 or i.file_size / max(1, i.compress_size) > 500:
                    raise ValueError('Unsafe Office archive entry')
                # Stream every entry for CRC validation without extraction or execution.
                with z.open(i) as entry:
                    while entry.read(65536):
                        pass
    else:
        raise ValueError('Unsupported approved MIME')
    return result


def generated_name(drive_id: str) -> str:
    return 'originals/' + hashlib.sha256(drive_id.encode()).hexdigest() + '.blob'


def download(source: dict, path: Path) -> None:
    if not re.fullmatch(r'[A-Za-z0-9_-]+', source['drive_id']):
        raise ValueError('Invalid approved Drive ID')
    url = 'https://drive.google.com/uc?' + urlencode({'export': 'download', 'id': source['drive_id']})
    check_url(url)
    temporary = path.with_suffix('.part')
    if temporary.is_symlink():
        raise ValueError('Symlink partial file')
    temporary.unlink(missing_ok=True)
    for attempt in range(2):
        try:
            opener = build_opener(ProxyHandler({}), BoundedRedirect())
            with opener.open(Request(url, headers={'User-Agent': 'ME-private-preparation/1', 'Accept-Encoding': 'identity'}), timeout=20) as response:
                check_url(response.geturl())
                if response.status != 200:
                    raise ValueError('Unexpected HTTP status')
                mime = response.headers.get_content_type()
                if mime not in {source['mime_type'], 'application/octet-stream', 'binary/octet-stream'}:
                    raise ValueError('HTTP MIME mismatch')
                length = response.headers.get('Content-Length')
                if length is not None and int(length) != source['size_bytes']:
                    raise ValueError('HTTP length mismatch')
                with temporary.open('xb') as out:
                    os.chmod(temporary, 0o600)
                    copy_bounded(response, out, source['size_bytes'])
            temporary.replace(path)
            return
        except Exception:
            temporary.unlink(missing_ok=True)
            if attempt == 1:
                raise


def atomic_json(path: Path, value: dict) -> None:
    tmp = path.parent / ('.' + uuid.uuid4().hex + '.tmp')
    with tmp.open('x', encoding='utf-8') as f:
        os.chmod(tmp, 0o600)
        json.dump(value, f, ensure_ascii=False, indent=2)
        f.flush()
        os.fsync(f.fileno())
    tmp.replace(path)


def pair_results(sources: dict, pairs: list, records: dict) -> list:
    result = []
    for p in pairs:
        pdf, audio = p['files']['exam.pdf'], p['files']['audio.mp3']
        pending = [i for i in [pdf, audio] if records[i]['status'] != 'valid']
        result.append({'grade': p['grade'], 'exam_number': p['exam_number'], 'pdf': pdf, 'audio': audio, 'ready': not pending, 'pending_drive_ids': pending})
    return result


def safe_output(output: str) -> Path:
    root = Path(output).absolute()
    contained(root, 'inventory.json')
    resolved = root.resolve()
    if resolved.is_relative_to(REPO) and not resolved.is_relative_to(REPO / 'storage/app/me-practice-prepared'):
        raise ValueError('Use a private directory outside Git or storage/app/me-practice-prepared')
    if 'public' in resolved.parts:
        raise ValueError('Public output directory is forbidden')
    return root


def prepare(sources: dict, pairs: list, output: str) -> dict:
    root = safe_output(output)
    root.mkdir(parents=True, exist_ok=True, mode=0o700)
    os.chmod(root, 0o700)
    lock_path = contained(root, '.prepare.lock')
    with lock_path.open('a') as lock:
        os.chmod(lock_path, 0o600)
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return prepare_locked(sources, pairs, root)


def prepare_locked(sources: dict, pairs: list, root: Path) -> dict:
    contained(root, 'originals').mkdir(exist_ok=True, mode=0o700)
    inventory_path = contained(root, 'inventory.json')
    old = json.loads(inventory_path.read_text()) if inventory_path.exists() else {'sources': []}
    previous = {r['drive_id']: r for r in old['sources']}
    records = {}
    for drive_id, source in sources.items():
        name = generated_name(drive_id)
        path = contained(root, name)
        row = {'drive_id': drive_id, 'path': None, 'status': 'missing'}
        try:
            pinned = previous.get(drive_id, {}).get('sha256')
            if path.exists() and pinned and digest(path) != pinned:
                raise ValueError('Pinned original changed')
            if not path.exists():
                if pinned:
                    raise ValueError('Pinned original missing; restore manually')
                download(source, path)
            row.update(path=name, sha256=digest(path), bytes=path.stat().st_size)
            row.update(validate_file(path, source))
        except Exception as error:
            # Never replace an earlier content pin, even if the local original was tampered with.
            if pinned:
                row.update(previous[drive_id])
            elif path.is_file():
                row.update(path=name, sha256=digest(path), bytes=path.stat().st_size)
            row.update(status='failed', error=str(error))
        records[drive_id] = row
        # A checkpoint after each file makes interrupted runs resumable.
        all_rows = [records.get(i, previous.get(i, {'drive_id': i, 'path': None, 'status': 'missing'})) for i in sources]
        atomic_json(inventory_path, {'version': 1, 'manifest_sha256': MANIFEST_SHA, 'relationships_sha256': RELATIONSHIPS_SHA, 'sources': all_rows})
    outcomes = pair_results(sources, pairs, records)
    representatives = {}
    for grade in range(1, 6):
        representatives[str(grade)] = {}
        for kind in ['pdf', 'audio']:
            candidate = next((p for p in outcomes if p['grade'] == grade and records[p[kind]]['status'] == 'valid'), None)
            if candidate:
                row = records[candidate[kind]]
                representatives[str(grade)][kind] = {'drive_id': candidate[kind], 'sha256': row['sha256'], 'inspection': row['inspection']}
            else:
                representatives[str(grade)][kind] = {'status': 'pending', 'reason': 'No technically validated student original available for inspection'}
    report = {'inventory_sha256': digest(inventory_path), 'pairs': outcomes, 'failures': [r for r in records.values() if r['status'] != 'valid'], 'representatives': representatives, 'human_review': 'Technical checks only; listening correspondence and academic content require human review. No OCR.'}
    atomic_json(contained(root, 'report.json'), report)
    return report


def verify(sources: dict, pairs: list, directory: str, expected_sha: str) -> dict:
    root = Path(directory).absolute()
    if 'public' in root.resolve().parts:
        raise ValueError('Public prepared directory is forbidden')
    inv = contained(root, 'inventory.json')
    if not re.fullmatch('[a-f0-9]{64}', expected_sha) or digest(inv) != expected_sha:
        raise ValueError('Prepared inventory SHA256 mismatch')
    inventory = json.loads(inv.read_text())
    rows = inventory['sources']
    if inventory.get('version') != 1 or inventory.get('manifest_sha256') != MANIFEST_SHA or inventory.get('relationships_sha256') != RELATIONSHIPS_SHA or len(rows) != 534 or {r['drive_id'] for r in rows} != set(sources):
        raise ValueError('Prepared inventory membership mismatch')
    roles = {}
    for pair in pairs:
        for kind, drive_id in pair['files'].items():
            roles[drive_id] = {'exam.pdf': 'exam_pdf', 'audio.mp3': 'student_audio'}.get(kind, sources[drive_id]['category'])
        roles[pair['teacher_audio_drive_id']] = 'teacher_audio'
    records, checked = {}, []
    for row in rows:
        drive_id = row['drive_id']
        source = sources[drive_id]
        result = {'drive_id': drive_id, 'role': roles.get(drive_id, source['category']), 'visibility': 'private', 'metadata': {**source, 'preparation_error': row.get('error')}, 'status': row['status'], 'sha256': None, 'bytes': None, 'mime': source['mime_type'], 'local_path': None}
        if row.get('path') is not None:
            if row['path'] != generated_name(drive_id):
                raise ValueError('Unexpected generated original path')
            path = contained(root, row['path'])
            if digest(path) != row.get('sha256') or path.stat().st_size != row.get('bytes'):
                raise ValueError('Prepared original hash/size mismatch: ' + drive_id)
            result.update(sha256=row['sha256'], bytes=row['bytes'], local_path=str(path))
            try:
                validation = validate_file(path, source)
                result.update({k: v for k, v in validation.items() if k != 'inspection'})
                # Quarantined files cannot become publishable merely by editing validation availability.
                if row['status'] != 'valid':
                    result['status'] = row['status']
            except (ValueError, OSError, subprocess.SubprocessError, zipfile.BadZipFile) as error:
                if row['status'] == 'valid':
                    raise ValueError('Revalidation failed: ' + drive_id) from error
                result['status'] = 'failed'
                result['metadata']['validation_error'] = str(error)
        elif row['status'] not in {'failed', 'missing', 'pending'}:
            raise ValueError('Validated source has no original')
        records[drive_id] = result
        checked.append(result)
    outcomes = pair_results(sources, pairs, records)
    return {'inventory_sha256': expected_sha, 'sources': checked, 'pairs': outcomes, 'pending': [r['drive_id'] for r in checked if r['status'] != 'valid']}


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--manifest', required=True)
    parser.add_argument('--relationships', required=True)
    action = parser.add_mutually_exclusive_group()
    action.add_argument('--download', action='store_true')
    action.add_argument('--verify', metavar='DIRECTORY')
    parser.add_argument('--output')
    parser.add_argument('--inventory-sha256')
    args = parser.parse_args(argv)
    sources, pairs = load_approved(args.manifest, args.relationships)
    if args.verify:
        print(json.dumps(verify(sources, pairs, args.verify, args.inventory_sha256 or ''), ensure_ascii=False))
    elif args.download:
        if not args.output:
            parser.error('--download requires --output')
        report = prepare(sources, pairs, args.output)
        print(json.dumps({'inventory_sha256': report['inventory_sha256'], 'ready_pairs': sum(p['ready'] for p in report['pairs']), 'pending_files': len(report['failures'])}))
    else:
        print(json.dumps({'dry_run': True, 'allowlisted_files': len(sources), 'pairs': len(pairs), 'download': False, 'writes': False}))
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except Exception as error:
        print(str(error), file=sys.stderr)
        sys.exit(1)
