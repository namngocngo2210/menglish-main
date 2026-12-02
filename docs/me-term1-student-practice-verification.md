# ME term 1 verification and downstream handoff

## Dev evidence

- Design-first commit: `883ac8035`; implementation stays on `feat/import-me-2026-term1`, one PR. See the card/PR for the final head SHA.
- Backend code by Codex, reviewed by dev. UI generated and visually assessed only by Gemini through official `agy` (`gemini-4-hydrogen-medium`, current catalog; the older configured model was rejected). No dependency/lockfile changes.
- Targeted PHP run: **75 tests, 391 assertions PASS**: MePracticePortalTest, MePracticeImportTest, MePreparedInventoryTest, NavigationPermissionTest, RbacNoHardcodedRolesTest, ZiggyRoutesTest. Python preparation tests: **15 PASS**. Vue compiler/contract tests: **5 PASS**. Client and SSR Vite builds PASS; targeted Pint and `git diff --check` PASS. Full PHP suite remains for tester via `heavy`.
- Actual private preparation: **531/534 originals**, **1,381,204,132 bytes**, **75/75 student pairs**, **15 per grade 1–5**. All downloaded originals have byte/hash/signature/readability/decoding checks. Three combined print-bundle supplements were refused on HTTP MIME mismatch, not individual student exam/audio files. Exact IDs/errors remain in the private report, not hidden as successful imports.
- Representative original exam 01 from each grade renders legibly as a four-page student sheet; sample MP3s are mono, 313–486 seconds, with non-silent signal. All MP3 streams were fully decoded. This is technical inspection and original filename/path pairing, **not a claim of human listening correspondence, academic accuracy or answer-key approval**. No OCR or generated questions/answers.
- Real import exercised against a **separate local SQLite DB only**: dry-run reported 534 provenance / 75 ready pairs; apply created 534 provenance rows, 531 stored originals, 75 published resources; reapply created **0** sources, still 75 resources. SQL aggregation confirmed exactly 15/grade and **0 SyllabusDocument rows**. No staging/production DB writes or deployment.
- Synthetic SSR evidence: desktop 1440×1000 and hydrated mobile 375×900. Gemini final visual review: PASS with limits; mobile measured no horizontal overflow. Non-blocking cosmetic: inactive grade labels wrap over two lines in 44px+ tabs. Native media metadata/playback and authenticated asset access are not proven by screenshots; dedicated endpoint tests cover access, and real staged playback is required below.

## Private inputs and reports on this server

```text
/home/menglish/.hermes/profiles/dev/discovery/t_fa4c0857/manifest.json
/home/menglish/.hermes/profiles/dev/discovery/t_fa4c0857/relationships.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/prepared/inventory.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/prepared/report.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/local-apply.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/local-rerun.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/inspection/representatives.json
/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/handoff.json
```

Trusted prepared inventory SHA256:
`47d3618725b469e6c12d7040b80f4473baf2f0cc7b8d9337a8d7dbf02755a6dd`.

Importer: `App\Console\Commands\ImportMeExamsCommand`, `App\Services\MePractice\PreparedInventory`, `App\Services\MePractice\ImportPreparedInventory`. Private disk: `me_practice`, rooted at `storage/app/me-practice`, never public `/storage`.

## Required gates before staged apply

1. Tester full-suite PASS and independent security reviewer APPROVE on the **same final PR head SHA**; corrections go to the same branch/PR.
2. Boss merges. Confirm the code actually running on dungthu includes the merged change and migrations. The repository `deploy-server.yml` is currently **workflow_dispatch only**, not an automatic merge trigger; do not assume a merge deployed it. Dev must not deploy or merge.
3. Only after confirmed deployment, downstream tester may perform the owner's authorized staging import, once. **Never production.** Keep the recorded receipt pin independent of transferred data; checksum it before import. Do not refetch/reclassify source roles to make failures look successful.

## Downstream staging commands (NOT run by dev)

Run from the maintained main checkout after the above gates. Stop if deployed revision is stale or the paths/ownership differ. These copy operations are confined to this batch's private staging input directory; no source binaries belong in Git.

```bash
cd /home/menglish/menglish-main
OPS=./docker/menglish.sh
$OPS staging version
# Compare the reported deployed revision with the boss-confirmed merged revision.

PREPARED=/home/menglish/.hermes/profiles/dev/discovery/t_b4a4df24/prepared
SOURCE=/home/menglish/.hermes/profiles/dev/discovery/t_fa4c0857
PIN=47d3618725b469e6c12d7040b80f4473baf2f0cc7b8d9337a8d7dbf02755a6dd
$OPS staging exec -T app mkdir -p /var/www/html/storage/app/me-practice-prepared
$OPS staging cp "$PREPARED/." app:/var/www/html/storage/app/me-practice-prepared
$OPS staging cp "$SOURCE/manifest.json" app:/var/www/html/storage/app/me-practice-prepared/manifest.json
$OPS staging cp "$SOURCE/relationships.json" app:/var/www/html/storage/app/me-practice-prepared/relationships.json
# Dockerfile runtime user is www-data; copied 0700/0600 inputs must be readable by it.
$OPS staging exec -T --user root app chown -R www-data:www-data /var/www/html/storage/app/me-practice-prepared
$OPS staging exec -T app sha256sum /var/www/html/storage/app/me-practice-prepared/inventory.json

IN=/var/www/html/storage/app/me-practice-prepared
# Inspect this dry-run output before the single authorized apply.
$OPS staging artisan me-exams:import "$IN" --manifest="$IN/manifest.json" --relationships="$IN/relationships.json" --inventory-sha256="$PIN" --batch=me-2026-term1-staging
$OPS staging artisan me-exams:import "$IN" --manifest="$IN/manifest.json" --relationships="$IN/relationships.json" --inventory-sha256="$PIN" --batch=me-2026-term1-staging --apply --report=/var/www/html/storage/app/me-practice/reports/me-2026-term1-staging.json
```

Then verify with a real authorized student: choose all five grades, see 15 actual exams each, open/download original PDF, play and seek the associated student MP3. Confirm anonymous/parent/teacher-key/cross-kind/guessed-ID requests remain denied. Save actual HTTP/media evidence, report created IDs and the deployed SHA; screenshots of synthetic metadata are not this smoke test. Do not report students ready before these steps pass.

If revocation is needed, dry-run then unpublish only this batch (non-destructive, originals retained):

```bash
$OPS staging artisan me-exams:import --unpublish --batch=me-2026-term1-staging
$OPS staging artisan me-exams:import --unpublish --batch=me-2026-term1-staging --apply --report=/var/www/html/storage/app/me-practice/reports/me-2026-term1-unpublish.json
```

Unpublication cannot be silently undone by reimport. An interrupted process may leave private orphan blobs; investigate against provenance before cleanup. Previously imported source status/hash conflicts require explicit operator review, not automatic replacement. Three inaccessible combined print supplements and academic/audio-semantic review remain documented residuals; all 75 individual student pairs are technically verified and available for the staged flow.
