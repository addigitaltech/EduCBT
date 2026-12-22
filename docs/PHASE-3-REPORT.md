# Phase 3 report - Question bank (Phase 3b: aligned with the approved ERD Part 3)

**Status: written, NOT run.** No PHP was available where this code was written. CI has to run it.

## Why there is a 3b

The first Phase 3 (commit phase-3) was built from a short summary of the design instead of from ERD Part 3, and it did not match it. Phase 3b replaces it with a version built from the approved document. Nothing was in production; the staging database must be reset (see the end).

## What follows the approved ERD Part 3 now

| Area | State |
|---|---|
| Table names | One definition, two prefixes: `questions`, `question_versions`, ... in central; `local_questions`, `local_question_versions`, ... in a school. `examination_categories`, `topics` and `education_levels` are shared. `local_question_sync_status` exists in school only (written by the sync agent in Phase 6). |
| Versions | `version_no`, `status` (draft, submitted, approved, rejected, superseded, retired), `change_note`, `provenance_snapshot`, `content_hash`, `submitted_at`, `approved_at`. **A version freezes when it is submitted**: the model refuses any later change to the version, its options, answer, explanation or pictures. |
| Content hash | SHA-256 of the canonical stem, options (with their identities), answer and marks, fixed at submit. Ready for release packaging and install checks. |
| Options | Own `uuid` and `position`; no letters and no correct-answer column. Letters A to F are computed when shown. An option that is unchanged keeps its uuid in the next version. |
| Answers | Separate server-only `question_answers` (option, expected answer, rubric, alternatives). Explanation and marking guide are in `question_explanations`. |
| Content format | Content is a sanitised HTML subset (`html_basic`, or `html_math` when it has a formula). Authors type plain text; it is stored escaped and shown through an allow-list cleaner (no scripts, no attributes, no links). Formulas are still drawn offline by the bundled KaTeX. |
| Question types | Objective and theory (theory has an expected answer and marks; no options). |
| Workflow | draft, submitted, in review, approved / rejected / correction requested, retired. Correction requested leads back to draft through a new version. Only a never-submitted draft can be deleted. Every step is audited (the reviewer's note is kept in the audit entry). |
| Rights and provenance | ERD values: rights `unverified, permitted, own_work, restricted, not_permitted`; source types `past_exam, textbook, teacher_authored, contributed, ai_assisted, other`; citation, year, contributor, rights notes. Releasable = approved, not retired, rights `permitted` or `own_work`. |
| Examination categories | New data table (WAEC, NECO, JAMB, ...) with a management screen, and per-question mappings (category, year, paper reference). |
| Topics | `topics` with `parent_key`, topics and subtopics, unique per subject. |
| Central questions in a school | Locked (`is_locked`), read-only; "Make my own copy" forks into a local draft with new UUIDs and `forked_from_uuid` / `forked_from_version_no`. |
| Import and export | Same pipeline as before, now on the aligned tables; import adds a Marks column. Theory questions are authored on screen, not imported. |

## Left out on purpose (as the ERD says)

- `question_reviews`, duplicates and media licence tables: Central slice. Review notes and history come from the audit log.
- Sync status writes: Phase 6.
- A rich-text editor: authoring is plain text for now (paragraphs and formulas). Content that arrives from elsewhere can contain basic formatting and keeps it; editing it on screen turns it back into plain text.
- Duplicate detection is exact-match within a subject for imports only.

## Differences from the ERD you should know about

- Topics have no read-only/central flag (the ERD does not define one). Taxonomy rows will be reconciled by UUID when releases are built.
- "Withdraw from review" does not exist: a submitted version is frozen, so only a reviewer can send it back.

## Tests

Rewritten for the aligned design: HTML cleaning, table names per profile, versioning and freezing (including attempts to tamper with frozen versions), content hash, option identity across versions, theory questions, mappings, pictures, the whole workflow and its rules, permissions and pages, locked questions and forking, and the import.

## Before deploying the new version to staging

The new migration replaces the earlier one under the same file name, so the staging database must be reset once (drop and recreate the schema), then redeploy. The first administrator is recreated on start.
