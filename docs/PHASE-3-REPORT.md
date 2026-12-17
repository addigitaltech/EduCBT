# Phase 3 report - Question bank

**Status: written, NOT tested.** As in Phases 1 and 2, no PHP or Composer was available where this code was written, so none of it has been run. Treat every item as untested until the GitHub Actions jobs have run and passed. This is the end of the first three-phase block, so the first full test checkpoint (including phone-width Playwright checks) is due next.

## Objective

A question bank that works in both profiles: the central platform writes, reviews and approves the shared bank; a school keeps its own questions and (from a later phase) installs central releases as read-only content.

## What was written

| Area | State | Notes |
|---|---|---|
| Data | Written, untested | One shared migration (both profiles): categories and topics, questions, versions, options, answer keys, pictures, review history. **The correct answer is held in its own table**, not on the question or option rows. |
| Questions and versions | Written, untested | Single-answer questions, 2 to 6 options. Text, options, key and pictures live in versions. An approved version is never edited: changing its content creates the next version and the approved one stays in force until the new one is approved. Settings-only changes do not create a version. |
| Categories and topics | Written, untested | Two levels per subject (category, topic). One topic per question (stored on the question; no mapping table). Archive instead of delete. |
| Formulas | Written, untested | Plain text with formulas between dollar signs. Drawn in the browser by KaTeX, **bundled with the application** (added to `scripts/bootstrap.sh`), so no internet is needed. Unclosed formulas are refused on the server. Text is always escaped; formulas cannot run links or HTML. Live preview while writing. |
| Pictures | Written, untested | PNG, JPEG, WebP only (SVG refused), 2 MB each, up to 3 per question and 1 per option, description text field for accessibility. Stored privately and served only through a permission-checked route. A new version points at the same file; a file is deleted only when no version uses it. |
| Provenance and rights | Written, untested | Source type, reference, year, author credit, and a rights status. **Only approved, non-archived questions with cleared rights are releasable** (`Question::releasable()` scope, ready for Phase 8). |
| Review | Written, untested | Draft, waiting for review, changes requested (a note is required), approved, archived. Review history is kept. Approving your own question needs the extra "approve own" permission. |
| Central questions in a school | Written, untested | Read-only. "Make my own copy to edit" creates a local draft that remembers its source; asking twice returns the same copy; the central question is never changed. Central categories and topics are read-only too. |
| Who sees what | Written, untested | "See all" sees everything. Teachers see questions they wrote plus approved questions in subjects they are assigned to this session. Enforced in the query for lists, search, export, pictures and single pages. Teachers can write only in their own subjects. |
| Import and export | Written, untested | **Export** (both profiles): CSV with answers, spreadsheet-injection-safe, limited to what the person may see and filter. **Import** (school profile): reuses the Phase 2 pipeline (column matching, preview, duplicates skipped, all-or-nothing or valid-rows-only). Imported questions are drafts owned by the school. Uses the same content rules as the form. |
| Central subjects and levels | Written, untested | New small central screen (Subjects and levels) so the central bank has something to file questions under. |
| Roles | Written, untested | New permissions in the "Question bank" group. Question bank administrator and Question reviewer (central), Principal, Examination officer, Teacher and Class teacher (school) updated. **Roles that already exist in a database are not changed**; a fresh install picks these up. |

## Tests written (not yet run)

About 85 new test functions (counting datasets, more): formula checking, every content rule, versioning (draft edited in place, approved never edited, settings-only changes), the releasable rule, pictures (type, size, count, copying, file cleanup), audit entries without answers, the review workflow and self-approval rule, form and permission checks on every new route, teacher visibility and subject limits, escaped output, search symbols treated as text, export safety and scoping, topics, central taxonomy screen, fork-on-edit and read-only central content, and the question import.

## Decisions made inside the approved design

- Draft and "changes requested" questions are edited in place; a question waiting for review must be taken out of review first.
- A question edited after approval returns to Draft status, but its approved version stays releasable until replaced.
- Rights are declared by the author and can be corrected by anyone who can edit; approval does not clear rights by itself. Approved questions with uncleared rights simply cannot be released.
- Topic is optional on a question.
- Pictures are managed from the question form (upload, describe, tick to remove), so versioning stays simple.

## Open questions for you

1. **Central bulk import.** Import uses Phase 2's import tables, which exist only in the school profile. Central can write questions one at a time and export, but not bulk-import yet. Options: move the import tables to both profiles (a change to Phase 2 files), or add it in a later phase. I left it out and did not change Phase 2.
2. **Existing roles.** Should I add an "upgrade roles" command that adds the new Question bank permissions to roles already created, or is a fresh install enough for now (nothing is deployed yet)?
3. **Excel import** (from Phase 2) is still CSV only, as agreed by default.

## Needs attention at the first test run

- `npm install` now includes `katex`; first build should be checked in the Playwright phone-width run (formula rendering, form on a 360 px screen).
- Picture tests use fake images and need the PHP GD extension in CI (already installed by the Phase 1 workflow, to be confirmed).
