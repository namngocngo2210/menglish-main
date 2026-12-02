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

- [ ] Commit this design before implementation.
- [ ] Implement backend/private download and verification tools plus importer/security tests; exercise tests before UI work.
- [ ] Implement Gemini UI against the fixed props contract, frontend checks and desktop/mobile evidence.
- [ ] Download/verify all allowlisted originals, inspect representative PDF/audio per grade; report exact publishable/quarantine totals privately.
- [ ] Run affected tests and guardrails, review diff, commit/push same branch, open one PR with commands/paths/SHA.
- [ ] Hand off to existing tester/security review chain, with merge/deployment/staging-import prerequisites explicit.

Global constraints: Laravel 13/PHP 8.4/Inertia 3/Vue 3/Tailwind 3; reuse Ui* components, escape text, no added dependencies. English code/comments/commits, Vietnamese UI/PR. No coding-agent commit/push/merge/deploy/Docker/full-suite/secret access or writes outside worktree. Smallest complete change; preserve validation/security/tests. No OCR, generated questions, assignments, scores, orders or parent messages.
