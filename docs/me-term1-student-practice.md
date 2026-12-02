# ME term 1 student self-practice

## Approved goal and decision

Card t_b4a4df24 explicitly authorizes implementation after this first design commit: let authenticated students read original grades 1–5 exam PDFs and listen to student MP3s now. This supersedes the staff-only discovery proposal. This is file-based self-practice, not online questions or automatic grading.

Use dedicated practice resources/provenance, existing private local storage and portal navigation. Do not insert ME files into SyllabusDocument or connect them to curricula/classes: this prevents teacher audio/keys becoming accessible through existing syllabus/pronunciation queries and avoids the concurrent StudentPortalController changes in TK-0218. Reusing the syllabus tables would require changing unrelated audience contracts; public Drive links cannot enforce privacy. No new dependencies.

## Contract and acceptance mapping

1. A separate StudentPracticeResourceController serves `/portal/me-practice?grade=1` (grades 1–5, default 1), Inertia `Portal/MePractice`. Props contain only grade, published exam number/title and application-owned PDF/audio URLs; never provenance, keys, Drive IDs or storage paths. Sidebar entry uses `portal.student`. Native PDF links support inline reading/download; native audio controls do not autoplay. Honest empty states count only actual published pairs, target 15 per grade.
2. Separate source role from student visibility. A private source inventory records ALL 534 allowlisted originals and hashes, including archive-only DOCX/PPTX/key/teacher files. Only the 75 explicitly paired exam.pdf + audio.mp3 records can be published. Endpoints require authenticated portal.student identity and a real linked student, published batch/resource, exact resource membership and kind. No generic archive endpoint. Parents/anonymous cannot access this student-only flow. Unknown/unpublished/wrong-kind IDs return denial. Private no-store/nosniff responses; no public storage or Google links.
3. Pin discovery manifest/relationships hashes; finite allowlisted Drive IDs, exact HTTPS Google hosts, bounded redirect/time/retry/bytes. Download originals privately outside Git; validate declared bytes, detected MIME/signature, SHA256, PDF readability and audio decoding. Report exact failures and quarantine invalid/missing pairs. Inspect representative PDF/audio per grade without OCR or inferred answers. Keep metadata and originals even when not published; never execute Office content.
4. Provide a dry-run-default CLI importer requiring --apply and --batch for writes, rejecting production writes. Download/verification is a separate explicit preparation step, not a side effect of importer dry-run. Importer revalidates local input/hashes and trusted pairing. Global lock, Drive ID+hash uniqueness, conflicts on changed content, immutable private blob keys, transaction with storage-failure handling. Failed/unverified pairs remain unpublished. Re-run skips identical records; batch-specific unpublish is non-destructive and keeps originals/provenance/preexisting records. Private report maps created IDs/hashes and pending failures.
5. Tests cover navigation/list/PDF/audio, anonymous/parent/student denials, IDOR/cross-kind/syllabus bypass, empty/unpublished, importer dry-run/idempotence/conflict/lock/storage recovery/unpublish. Dev runs targeted tests/build/lint only; tester runs full suite via heavy; independent security reviewer uses same final SHA.
6. One branch feat/import-me-2026-term1 / one PR. Backend code by Codex reviewed by dev; UI exclusively Gemini via official agy with ui-ux-pro-max and repo conventions. No StudentPortalController edits or duplicate TK-0218 fixes. Static mobile/desktop evidence uses synthetic metadata only, never source keys.
7. No production writes, deploy or merge by dev. After tester PASS and reviewer APPROVE, boss merges, confirms actual dungthu deployment, then downstream tester applies staged import and verifies real authenticated student PDF/audio. Do not assume merging deploys: repo documentation says deploy is manual; verify current automation before staging apply.

## Data, rollout and risks

Add dedicated batch/source/resource tables through reversible migrations, foreign keys and unique constraints. Existing RBAC defaults and preexisting records are unchanged. Imported originals live only on private local disk, outside `/storage`, with generated paths. Reports and source inventory live outside Git/public roots with restrictive permissions. Original PDFs can themselves contain content that needs academic review; technical validation does not certify answer correctness. Filename/path pairing is discovery evidence, not semantic listening verification; unresolved mismatches must stay unpublished.

## Execution plan

- [x] Commit this design before implementation (883ac8035).
- [x] Implement backend/private download and verification tools plus importer/security tests; exercise tests before UI work.
- [x] Implement Gemini UI against the fixed props contract, frontend checks and desktop/mobile evidence.
- [x] Attempt every allowlisted original and inspect representative PDF/audio per grade; preserve/report exact verified and quarantined totals privately.
- [x] Run affected tests and guardrails, review diff; publish the same branch/PR with commands/paths/SHA in the card handoff.
- [ ] Downstream tester full suite, independent security review, boss merge/deployment confirmation, then staged import and real student smoke (not performed by dev).

Global constraints: Laravel 13/PHP 8.4/Inertia 3/Vue 3/Tailwind 3; reuse Ui* components, escape text, no added dependencies. English code/comments/commits, Vietnamese UI/PR. No coding-agent commit/push/merge/deploy/Docker/full-suite/secret access or writes outside worktree. Smallest complete change; preserve validation/security/tests. No OCR, generated questions, assignments, scores, orders or parent messages.

## Backend command usage

