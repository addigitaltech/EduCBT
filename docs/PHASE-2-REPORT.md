# Phase 2 report - School foundation

**Status: written, NOT tested.** As in Phase 1, no PHP or Composer was available where this code was written, so none of it has been run. Treat every item as untested until the GitHub Actions jobs have run and passed. The first run is expected to surface fixes.

## Objective

Everything a school needs before examinations: school profile and guided setup, academic sessions and terms, classes and arms, subjects, staff and teaching assignments, students, guardians, enrolments with full class history, sign-in details for students and staff, and CSV imports.

## What was written

| Area | State | Notes |
|---|---|---|
| Data (Part 2 of the design) | Written, untested | New tables: education levels, subjects (both profiles); school profile, sessions, terms, classes, arms, class subjects, staff profiles, students, student credential history, guardians, enrolments, teaching assignments, import batches and rows (school profile only). |
| School profile and setup wizard | Written, untested | Seven steps (profile, academic structure, classes and arms, subjects, staff, students, review). Progress is worked out from the data, so it cannot drift. Optional steps can be skipped. Presets are offered but are not defaults. Logo upload. |
| Academics | Written, untested | Sessions (draft, current, closed) and terms with one current session and one current term enforced by the database. Closed sessions are read-only history. Classes always have at least one arm (default "A"). Levels. Which subjects each class takes. Archive instead of delete. |
| Students | Written, untested | Add, edit, status. Accounts are created waiting (pending) and become active when sign-in details are issued. Enrolment keeps history: a change closes one row and opens another. Guardians are shared by phone number. Filters, search and CSV export. |
| Sign-in details | Written, untested | One-time passwords for one student, a whole class, or all waiting staff, shown once on a printable page and never stored or logged. Replacing everyone's password needs an explicit confirmation. |
| Staff | Written, untested | Add (account plus profile), edit, teaching assignments (subject teacher or class teacher, per class and optional arm) for the current session. |
| Who sees which students | Written, untested | People with "see every student" see all. Teachers see only students currently enrolled in the classes and arms they are assigned to. Enforced in the query for lists, search, filters, export and individual pages. |
| Imports | Written, untested | CSV upload, automatic column matching with a correction step, check and preview, duplicate detection (existing records are skipped), all-or-nothing (default) or valid-rows-only commit run in the background, problem list download, files and personal row data removed after 30 days. Students and staff. |
| Dashboard and navigation | Written, untested | School dashboard (current session and term, counts, setup reminder), student home page, navigation items shown only to people allowed to use them. |

## Tests written (not yet run)

82 new test functions (166 in total across both phases, more once datasets expand): academic rules and database guarantees, classes and arms, subjects, student lifecycle, one-time credentials (shown once, not stored, not logged, old password stops working), enrolment history, teacher visibility scoping, imports (mapping, validation, both commit modes, rollback, idempotency, injection-safe export, permissions, retention), staff and assignments, the setup wizard, a permission matrix over every school route, and profile isolation (school routes and tables never exist in the central profile).

## Decisions made inside the approved design

- Every class has at least one arm; the default is "A". A school with a single group per class just keeps it.
- Student and imported-staff accounts wait (pending) until sign-in details are issued. Nobody can sign in with an account that has no issued details.
- Credentials are never stored. Bulk issuing shows the list once.
- Imported rows that already exist are skipped and listed, in both commit modes. Rows with errors block an all-or-nothing import.
- Teachers' student visibility comes only from their teaching assignments for the current session.
- Closed sessions and terms cannot be reopened, so history stays trustworthy.
- Design amendments from Parts 3 and 5 of the design document are in: classes link to education levels, subjects can hold a central subject id. Import batches gained three columns (commit mode, duplicate count, failure reason).

## Needs your decision

1. **Excel files.** The handover says "CSV or Excel" for imports. This phase supports **CSV only** (a spreadsheet can be saved as CSV). Excel support needs an extra library and is a clear, separate piece of work. Do you want it added in a later phase, or is CSV enough?
2. **Student password rule.** Students' own passwords need only 6 characters (a new setting, `security.student_password_min_length`), while staff keep the stricter rule. This is a small new behaviour; please confirm.

## Not done in Phase 2

- Excel imports (above), student photos, bulk promotion between sessions (planned with results in Phase 5), parent or guardian accounts (after Phase 5), a "my classes" page for teachers, and screens to change import limits (the defaults are 2,000 rows and 30 days).
- Phone-width browser tests (still planned for the first checkpoint, after Phase 3).

## Known risks and assumptions

- Package, framework and database behaviour was reasoned about, not executed. Expect a few fixes on the first CI run.
- The tests create images, so the PHP `gd` extension is required (the CI workflow now installs it).
- **Upgrading a Phase 1 installation:** new permissions are added by `AccessSeeder`, but built-in roles that a school may have customised are not overwritten. After upgrading, give the new permissions to roles from Settings, Roles. Fresh installations get the defaults automatically.
- Running `php artisan storage:link` is needed once so the school logo can be shown.

## How to verify

1. Push the branch; GitHub Actions runs automatically.
2. Locally: `bash scripts/bootstrap.sh`, then `APP_PROFILE=school ./vendor/bin/pest` and `APP_PROFILE=central ./vendor/bin/pest`.
3. Try it: `php artisan migrate && php artisan app:install && php artisan serve`, sign in, and follow the setup reminder on the dashboard.

## Next

Phase 3 (question bank: categories and topics, question editor with versions, options and answer keys held separately, media, provenance and rights status, import and export, formulas) starts only after you approve this phase boundary.