Preparation is offline/read-only by default. These commands are for the maintainer; preparation downloads only with `--download`, while import never downloads. Keep discovery JSON and original bytes out of Git. The output directory must be private and outside Git, or under ignored `storage/app/me-practice-prepared`. Downloads checkpoint each original, preserve content pins and retry at most twice. A changed pinned original requires manual investigation; it is never silently repinned.

```bash
MANIFEST=/home/menglish/.hermes/profiles/dev/discovery/t_fa4c0857/manifest.json
RELATIONSHIPS=/home/menglish/.hermes/profiles/dev/discovery/t_fa4c0857/relationships.json
PREPARED_DIR="$PWD/storage/app/me-practice-prepared"
python3 scripts/me_term1_prepare.py --manifest "$MANIFEST" --relationships "$RELATIONSHIPS"
# Explicit private download, only when the maintainer is ready:
python3 scripts/me_term1_prepare.py --manifest "$MANIFEST" --relationships "$RELATIONSHIPS" --download --output "$PREPARED_DIR"
```

The private `report.json` records all 75 pair outcomes, exact failed Drive IDs, per-grade student PDF excerpts/audio metadata (or explicit pending inspection), and `inventory_sha256`. Independently record that SHA256 before importing. No OCR is performed. PDF parsing uses installed `pdfinfo`/`pdftotext`, or the existing Composer `smalot/pdfparser` via PHP. Without a reader, PDF originals stay pending. Host preparation requires Python 3; MP3 validation there requires `ffmpeg` and `ffprobe`, including a full decode. Missing host validators leave originals pending. The preparation tool remains standalone and is not invoked by the importer.

The import runtime uses PHP only, with existing fileinfo/ZipArchive support; it needs neither Python nor ffmpeg. It independently pins the discovery manifest (`036c039c8ef3b897f35cc901cc3e0629c098cebb6f7801a06029f861d612425a`) and relationships (`0043bda1d668d40adc35f39560ac960be56ca158e6b78ba6eb7e160d0ed89db2`), checks exact 534-member membership, approved path/role/pair mapping, generated filenames, containment and every symlink ancestor, original SHA256 and receipt byte count, declared size, fileinfo MIME and signatures. Office ZIPs are inspected structurally with bounded entry sizes and CRC checks without extraction or execution.

Trust contract: the operator must finish trusted host preparation, review its private report, and independently record the SHA256 of that exact `inventory.json` before transfer/import. The explicitly supplied `--inventory-sha256` authenticates the receipt, including preparation statuses and technical inspections. PHP trusts the receipt's full PDF parsing and MP3 decoding only for the exact unchanged bytes whose SHA256/size/signature it independently checks; it does not repeat parsing or decoding. Never import an arbitrary receipt or derive the trusted pin automatically from untrusted input at import time. An unpinned/mismatched receipt aborts verification; missing, failed and pending statuses never upgrade to valid during import. Invalid files marked valid abort verification; invalid quarantined files remain private with validation errors. Technical inspection does not certify listening correspondence or academic correctness. No dependency or image change is added.

```bash
# Replace PINNED_SHA256 with the recorded inventory hash. No network or persistent writes:
php artisan me-exams:import "$PREPARED_DIR" --manifest "$MANIFEST" --relationships "$RELATIONSHIPS" --inventory-sha256=PINNED_SHA256 --batch=me-term1-2026
# Explicit apply, local/testing/staging only. Report path must be absolute under this private disk:
php artisan me-exams:import "$PREPARED_DIR" --manifest "$MANIFEST" --relationships "$RELATIONSHIPS" --inventory-sha256=PINNED_SHA256 --batch=me-term1-2026 --apply --report="$PWD/storage/app/me-practice/reports/import.json"
php artisan me-exams:import --unpublish --batch=me-term1-2026
php artisan me-exams:import --unpublish --batch=me-term1-2026 --apply --report="$PWD/storage/app/me-practice/reports/unpublish.json"
```

All 534 provenance records are retained, including missing/failed originals; any bytes present are preserved privately even when quarantined. Only exact technically valid student pairs publish. A batch pins one inventory hash; changed inventories require a new batch name. An existing Drive ID is immutable: identical originals are reused without changing their owning batch, and changed hashes/roles/statuses conflict. A new batch cannot publish another batch's sources. Unpublishing keeps source/resource records and cannot be reversed by rerunning import. Normal failures roll back DB writes and remove only newly generated blobs; a process kill may leave unreferenced private blobs requiring operator cleanup. File-cache locking assumes the repository's shared local storage on one deployment host.

Targeted verification (run through the repository's PHP 8.4 image on this host; the full PHP suite is reserved for tester):

```bash
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s scripts/tests -p 'test_me_term1_prepare.py'
php artisan test tests/Unit/MePreparedInventoryTest.php tests/Feature/MePracticePortalTest.php tests/Feature/MePracticeImportTest.php
vendor/bin/pint --test app/Console/Commands/ImportMeExamsCommand.php app/Http/Controllers/StudentPracticeResourceController.php app/Models/MePracticeBatch.php app/Models/MePracticeSource.php app/Models/MePracticeResource.php app/Services/MePractice database/migrations/2026_12_22_090000_create_me_practice_tables.php tests/Feature/MePracticePortalTest.php tests/Feature/MePracticeImportTest.php tests/Unit/MePreparedInventoryTest.php scripts/me_term1_pdf.php
```
